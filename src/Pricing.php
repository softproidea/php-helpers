<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers;

/**
 * Money and distance-based pricing helpers. Amounts are floats rounded to 2 decimals;
 * for accounting-grade precision, pass the results into your own money library.
 */
final class Pricing
{
    /**
     * Tiered price for a distance (or any quantity).
     *
     * - Up to $baseDistance the price is $basePrice.
     * - Each slab charges its own rate for the part of the distance that falls inside [from, to].
     *   Slab bounds are absolute distances, not relative to the base.
     * - Anything past the last slab is charged at $extraRate per unit.
     *
     * @param array<int, array{from:float|int|string, to:float|int|string, rate:float|int|string}> $slabs
     */
    public static function tiered(
        float $distance,
        float $baseDistance,
        float $basePrice,
        array $slabs = [],
        float $extraRate = 0.0
    ): float {
        if ($distance < 0) {
            throw new \InvalidArgumentException('Distance cannot be negative.');
        }

        if ($distance <= $baseDistance) {
            return self::round($basePrice);
        }

        usort($slabs, static fn (array $a, array $b): int => (float) $a['from'] <=> (float) $b['from']);

        $total = $basePrice;
        $lastEnd = $baseDistance;

        foreach ($slabs as $slab) {
            $from = (float) $slab['from'];
            $to = (float) $slab['to'];
            $rate = (float) $slab['rate'];

            $lastEnd = max($lastEnd, $to);

            if ($distance <= $from) {
                continue;
            }

            $charged = min($distance, $to) - $from;
            if ($charged > 0) {
                $total += $charged * $rate;
            }
        }

        if ($distance > $lastEnd) {
            $total += ($distance - $lastEnd) * $extraRate;
        }

        return self::round($total);
    }

    /**
     * Apply a percentage discount.
     *
     * @return array{original:float, discount:float, final:float}
     */
    public static function applyDiscount(float $price, float $percent): array
    {
        self::assertPercent($percent);

        $final = self::round($price * (1 - $percent / 100));

        return ['original' => self::round($price), 'discount' => self::round($price - $final), 'final' => $final];
    }

    /**
     * Add a percentage on top (tax, service charge).
     *
     * @return array{base:float, charge:float, total:float}
     */
    public static function addPercent(float $amount, float $percent): array
    {
        $charge = self::percentOf($amount, $percent);

        return ['base' => self::round($amount), 'charge' => $charge, 'total' => self::round($amount + $charge)];
    }

    public static function percentOf(float $amount, float $percent): float
    {
        return self::round($amount * $percent / 100);
    }

    /**
     * Split an amount into a percentage share and the remainder. The two always add up to the amount.
     *
     * @return array{share:float, remainder:float}
     */
    public static function split(float $amount, float $sharePercent): array
    {
        self::assertPercent($sharePercent);

        $share = self::percentOf($amount, $sharePercent);

        return ['share' => $share, 'remainder' => self::round($amount - $share)];
    }

    /**
     * Divide an amount into $parts equal parts in cents; leftover cents go to the first parts.
     *
     * @return float[]
     */
    public static function divide(float $amount, int $parts): array
    {
        if ($parts < 1) {
            throw new \InvalidArgumentException('Parts must be at least 1.');
        }

        $cents = (int) round($amount * 100);
        $base = intdiv($cents, $parts);
        $extra = $cents % $parts;

        $result = [];
        for ($i = 0; $i < $parts; $i++) {
            $result[] = ($base + ($i < $extra ? 1 : 0)) / 100;
        }

        return $result;
    }

    /**
     * Parse "1,234.50" into 1234.5. Returns null when the text is not a number.
     */
    public static function parse(string $value): ?float
    {
        $clean = str_replace([',', ' '], '', trim($value));

        return is_numeric($clean) ? (float) $clean : null;
    }

    /**
     * Format for display, e.g. format(1234.5) === "1,234.50".
     */
    public static function format(float $amount, int $decimals = 2, string $decimalSeparator = '.', string $thousandsSeparator = ','): string
    {
        return number_format($amount, $decimals, $decimalSeparator, $thousandsSeparator);
    }

    public static function round(float $amount, int $decimals = 2): float
    {
        return round($amount, $decimals);
    }

    private static function assertPercent(float $percent): void
    {
        if ($percent < 0 || $percent > 100) {
            throw new \InvalidArgumentException('Percent must be between 0 and 100.');
        }
    }
}
