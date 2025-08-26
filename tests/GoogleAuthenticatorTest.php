<?php

namespace YooloMine\GoogleAuthenticator\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionException;
use YooloMine\GoogleAuthenticator\GoogleAuthenticator;
use YooloMine\GoogleAuthenticator\Exception\InvalidSecretException;

class GoogleAuthenticatorTest extends TestCase
{
    /**
     * @var GoogleAuthenticator
     */
    private $ga;

    protected function setUp(): void
    {
        $this->ga = new GoogleAuthenticator();
    }

    public function testCreateSecretDefault()
    {
        $secret = $this->ga->createSecret();
        $this->assertNotEmpty($secret);
        $this->assertGreaterThanOrEqual(16, strlen($secret));
    }

    public function testCreateSecretCustomLength()
    {
        $secret = $this->ga->createSecret(32);
        $this->assertEquals(32, strlen($secret));
    }

    public function testCreateSecretThrowsExceptionOnTooShort()
    {
        $this->expectException(InvalidSecretException::class);
        $this->ga->createSecret(8);
    }

    public function testCreateSecretThrowsExceptionOnTooLong()
    {
        $this->expectException(InvalidSecretException::class);
        $this->ga->createSecret(200);
    }

    public function testGetCodeGeneratesCorrectLength()
    {
        $secret = $this->ga->createSecret();
        $code = $this->ga->getCode($secret, floor(time() / 30));
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);
    }

    public function testSetCodeLength()
    {
        $this->ga->setCodeLength(8);
        $secret = $this->ga->createSecret();
        $code = $this->ga->getCode($secret, floor(time() / 30));
        $this->assertMatchesRegularExpression('/^[0-9]{8}$/', $code);
    }

    public function testSetCodeLengthThrowsOnTooShort()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->ga->setCodeLength(4);
    }

    public function testVerifyCodeValid()
    {
        $secret = $this->ga->createSecret();
        $timeSlice = floor(time() / 30);
        $code = $this->ga->getCode($secret, $timeSlice);

        $this->assertTrue($this->ga->verifyCode($secret, $code, 1, $timeSlice));
    }

    public function testVerifyCodeInvalid()
    {
        $secret = $this->ga->createSecret();
        $this->assertFalse($this->ga->verifyCode($secret, '123456'));
    }

    public function testGetOtpAuthUri()
    {
        $secret = $this->ga->createSecret();
        $uri = $this->ga->getOtpAuthUri('test@example.com', $secret, 'MyApp');

        $this->assertStringContainsString('otpauth://totp/', $uri);
        $this->assertStringContainsString('test%40example.com', $uri);
        $this->assertStringContainsString($secret, $uri);
        $this->assertStringContainsString('issuer=MyApp', $uri);
    }

    /**
     * @throws ReflectionException
     */
    public function testBase32DecodeThrowsOnInvalidChar()
    {
        $ref = new \ReflectionClass(GoogleAuthenticator::class);
        $method = $ref->getMethod('base32Decode');
        $method->setAccessible(true);

        $this->expectException(InvalidSecretException::class);
        $method->invokeArgs($this->ga, ['INVALID$SECRET']);
    }
}