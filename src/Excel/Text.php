<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers\Excel;

/**
 * Text helpers for cleaning up values read from spreadsheets. No spreadsheet library needed.
 */
final class Text
{
    /**
     * Normalise spreadsheet text: exotic spaces become plain spaces, line breaks become spaces,
     * the replacement character and a few typographic characters are fixed, and the result is trimmed.
     */
    public static function clean(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = str_replace(
            ["\u{00A0}", "\u{2007}", "\u{202F}", "\u{FFFD}", "\u{2019}", "\u{274C}"],
            [' ', ' ', ' ', '', "'", 'X'],
            $text
        );

        return trim(preg_replace('/[\r\n]+/', ' ', $text) ?? $text);
    }

    /**
     * Like clean(), and also collapses runs of whitespace into one space.
     */
    public static function collapse(?string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', self::clean($text)) ?? '');
    }

    /**
     * Upper-case the first character and trim the whole text. Blank input is returned unchanged.
     */
    public static function capitalizeFirst(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return $text;
        }

        $text = trim($text);

        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    /**
     * Turn a raw heading into display text: "_" and "-" become spaces, whitespace is cleaned and the
     * first letter is capitalised. Text containing the literal marker "[A-B]" is returned untouched.
     */
    public static function title(?string $title): ?string
    {
        if ($title === null) {
            return null;
        }

        if (str_contains($title, '[A-B]')) {
            return $title;
        }

        return self::capitalizeFirst(self::collapse(str_replace(['_', '-'], ' ', $title)));
    }

    /**
     * Is the text a number, ignoring surrounding spaces? ("1e3" and "-4.5" are, "1,000" is not.)
     */
    public static function isNumeric(?string $text): bool
    {
        return $text !== null && is_numeric(trim($text));
    }

    /**
     * Convert a value to float, returning 0.0 for null, empty or non-numeric input. Thousands commas are removed.
     */
    public static function toFloat(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (!is_string($value)) {
            return 0.0;
        }

        $clean = str_replace(',', '', trim($value));

        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    /**
     * Parse a cell like "1,234.50" into a number. Empty text and "-" give "-" (the usual "no value" marker
     * in financial sheets). Anything that isn't a number is returned unchanged.
     */
    public static function parseNumber(?string $value): int|float|string
    {
        if ($value === null || trim($value) === '' || trim($value) === '-') {
            return '-';
        }

        $clean = str_replace(',', '', trim($value));

        if (!is_numeric($clean)) {
            return $value;
        }

        if (preg_match('/^[+-]?\d{1,18}$/', $clean) === 1) {
            return (int) $clean;
        }

        return (float) $clean;
    }

    /**
     * Format an amount with thousands separators and up to 16 decimals, trailing zeros removed:
     * "1234.500" gives "1,234.5". Numeric strings are formatted exactly, with no float rounding.
     * Returns null for null or non-numeric input.
     */
    public static function formatAmount(string|int|float|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $plain = is_string($value)
            ? str_replace(',', '', trim($value))
            : sprintf('%.16F', $value);

        if (preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/', $plain, $m) !== 1 || ($m[2] === '' && ($m[3] ?? '') === '')) {
            return null;
        }

        if (strlen($m[3] ?? '') > 16) {
            return self::formatAmount(number_format((float) $plain, 16, '.', ''));
        }

        $int = ltrim($m[2], '0');
        $int = $int === '' ? '0' : $int;
        $fraction = rtrim($m[3] ?? '', '0');
        $sign = ($m[1] === '-' && ($int !== '0' || $fraction !== '')) ? '-' : '';

        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $int);

        return $sign . $grouped . ($fraction !== '' ? '.' . $fraction : '');
    }

    /**
     * Render a float as a plain string without scientific notation: whole numbers lose the decimals and
     * other values are rounded to $precision places with trailing zeros removed.
     */
    public static function numberToString(float $number, int $precision = 5): string
    {
        $text = sprintf('%.' . $precision . 'F', $number);

        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return ($text === '-0' || $text === '') ? '0' : $text;
    }

    /**
     * Does the value look like a "yes" tick? Matches √ ✓ ✔ v a yes y true (case-insensitive).
     * Pass your own pattern to change which marks count.
     */
    public static function isTicked(?string $value, string $pattern = '/^(√|✓|✔|v|a|yes|y|true)$/iu'): bool
    {
        return $value !== null && preg_match($pattern, trim($value)) === 1;
    }

    /**
     * Does a heading still contain template placeholders such as "<DD/MM>", "[YEAR]", "....." or "as at"
     * with no date after it? Use it to skip headings where the date was never filled in.
     */
    public static function hasDatePlaceholder(?string $title): bool
    {
        if ($title === null) {
            return false;
        }

        $upper = mb_strtoupper(trim($title));

        if (in_array($upper, ['YEAR', 'MONTH'], true) || preg_match('/AS AT$/', $upper) === 1) {
            return true;
        }

        foreach (["\u{2026}\u{2026}\u{2026}", '.....', '<DD', 'D/M', '???', '<YEAR>', '<MONTH>', '[MONTH]', '[DATE]', '[YEAR]', 'M/Y'] as $marker) {
            if (str_contains($upper, $marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Is the sheet name one of the allowed names? Case-insensitive, surrounding spaces ignored.
     *
     * @param string[] $allowed
     */
    public static function isAllowedSheetName(?string $name, array $allowed): bool
    {
        if ($name === null) {
            return false;
        }

        $needle = mb_strtolower(trim($name));

        foreach ($allowed as $candidate) {
            if (mb_strtolower(trim($candidate)) === $needle) {
                return true;
            }
        }

        return false;
    }
}
