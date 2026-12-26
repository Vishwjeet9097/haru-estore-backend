<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\PayloadCryptoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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
                'name' => 'Haru Store Owner',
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
                    'name' => 'Haru Store Owner',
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

        $user = User::create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'password' => Hash::make($data['password']),
            'role' => 'customer',
            'state' => 'Karnataka',
            'age_confirmed_18_plus' => true,
            'auth_provider' => 'email',
            'joined_at' => now()->toDateString(),
        ]);

        ActivityLog::record('Auth', "New 18+ customer registered: {$user->email}");

        return $this->issueTokenResponse($request, $user, null, 201);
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
        $user = $request->user();
        if (! $user) {
            return response()->json(['user' => null]);
        }

        return response()->json(['user' => $user->toApiArray()]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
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
        EmailLog::create([
            'external_id' => 'eml-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'to' => $email,
            'subject' => 'Password reset instructions — Haru eStore',
            'category' => 'Password Reset',
            'body_preview' => 'A password reset link was requested for this account.',
            'sent_at_label' => now('Asia/Kolkata')->format('d M, H:i'),
        ]);

        return response()->json([
            'ok' => true,
            'message' => "If an account matches {$email}, reset instructions have been recorded.",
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
        if (! config('haru.demo_mode')) {
            return response()->json(['error' => 'Demo Google login is disabled in production.'], 404);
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
                'joined_at' => now()->toDateString(),
            ]
        );

        return $this->issueTokenResponse($request, $user);
    }

    public function googleUrl(): JsonResponse
    {
        return response()->json([
            'error' => 'Google OAuth keys are not configured yet. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in .env.',
        ], 501);
    }

    private function issueTokenResponse(Request $request, User $user, ?string $activity = null, int $status = 200): JsonResponse
    {
        Auth::login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        // Revoke stale tokens for this device label and issue a fresh 12-hour Sanctum Bearer token
        $user->tokens()->where('name', 'haru-bearer')->delete();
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
