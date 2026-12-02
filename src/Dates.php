<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use DatePeriod;

/**
 * Date helpers built on the native DateTime classes (no Carbon needed).
 */
final class Dates
{
    public const MONTHS = [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December',
    ];

    public const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /**
     * Parse a date from a string, a Unix timestamp or a DateTimeInterface.
     *
     * @throws \InvalidArgumentException when the value cannot be parsed
     */
    public static function parse(string|int|DateTimeInterface $value, string $timezone = 'UTC'): DateTimeImmutable
    {
        $tz = new DateTimeZone($timezone);

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }

        try {
            if (is_int($value)) {
                return (new DateTimeImmutable('@' . $value))->setTimezone($tz);
            }

            return new DateTimeImmutable($value, $tz);
        } catch (\Exception $e) {
            throw new \InvalidArgumentException('Unable to parse date: ' . (string) $value, 0, $e);
        }
    }

    public static function now(string $timezone = 'UTC'): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone($timezone));
    }

    public static function today(string $timezone = 'UTC', string $format = 'Y-m-d'): string
    {
        return self::now($timezone)->format($format);
    }

    /**
     * Strict validity check: "2026-02-30" is rejected even though strtotime() would roll it over.
     */
    public static function isValid(mixed $value, string $format = 'Y-m-d'): bool
    {
        if (!is_string($value) || $value === '') {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!' . $format, $value);

        return $date !== false && $date->format($format) === $value;
    }

    public static function format(string|int|DateTimeInterface $value, string $format = 'Y-m-d'): string
    {
        return self::parse($value)->format($format);
    }

    /**
     * Convert a date/time between time zones. Naive strings are read in $from.
     */
    public static function convertTimezone(
        string|int|DateTimeInterface $value,
        string $from,
        string $to,
        string $format = 'Y-m-d H:i:s'
    ): string {
        // Naive strings are read in $from; instances and timestamps keep their own instant.
        $date = self::parse($value, $from);

        return $date->setTimezone(new DateTimeZone($to))->format($format);
    }

    public static function utcToLocal(string|int|DateTimeInterface $value, string $timezone, string $format = 'Y-m-d H:i:s'): string
    {
        return self::convertTimezone($value, 'UTC', $timezone, $format);
    }

    public static function localToUtc(string|int|DateTimeInterface $value, string $timezone, string $format = 'Y-m-d H:i:s'): string
    {
        return self::convertTimezone($value, $timezone, 'UTC', $format);
    }

    /**
     * Seconds elapsed since $from (negative if $from is in the future).
     */
    public static function secondsSince(string|int|DateTimeInterface $from, ?DateTimeInterface $now = null): int
    {
        $now ??= new DateTimeImmutable('now');

        return $now->getTimestamp() - self::parse($from)->getTimestamp();
    }

    public static function isWeekend(string|int|DateTimeInterface $date): bool
    {
        return (int) self::parse($date)->format('N') >= 6;
    }

    /**
     * Inclusive range check on calendar dates. Defaults to "today" in the given zone.
     */
    public static function isWithinRange(
        string|DateTimeInterface $from,
        string|DateTimeInterface $to,
        string|DateTimeInterface|null $date = null,
        string $timezone = 'UTC'
    ): bool {
        $check = $date === null ? self::today($timezone) : self::format($date);

        return self::format($from) <= $check && self::format($to) >= $check;
    }

    /**
     * Every date from $start to $end inclusive, optionally only one weekday ("Monday", case-insensitive).
     *
     * @return string[] Y-m-d strings
     */
    public static function datesBetween(
        string|DateTimeInterface $start,
        string|DateTimeInterface $end,
        ?string $weekday = null
    ): array {
        $from = self::parse($start)->setTime(0, 0);
        $to = self::parse($end)->setTime(0, 0);

        if ($from > $to) {
            return [];
        }

        $period = new DatePeriod($from, new DateInterval('P1D'), $to->modify('+1 day'));

        $dates = [];
        foreach ($period as $day) {
            if ($weekday === null || strcasecmp($day->format('l'), $weekday) === 0) {
                $dates[] = $day->format('Y-m-d');
            }
        }

        return $dates;
    }

    /**
     * Calendar data for one month, ready for a date strip or calendar view.
     *
     * @return array<int, array{date:string, day:int, dayName:string, dayLetter:string, isToday:bool, isSelected:bool, isWeekend:bool}>
     */
    public static function monthDays(int $year, int $month, ?string $selectedDate = null, string $timezone = 'UTC'): array
    {
        if ($month < 1 || $month > 12) {
            throw new \InvalidArgumentException('Month must be between 1 and 12.');
        }

        $first = (new DateTimeImmutable('now', new DateTimeZone($timezone)))->setDate($year, $month, 1)->setTime(0, 0);
        $today = self::today($timezone);
        $count = (int) $first->format('t');

        $days = [];
        for ($d = 1; $d <= $count; $d++) {
            $date = $first->setDate($year, $month, $d);
            $iso = $date->format('Y-m-d');
            $name = $date->format('D');

            $days[] = [
                'date' => $iso,
                'day' => $d,
                'dayName' => $name,
                'dayLetter' => $name[0],
                'isToday' => $iso === $today,
                'isSelected' => $selectedDate !== null && $iso === $selectedDate,
                'isWeekend' => (int) $date->format('N') >= 6,
            ];
        }

        return $days;
    }

    /**
     * Move a year/month pair forwards or backwards. Always lands on day 1, so there is no overflow.
     *
     * @return array{year:int, month:int, monthName:string}
     */
    public static function shiftMonth(int $year, int $month, int $by = 0): array
    {
        $date = (new DateTimeImmutable('2000-01-01'))->setDate($year, $month, 1)->modify(sprintf('%+d months', $by));

        return [
            'year' => (int) $date->format('Y'),
            'month' => (int) $date->format('n'),
            'monthName' => $date->format('F'),
        ];
    }

    public static function startOfMonth(string|DateTimeInterface $date): string
    {
        return self::parse($date)->modify('first day of this month')->format('Y-m-d');
    }

    public static function endOfMonth(string|DateTimeInterface $date): string
    {
        return self::parse($date)->modify('last day of this month')->format('Y-m-d');
    }

    /**
     * Whole years between a birth date and today (or $on).
     */
    public static function age(string|DateTimeInterface $birthDate, string|DateTimeInterface|null $on = null): int
    {
        $to = $on === null ? new DateTimeImmutable('today') : self::parse($on);

        return self::parse($birthDate)->diff($to)->y;
    }

    /**
     * Human label such as "Commission-From-March-2026".
     */
    public static function monthLabel(string|DateTimeInterface $date, string $prefix = '', string $separator = '-'): string
    {
        $label = self::parse($date)->format('F') . $separator . self::parse($date)->format('Y');

        return $prefix === '' ? $label : $prefix . $separator . $label;
    }

    /**
     * Next occurrence of one of the given weekday names (today excluded). Wraps to next week.
     *
     * @param string[] $weekdays e.g. ["Monday", "Thursday"]
     */
    public static function nextWeekday(array $weekdays, string|DateTimeInterface|null $from = null): ?string
    {
        if ($weekdays === []) {
            return null;
        }

        $start = $from === null ? new DateTimeImmutable('today') : self::parse($from)->setTime(0, 0);
        $wanted = array_map('strtolower', $weekdays);

        for ($i = 1; $i <= 7; $i++) {
            $candidate = $start->modify("+$i day");
            if (in_array(strtolower($candidate->format('l')), $wanted, true)) {
                return $candidate->format('Y-m-d');
            }
        }

        return null;
    }
}
