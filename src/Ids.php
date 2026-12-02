<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers;

/**
 * Identifiers, one-time codes and tokens. All values come from a CSPRNG.
 */
final class Ids
{
    /**
     * RFC 4122 version 4 UUID, e.g. "3f2b8c1e-9a47-4d6b-8e0f-2c5a7d9b1e43".
     */
    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * UUID without dashes (32 hex characters), handy for file names and cache keys.
     */
    public static function compactUuid(): string
    {
        return str_replace('-', '', self::uuid());
    }

    /**
     * Random hex string. $bytes of entropy gives a string of $bytes * 2 characters.
     */
    public static function token(int $bytes = 16): string
    {
        if ($bytes < 1) {
            throw new \InvalidArgumentException('Token size must be at least 1 byte.');
        }

        return bin2hex(random_bytes($bytes));
    }

    /**
     * Numeric one-time code. Leading zeros are allowed, so the result is a string.
     */
    public static function otp(int $length = 6): string
    {
        if ($length < 1) {
            throw new \InvalidArgumentException('OTP length must be at least 1.');
        }

        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= random_int(0, 9);
        }

        return $code;
    }

    /**
     * Short reference such as an invoice number: random digits followed by an upper-cased suffix.
     * Not guaranteed unique; check against your storage.
     */
    public static function reference(string $suffix = '', int $digits = 5): string
    {
        return self::otp($digits) . strtoupper($suffix);
    }

    /**
     * Zero-padded sequence number, e.g. sequence(42) === "000042".
     */
    public static function sequence(int $number, int $width = 6): string
    {
        return str_pad((string) $number, $width, '0', STR_PAD_LEFT);
    }

    /**
     * Current Unix time in milliseconds.
     */
    public static function millis(): int
    {
        return (int) round(microtime(true) * 1000);
    }
}
