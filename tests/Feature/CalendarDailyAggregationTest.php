<?php

namespace Tests\Feature;

use App\Services\CalendarService;
use Tests\TestCase;

class CalendarDailyAggregationTest extends TestCase
{
    public function test_synchronous_segments_from_the_same_day_become_one_class_session(): void
    {
        $morning = (object) [
            'id' => 10,
            'start_time' => '09:00',
            'end_time' => '10:30',
        ];
        $afternoon = (object) [
            'id' => 11,
            'start_time' => '11:00',
            'end_time' => '13:00',
        ];

        $dailyBlocks = app(CalendarService::class)->aggregateDailyBlocks([
            ['schedule' => $afternoon, 'date' => '2026-08-17', 'duration' => 120],
            ['schedule' => $morning, 'date' => '2026-08-17', 'duration' => 90],
        ]);

        self::assertCount(1, $dailyBlocks);
        self::assertSame('2026-08-17', $dailyBlocks[0]['date']);
        self::assertSame(210, $dailyBlocks[0]['duration']);
        self::assertSame(10, $dailyBlocks[0]['schedule']->id);
        self::assertCount(2, $dailyBlocks[0]['blocks']);
    }

    public function test_sessions_on_different_dates_are_not_combined(): void
    {
        $monday = (object) ['id' => 10, 'start_time' => '09:00'];
        $wednesday = (object) ['id' => 11, 'start_time' => '09:00'];

        $dailyBlocks = app(CalendarService::class)->aggregateDailyBlocks([
            ['schedule' => $wednesday, 'date' => '2026-08-19', 'duration' => 180],
            ['schedule' => $monday, 'date' => '2026-08-17', 'duration' => 180],
        ]);

        self::assertCount(2, $dailyBlocks);
        self::assertSame('2026-08-17', $dailyBlocks[0]['date']);
        self::assertSame('2026-08-19', $dailyBlocks[1]['date']);
    }
}
