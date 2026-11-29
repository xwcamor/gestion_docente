<?php

namespace Tests\Feature;

use App\Services\WorkloadDistributionImportService;
use Tests\TestCase;

class WorkloadDistributionImportServiceTest extends TestCase
{
    public function test_normalizes_multiple_groups_and_separates_async_blocks(): void
    {
        $result = app(WorkloadDistributionImportService::class)->normalizePayload([
            'academic_year' => 2026,
            'cycle_code' => '20',
            'period_start' => '2026-08-17',
            'period_end' => '2026-12-06',
            'instructor_name' => 'CARLOS MORALES',
            'groups' => [
                [
                    'name' => 'Grupo 1',
                    'courses' => [
                        [
                            'name' => 'Algoritmos y programación',
                            'code' => 'PIAD-224',
                            'source_code' => '202620-PIAD-224',
                            'modalities' => [
                                [
                                    'type' => 'TALL',
                                    'nrc' => '11517',
                                    'start_date' => '2026-08-17',
                                    'end_date' => '2026-12-06',
                                    'schedules' => [
                                        [
                                            'day_of_week' => 1,
                                            'start_time' => '09:00',
                                            'end_time' => '10:30',
                                            'block_type' => 'CLASS',
                                            'instruction_type' => 'LAB',
                                            'classroom' => 'LAB 111',
                                        ],
                                        [
                                            'day_of_week' => 1,
                                            'start_time' => '10:30',
                                            'end_time' => '11:30',
                                            'block_type' => 'ASYNC',
                                            'classroom' => 'IGNORAR',
                                        ],
                                        [
                                            'day_of_week' => 1,
                                            'start_time' => '11:30',
                                            'end_time' => '13:00',
                                            'block_type' => 'CLASS',
                                            'instruction_type' => 'LAB',
                                            'classroom' => 'LAB 111',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'name' => 'Grupo 2',
                    'courses' => [
                        [
                            'name' => 'Base de datos',
                            'code' => 'PIAD-225',
                            'source_code' => '202620-PIAD-225',
                            'modalities' => [
                                [
                                    'type' => 'TEC',
                                    'nrc' => '11524',
                                    'schedules' => [
                                        [
                                            'day_of_week' => 5,
                                            'start_time' => '09:00',
                                            'end_time' => '12:00',
                                            'block_type' => 'CLASS',
                                            'instruction_type' => 'THEORY',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        self::assertSame(['GRUPO 1', 'GRUPO 2'], $result['group_names']);
        self::assertSame(2, $result['course_count']);
        self::assertSame(2, $result['modality_count']);
        self::assertSame(4, $result['schedule_count']);

        $firstModality = $result['rows'][0]['modalities'][0];
        self::assertSame(['CLASS', 'ASYNC', 'CLASS'], array_column($firstModality['schedules'], 'block_type'));
        self::assertNull($firstModality['schedules'][1]['classroom']);
        self::assertSame('GRUPO 2', $result['rows'][1]['group_name']);
    }


    public function test_normalizes_flat_vision_courses_with_period_label_and_no_visible_group(): void
    {
        $result = app(WorkloadDistributionImportService::class)->normalizePayload([
            'period' => 'PERIODO 2026-20',
            'start_date' => '17/08/2026',
            'end_date' => '06/12/2026',
            'instructor_name' => 'CARLOS MORALES',
            'courses' => [[
                'name' => 'IA 203',
                'modalities' => [[
                    'type' => 'TALL',
                    'schedules' => [[
                        'day_of_week' => 'LUNES',
                        'start_time' => '09:00',
                        'end_time' => '10:30',
                        'block_type' => 'CLASS',
                        'instruction_type' => 'LAB',
                        'classroom' => 'LAB 111',
                    ]],
                ]],
            ]],
        ]);

        self::assertSame(2026, $result['academic_year']);
        self::assertSame('20', $result['cycle_code']);
        self::assertSame('2026-08-17', $result['start_date']);
        self::assertSame('2026-12-06', $result['end_date']);
        self::assertSame(['GRUPO PRINCIPAL'], $result['group_names']);
        self::assertSame('IA-203', $result['rows'][0]['code']);
        self::assertSame('IA 203', $result['rows'][0]['name']);
        self::assertSame('LAB 111', $result['rows'][0]['modalities'][0]['schedules'][0]['classroom']);
        self::assertSame(1, $result['schedule_count']);
        self::assertNotEmpty($result['warnings']);
    }

    public function test_ocr_is_optional_when_tesseract_is_not_installed(): void
    {
        config([
            'ocr.tesseract_binary' => 'tesseract-binary-that-does-not-exist',
            'ocr.language' => 'spa+eng',
        ]);

        $path = tempnam(sys_get_temp_dir(), 'ocr-test-');
        file_put_contents($path, 'not a real image');

        try {
            $result = app(\App\Services\WorkloadImageOcrService::class)->extract($path, 'image/png');
        } finally {
            @unlink($path);
        }

        self::assertNull($result);
    }

    public function test_blackboard_event_matches_by_course_code_and_exact_synchronous_time(): void
    {
        $service = app(WorkloadDistributionImportService::class);
        $data = $service->normalizePayload([
            'academic_year' => 2026,
            'cycle_code' => '20',
            'period_start' => '2026-08-17',
            'period_end' => '2026-12-06',
            'groups' => [
                [
                    'name' => 'Grupo 1',
                    'courses' => [
                        [
                            'name' => 'Algoritmos y programación',
                            'code' => 'PIAD-224',
                            'source_code' => '202620-PIAD-224',
                            'modalities' => [
                                [
                                    'type' => 'TALL',
                                    'nrc' => '11517',
                                    'schedules' => [
                                        [
                                            'day_of_week' => 1,
                                            'start_time' => '09:00',
                                            'end_time' => '12:00',
                                            'block_type' => 'CLASS',
                                            'instruction_type' => 'LAB',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $events = $service->matchCalendarEvents($data, [[
            'uid' => 'event-1',
            'summary' => '202620-PIAD-224 TALL NRC_11517',
            'description' => '',
            'location' => 'LAB 111',
            'date' => '2026-08-17',
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'all_day' => false,
        ]]);

        self::assertSame('matched', $events[0]['match_status']);
        self::assertSame('GRUPO 1', $events[0]['matched_group']);
        self::assertSame('ALGORITMOS Y PROGRAMACIÓN', $events[0]['matched_course']);
        self::assertSame('TALL', $events[0]['matched_modality']);
        self::assertFalse($events[0]['is_async']);
    }

    public function test_ambiguous_blackboard_event_is_not_assigned_to_a_random_group(): void
    {
        $service = app(WorkloadDistributionImportService::class);
        $data = $service->normalizePayload([
            'academic_year' => 2026,
            'cycle_code' => '20',
            'period_start' => '2026-08-17',
            'period_end' => '2026-12-06',
            'groups' => [
                [
                    'name' => 'Grupo 1',
                    'courses' => [[
                        'name' => 'Base de datos',
                        'code' => 'PIAD-225',
                        'source_code' => '202620-PIAD-225',
                        'modalities' => [[
                            'type' => 'TEC',
                            'nrc' => '11524',
                            'schedules' => [[
                                'day_of_week' => 5,
                                'start_time' => '09:00',
                                'end_time' => '12:00',
                                'block_type' => 'CLASS',
                            ]],
                        ]],
                    ]],
                ],
                [
                    'name' => 'Grupo 2',
                    'courses' => [[
                        'name' => 'Base de datos',
                        'code' => 'PIAD-225',
                        'source_code' => '202620-PIAD-225',
                        'modalities' => [[
                            'type' => 'TEC',
                            'nrc' => '11525',
                            'schedules' => [[
                                'day_of_week' => 5,
                                'start_time' => '09:00',
                                'end_time' => '12:00',
                                'block_type' => 'CLASS',
                            ]],
                        ]],
                    ]],
                ],
            ],
        ]);

        $events = $service->matchCalendarEvents($data, [[
            'uid' => 'ambiguous-event',
            'summary' => 'Base de datos',
            'description' => '',
            'location' => '',
            'date' => '2026-08-21',
            'day_of_week' => 5,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'all_day' => false,
        ]]);

        self::assertSame('ambiguous', $events[0]['match_status']);
        self::assertCount(2, $events[0]['match_candidates']);
        self::assertArrayNotHasKey('matched_group', $events[0]);
    }
}
