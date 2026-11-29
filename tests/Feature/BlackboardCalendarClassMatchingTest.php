<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAssignment;
use App\Models\CourseModality;
use App\Models\ModalitySchedule;
use App\Models\TeachingGroup;
use App\Services\CalendarService;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

class BlackboardCalendarClassMatchingTest extends TestCase
{
    public function test_only_exact_synchronous_segments_are_returned_and_async_is_excluded(): void
    {
        $modality = $this->modalityWithSchedules([
            $this->schedule(1, '09:00', '10:30', 'CLASS'),
            $this->schedule(1, '10:30', '11:30', 'ASYNC'),
            $this->schedule(1, '11:30', '13:00', 'CLASS'),
        ]);

        $events = [
            $this->event('2026-08-17', '09:00', '10:30', 'CLASS'),
            $this->event('2026-08-17', '10:30', '11:30', 'ASYNC', true),
            $this->event('2026-08-17', '11:30', '13:00', 'CLASS'),
        ];

        $result = app(CalendarService::class)->blackboardCandidates($modality, $events);

        self::assertCount(2, $result['candidates']);
        self::assertSame(1, $result['ignored_async']);
        self::assertSame(0, $result['time_conflicts']);
        self::assertSame('event-uid', $result['candidates'][0]['event']['uid']);
        self::assertSame('America/Lima', $result['candidates'][0]['event']['timezone']);

        $daily = app(CalendarService::class)->aggregateDailyBlocks($result['candidates']);
        self::assertCount(1, $daily);
        self::assertSame(180, $daily[0]['duration']);
        self::assertCount(2, $daily[0]['blocks']);
        self::assertCount(2, $daily[0]['source_events']);
    }

    public function test_event_with_wrong_time_is_not_promoted_to_a_class_session(): void
    {
        $modality = $this->modalityWithSchedules([
            $this->schedule(5, '09:00', '12:00', 'CLASS'),
        ]);

        $result = app(CalendarService::class)->blackboardCandidates($modality, [
            $this->event('2026-08-21', '09:00', '11:45', 'CLASS'),
        ]);

        self::assertSame([], $result['candidates']);
        self::assertSame(1, $result['time_conflicts']);
    }

    public function test_events_from_another_group_or_course_are_not_mixed_into_the_modality(): void
    {
        $modality = $this->modalityWithSchedules([
            $this->schedule(5, '09:00', '12:00', 'CLASS'),
        ]);

        $otherGroup = $this->event('2026-08-21', '09:00', '12:00', 'CLASS');
        $otherGroup['matched_group'] = 'GRUPO 2';

        $otherCourse = $this->event('2026-08-21', '09:00', '12:00', 'CLASS');
        $otherCourse['matched_course_code'] = 'PIAD-999';

        $result = app(CalendarService::class)->blackboardCandidates($modality, [$otherGroup, $otherCourse]);

        self::assertSame([], $result['candidates']);
        self::assertSame(0, $result['time_conflicts']);
        self::assertSame(0, $result['ignored_async']);
    }

    private function modalityWithSchedules(array $schedules): CourseModality
    {
        $course = (new Course())->forceFill(['code' => 'PIAD-224', 'name' => 'ALGORITMOS Y PROGRAMACIÓN']);
        $group = (new TeachingGroup())->forceFill(['name' => 'GRUPO 1']);
        $assignment = new CourseAssignment();
        $assignment->setRelation('course', $course);
        $assignment->setRelation('group', $group);

        $modality = (new CourseModality())->forceFill([
            'modality' => 'TALL',
            'active' => true,
            'start_date' => '2026-08-17',
            'end_date' => '2026-12-06',
        ]);
        $modality->setRelation('assignment', $assignment);
        $modality->setRelation('schedules', new Collection($schedules));

        return $modality;
    }

    private function schedule(int $day, string $start, string $end, string $blockType): ModalitySchedule
    {
        return (new ModalitySchedule())->forceFill([
            'day_of_week' => $day,
            'start_time' => $start,
            'end_time' => $end,
            'block_type' => $blockType,
            'instruction_type' => 'LAB',
        ]);
    }

    private function event(
        string $date,
        string $start,
        string $end,
        string $blockType,
        bool $async = false
    ): array {
        return [
            'uid' => 'event-uid',
            'source_event_number' => 1,
            'summary' => '202620-PIAD-224 TALL NRC_11517',
            'start_at' => $date.'T'.$start.':00-05:00',
            'end_at' => $date.'T'.$end.':00-05:00',
            'timezone' => 'America/Lima',
            'recurrence' => ['frequency' => 'WEEKLY', 'interval' => 1, 'days' => ['MO']],
            'date' => $date,
            'day_of_week' => (int) date('N', strtotime($date)),
            'start_time' => $start,
            'end_time' => $end,
            'match_status' => 'matched',
            'matched_group' => 'GRUPO 1',
            'matched_course_code' => 'PIAD-224',
            'matched_modality' => 'TALL',
            'matched_block_type' => $blockType,
            'is_async' => $async,
            'all_day' => false,
        ];
    }
}
