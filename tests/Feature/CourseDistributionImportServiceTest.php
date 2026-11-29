<?php

namespace Tests\Feature;

use App\Services\CourseDistributionImportService;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class CourseDistributionImportServiceTest extends TestCase
{
    public function test_distribution_sheet_can_identify_async_blocks_without_classification_as_lesson_time(): void
    {
        $spreadsheet = new Spreadsheet();
        $courses = $spreadsheet->getActiveSheet();
        $courses->setTitle('Cursos');

        $courseHeaders = [
            'CURSO', 'CODIGO', 'BLOQUE TEC', 'NRC TEC',
            'BLOQUE TALLER', 'BLOQUE', 'NRC TALLER',
            'FECHA TEC', 'FECHA TALLER',
        ];

        foreach ($courseHeaders as $index => $header) {
            $courses->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1).'1', $header);
        }

        $courseValues = [
            'ALGORITMOS Y PROGRAMACIÓN',
            '202620-PIAD-224',
            'BLOQUE TEC',
            '11523',
            'BLOQUE TALL',
            'BLOQUE TALL',
            '11517',
            '17/08/2026 al 06/12/2026',
            '17/08/2026 al 06/12/2026',
        ];

        foreach ($courseValues as $index => $value) {
            $courses->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1).'2', $value);
        }

        $schedules = $spreadsheet->createSheet();
        $schedules->setTitle('Horarios');

        $headers = [
            'CODIGO', 'MODALIDAD', 'NRC', 'DIA', 'DESDE', 'HASTA',
            'TIPO', 'AMBIENTE', 'INTERVALO SEMANAS', 'BLOQUE HORARIO',
        ];

        foreach ($headers as $index => $header) {
            $schedules->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1).'1', $header);
        }

        $rows = [
            ['202620-PIAD-224', 'TALL', '11517', 'LUNES', '09:00', '10:30', 'TALLER', 'LAB 111', '1', 'CLASE'],
            ['202620-PIAD-224', 'TALL', '11517', 'LUNES', '10:30', '11:30', '', '', '1', 'ASINCRONICA'],
            ['202620-PIAD-224', 'TALL', '11517', 'LUNES', '11:30', '13:00', 'TALLER', 'LAB 111', '1', 'CLASE'],
        ];

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $schedules->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 2), $value);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'distribution-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        try {
            $upload = new UploadedFile(
                $path,
                'distribucion.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $result = app(CourseDistributionImportService::class)->parse($upload);
        } finally {
            @unlink($path);
        }

        self::assertSame(2026, $result['academic_year']);
        self::assertSame('20', $result['cycle_code']);
        self::assertSame(1, $result['course_count']);
        self::assertSame(2, $result['modality_count']);
        self::assertSame([], $result['errors'], implode("\n", $result['errors']));
        self::assertSame(3, $result['schedule_count']);

        $tall = collect($result['rows'][0]['modalities'])->firstWhere('type', 'TALL');
        self::assertNotNull($tall);
        self::assertSame(
            ['CLASS', 'ASYNC', 'CLASS'],
            array_column($tall['schedules'], 'block_type')
        );
        self::assertNull($tall['schedules'][1]['classroom']);
    }

    public function test_legacy_schedule_sheet_without_block_type_still_defaults_to_synchronous_class(): void
    {
        $spreadsheet = new Spreadsheet();
        $courses = $spreadsheet->getActiveSheet();
        $courses->setTitle('Cursos');
        $courseHeaders = [
            'CURSO', 'CODIGO', 'BLOQUE TEC', 'NRC TEC',
            'BLOQUE TALLER', 'BLOQUE', 'NRC TALLER', 'FECHA',
        ];
        foreach ($courseHeaders as $index => $header) {
            $courses->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1).'1', $header);
        }
        $courseValues = [
            'BASE DE DATOS', '202620-PIAD-225', '', '11524', '', '', '',
            '17/08/2026 al 06/12/2026',
        ];
        foreach ($courseValues as $index => $value) {
            $courses->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1).'2', $value);
        }

        $schedules = $spreadsheet->createSheet();
        $schedules->setTitle('Horarios');
        $headers = ['CODIGO', 'MODALIDAD', 'NRC', 'DIA', 'DESDE', 'HASTA', 'TIPO', 'AMBIENTE'];
        foreach ($headers as $index => $header) {
            $schedules->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1).'1', $header);
        }
        $row = ['202620-PIAD-225', 'TEC', '11524', 'VIERNES', '09:00', '12:00', 'TEORIA', 'AULA 213'];
        foreach ($row as $index => $value) {
            $schedules->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1).'2', $value);
        }

        $path = tempnam(sys_get_temp_dir(), 'distribution-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        try {
            $upload = new UploadedFile(
                $path,
                'legacy-distribucion.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );
            $result = app(CourseDistributionImportService::class)->parse($upload);
        } finally {
            @unlink($path);
        }

        self::assertSame([], $result['errors'], implode("\n", $result['errors']));
        self::assertSame(
            'CLASS',
            $result['rows'][0]['modalities'][0]['schedules'][0]['block_type']
        );
        self::assertSame('2026-08-17', $result['rows'][0]['modalities'][0]['start_date']);
    }
}
