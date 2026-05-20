<?php

declare(strict_types=1);

namespace OziCrawler\Tests\Unit\Security;

use OziCrawler\Security\Encryption;
use OziCrawler\Security\EncryptionKeyMissing;
use PHPUnit\Framework\TestCase;

final class EncryptionTest extends TestCase
{
    protected function setUp(): void
    {
        if (!defined('OZC_ENCRYPTION_KEY')) {
            define('OZC_ENCRYPTION_KEY', base64_encode(random_bytes(32)));
        }
    }

    public function testIsAvailableWhenKeyDefined(): void
    {
        $this->assertTrue(Encryption::isAvailable());
        $this->assertNotEmpty(Encryption::keyFingerprint());
        $this->assertSame(16, strlen((string) Encryption::keyFingerprint()));
    }

    public function testRoundTrip(): void
    {
        $enc = new Encryption();
        $plain = "secret-api-key-sk-12345!@#$%^&*()";
        $packed = $enc->encrypt($plain);
        $this->assertNotSame($plain, $packed['cipher']);
        $this->assertNotEmpty($packed['iv']);
        $this->assertNotEmpty($packed['tag']);
        $back = $enc->decrypt($packed['cipher'], $packed['iv'], $packed['tag']);
        $this->assertSame($plain, $back);
    }

    public function testEachEncryptionProducesDifferentCiphertext(): void
    {
        $enc = new Encryption();
        $a = $enc->encrypt('same');
        $b = $enc->encrypt('same');
        $this->assertNotSame($a['cipher'], $b['cipher'], 'Random IV must differ');
        $this->assertNotSame($a['iv'], $b['iv']);
    }

    public function testTamperedCiphertextFailsDecryption(): void
    {
        $enc = new Encryption();
        $packed = $enc->encrypt('hello');
        $this->expectException(\RuntimeException::class);
        $enc->decrypt(base64_encode('garbage'), $packed['iv'], $packed['tag']);
    }

    public function testGenerateKeyReturnsValidBase64_32Bytes(): void
    {
        $key = Encryption::generateKey();
        $raw = base64_decode($key, true);
        $this->assertNotFalse($raw);
        $this->assertSame(32, strlen($raw));
    }
}
