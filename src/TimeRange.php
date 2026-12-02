<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers;

/**
 * Helpers for times of day in "H:i" (24 hour) format. Ranges may cross midnight,
 * so "22:00" to "02:00" is a four hour range. End times are exclusive.
 */
final class TimeRange
{
    private const DAY = 1440;

    /**
     * Split a range into slots, e.g. slots("09:00", "12:00") gives three one-hour slots.
     *
     * @return array<int, array{start:string, end:string}>
     */
    public static function slots(string $start, string $end, int $stepMinutes = 60): array
    {
        if ($stepMinutes < 1) {
            throw new \InvalidArgumentException('Step must be at least 1 minute.');
        }

        [$from, $to] = self::normalize($start, $end);

        $slots = [];
        for ($t = $from; $t + $stepMinutes <= $to; $t += $stepMinutes) {
            $slots[] = ['start' => self::format($t), 'end' => self::format($t + $stepMinutes)];
        }

        return $slots;
    }

    /**
     * Hourly labels for a booking UI, e.g. ["08:00 AM", "09:00 AM", ...]. $lastHour is inclusive (0 to 24).
     *
     * @return array<int, array{key:string, value:string}>
     */
    public static function hourlyLabels(int $firstHour = 8, int $lastHour = 18): array
    {
        $labels = [];
        for ($h = $firstHour; $h <= $lastHour; $h++) {
            $label = self::to12Hour(sprintf('%02d:00', $h % 24));
            $labels[] = ['key' => $label, 'value' => $label];
        }

        return $labels;
    }

    /**
     * Add (or subtract, with a negative number) hours to a time of day. Wraps around midnight.
     */
    public static function addHours(string $time, float $hours): string
    {
        return self::addMinutes($time, (int) round($hours * 60));
    }

    public static function addMinutes(string $time, int $minutes): string
    {
        return self::format(self::toMinutes($time) + $minutes);
    }

    /**
     * True when the two ranges share any time.
     */
    public static function overlaps(string $startA, string $endA, string $startB, string $endB): bool
    {
        [$a1, $a2] = self::normalize($startA, $endA);
        [$b1, $b2] = self::normalize($startB, $endB);

        foreach ([-self::DAY, 0, self::DAY] as $shift) {
            if ($a1 < $b2 + $shift && $b1 + $shift < $a2) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when the inner range fits completely inside the outer range.
     */
    public static function contains(string $outerStart, string $outerEnd, string $innerStart, string $innerEnd): bool
    {
        [$o1, $o2] = self::normalize($outerStart, $outerEnd);
        [$i1, $i2] = self::normalize($innerStart, $innerEnd);

        foreach ([-self::DAY, 0, self::DAY] as $shift) {
            if ($i1 + $shift >= $o1 && $i2 + $shift <= $o2) {
                return true;
            }
        }

        return false;
    }

    /**
     * Length of a range in minutes.
     */
    public static function minutesBetween(string $start, string $end): int
    {
        [$from, $to] = self::normalize($start, $end);

        return $to - $from;
    }

    /**
     * Is $time inside [start, end)? Handles ranges that cross midnight.
     */
    public static function isWithin(string $time, string $start, string $end): bool
    {
        $t = self::toMinutes($time);
        [$from, $to] = self::normalize($start, $end);

        return ($t >= $from && $t < $to) || ($t + self::DAY >= $from && $t + self::DAY < $to);
    }

    /**
     * "14:30" to "02:30 PM". Also accepts a 12-hour value and returns it normalised.
     */
    public static function to12Hour(string $time): string
    {
        return self::format12(self::toMinutes($time));
    }

    /**
     * "02:30 PM" to "14:30". Also accepts a 24-hour value.
     */
    public static function to24Hour(string $time): string
    {
        return self::format(self::toMinutes($time));
    }

    public static function toMinutes(string $time): int
    {
        $time = trim(preg_replace('/\s+/', ' ', $time) ?? $time);

        if (preg_match('/^(\d{1,2}):(\d{2})\s?(AM|PM)$/i', $time, $m)) {
            $hour = (int) $m[1];
            $minute = (int) $m[2];
            if ($hour < 1 || $hour > 12 || $minute > 59) {
                throw new \InvalidArgumentException("Invalid time: $time");
            }
            $hour = $hour % 12 + (strtoupper($m[3]) === 'PM' ? 12 : 0);

            return $hour * 60 + $minute;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})$/', $time, $m)) {
            $hour = (int) $m[1];
            $minute = (int) $m[2];
            if ($hour > 23 || $minute > 59) {
                throw new \InvalidArgumentException("Invalid time: $time");
            }

            return $hour * 60 + $minute;
        }

        throw new \InvalidArgumentException("Invalid time: $time");
    }

    /**
     * @return array{0:int, 1:int} start and end in minutes, end moved to the next day if it is not after start
     */
    private static function normalize(string $start, string $end): array
    {
        $from = self::toMinutes($start);
        $to = self::toMinutes($end);

        if ($to <= $from) {
            $to += self::DAY;
        }

        return [$from, $to];
    }

    private static function format(int $minutes): string
    {
        $minutes = (($minutes % self::DAY) + self::DAY) % self::DAY;

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private static function format12(int $minutes): string
    {
        $minutes = (($minutes % self::DAY) + self::DAY) % self::DAY;
        $hour = intdiv($minutes, 60);

        return sprintf('%02d:%02d %s', $hour % 12 === 0 ? 12 : $hour % 12, $minutes % 60, $hour < 12 ? 'AM' : 'PM');
    }
}
