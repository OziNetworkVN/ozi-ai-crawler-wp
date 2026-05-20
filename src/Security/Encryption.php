<?php

declare(strict_types=1);

namespace OziCrawler\Security;

/**
 * AES-256-GCM encryption for secrets at rest.
 *
 * Spec: docs/18-security-capability-nonce.md §18.6 — OZC_ENCRYPTION_KEY
 * is REQUIRED in wp-config.php. NO fallback to DB.
 */
final class Encryption
{
    private const CIPHER = 'aes-256-gcm';
    private const IV_LEN = 12;

    public static function isAvailable(): bool
    {
        return defined('OZC_ENCRYPTION_KEY') && self::keyBytes() !== null;
    }

    public static function keyFingerprint(): ?string
    {
        $bytes = self::keyBytes();
        if ($bytes === null) {
            return null;
        }
        return substr(bin2hex(hash('sha256', $bytes, true)), 0, 16);
    }

    public function encrypt(string $plaintext): array
    {
        $key = self::keyBytes();
        if ($key === null) {
            throw new EncryptionKeyMissing();
        }

        $iv = random_bytes(self::IV_LEN);
        $tag = '';
        $cipher = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed');
        }

        return [
            'cipher' => base64_encode($cipher),
            'iv'     => base64_encode($iv),
            'tag'    => base64_encode($tag),
        ];
    }

    public function decrypt(string $cipherB64, string $ivB64, string $tagB64): string
    {
        $key = self::keyBytes();
        if ($key === null) {
            throw new EncryptionKeyMissing();
        }

        $plain = openssl_decrypt(
            base64_decode($cipherB64, true),
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            base64_decode($ivB64, true),
            base64_decode($tagB64, true)
        );

        if ($plain === false) {
            throw new \RuntimeException('Decryption failed');
        }
        return $plain;
    }

    /**
     * Generate a new random 32-byte key, base64-encoded for wp-config.php.
     */
    public static function generateKey(): string
    {
        return base64_encode(random_bytes(32));
    }

    private static function keyBytes(): ?string
    {
        if (!defined('OZC_ENCRYPTION_KEY')) {
            return null;
        }
        $raw = base64_decode((string) OZC_ENCRYPTION_KEY, true);
        if ($raw === false || strlen($raw) !== 32) {
            return null;
        }
        return $raw;
    }
}
