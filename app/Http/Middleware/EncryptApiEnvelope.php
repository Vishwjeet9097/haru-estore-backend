<?php

namespace App\Http\Middleware;

use App\Services\PayloadCryptoService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EncryptApiEnvelope
{
    public function __construct(private PayloadCryptoService $crypto)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Skip public key endpoint, webhooks, and binary file downloads/uploads
        if (
            $request->is('api/v1/auth/public-key') ||
            $request->is('api/v1/auth/google/callback') ||
            $request->is('api/v1/auth/verify-email') ||
            $request->is('api/v1/webhooks/*') ||
            $request->is('api/v1/previews/*') ||
            $request->is('api/v1/downloads/*') ||
            $request->is('api/v1/freebies/*/download') ||
            $request->is('api/v1/admin/uploads/private/*')
        ) {
            return $next($request);
        }

        $aesKey = null;
        $headerKey = $request->header('X-Haru-Session-Key');
        $enc = $request->input('encryptedPayload');

        if (is_array($enc) && ! empty($enc['encryptedKey'])) {
            $aesKey = $this->crypto->unwrapAesKey((string) $enc['encryptedKey']);
            $plaintext = $this->crypto->decryptWithAesKey(
                $aesKey,
                (string) ($enc['iv'] ?? ''),
                (string) ($enc['ciphertext'] ?? '')
            );
            $decoded = json_decode($plaintext, true);
            if (! is_array($decoded)) {
                return response()->json(['error' => 'Invalid encrypted JSON payload.'], 400);
            }
            $request->replace($decoded);
        } elseif (is_string($headerKey) && $headerKey !== '') {
            $aesKey = $this->crypto->unwrapAesKey($headerKey);
        }

        $response = $next($request);

        if ($aesKey !== null && $response instanceof JsonResponse) {
            $plainJson = $response->getContent() ?: '{}';
            $encrypted = $this->crypto->encryptWithAesKey($aesKey, $plainJson);
            $response->setData(['encryptedResponse' => $encrypted]);
        }

        return $response;
    }
}
