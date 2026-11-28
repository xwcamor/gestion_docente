<?php

namespace Tests\Feature;

use App\Services\BlackboardIcsImportService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BlackboardIcsImportServiceTest extends TestCase
{
    public function test_expands_weekly_events_on_the_selected_weekdays_until_the_end_date(): void
    {
        $ics = $this->calendar(<<<'ICS'
BEGIN:VEVENT
UID:class-001
SUMMARY:202620-PIAD-224 TEC NRC_11523
DTSTART;TZID=America/Lima:20260817T090000
DTEND;TZID=America/Lima:20260817T120000
RRULE:FREQ=WEEKLY;BYDAY=MO,WE;INTERVAL=1;UNTIL=20260826T235959
LOCATION:AULA 213
END:VEVENT
ICS);

        $result = app(BlackboardIcsImportService::class)->parse(
            $ics,
            '2026-08-17',
            '2026-08-28',
            'America/Lima'
        );

        self::assertCount(4, $result['events']);
        self::assertSame(
            ['2026-08-17', '2026-08-19', '2026-08-24', '2026-08-26'],
            array_column($result['events'], 'date')
        );
        self::assertSame('09:00', $result['events'][0]['start_time']);
        self::assertSame('12:00', $result['events'][0]['end_time']);
        self::assertSame(1, $result['events'][0]['day_of_week']);
        self::assertSame('AULA 213', $result['events'][0]['location']);
        self::assertSame('class-001', $result['events'][0]['uid']);
    }

    public function test_weekly_repeat_interval_keeps_the_first_occurrence_as_anchor(): void
    {
        $ics = $this->calendar(<<<'ICS'
BEGIN:VEVENT
UID:class-biweekly
SUMMARY:Laboratorio quincenal
DTSTART;TZID=America/Lima:20260817T090000
DTEND;TZID=America/Lima:20260817T120000
RRULE:FREQ=WEEKLY;BYDAY=MO;INTERVAL=2;UNTIL=20260907T235959
END:VEVENT
ICS);

        $result = app(BlackboardIcsImportService::class)->parse(
            $ics,
            '2026-08-01',
            '2026-09-10',
            'America/Lima'
        );

        self::assertSame(['2026-08-17', '2026-08-31'], array_column($result['events'], 'date'));
        self::assertSame(2, $result['events'][0]['recurrence']['interval']);
    }

    public function test_exdate_is_removed_and_rdate_is_added(): void
    {
        $ics = $this->calendar(<<<'ICS'
BEGIN:VEVENT
UID:class-exceptions
SUMMARY:Clase con excepciones
DTSTART;TZID=America/Lima:20260817T090000
DTEND;TZID=America/Lima:20260817T110000
RRULE:FREQ=WEEKLY;BYDAY=MO,WE;UNTIL=20260826T235959
EXDATE;TZID=America/Lima:20260819T090000
RDATE;TZID=America/Lima:20260828T090000
END:VEVENT
ICS);

        $result = app(BlackboardIcsImportService::class)->parse(
            $ics,
            '2026-08-17',
            '2026-08-28',
            'America/Lima'
        );

        self::assertSame(
            ['2026-08-17', '2026-08-24', '2026-08-26', '2026-08-28'],
            array_column($result['events'], 'date')
        );
    }

    public function test_single_events_are_not_turned_into_weekly_repetitions(): void
    {
        $ics = $this->calendar(<<<'ICS'
BEGIN:VEVENT
UID:single-001
SUMMARY:Recuperación extraordinaria
DTSTART;TZID=America/Lima:20260829T140000
DTEND;TZID=America/Lima:20260829T160000
END:VEVENT
ICS);

        $result = app(BlackboardIcsImportService::class)->parse(
            $ics,
            '2026-08-01',
            '2026-09-30',
            'America/Lima'
        );

        self::assertCount(1, $result['events']);
        self::assertSame('ONCE', $result['events'][0]['recurrence']['frequency']);
        self::assertSame('14:00', $result['events'][0]['start_time']);
        self::assertSame('16:00', $result['events'][0]['end_time']);
    }

    public function test_utc_events_are_converted_to_the_selected_lima_timezone(): void
    {
        $ics = $this->calendar(<<<'ICS'
BEGIN:VEVENT
UID:utc-001
SUMMARY:Clase exportada en UTC
DTSTART:20260817T140000Z
DTEND:20260817T170000Z
END:VEVENT
ICS);

        $result = app(BlackboardIcsImportService::class)->parse(
            $ics,
            '2026-08-17',
            '2026-08-17',
            'America/Lima'
        );

        self::assertSame('09:00', $result['events'][0]['start_time']);
        self::assertSame('12:00', $result['events'][0]['end_time']);
        self::assertSame('America/Lima', $result['events'][0]['timezone']);
    }

    public function test_all_day_events_are_flagged_and_never_assigned_a_class_time(): void
    {
        $ics = $this->calendar(<<<'ICS'
BEGIN:VEVENT
UID:all-day-001
SUMMARY:Actividad institucional
DTSTART;VALUE=DATE:20260817
DTEND;VALUE=DATE:20260818
END:VEVENT
ICS);

        $result = app(BlackboardIcsImportService::class)->parse(
            $ics,
            '2026-08-17',
            '2026-08-17',
            'America/Lima'
        );

        self::assertTrue($result['events'][0]['all_day']);
        self::assertNull($result['events'][0]['start_time']);
        self::assertNull($result['events'][0]['end_time']);
    }

    public function test_cancelled_events_are_ignored(): void
    {
        $ics = $this->calendar(<<<'ICS'
BEGIN:VEVENT
UID:cancelled-001
SUMMARY:Clase cancelada
DTSTART;TZID=America/Lima:20260817T090000
DTEND;TZID=America/Lima:20260817T120000
STATUS:CANCELLED
END:VEVENT
ICS);

        $result = app(BlackboardIcsImportService::class)->parse(
            $ics,
            '2026-08-17',
            '2026-08-17',
            'America/Lima'
        );

        self::assertSame([], $result['events']);
    }

    public function test_invalid_ics_is_rejected_with_a_validation_error(): void
    {
        $this->expectException(ValidationException::class);

        app(BlackboardIcsImportService::class)->parse('Esto no es un calendario');
    }

    private function calendar(string $event): string
    {
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Gestion Docente//Blackboard Import//ES\r\n"
            .$event."\r\nEND:VCALENDAR\r\n";
    }
}
