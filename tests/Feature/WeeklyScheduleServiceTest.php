<?php

namespace Tests\Feature;

use App\Services\WeeklyScheduleService;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

class WeeklyScheduleServiceTest extends TestCase
{
    public function test_async_blocks_are_preserved_but_not_counted_as_synchronous_teaching_hours(): void
    {
        $result = (new WeeklyScheduleService())->normalize([
            [
                'days' => [1],
                'start_time' => '09:00',
                'end_time' => '12:00',
                'block_type' => 'CLASS',
                'instruction_type' => 'LAB',
                'repeat_interval_weeks' => 1,
                'classroom' => 'LAB 111',
            ],
            [
                'days' => [1, 2, 3],
                'start_time' => '12:00',
                'end_time' => '13:00',
                'block_type' => 'ASYNC',
                'repeat_interval_weeks' => 1,
            ],
            [
                'days' => [5],
                'start_time' => '09:00',
                'end_time' => '12:00',
                'block_type' => 'CLASS',
                'instruction_type' => 'THEORY',
                'repeat_interval_weeks' => 2,
                'classroom' => 'AULA 213',
            ],
        ]);

        self::assertCount(5, $result['schedules']);
        self::assertSame(4.5, $result['class_hours']);
        self::assertSame(3.0, $result['async_hours']);
        self::assertSame(['CLASS', 'ASYNC', 'ASYNC', 'ASYNC', 'CLASS'], array_column($result['schedules'], 'block_type'));
        self::assertNull($result['schedules'][1]['classroom']);
    }

    public function test_async_and_class_blocks_may_not_overlap_on_the_same_day(): void
    {
        $this->expectException(ValidationException::class);

        (new WeeklyScheduleService())->normalize([
            [
                'days' => [1],
                'start_time' => '09:00',
                'end_time' => '10:30',
                'block_type' => 'CLASS',
            ],
            [
                'days' => [1],
                'start_time' => '10:15',
                'end_time' => '11:00',
                'block_type' => 'ASYNC',
            ],
        ]);
    }

    public function test_a_schedule_can_use_any_weekday_and_keeps_the_repeat_interval(): void
    {
        $result = (new WeeklyScheduleService())->normalize([
            [
                'days' => [5],
                'start_time' => '18:00',
                'end_time' => '21:00',
                'block_type' => 'CLASS',
                'repeat_interval_weeks' => 2,
            ],
        ]);

        self::assertSame(1.5, $result['class_hours']);
        self::assertSame(5, $result['schedules'][0]['day_of_week']);
        self::assertSame(2, $result['schedules'][0]['repeat_interval_weeks']);
    }
}
