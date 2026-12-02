<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers\Tests;

use Softproidea\PhpHelpers\Dates;
use Softproidea\PhpHelpers\Geo;
use Softproidea\PhpHelpers\Ids;
use Softproidea\PhpHelpers\Phone;
use Softproidea\PhpHelpers\Pricing;
use Softproidea\PhpHelpers\Str;
use Softproidea\PhpHelpers\TimeRange;
use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase
{
    public function testIds(): void
    {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', Ids::uuid());
        $this->assertSame(32, strlen(Ids::compactUuid()));
        $this->assertMatchesRegularExpression('/^\d{6}$/', Ids::otp());
        $this->assertSame(32, strlen(Ids::token()));
        $this->assertSame('000042', Ids::sequence(42));
        $this->assertMatchesRegularExpression('/^\d{5}INV$/', Ids::reference('inv'));
    }

    public function testDates(): void
    {
        $this->assertTrue(Dates::isValid('2024-02-29'));
        $this->assertFalse(Dates::isValid('2026-02-30'));
        $this->assertFalse(Dates::isValid(null));
        $this->assertSame('2026-12-02 11:30:00', Dates::utcToLocal('2026-12-02 06:00:00', 'Asia/Colombo'));
        $this->assertSame('2026-12-02 06:00:00', Dates::localToUtc('2026-12-02 11:30:00', 'Asia/Colombo'));
        $this->assertTrue(Dates::isWeekend('2026-12-05'));
        $this->assertFalse(Dates::isWeekend('2026-12-02'));
        $this->assertSame(['2026-12-07', '2026-12-14'], Dates::datesBetween('2026-12-01', '2026-12-15', 'monday'));
        $this->assertSame([], Dates::datesBetween('2026-12-10', '2026-12-01'));
        $this->assertCount(31, Dates::monthDays(2026, 12));
        $this->assertSame(['year' => 2027, 'month' => 1, 'monthName' => 'January'], Dates::shiftMonth(2026, 12, 1));
        $this->assertSame(['year' => 2026, 'month' => 2, 'monthName' => 'February'], Dates::shiftMonth(2026, 3, -1));
        $this->assertSame('2026-12-31', Dates::endOfMonth('2026-12-02'));
        $this->assertSame(30, Dates::age('1996-01-01', '2026-06-01'));
        $this->assertSame('Commission-From-March-2026', Dates::monthLabel('2026-03-10', 'Commission-From'));
        $this->assertSame('2026-12-07', Dates::nextWeekday(['Monday'], '2026-12-02'));
        $this->assertTrue(Dates::isWithinRange('2026-12-01', '2026-12-31', '2026-12-31'));
    }

    public function testTimeRange(): void
    {
        $this->assertCount(3, TimeRange::slots('09:00', '12:00'));
        $this->assertSame('02:00', TimeRange::slots('22:00', '02:00')[3]['end']);
        $this->assertSame('01:00', TimeRange::addHours('23:00', 2));
        $this->assertTrue(TimeRange::overlaps('10:00', '12:00', '11:00', '13:00'));
        $this->assertFalse(TimeRange::overlaps('10:00', '12:00', '12:00', '13:00'));
        $this->assertTrue(TimeRange::overlaps('22:00', '02:00', '01:00', '03:00'));
        $this->assertTrue(TimeRange::contains('09:00', '17:00', '10:00', '12:00'));
        $this->assertFalse(TimeRange::contains('09:00', '17:00', '16:00', '18:00'));
        $this->assertTrue(TimeRange::contains('22:00', '06:00', '01:00', '03:00'));
        $this->assertSame(240, TimeRange::minutesBetween('22:00', '02:00'));
        $this->assertTrue(TimeRange::isWithin('23:30', '22:00', '02:00'));
        $this->assertSame('02:30 PM', TimeRange::to12Hour('14:30'));
        $this->assertSame('12:00 AM', TimeRange::to12Hour('00:00'));
        $this->assertSame('14:30', TimeRange::to24Hour('02:30 PM'));
        $this->assertSame('00:00', TimeRange::to24Hour('12:00 AM'));
        $this->assertSame('08:00 AM', TimeRange::hourlyLabels(8, 9)[0]['key']);
        $this->expectException(\InvalidArgumentException::class);
        TimeRange::toMinutes('25:00');
    }

    public function testGeo(): void
    {
        $this->assertEqualsWithDelta(111195, Geo::distanceMetres(0, 0, 1, 0), 100);
        $this->assertEqualsWithDelta(111.195, Geo::distanceKm(0, 0, 1, 0), 0.1);
        $this->assertTrue(Geo::isValidCoordinate('6.9', '79.8'));
        $this->assertFalse(Geo::isValidCoordinate(91, 0));
        $this->assertSame([6.9, 79.8], Geo::parse('6.9, 79.8'));
        $this->assertNull(Geo::parse('abc'));

        $square = [['lat' => 0, 'lng' => 0], ['lat' => 0, 'lng' => 10], ['lat' => 10, 'lng' => 10], ['lat' => 10, 'lng' => 0]];
        $closed = array_merge($square, [$square[0]]);
        $this->assertTrue(Geo::isInsidePolygon(5, 5, $square));
        $this->assertTrue(Geo::isInsidePolygon(5, 5, $closed));
        $this->assertFalse(Geo::isInsidePolygon(15, 5, $square));
        $this->assertTrue(Geo::isInsidePolygon(5, 5, json_encode($square)));
        $this->assertFalse(Geo::isInsidePolygon(5, 5, [[0, 0], [1, 1]]));

        $this->assertTrue(Geo::isWithinRadius(0, 0.0001, 0, 0, 50));
        $this->assertEqualsWithDelta(90, Geo::bearing(0, 0, 0, 1), 0.001);
        $this->assertEqualsWithDelta(1.0, Geo::distanceKm(0, 0, ...array_values(Geo::destination(0, 0, 90, 1000))), 0.001);
        $this->assertSame(['minLat' => 0.0, 'minLng' => 0.0, 'maxLat' => 10.0, 'maxLng' => 10.0], Geo::boundingBox($square));
        $this->assertSame(['lat' => 5.0, 'lng' => 5.0], Geo::centroid($square));
        $this->assertNull(Geo::boundingBox([]));
        $this->assertEqualsWithDelta(222390, Geo::pathLengthMetres([[0, 0], [1, 0], [2, 0]]), 200);
    }

    public function testPricing(): void
    {
        $slabs = [
            ['from' => 5, 'to' => 10, 'rate' => 80],
            ['from' => 10, 'to' => 20, 'rate' => 60],
        ];

        $this->assertSame(500.0, Pricing::tiered(3, 5, 500, $slabs, 50));
        $this->assertSame(740.0, Pricing::tiered(8, 5, 500, $slabs, 50));
        $this->assertSame(1200.0, Pricing::tiered(15, 5, 500, $slabs, 50));
        $this->assertSame(1750.0, Pricing::tiered(25, 5, 500, $slabs, 50));
        $this->assertSame(['original' => 1000.0, 'discount' => 150.0, 'final' => 850.0], Pricing::applyDiscount(1000, 15));
        $this->assertSame(['share' => 200.0, 'remainder' => 800.0], Pricing::split(1000, 20));
        $this->assertSame(['base' => 100.0, 'charge' => 8.0, 'total' => 108.0], Pricing::addPercent(100, 8));
        $this->assertSame([3.34, 3.33, 3.33], Pricing::divide(10.00, 3));
        $this->assertSame(1234.5, Pricing::parse('1,234.50'));
        $this->assertNull(Pricing::parse('abc'));
        $this->assertSame('1,234.50', Pricing::format(1234.5));
    }

    public function testPhone(): void
    {
        $this->assertSame('+94771234567', Phone::toE164('077 123 4567', '94'));
        $this->assertSame('+94771234567', Phone::toE164('+94 77 123 4567'));
        $this->assertSame('+94771234567', Phone::toE164('0094771234567'));
        $this->assertSame('+94771234567', Phone::toE164('94771234567', '+94'));
        $this->assertNull(Phone::toE164('abc'));
        $this->assertNull(Phone::toE164('123'));
        $this->assertTrue(Phone::isValidE164('+94771234567'));
        $this->assertSame('94771234567', Phone::stripPrefix('tel:94771234567'));
        $this->assertSame('+9477****567', Phone::mask('+94771234567'));
    }

    public function testStr(): void
    {
        $this->assertSame('Jane', Str::firstName('  Jane  Q. Doe '));
        $this->assertSame('', Str::firstName(''));
        $this->assertSame('hello-world', Str::slug('Hello, World!'));
        $this->assertSame('Hello…', Str::truncate('Hello world', 6));
        $this->assertSame('j******e@example.com', Str::maskEmail('jane.doe@example.com'));
        $this->assertTrue(Str::isJson('{"a":1}'));
        $this->assertFalse(Str::isJson('nope'));
        $this->assertSame(['mon', 'wed'], Str::parseList("['mon', 'wed']"));
        $this->assertSame(['a', 'b'], Str::parseList('a,b'));
        $this->assertSame([], Str::parseList('[]'));
        $this->assertTrue(Str::inListIgnoreCase('Unnamed Road', ['unnamed road']));
        $this->assertTrue(Str::startsWithAny('tel:94', ['sip:', 'tel:']));
    }
}
