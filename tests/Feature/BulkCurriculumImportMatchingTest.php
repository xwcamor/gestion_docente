<?php

namespace Tests\Feature;

use App\Services\BulkCurriculumImportService;
use App\Services\CurriculumImportService;
use App\Services\OpenAIResponsesClient;
use Tests\TestCase;

class BulkCurriculumImportMatchingTest extends TestCase
{
    private function service(): BulkCurriculumImportService
    {
        return new BulkCurriculumImportService(
            $this->createMock(CurriculumImportService::class),
            $this->createMock(OpenAIResponsesClient::class)
        );
    }

    public function test_curriculum_pdf_matches_a_course_by_its_detected_code(): void
    {
        $result = $this->service()->matchCourse([
            'metadata' => [
                'module_code' => 'PIAD-224',
                'course_name' => 'Algoritmos y programación',
            ],
        ], 'malla_algoritmos.pdf', [
            [
                'code' => 'PIAD-224',
                'source_code' => '202620-PIAD-224',
                'name' => 'ALGORITMOS Y PROGRAMACIÓN',
            ],
            [
                'code' => 'PIAD-225',
                'source_code' => '202620-PIAD-225',
                'name' => 'BASE DE DATOS',
            ],
        ]);

        self::assertSame('matched', $result['status']);
        self::assertSame('PIAD-224', $result['course_code']);
        self::assertSame('ALGORITMOS Y PROGRAMACIÓN', $result['course_name']);
    }

    public function test_same_course_name_for_two_different_codes_is_ambiguous(): void
    {
        $result = $this->service()->matchCourse([
            'metadata' => ['course_name' => 'Base de datos'],
        ], 'malla_base_datos.pdf', [
            [
                'code' => 'PIAD-225',
                'source_code' => '202620-PIAD-225',
                'name' => 'BASE DE DATOS',
            ],
            [
                'code' => 'PIAD-226',
                'source_code' => '202620-PIAD-226',
                'name' => 'BASE DE DATOS',
            ],
        ]);

        self::assertSame('ambiguous', $result['status']);
        self::assertNull($result['course_code']);
        self::assertCount(2, $result['candidates']);
    }

    public function test_unidentified_curriculum_does_not_get_assigned_to_a_random_course(): void
    {
        $result = $this->service()->matchCourse([
            'metadata' => ['course_name' => 'Contenido sin código ni nombre coincidente'],
        ], 'documento.pdf', [
            [
                'code' => 'PIAD-225',
                'source_code' => '202620-PIAD-225',
                'name' => 'BASE DE DATOS',
            ],
        ]);

        self::assertSame('unmatched', $result['status']);
        self::assertNull($result['course_code']);
    }
}
