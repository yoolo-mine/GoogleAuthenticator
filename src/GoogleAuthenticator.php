<?php

namespace YooloMine\GoogleAuthenticator;

use InvalidArgumentException;
use YooloMine\GoogleAuthenticator\Exception\InvalidSecretException;

class GoogleAuthenticator
{
    private $codeLength = 6;

    public function createSecret(int $secretLength = 16): string
    {
        if ($secretLength < 16 || $secretLength > 128) {
            throw new InvalidSecretException("Secret length must be between 16 and 128.");
        }

        $validChars = $this->getBase32LookupTable();

        if (!function_exists('random_bytes')) {
            // 为 PHP < 7.0 提供替代实现
            function random_bytes($length): string
            {
                $bytes = '';
                for ($i = 0; $i < $length; $i++) {
                    $bytes .= chr(mt_rand(0, 255));
                }
                return $bytes;
            }
        }
        $bytes = random_bytes($secretLength);

        $secret = '';
        for ($i = 0; $i < $secretLength; $i++) {
            $secret .= $validChars[ord($bytes[$i]) & 31];
        }

        return $secret;
    }

    /**
     * Calculate the code for a given secret and time slice.
     */
    public function getCode(string $secret, ?int $timeSlice = null): string
    {
        $timeSlice = $timeSlice ?? (int) floor(time() / 30);
        $secretKey = $this->base32Decode($secret);

        $time = str_repeat("\0", 4).pack('N*', $timeSlice);
        $hm = hash_hmac('sha1', $time, $secretKey, true);

        $offset = ord(substr($hm, -1)) & 0x0F;
        $hashPart = substr($hm, $offset, 4);

        $value = unpack('N', $hashPart)[1] & 0x7FFFFFFF;
        $modulo = 10 ** $this->codeLength;

        return str_pad((string) ($value % $modulo), $this->codeLength, '0', STR_PAD_LEFT);
    }

    /**
     * Verify a code with given secret.
     */
    public function verifyCode(string $secret, string $code, int $discrepancy = 1, ?int $currentTimeSlice = null): bool
    {
        $currentTimeSlice = $currentTimeSlice ?? (int) floor(time() / 30);

        if (strlen($code) !== $this->codeLength) {
            return false;
        }

        for ($i = -$discrepancy; $i <= $discrepancy; $i++) {
            if (hash_equals($this->getCode($secret, $currentTimeSlice + $i), $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate otpAuth URI (for QR code generation).
     */
    public function getOtpAuthUri(string $name, string $secret, ?string $issuer = null): string
    {
        $uri = sprintf('otpauth://totp/%s?secret=%s', rawurlencode($name), $secret);
        if ($issuer !== null) {
            $uri .= '&issuer='.rawurlencode($issuer);
        }
        return $uri;
    }

    /**
     * Set code length (>=6).
     */
    public function setCodeLength(int $length): self
    {
        if ($length < 6) {
            throw new InvalidArgumentException("Code length must be >= 6.");
        }
        $this->codeLength = $length;
        return $this;
    }

    /**
     * Decode base32 secret.
     */
    private function base32Decode(string $secret): string
    {
        if ($secret === '') {
            return '';
        }

        $chars = $this->getBase32LookupTable();
        $flipped = array_flip($chars);

        $secret = str_replace('=', '', strtoupper($secret));
        $binaryString = '';

        $buffer = 0;
        $bitsLeft = 0;

        foreach (str_split($secret) as $char) {
            if (!isset($flipped[$char])) {
                throw new InvalidSecretException("Invalid base32 character: $char");
            }

            $buffer = ($buffer << 5) | $flipped[$char];
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $binaryString .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $binaryString;
    }

    /**
     * Lookup table for base32.
     */
    private function getBase32LookupTable(): array
    {
        return [
            'A','B','C','D','E','F','G','H',
            'I','J','K','L','M','N','O','P',
            'Q','R','S','T','U','V','W','X',
            'Y','Z','2','3','4','5','6','7',
            '='
        ];
    }
}