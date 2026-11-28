<?php

namespace Tests\Feature;

use App\Services\CurriculumImportService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurriculumResourcePayloadTest extends TestCase
{
    public function test_schema_v4_preserves_modality_resources_and_transversal_criteria(): void
    {
        $payload = $this->validPayload(4, 'GD-MALLA-4.0');
        $payload['weeks'][0]['tec_plan']['resources'] = [
            'materials' => ['Guía de laboratorio'],
            'tools' => ['Terminal de comandos'],
            'machines' => [],
            'equipment' => ['Computadora'],
            'instruments' => ['Lista de cotejo'],
            'others' => [],
        ];
        $payload['weeks'][0]['tec_plan']['transversal_criteria'] = [
            'Organiza los archivos con nombres claros.',
        ];
        $payload['weeks'][0]['tall_plan']['resources']['equipment'] = ['Computadora por estudiante'];

        $result = (new CurriculumImportService())->validatePayload($payload);

        self::assertSame(
            ['Terminal de comandos'],
            $result['weeks'][0]['tec_plan']['resources']['tools']
        );
        self::assertSame(
            ['Organiza los archivos con nombres claros.'],
            $result['weeks'][0]['tec_plan']['transversal_criteria']
        );
        self::assertSame(
            ['Computadora por estudiante'],
            $result['weeks'][0]['tall_plan']['resources']['equipment']
        );
    }

    public function test_schema_v3_remains_compatible_and_receives_empty_resource_defaults(): void
    {
        $result = (new CurriculumImportService())->validatePayload(
            $this->validPayload(3, 'GD-MALLA-3.0')
        );

        self::assertSame([], $result['weeks'][0]['tec_plan']['resources']['tools']);
        self::assertSame([], $result['weeks'][0]['tall_plan']['resources']['machines']);
        self::assertSame([], $result['weeks'][0]['tec_plan']['transversal_criteria']);
    }

    public function test_schema_v4_rejects_non_list_resource_values(): void
    {
        $payload = $this->validPayload(4, 'GD-MALLA-4.0');
        $payload['weeks'][0]['tec_plan']['resources']['tools'] = 'terminal';

        $this->expectException(ValidationException::class);

        (new CurriculumImportService())->validatePayload($payload);
    }

    private function validPayload(int $schemaVersion, string $promptVersion): array
    {
        return [
            'schema_version' => $schemaVersion,
            'processing' => [
                'prompt_version' => $promptVersion,
                'prompt_generated_at' => '2026-11-28T10:00:00-05:00',
            ],
            'metadata' => [],
            'operation_matrix' => [],
            'weeks' => [
                [
                    'week_number' => 1,
                    'source_week_number' => 13,
                    'programming_topic' => 'Fundamentos del sistema operativo',
                    'hours' => ['T' => 5, 'P' => 10, 'V' => 7],
                    'technological_knowledge' => ['Kernel y Shell'],
                    'complementary_knowledge' => [],
                    'virtual_activities' => [],
                    'tec_plan' => [
                        'topic' => 'Arquitectura de sistemas operativos',
                        'objective' => 'Reconocer los componentes del sistema operativo.',
                        'activities' => ['Analizar un diagrama de arquitectura.'],
                        'exercises' => [],
                        'materials' => ['Diapositivas'],
                        'evidence' => ['Cuadro comparativo'],
                    ],
                    'tall_plan' => [
                        'topic' => 'Identificación de componentes del sistema operativo',
                        'objective' => 'Identificar Kernel, Shell y API.',
                        'activities' => ['Elaborar un esquema de componentes.'],
                        'exercises' => [],
                        'materials' => ['Guía de laboratorio'],
                        'evidence' => ['Esquema de arquitectura'],
                    ],
                ],
            ],
        ];
    }
}
