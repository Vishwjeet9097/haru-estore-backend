<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\HaruMailer;
use App\Services\PayloadCryptoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function publicKey(PayloadCryptoService $crypto): JsonResponse
    {
        return response()->json([
            'algorithm' => 'RSA-OAEP+AES-256-GCM',
            'publicKey' => $crypto->getPublicKeyPem(),
        ]);
    }

    public function status(): JsonResponse
    {
        $adminConfigured = (bool) config('haru.admin_passcode') || User::where('role', 'admin')->exists();
        $googleConfigured = ! empty(config('haru.google.client_id')) && ! empty(config('haru.google.client_secret'));

        return response()->json([
            'adminConfigured' => $adminConfigured,
            'demoMode' => (bool) config('haru.demo_mode'),
            'googleConfigured' => $googleConfigured,
        ]);
    }

    public function adminSetup(Request $request, PayloadCryptoService $crypto): JsonResponse
    {
        if (config('haru.admin_passcode') || User::where('role', 'admin')->exists()) {
            return response()->json(['error' => 'Admin password is already configured.'], 409);
        }

        $payload = $crypto->decryptRequestData($request);
        $data = Validator::make($payload, [
            'email' => ['required', 'email', 'max:160'],
            'password' => ['required', 'string', 'min:8', 'max:120'],
        ])->validate();

        $user = User::updateOrCreate(
            ['email' => strtolower($data['email'])],
            [
                'name' => 'Vishu eStore Owner',
                'password' => Hash::make($data['password']),
                'role' => 'admin',
                'age_confirmed_18_plus' => true,
                'joined_at' => now()->toDateString(),
                'staff_role' => 'Owner',
                'staff_permissions' => 'Full store access',
            ]
        );

        return $this->issueTokenResponse($request, $user, 'Claimed first-run Admin password');
    }

    public function adminLogin(Request $request, PayloadCryptoService $crypto): JsonResponse
    {
        $payload = $crypto->decryptRequestData($request);
        $data = Validator::make($payload, [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ])->validate();

        $email = strtolower(trim($data['email']));
        $envPass = config('haru.admin_passcode');

        if ($envPass && hash_equals((string) $envPass, $data['password'])) {
            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => 'Vishu eStore Owner',
                    'password' => Hash::make(Str::random(32)),
                    'role' => 'admin',
                    'age_confirmed_18_plus' => true,
                    'joined_at' => now()->toDateString(),
                    'staff_role' => 'Owner',
                    'staff_permissions' => 'Full store access',
                ]
            );
            if ($user->role !== 'admin') {
                return response()->json(['error' => 'This account does not have admin privileges.'], 403);
            }
            return $this->issueTokenResponse($request, $user);
        }

        $user = User::where('email', $email)->where('role', 'admin')->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['error' => 'Invalid admin email or password.'], 401);
        }

        return $this->issueTokenResponse($request, $user);
    }

    public function register(Request $request, PayloadCryptoService $crypto): JsonResponse
    {
        $payload = $crypto->decryptRequestData($request);
        $data = Validator::make($payload, [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'max:120'],
            'ageConfirmed18Plus' => ['accepted'],
        ])->validate();

        $emailClean = strtolower(trim($data['email']));
        if (\App\Services\DisposableEmailGuard::isDisposable($emailClean)) {
            return response()->json([
                'error' => \App\Services\DisposableEmailGuard::rejectionMessage(),
                'reasonCode' => 'disposable_email',
            ], 422);
        }

        $user = User::create([
            'name' => trim($data['name']),
            'email' => $emailClean,
            'password' => Hash::make($data['password']),
            'role' => 'customer',
            'state' => 'Karnataka',
            'age_confirmed_18_plus' => true,
            'auth_provider' => 'email',
            'joined_at' => now()->toDateString(),
        ]);

        ActivityLog::record('Auth', "New 18+ customer registered: {$user->email}");
        $userId = $user->id;
        dispatch(static function () use ($userId) {
            $fresh = User::find($userId);
            if ($fresh) {
                app(HaruMailer::class)->sendEmailVerification($fresh);
            }
        })->afterResponse();

        return $this->issueTokenResponse($request, $user, null, 201);
    }

    public function verifyEmail(Request $request): Response
    {
        $frontendUrl = rtrim((string) config('haru.frontend_url', 'http://localhost:3000'), '/');

        if (! $request->hasValidSignature()) {
            return response(view('emails.verify-result', [
                'success' => false,
                'title' => 'Verification link expired',
                'message' => 'This verification link is invalid or has expired. Sign in to your Vishu eStore account to request a fresh link.',
                'redirectUrl' => "{$frontendUrl}/account",
            ]), 403)->header('Content-Type', 'text/html; charset=UTF-8');
        }

        $user = User::find($request->query('id'));
        $hash = (string) $request->query('hash', '');
        if (! $user || ! hash_equals(sha1($user->email), $hash)) {
            return response(view('emails.verify-result', [
                'success' => false,
                'title' => 'Account not found',
                'message' => 'We could not match this verification link to an active Vishu eStore account.',
                'redirectUrl' => "{$frontendUrl}/account",
            ]), 404)->header('Content-Type', 'text/html; charset=UTF-8');
        }

        if (! $user->email_verified_at) {
            $user->email_verified_at = now();
            $user->save();
            ActivityLog::record('Auth', "Verified email for {$user->email}");
        }

        return response(view('emails.verify-result', [
            'success' => true,
            'title' => 'Your email is verified!',
            'message' => "Thank you, {$user->name}! Your Vishu eStore account is now confirmed and ready for instant PDF downloads.",
            'redirectUrl' => "{$frontendUrl}/account",
        ]), 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated.'], 401);
        }
        if ($user->email_verified_at) {
            return response()->json(['ok' => true, 'message' => 'Your email is already verified.']);
        }

        app(HaruMailer::class)->sendEmailVerification($user);

        return response()->json(['ok' => true, 'message' => 'Verification email sent. Please check your inbox.']);
    }

    public function login(Request $request, PayloadCryptoService $crypto): JsonResponse
    {
        $payload = $crypto->decryptRequestData($request);
        $data = Validator::make($payload, [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ])->validate();

        $user = User::where('email', strtolower(trim($data['email'])))->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['error' => 'Invalid email or password.'], 401);
        }

        return $this->issueTokenResponse($request, $user);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();
        if (! $user) {
            return response()->json(['user' => null]);
        }

        return response()->json(['user' => $user->toApiArray()]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();
        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['ok' => true]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:160'],
        ]);

        $email = strtolower(trim($data['email']));
        $cooldownSeconds = 90;

        $existing = \Illuminate\Support\Facades\DB::table('password_reset_tokens')
            ->where('email', $email)
            ->first();

        if ($existing && $existing->created_at) {
            $elapsed = (int) now()->diffInSeconds(\Illuminate\Support\Carbon::parse($existing->created_at), true);
            $createdAt = \Illuminate\Support\Carbon::parse($existing->created_at);
            if ($createdAt->gt(now()->subSeconds($cooldownSeconds))) {
                $retryAfter = max(1, $cooldownSeconds - $elapsed);

                return response()->json([
                    'error' => "Please wait {$retryAfter}s before requesting another reset link.",
                    'retryAfter' => $retryAfter,
                ], 429);
            }
        }

        $user = User::where('email', $email)->first();
        if ($user) {
            $plainToken = Str::random(64);
            \Illuminate\Support\Facades\DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                [
                    'token' => Hash::make($plainToken),
                    'created_at' => now(),
                ]
            );

            $frontendUrl = rtrim((string) config('haru.frontend_url', 'http://localhost:3000'), '/');
            $resetUrl = "{$frontendUrl}/account?reset_token=" . urlencode($plainToken) . '&email=' . urlencode($email);

            $userId = $user->id;
            dispatch(static function () use ($userId, $resetUrl) {
                $fresh = User::find($userId);
                if ($fresh) {
                    app(\App\Services\HaruMailer::class)->sendPasswordReset($fresh, $resetUrl);
                }
            })->afterResponse();
        } else {
            // Track cooldown timestamp even for unknown emails to avoid enumeration
            \Illuminate\Support\Facades\DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                [
                    'token' => Hash::make(Str::random(64)),
                    'created_at' => now(),
                ]
            );
        }

        return response()->json([
            'ok' => true,
            'cooldownSeconds' => $cooldownSeconds,
            'message' => "If an account matches {$email}, we've sent a password reset link. Check your inbox (and spam folder).",
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:160'],
            'token' => ['required', 'string', 'min:20', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'max:120'],
            'passwordConfirmation' => ['required', 'same:password'],
        ]);

        $email = strtolower(trim($data['email']));
        $row = \Illuminate\Support\Facades\DB::table('password_reset_tokens')
            ->where('email', $email)
            ->first();

        if (! $row || ! $row->created_at || \Illuminate\Support\Carbon::parse($row->created_at)->lt(now()->subMinutes(60))) {
            return response()->json([
                'error' => 'This password reset link is invalid or has expired. Please request a new one.',
            ], 422);
        }

        if (! Hash::check($data['token'], (string) $row->token)) {
            return response()->json([
                'error' => 'This password reset link is invalid. Please request a fresh one.',
            ], 422);
        }

        $user = User::where('email', $email)->first();
        if (! $user) {
            return response()->json([
                'error' => 'Account not found.',
            ], 404);
        }

        $user->password = Hash::make($data['password']);
        $user->save();

        // Revoke old tokens & remove used reset token
        $user->tokens()->delete();
        \Illuminate\Support\Facades\DB::table('password_reset_tokens')->where('email', $email)->delete();

        ActivityLog::record('Auth', "Password reset completed for {$user->email}");

        return response()->json([
            'ok' => true,
            'message' => 'Your password has been updated! You can now sign in with your new password.',
        ]);
    }

    public function demoLogin(Request $request): JsonResponse
    {
        if (! config('haru.demo_mode')) {
            return response()->json(['error' => 'Demo login is disabled in production.'], 404);
        }

        $email = strtolower(config('haru.demo_bypass_email') ?: 'demo@harupaper.in');
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Ananya Menon (Demo)',
                'password' => Hash::make(Str::random(32)),
                'role' => 'customer',
                'city' => 'Bengaluru',
                'state' => 'Karnataka',
                'age_confirmed_18_plus' => true,
                'auth_provider' => 'email',
                'joined_at' => now()->toDateString(),
            ]
        );

        return $this->issueTokenResponse($request, $user);
    }

    public function demoGoogle(Request $request): JsonResponse
    {
        if (! config('haru.demo_mode') || (! empty(config('haru.google.client_id')) && ! empty(config('haru.google.client_secret')))) {
            return response()->json(['error' => 'Demo Google login is disabled when live OAuth is configured or in production.'], 404);
        }

        $request->validate([
            'ageConfirmed18Plus' => ['accepted'],
        ]);

        $user = User::firstOrCreate(
            ['email' => 'google-demo@harupaper.in'],
            [
                'name' => 'Meera Nair (Google Demo)',
                'password' => Hash::make(Str::random(32)),
                'role' => 'customer',
                'city' => 'Bengaluru',
                'state' => 'Karnataka',
                'age_confirmed_18_plus' => true,
                'auth_provider' => 'google_demo',
                'email_verified_at' => now(),
                'joined_at' => now()->toDateString(),
            ]
        );
        if (! $user->email_verified_at) {
            $user->email_verified_at = now();
            $user->save();
        }

        return $this->issueTokenResponse($request, $user);
    }

    public function googleUrl(Request $request): JsonResponse
    {
        $clientId = trim((string) config('haru.google.client_id'));
        $clientSecret = trim((string) config('haru.google.client_secret'));
        if ($clientId === '' || $clientSecret === '') {
            return response()->json([
                'error' => 'Google OAuth keys are not configured yet. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in .env.',
            ], 501);
        }

        if (! $request->boolean('ageConfirmed18Plus')) {
            return response()->json([
                'error' => 'Please confirm you are 18 years or older before continuing with Google.',
            ], 400);
        }

        $redirectUri = $this->resolveGoogleRedirectUri();
        $frontendOrigin = $this->resolveAllowedFrontendOrigin($request->query('frontendOrigin'));

        $state = bin2hex(random_bytes(32));
        $codeVerifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        Cache::put("google_oauth_state:{$state}", [
            'code_verifier' => $codeVerifier,
            'age_confirmed' => true,
            'frontend_origin' => $frontendOrigin,
        ], now()->addMinutes(10));

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);

        return response()->json([
            'url' => "https://accounts.google.com/o/oauth2/v2/auth?{$query}",
        ]);
    }

    public function googleCallback(Request $request): Response
    {
        $oauthError = is_string($request->query('error')) ? $request->query('error') : null;
        $code = is_string($request->query('code')) ? $request->query('code') : null;
        $state = is_string($request->query('state')) ? $request->query('state') : null;

        $pending = $state ? Cache::pull("google_oauth_state:{$state}") : null;
        $frontendOrigin = is_array($pending) && ! empty($pending['frontend_origin'])
            ? (string) $pending['frontend_origin']
            : $this->resolveAllowedFrontendOrigin(null);

        if ($oauthError || ! $code || ! is_array($pending) || empty($pending['code_verifier'])) {
            $msg = $oauthError
                ? 'Google sign-in was cancelled or denied.'
                : 'Invalid or expired Google sign-in state. Please try again.';
            return response($this->renderGoogleCallbackHtml(false, $msg, null, $frontendOrigin), 400)
                ->header('Content-Type', 'text/html; charset=UTF-8');
        }

        $clientId = trim((string) config('haru.google.client_id'));
        $clientSecret = trim((string) config('haru.google.client_secret'));
        $redirectUri = $this->resolveGoogleRedirectUri();

        try {
            $tokenRes = Http::asForm()->acceptJson()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'authorization_code',
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'code' => $code,
                'code_verifier' => (string) $pending['code_verifier'],
                'redirect_uri' => $redirectUri,
            ]);

            $tokenData = $tokenRes->json();
            if (! $tokenRes->successful() || empty($tokenData['access_token'])) {
                $desc = is_array($tokenData) ? ($tokenData['error_description'] ?? $tokenData['error'] ?? 'Token exchange failed') : 'Token exchange failed';
                Log::warning('Google OAuth token exchange failed', ['error' => $desc]);
                return response($this->renderGoogleCallbackHtml(false, 'Google token exchange failed. Check GOOGLE_REDIRECT_URI in Google Cloud Console.', null, $frontendOrigin), 400)
                    ->header('Content-Type', 'text/html; charset=UTF-8');
            }

            $profileRes = Http::withToken((string) $tokenData['access_token'])
                ->acceptJson()
                ->timeout(15)
                ->get('https://openidconnect.googleapis.com/v1/userinfo');

            $profile = $profileRes->json();
            if (! $profileRes->successful() || ! is_array($profile) || empty($profile['email'])) {
                return response($this->renderGoogleCallbackHtml(false, 'Could not read your Google account profile.', null, $frontendOrigin), 400)
                    ->header('Content-Type', 'text/html; charset=UTF-8');
            }

            if (($profile['email_verified'] ?? false) !== true) {
                return response($this->renderGoogleCallbackHtml(false, 'Your Google email must be verified to sign in.', null, $frontendOrigin), 403)
                    ->header('Content-Type', 'text/html; charset=UTF-8');
            }

            $email = strtolower(trim((string) $profile['email']));
            $googleId = ! empty($profile['sub']) ? trim((string) $profile['sub']) : null;
            $displayName = trim((string) ($profile['name'] ?? '')) ?: explode('@', $email)[0] ?: 'Reader';

            $user = $googleId ? User::where('google_id', $googleId)->first() : null;
            if (! $user) {
                $user = User::where('email', $email)->first();
            }

            if (! $user) {
                $user = User::create([
                    'name' => $displayName,
                    'email' => $email,
                    'password' => Hash::make(Str::random(32)),
                    'role' => 'customer',
                    'state' => 'Karnataka',
                    'age_confirmed_18_plus' => (bool) ($pending['age_confirmed'] ?? true),
                    'auth_provider' => 'google',
                    'google_id' => $googleId,
                    'email_verified_at' => now(),
                    'joined_at' => now()->toDateString(),
                ]);
                // Explicitly persist email_verified_at for all Google sign-ups
                if (! $user->email_verified_at) {
                    $user->email_verified_at = now();
                    $user->save();
                }
                ActivityLog::record('Auth', "New 18+ Google customer registered: {$user->email}");
            } else {
                $dirty = false;
                if ($googleId && ! $user->google_id) {
                    $user->google_id = $googleId;
                    $dirty = true;
                }
                if (! $user->email_verified_at) {
                    $user->email_verified_at = now();
                    $dirty = true;
                }
                if (! $user->age_confirmed_18_plus && ($pending['age_confirmed'] ?? true)) {
                    $user->age_confirmed_18_plus = true;
                    $dirty = true;
                }
                if (! $user->auth_provider || $user->auth_provider === 'google_demo') {
                    $user->auth_provider = 'google';
                    $dirty = true;
                }
                if (! $user->name && $displayName) {
                    $user->name = $displayName;
                    $dirty = true;
                }
                if ($dirty) {
                    $user->save();
                }
            }

            $exchangeCode = Str::random(64);
            Cache::put("google_oauth_exchange:{$exchangeCode}", [
                'user_id' => $user->id,
            ], now()->addMinutes(2));

            return response($this->renderGoogleCallbackHtml(true, null, $exchangeCode, $frontendOrigin), 200)
                ->header('Content-Type', 'text/html; charset=UTF-8');
        } catch (\Throwable $e) {
            Log::error('Google OAuth callback error', ['message' => $e->getMessage()]);
            return response($this->renderGoogleCallbackHtml(false, 'Google sign-in could not be completed. Please try again.', null, $frontendOrigin), 500)
                ->header('Content-Type', 'text/html; charset=UTF-8');
        }
    }

    public function googleExchange(Request $request, PayloadCryptoService $crypto): JsonResponse
    {
        $payload = $crypto->decryptRequestData($request);
        $data = Validator::make($payload, [
            'code' => ['required', 'string', 'size:64'],
        ])->validate();

        $cached = Cache::pull("google_oauth_exchange:{$data['code']}");
        if (! is_array($cached) || empty($cached['user_id'])) {
            return response()->json(['error' => 'Google sign-in session expired. Please try again.'], 401);
        }

        $user = User::find($cached['user_id']);
        if (! $user) {
            return response()->json(['error' => 'Account not found.'], 401);
        }

        return $this->issueTokenResponse($request, $user, "Signed in with Google: {$user->email}");
    }

    private function resolveGoogleRedirectUri(): string
    {
        $configured = trim((string) config('haru.google.redirect_uri'));
        if ($configured !== '' && ! str_starts_with($configured, '/')) {
            return $configured;
        }
        $base = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/');
        return "{$base}/api/v1/auth/google/callback";
    }

    private function resolveAllowedFrontendOrigin(mixed $candidate): string
    {
        $defaultOrigin = $this->normalizeOrigin((string) config('haru.frontend_url', 'http://localhost:3000'))
            ?: 'http://localhost:3000';

        $allowed = array_filter(array_unique([
            $defaultOrigin,
            $this->normalizeOrigin((string) config('haru.storefront_url', '')),
            $this->normalizeOrigin((string) config('app.url', '')),
            'http://localhost:3000',
            'http://127.0.0.1:3000',
            'http://localhost:5173',
            'http://127.0.0.1:5173',
            ...array_map(
                fn (string $o) => $this->normalizeOrigin((string) $o),
                (array) config('cors.allowed_origins', [])
            ),
            ...array_map(
                fn (string $o) => $this->normalizeOrigin($o),
                explode(',', (string) config('haru.cors_allowed_origins', ''))
            ),
        ]));

        if (is_string($candidate)) {
            $normalized = $this->normalizeOrigin($candidate);
            if ($normalized && in_array($normalized, $allowed, true)) {
                return $normalized;
            }
        }

        return $defaultOrigin;
    }

    private function normalizeOrigin(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        return "{$scheme}://{$parts['host']}{$port}";
    }

    private function renderGoogleCallbackHtml(bool $success, ?string $errorMessage, ?string $code, string $frontendOrigin): string
    {
        $payload = $success
            ? ['type' => 'OAUTH_AUTH_SUCCESS', 'code' => $code]
            : ['type' => 'OAUTH_AUTH_ERROR', 'error' => $errorMessage ?: 'Authentication failed'];
        $safeJson = json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $safeOrigin = json_encode($frontendOrigin, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $fallbackUrl = $success
            ? "{$frontendOrigin}/account?oauth_code=" . rawurlencode((string) $code) . '&oauth_popup=1'
            : "{$frontendOrigin}/account?oauth_error=" . rawurlencode((string) ($errorMessage ?: 'Authentication failed')) . '&oauth_popup=1';
        $safeFallback = json_encode($fallbackUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $statusText = $success
            ? 'Sign-in complete. This window will close automatically.'
            : e($errorMessage ?: 'Sign-in could not be completed. You can close this window and try again.');

        return <<<HTML
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Google Sign-In · Vishu eStore</title>
    <style>
      body { font-family: system-ui, -apple-system, sans-serif; background: #FAF5F1; color: #3D3028; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 24px; text-align: center; }
      p { max-width: 360px; font-size: 14px; line-height: 1.5; }
    </style>
  </head>
  <body>
    <script>
      (function () {
        var msg = {$safeJson};
        var targetOrigin = {$safeOrigin};
        if (window.opener && !window.opener.closed) {
          try {
            window.opener.postMessage(msg, targetOrigin);
          } catch (e) {}
          window.close();
        } else {
          window.location.href = {$safeFallback};
        }
      })();
    </script>
    <p>{$statusText}</p>
  </body>
</html>
HTML;
    }

    private function issueTokenResponse(Request $request, User $user, ?string $activity = null, int $status = 200): JsonResponse
    {
        Auth::login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        // Prune expired tokens for this device label and issue a fresh 12-hour Sanctum Bearer token
        $user->tokens()->where('name', 'haru-bearer')->where('expires_at', '<', now())->delete();
        $token = $user->createToken('haru-bearer', [$user->role], now()->addHours(12))->plainTextToken;

        if ($activity) {
            ActivityLog::record('Auth', $activity);
        }

        return response()->json([
            'token' => $token,
            'tokenType' => 'Bearer',
            'user' => $user->toApiArray(),
        ], $status);
    }
}
