<?php

namespace MintHCM\Tests\Unit\Utils;

use DateTime;
use DateTimeZone;
use MintHCM\Utils\CyclicDatesCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CyclicDatesCalculatorTest extends TestCase
{
    private const WARSAW = 'Europe/Warsaw';
    private const UTC = 'UTC';

    public function testWeeklySeriesKeepsLocalTimeAfterSwitchToWinterTime(): void
    {
        // 20.10.2026 16:00 CEST; DST ends on 25.10.2026, so 16:00 CET is 15:00 UTC.
        $calculator = new CyclicDatesCalculator('weekly', new DateTimeZone(self::WARSAW), repeat_count: 3);

        self::assertSame(
            ['2026-10-27 15:00:00', '2026-11-03 15:00:00'],
            $this->calculate($calculator, '2026-10-20 14:00:00')
        );
    }

    public function testWeeklySeriesKeepsLocalTimeAfterSwitchToSummerTime(): void
    {
        // 17.03.2026 16:00 CET; DST starts on 29.03.2026, so 16:00 CEST is 14:00 UTC.
        $calculator = new CyclicDatesCalculator('weekly', new DateTimeZone(self::WARSAW), repeat_count: 3);

        self::assertSame(
            ['2026-03-24 15:00:00', '2026-03-31 14:00:00'],
            $this->calculate($calculator, '2026-03-17 15:00:00')
        );
    }

    public function testEveryWeekdayUsesLocalWeekdaysNearMidnight(): void
    {
        // Monday 01.06.2026 00:30 CEST = Sunday 31.05.2026 22:30 UTC.
        $calculator = new CyclicDatesCalculator('every_weekday', new DateTimeZone(self::WARSAW), repeat_count: 6);

        self::assertSame(
            [
                '2026-06-01 22:30:00', // Tue
                '2026-06-02 22:30:00', // Wed
                '2026-06-03 22:30:00', // Thu
                '2026-06-04 22:30:00', // Fri
                '2026-06-07 22:30:00', // Mon
            ],
            $this->calculate($calculator, '2026-05-31 22:30:00')
        );
    }

    public function testCustomDaysOfWeekUseLocalWeekdaysNearMidnight(): void
    {
        // Tuesday 02.06.2026 00:30 CEST = Monday 01.06.2026 22:30 UTC; repeat on Tuesday (3) and Thursday (5).
        $calculator = new CyclicDatesCalculator(
            'custom',
            new DateTimeZone(self::WARSAW),
            repeat_interval: 1,
            repeat_interval_unit: 'week',
            repeat_dow: '35',
            repeat_count: 4,
        );

        self::assertSame(
            ['2026-06-03 22:30:00', '2026-06-08 22:30:00', '2026-06-10 22:30:00'],
            $this->calculate($calculator, '2026-06-01 22:30:00')
        );
    }

    public function testRepeatUntilIsInclusiveUpToLocalEndOfDay(): void
    {
        // Daily at 01:00 CEST (23:00 UTC the day before) until 03.06.2026 local.
        $calculator = new CyclicDatesCalculator('daily', new DateTimeZone(self::WARSAW), repeat_until: '2026-06-03');

        self::assertSame(
            ['2026-06-01 23:00:00', '2026-06-02 23:00:00'],
            $this->calculate($calculator, '2026-05-31 23:00:00')
        );
    }

    public function testCustomDaysOfWeekByRepeatUntil(): void
    {
        // Monday 01.06.2026 23:30 CEST; Monday (2) and Wednesday (4) until Monday 08.06.2026 local.
        $calculator = new CyclicDatesCalculator(
            'custom',
            new DateTimeZone(self::WARSAW),
            repeat_interval: 1,
            repeat_interval_unit: 'week',
            repeat_dow: '24',
            repeat_until: '2026-06-08',
        );

        self::assertSame(
            ['2026-06-03 21:30:00', '2026-06-08 21:30:00'],
            $this->calculate($calculator, '2026-06-01 21:30:00')
        );
    }

    #[DataProvider('utcSeriesProvider')]
    public function testSeriesInUtcMatchPreviousBehaviour(CyclicDatesCalculator $calculator, string $start, array $expected): void
    {
        self::assertSame($expected, $this->calculate($calculator, $start));
    }

    public static function utcSeriesProvider(): array
    {
        $utc = new DateTimeZone(self::UTC);
        return [
            'daily by count' => [
                new CyclicDatesCalculator('daily', $utc, repeat_count: 3),
                '2026-01-31 10:00:00',
                ['2026-02-01 10:00:00', '2026-02-02 10:00:00'],
            ],
            'every two weeks by until' => [
                new CyclicDatesCalculator('every_two_weeks', $utc, repeat_until: '2026-02-11'),
                '2026-01-14 10:00:00',
                ['2026-01-28 10:00:00', '2026-02-11 10:00:00'],
            ],
            'monthly by count' => [
                new CyclicDatesCalculator('monthly', $utc, repeat_count: 3),
                '2026-01-15 10:00:00',
                ['2026-02-15 10:00:00', '2026-03-15 10:00:00'],
            ],
            'yearly by count' => [
                new CyclicDatesCalculator('yearly', $utc, repeat_count: 2),
                '2024-02-29 10:00:00',
                ['2025-03-01 10:00:00'],
            ],
            'custom days' => [
                new CyclicDatesCalculator('custom', $utc, repeat_interval: 3, repeat_interval_unit: 'day', repeat_count: 3),
                '2026-01-01 10:00:00',
                ['2026-01-04 10:00:00', '2026-01-07 10:00:00'],
            ],
            'custom weeks without days of week' => [
                new CyclicDatesCalculator('custom', $utc, repeat_interval: 2, repeat_interval_unit: 'week', repeat_count: 3),
                '2026-01-01 10:00:00',
                ['2026-01-15 10:00:00', '2026-01-29 10:00:00'],
            ],
            'custom months' => [
                new CyclicDatesCalculator('custom', $utc, repeat_interval: 2, repeat_interval_unit: 'month', repeat_count: 3),
                '2026-01-10 10:00:00',
                ['2026-03-10 10:00:00', '2026-05-10 10:00:00'],
            ],
            'custom years' => [
                new CyclicDatesCalculator('custom', $utc, repeat_interval: 2, repeat_interval_unit: 'year', repeat_until: '2030-01-10'),
                '2026-01-10 10:00:00',
                ['2028-01-10 10:00:00', '2030-01-10 10:00:00'],
            ],
            'single occurrence' => [
                new CyclicDatesCalculator('weekly', $utc, repeat_count: 1),
                '2026-01-10 10:00:00',
                [],
            ],
        ];
    }

    public function testReturnsDatesInUtc(): void
    {
        $calculator = new CyclicDatesCalculator('daily', new DateTimeZone(self::WARSAW), repeat_count: 2);

        $dates = $calculator->calculateStartDates(new DateTime('2026-06-01 10:00:00', new DateTimeZone(self::UTC)));

        self::assertSame(self::UTC, $dates[0]->getTimezone()->getName());
    }

    /**
     * @return string[] occurrence starts formatted as DB datetimes (UTC)
     */
    private function calculate(CyclicDatesCalculator $calculator, string $utc_start): array
    {
        $dates = $calculator->calculateStartDates(new DateTime($utc_start, new DateTimeZone(self::UTC)));
        return array_map(fn(DateTime $date) => $date->format('Y-m-d H:i:s'), $dates);
    }
}
