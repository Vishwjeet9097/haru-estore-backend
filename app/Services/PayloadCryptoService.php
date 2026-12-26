<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PayloadCryptoService
{
    private const PRIVATE_KEY_PATH = 'keys/auth_private.pem';
    private const PUBLIC_KEY_PATH = 'keys/auth_public.pem';

    public function getPublicKeyPem(): string
    {
        $this->ensureKeypair();
        return Storage::disk('local')->get(self::PUBLIC_KEY_PATH);
    }

    public function unwrapAesKey(string $encryptedKeyB64): string
    {
        $this->ensureKeypair();
        $privatePem = Storage::disk('local')->get(self::PRIVATE_KEY_PATH);
        $privateKey = openssl_pkey_get_private($privatePem);
        if (! $privateKey) {
            abort(500, 'Server decryption key unavailable.');
        }

        $encryptedKey = base64_decode($encryptedKeyB64, true);
        if ($encryptedKey === false) {
            abort(400, 'Invalid session key encoding.');
        }

        $aesKey = '';
        $ok = openssl_private_decrypt(
            $encryptedKey,
            $aesKey,
            $privateKey,
            OPENSSL_PKCS1_OAEP_PADDING
        );

        if (! $ok || strlen($aesKey) !== 32) {
            abort(400, 'Could not decrypt session key.');
        }

        return $aesKey;
    }

    public function decryptWithAesKey(string $aesKey, string $ivB64, string $ciphertextB64): string
    {
        $iv = base64_decode($ivB64, true);
        $combined = base64_decode($ciphertextB64, true);

        if ($iv === false || $combined === false || strlen($combined) < 17) {
            abort(400, 'Invalid base64 encoding in encrypted payload.');
        }

        $tag = substr($combined, -16);
        $ciphertext = substr($combined, 0, -16);

        $plaintext = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $aesKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            abort(400, 'Encrypted payload integrity check failed.');
        }

        return $plaintext;
    }

    public function encryptWithAesKey(string $aesKey, string $plaintext): array
    {
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            'aes-256-gcm',
            $aesKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($ciphertext === false) {
            abort(500, 'Failed to encrypt response.');
        }

        return [
            'iv' => base64_encode($iv),
            'ciphertext' => base64_encode($ciphertext . $tag),
        ];
    }

    public function decryptRequestData(Request $request): array
    {
        $enc = $request->input('encryptedPayload');
        if (! is_array($enc)) {
            return $request->all();
        }

        $aesKey = $this->unwrapAesKey((string) ($enc['encryptedKey'] ?? ''));
        $plaintext = $this->decryptWithAesKey(
            $aesKey,
            (string) ($enc['iv'] ?? ''),
            (string) ($enc['ciphertext'] ?? '')
        );

        $decoded = json_decode($plaintext, true);
        if (! is_array($decoded)) {
            abort(400, 'Decrypted payload is not valid JSON.');
        }

        return $decoded;
    }

    private function ensureKeypair(): void
    {
        $disk = Storage::disk('local');
        if ($disk->exists(self::PRIVATE_KEY_PATH) && $disk->exists(self::PUBLIC_KEY_PATH)) {
            return;
        }

        $res = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        if (! $res) {
            abort(500, 'Failed to generate RSA keypair.');
        }

        openssl_pkey_export($res, $privatePem);
        $details = openssl_pkey_get_details($res);
        $publicPem = $details['key'] ?? '';

        $disk->put(self::PRIVATE_KEY_PATH, $privatePem);
        $disk->put(self::PUBLIC_KEY_PATH, $publicPem);
    }
}
