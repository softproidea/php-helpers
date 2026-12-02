<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers;

/**
 * Small string helpers that are not worth pulling a framework in for.
 */
final class Str
{
    /**
     * First word of a name: "Jane Q. Doe" gives "Jane". Returns the input trimmed if it has no spaces.
     */
    public static function firstName(string $fullName): string
    {
        $parts = preg_split('/\s+/', trim($fullName), -1, PREG_SPLIT_NO_EMPTY);

        return $parts[0] ?? '';
    }

    public static function slug(string $text, string $separator = '-'): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        $text = $ascii === false ? $text : $ascii;
        $text = strtolower(preg_replace('/[^A-Za-z0-9]+/', $separator, $text) ?? '');

        return trim($text, $separator);
    }

    public static function truncate(string $text, int $limit, string $suffix = '…'): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, max(0, $limit - mb_strlen($suffix)))) . $suffix;
    }

    /**
     * "jane.doe@example.com" becomes "j******e@example.com".
     */
    public static function maskEmail(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at < 2) {
            return $email;
        }

        return $email[0] . str_repeat('*', $at - 2) . $email[$at - 1] . substr($email, $at);
    }

    public static function isJson(string $text): bool
    {
        if ($text === '') {
            return false;
        }

        json_decode($text);

        return json_last_error() === JSON_ERROR_NONE;
    }

    /**
     * Parse a list written as "a,b,c" or "['a', 'b']" or '["a","b"]' (handy for env values).
     *
     * @return string[]
     */
    public static function parseList(string $value): array
    {
        $value = trim($value);
        $value = trim($value, '[]');

        if ($value === '') {
            return [];
        }

        $items = array_map(
            static fn (string $item): string => trim($item, " \t\n\r\0\x0B'\""),
            explode(',', $value)
        );

        return array_values(array_filter($items, static fn (string $item): bool => $item !== ''));
    }

    /**
     * Case-insensitive membership test, e.g. to skip placeholder names like "Unnamed Road".
     *
     * @param string[] $list
     */
    public static function inListIgnoreCase(string $value, array $list): bool
    {
        $needle = mb_strtolower(trim($value));

        foreach ($list as $item) {
            if (mb_strtolower(trim($item)) === $needle) {
                return true;
            }
        }

        return false;
    }

    public static function startsWithAny(string $text, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if ($prefix !== '' && str_starts_with($text, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
