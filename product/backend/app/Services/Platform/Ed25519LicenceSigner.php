<?php

declare(strict_types=1);

namespace App\Services\Platform;

use RuntimeException;

class Ed25519LicenceSigner
{
    /**
     * Generate a fresh Ed25519 keypair encoded in URL-safe Base64 for .env / Secrets Manager provisioning.
     *
     * @return array{kid: string, private_key_b64: string, public_key_b64: string}
     */
    public static function generateKeypair(string $kid = 'aprilo-cp-ed25519-v1'): array
    {
        $keypair = sodium_crypto_sign_keypair();

        return [
            'kid' => $kid,
            'private_key_b64' => self::base64UrlEncode(sodium_crypto_sign_secretkey($keypair)),
            'public_key_b64' => self::base64UrlEncode(sodium_crypto_sign_publickey($keypair)),
        ];
    }

    /**
     * Sign an entitlement snapshot payload and return the transport envelope.
     *
     * @param  array<string, mixed>  $payload
     * @return array{kid: string, payload: array<string, mixed>, canonical_json: string, payload_b64: string, signature_b64: string}
     */
    public function signSnapshot(array $payload): array
    {
        $canonicalPayload = self::canonicalize($payload);
        $canonicalJson = json_encode($canonicalPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        [$kid, $secretKey] = $this->resolveSigningKey();
        $signature = sodium_crypto_sign_detached($canonicalJson, $secretKey);

        return [
            'kid' => $kid,
            'payload' => $canonicalPayload,
            'canonical_json' => $canonicalJson,
            'payload_b64' => self::base64UrlEncode($canonicalJson),
            'signature_b64' => self::base64UrlEncode($signature),
        ];
    }

    /**
     * Verify a signed snapshot envelope using only the public keyring.
     *
     * @return array<string, mixed>
     */
    public function verifyEnvelope(string $kid, string $payloadB64, string $signatureB64): array
    {
        $keyring = $this->publicKeyring();
        if (! isset($keyring[$kid])) {
            throw new RuntimeException("Unknown licence signing key ID [{$kid}].");
        }

        $publicKey = self::base64UrlDecode($keyring[$kid]);
        $canonicalJson = self::base64UrlDecode($payloadB64);
        $signature = self::base64UrlDecode($signatureB64);

        if (strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new RuntimeException('Invalid Ed25519 public key length.');
        }

        if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new RuntimeException('Invalid Ed25519 signature length.');
        }

        if (! sodium_crypto_sign_verify_detached($signature, $canonicalJson, $publicKey)) {
            throw new RuntimeException('Ed25519 licence signature verification failed.');
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($canonicalJson, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * Return active + historical public keys keyed by kid so application planes
     * (e.g. Aprilo DineFlow) can verify snapshots offline without the private key.
     *
     * @return array<string, string>
     */
    public function publicKeyring(): array
    {
        [$activeKid, , $activePublicKey] = $this->resolveSigningKey();

        $ring = [
            $activeKid => self::base64UrlEncode($activePublicKey),
        ];

        $additional = (array) config('platform_control.signing.additional_public_keys', []);
        foreach ($additional as $kid => $pubB64) {
            if (is_string($kid) && is_string($pubB64) && $pubB64 !== '') {
                $ring[$kid] = $pubB64;
            }
        }

        return $ring;
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function resolveSigningKey(): array
    {
        $kid = (string) config('platform_control.signing.kid', 'aprilo-cp-ed25519-v1');
        $privB64 = config('platform_control.signing.private_key_b64');
        $pubB64 = config('platform_control.signing.public_key_b64');

        if (is_string($privB64) && $privB64 !== '') {
            $secretKey = self::base64UrlDecode($privB64);
            if (strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
                throw new RuntimeException('Configured PLATFORM_LICENCE_PRIVATE_KEY_B64 must be a 64-byte Ed25519 secret key.');
            }

            $publicKey = (is_string($pubB64) && $pubB64 !== '')
                ? self::base64UrlDecode($pubB64)
                : sodium_crypto_sign_publickey_from_secretkey($secretKey);

            return [$kid, $secretKey, $publicKey];
        }

        if (config('app.env') === 'production') {
            throw new RuntimeException('PLATFORM_LICENCE_PRIVATE_KEY_B64 must be explicitly configured in production.');
        }

        // Deterministic ephemeral keypair derived from APP_KEY for local/testing environments
        $appKey = (string) config('app.key', 'aprilo-dev-fallback-seed');
        $seed = substr(hash('sha256', 'aprilo-platform-ed25519:'.$appKey, true), 0, SODIUM_CRYPTO_SIGN_SEEDBYTES);
        $keypair = sodium_crypto_sign_seed_keypair($seed);

        return [
            $kid,
            sodium_crypto_sign_secretkey($keypair),
            sodium_crypto_sign_publickey($keypair),
        ];
    }

    /**
     * Recursively sort associative keys for deterministic canonical JSON signing.
     */
    public static function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map([self::class, 'canonicalize'], $value);
        }

        ksort($value);
        foreach ($value as $k => $v) {
            $value[$k] = self::canonicalize($v);
        }

        return $value;
    }

    public static function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $encoded): string
    {
        $padded = strtr($encoded, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder > 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($padded, true);
        if ($decoded === false) {
            throw new RuntimeException('Invalid base64url input.');
        }

        return $decoded;
    }
}
