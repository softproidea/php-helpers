<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers;

/**
 * Phone number helpers. These normalise format only; they do not know which numbers are assigned.
 * For full validation use a library such as giggsey/libphonenumber-for-php.
 */
final class Phone
{
    /**
     * Normalise to E.164 ("+94771234567").
     *
     * Accepts "+94 77 123 4567", "0094771234567", "0771234567" (national format, uses $defaultCountryCode)
     * and "94771234567". Returns null when the result is not a plausible E.164 number.
     */
    public static function toE164(string $number, string $defaultCountryCode = ''): ?string
    {
        $number = trim($number);
        $hasPlus = str_starts_with($number, '+');
        $digits = preg_replace('/\D+/', '', $number) ?? '';
        $country = ltrim($defaultCountryCode, '+');

        if ($digits === '') {
            return null;
        }

        if (!$hasPlus) {
            if (str_starts_with($digits, '00')) {
                $digits = substr($digits, 2);
            } elseif ($country !== '' && str_starts_with($digits, '0')) {
                $digits = $country . substr($digits, 1);
            } elseif ($country !== '' && !str_starts_with($digits, $country)) {
                $digits = $country . $digits;
            }
        }

        $e164 = '+' . $digits;

        return self::isValidE164($e164) ? $e164 : null;
    }

    public static function isValidE164(string $number): bool
    {
        return preg_match('/^\+[1-9]\d{6,14}$/', $number) === 1;
    }

    /**
     * Remove a URI scheme such as "tel:" and return the rest, e.g. stripPrefix("tel:94771234567", "tel:").
     */
    public static function stripPrefix(string $number, string $prefix = 'tel:'): string
    {
        return str_starts_with($number, $prefix) ? substr($number, strlen($prefix)) : $number;
    }

    /**
     * Mask the middle digits: "+94771234567" becomes "+9477****567".
     */
    public static function mask(string $number, int $visibleStart = 5, int $visibleEnd = 3, string $maskChar = '*'): string
    {
        $length = strlen($number);

        if ($length <= $visibleStart + $visibleEnd) {
            return $number;
        }

        return substr($number, 0, $visibleStart)
            . str_repeat($maskChar, $length - $visibleStart - $visibleEnd)
            . substr($number, -$visibleEnd);
    }
}
