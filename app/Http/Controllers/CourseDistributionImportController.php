<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Cycle;
use App\Models\CourseModality;
use App\Models\TeachingGroup;
use App\Services\CourseDistributionImportService;
use App\Services\WorkloadDistributionImportService;
use App\Services\BlackboardIcsImportService;
use App\Services\BulkCurriculumImportService;
use App\Services\CurriculumImportService;
use App\Support\CurrentInstitution;
use App\Services\CalendarService;
use App\Services\GroupStarterCourseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class CourseDistributionImportController extends Controller
{
    public function create()
    {
        return view('distribution.create');
    }

    public function downloadTemplate()
    {
        $spreadsheet = new Spreadsheet();

        // La primera fila de esta hoja debe contener exactamente los encabezados
        // que CourseDistributionImportService::parse() reconoce.
        $courses = $spreadsheet->getActiveSheet();
        $courses->setTitle('Cursos');

        $headers = [
            'CURSO',
            'CODIGO',
            'BLOQUE TEC',
            'NRC TEC',
            'BLOQUE TALLER',
            'BLOQUE',
            'NRC TALLER',
            'FECHA TEC',
            'FECHA TALLER',
        ];

        foreach ($headers as $index => $header) {
            $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1);
            $courses->setCellValue($column.'1', $header);
        }

        $courses->getStyle('A1:I1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '385548']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '294437']],
            ],
        ]);
        $courses->getRowDimension(1)->setRowHeight(32);

        foreach (['A' => 38, 'B' => 25, 'C' => 20, 'D' => 16, 'E' => 20, 'F' => 18, 'G' => 16, 'H' => 30, 'I' => 30] as $column => $width) {
            $courses->getColumnDimension($column)->setWidth($width);
        }

        // Prepara filas vacías para completar sin incluir cursos ficticios.
        $courses->getStyle('A2:I101')->getNumberFormat()->setFormatCode('@');
        $courses->getStyle('A2:I101')->applyFromArray([
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'DCE5DF']],
            ],
        ]);
        $courses->freezePane('A2');
        $courses->setAutoFilter('A1:I101');
        $courses->getTabColor()->setRGB('385548');

        $schedules = $spreadsheet->createSheet();
        $schedules->setTitle('Horarios');
        $scheduleHeaders = ['CODIGO', 'MODALIDAD', 'NRC', 'DIA', 'DESDE', 'HASTA', 'TIPO', 'AMBIENTE', 'INTERVALO SEMANAS', 'BLOQUE HORARIO'];
        foreach ($scheduleHeaders as $index => $header) {
            $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1);
            $schedules->setCellValue($column.'1', $header);
        }
        $schedules->getStyle('A1:J1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '60796B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '385548']]],
        ]);
        $schedules->getRowDimension(1)->setRowHeight(30);
        foreach (['A' => 25, 'B' => 16, 'C' => 16, 'D' => 18, 'E' => 14, 'F' => 14, 'G' => 18, 'H' => 25, 'I' => 19, 'J' => 20] as $column => $width) {
            $schedules->getColumnDimension($column)->setWidth($width);
        }
        $schedules->getStyle('A2:J301')->getNumberFormat()->setFormatCode('@');
        $schedules->getStyle('A2:J301')->applyFromArray([
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'DCE5DF']]],
        ]);
        $schedules->freezePane('A2');
        $schedules->setAutoFilter('A1:J301');
        $schedules->getTabColor()->setRGB('789184');

        $guide = $spreadsheet->createSheet();
        $guide->setTitle('Instrucciones');
        $guide->mergeCells('A1:D1');
        $guide->setCellValue('A1', 'PLANTILLA PARA IMPORTAR CARGA LABORAL');
        $guide->getStyle('A1:D1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 14],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '385548']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $guide->getRowDimension(1)->setRowHeight(30);
        $guide->mergeCells('A2:D2');
        $guide->setCellValue('A2', 'Completa una fila por curso en la hoja Cursos. No escribas títulos encima de los encabezados ni cambies el nombre de la hoja.');
        $guide->getStyle('A2:D2')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $guide->getRowDimension(2)->setRowHeight(34);

        $guideHeaders = ['COLUMNA', 'OBLIGATORIO', 'QUÉ DEBES COLOCAR', 'EJEMPLO (NO IMPORTAR)'];
        foreach ($guideHeaders as $index => $header) {
            $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1);
            $guide->setCellValue($column.'4', $header);
        }
        $guide->getStyle('A4:D4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '60796B']],
            'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $instructions = [
            ['CURSO', 'Sí', 'Nombre oficial del curso.', 'Sistemas Operativos y Comunicación de Datos'],
            ['CODIGO', 'Sí', 'Código institucional que incluya año, ciclo y PIAD. Este dato permite reconocer el periodo.', '202620-PIAD-224'],
            ['BLOQUE TEC', 'Si tiene teoría', 'Código o identificador del bloque de teoría. Si se completa, se crea la modalidad TEC.', 'TEC-01'],
            ['NRC TEC', 'Si tiene teoría', 'NRC asignado a la oferta de teoría. Escríbelo como texto para conservar ceros iniciales.', '0011523'],
            ['BLOQUE TALLER', 'Si tiene taller', 'Código o identificador del bloque de taller/práctica. Al completarlo se activa la modalidad TALL.', 'TALL-01'],
            ['BLOQUE', 'Opcional si ya llenaste BLOQUE TALLER', 'Código alternativo del bloque TALL. Si lo completas, se utiliza este valor en lugar de BLOQUE TALLER.', 'TALL-01'],
            ['NRC TALLER', 'Si tiene taller', 'NRC asignado a la oferta de taller/práctica. Se admite también el encabezado antiguo NRC TALLE.', '0011524'],
            ['FECHA TEC', 'Si tiene teoría', 'Rango de inicio y fin exclusivo para la modalidad TEC, en formato día/mes/año.', '01/08/2026 al 15/12/2026'],
            ['FECHA TALLER', 'Si tiene taller', 'Rango de inicio y fin exclusivo para la modalidad TALL, en formato día/mes/año.', '15/08/2026 al 20/12/2026'],
        ];
        foreach ($instructions as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1);
                $guide->setCellValue($column.(5 + $rowIndex), $value);
            }
        }

        $guide->getStyle('A5:D13')->applyFromArray([
            'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E1E8E2']]],
        ]);
        foreach (range(5, 13) as $row) {
            $guide->getRowDimension($row)->setRowHeight(42);
        }
        foreach (['A' => 22, 'B' => 18, 'C' => 72, 'D' => 48] as $column => $width) {
            $guide->getColumnDimension($column)->setWidth($width);
        }

        $guide->mergeCells('A14:D14');
        $guide->setCellValue('A14', 'REGLAS IMPORTANTES');
        $guide->getStyle('A14:D14')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '385548']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EAF1EC']],
        ]);
        $rules = [
            '1. En la hoja Cursos coloca solamente datos reales. Los ejemplos de esta hoja son orientativos y no se importan.',
            '2. Si el curso tiene TEC y TALL, completa ambas parejas de NRC y bloques. Si solo tiene una modalidad, deja vacíos los campos de la otra.',
            '3. FECHA TEC y FECHA TALLER permiten rangos independientes. Los archivos antiguos con una sola FECHA siguen siendo compatibles y aplican ese rango común.',
            '4. La hoja Horarios usa el mismo CODIGO de Cursos y la modalidad TEC o TALL para asociar cada bloque.',
            '5. En Horarios registra una fila por cada día y bloque; si un bloque se repite lunes y miércoles, crea dos filas.',
            '6. INTERVALO SEMANAS es opcional; usa 1 para cada semana, 2 para cada dos semanas, etc. Si lo dejas vacío, se asume 1.',
            '7. No elimines ni renombres las columnas de Cursos u Horarios. Guarda el archivo como .xlsx antes de subirlo.',
        ];
        foreach ($rules as $index => $rule) {
            $row = 15 + $index;
            $guide->mergeCells("A{$row}:D{$row}");
            $guide->setCellValue("A{$row}", $rule);
            $guide->getStyle("A{$row}:D{$row}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
            $guide->getRowDimension($row)->setRowHeight($index === 3 ? 32 : 24);
        }
        $guide->mergeCells('A22:D22');
        $guide->setCellValue('A22', 'HOJA HORARIOS · BLOQUES SEMANALES');
        $guide->getStyle('A22:D22')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '385548']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EAF1EC']],
        ]);
        $guide->mergeCells('A23:D23');
        $guide->setCellValue('A23', 'Agrega una fila por cada día y bloque. El sistema relaciona el horario con el curso mediante CODIGO y MODALIDAD.');
        $guide->getStyle('A23:D23')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $guide->getRowDimension(23)->setRowHeight(30);

        $scheduleGuideHeaders = ['COLUMNA', 'OBLIGATORIO', 'QUÉ DEBES COLOCAR', 'EJEMPLO'];
        foreach ($scheduleGuideHeaders as $index => $header) {
            $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1);
            $guide->setCellValue($column.'25', $header);
        }
        $guide->getStyle('A25:D25')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '60796B']],
            'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $scheduleInstructions = [
            ['CODIGO', 'Sí', 'Debe ser idéntico al CODIGO de la hoja Cursos.', '202620-PIAD-224'],
            ['MODALIDAD', 'Sí', 'TEC para teoría o TALL para taller/práctica.', 'TEC'],
            ['NRC', 'No', 'NRC de esa modalidad. Si lo colocas, debe coincidir con Cursos.', '0011523'],
            ['DIA', 'Sí', 'Día de la semana. Puedes escribir LUNES, MARTES, MIÉRCOLES, etc.', 'LUNES'],
            ['DESDE', 'Sí', 'Hora de inicio en formato de 24 horas, HH:MM.', '09:00'],
            ['HASTA', 'Sí', 'Hora de fin, posterior a DESDE. Usa intervalos de 15 minutos.', '11:00'],
            ['TIPO', 'Sí', 'TEORIA para clases teóricas; TALLER, PRACTICA o LAB para laboratorio/taller.', 'TEORIA'],
            ['AMBIENTE', 'No', 'Aula, laboratorio o ambiente donde se dicta la clase.', 'LAB 105'],
            ['INTERVALO SEMANAS', 'No', 'Cada cuántas semanas se repite el bloque. Vacío = cada semana.', '2'],
            ['BLOQUE HORARIO', 'No', 'CLASE o ASINCRONICA. Vacío significa CLASE; la asincronía no genera sesiones.', 'ASINCRONICA'],
        ];
        foreach ($scheduleInstructions as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex + 1);
                $guide->setCellValue($column.(26 + $rowIndex), $value);
            }
            $guide->getRowDimension(26 + $rowIndex)->setRowHeight(34);
        }
        $guide->getStyle('A26:D35')->applyFromArray([
            'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E1E8E2']]],
        ]);
        $guide->mergeCells('A37:D37');
        $guide->setCellValue('A37', 'Ejemplo: si el curso PIAD-224 tiene clases lunes y miércoles de 09:00 a 11:00, registra dos filas en Horarios con el mismo CODIGO, MODALIDAD, NRC, horas, tipo y ambiente; solo cambia DIA.');
        $guide->getStyle('A37:D37')->getAlignment()->setWrapText(true);
        $guide->getRowDimension(35)->setRowHeight(38);

        $guide->freezePane('A5');
        $guide->getTabColor()->setRGB('789184');

        $spreadsheet->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'plantilla_carga_laboral.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0, no-cache, no-store, must-revalidate',
        ]);
    }

    public function preview(
        Request $request,
        CourseDistributionImportService $importer,
        WorkloadDistributionImportService $visualImporter,
        BlackboardIcsImportService $blackboard,
        BulkCurriculumImportService $curriculumImporter
    ) {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,pdf,png,jpg,jpeg,webp|max:25600',
            'blackboard_ics' => 'nullable|file|mimes:ics,txt|max:10240',
            'blackboard_screenshot' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:15360',
            'curriculum_pdfs' => 'nullable|array|max:30',
            'curriculum_pdfs.*' => 'file|mimes:pdf|max:20480',
        ], [
            'file.mimes' => 'Sube un Excel, PDF, PNG, JPG o WEBP.',
            'file.max' => 'La distribución no debe superar los 25 MB.',
            'blackboard_ics.mimes' => 'El calendario de Blackboard debe ser un archivo .ics.',
            'blackboard_ics.max' => 'El calendario no debe superar los 10 MB.',
            'blackboard_screenshot.mimes' => 'La captura de cursos debe ser JPG, PNG o WEBP.',
            'blackboard_screenshot.max' => 'La captura de cursos no debe superar los 15 MB.',
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        if (in_array($extension, ['xlsx', 'xls'], true)) {
            $data = $importer->parse($file);
            $data['source_kind'] = 'excel';
            $data['group_names'] = [];
        } else {
            $data = $visualImporter->analyze($file, $request->file('blackboard_screenshot'));
        }

        if ($request->hasFile('blackboard_screenshot')) {
            $data['blackboard_screenshot_filename'] = $request->file('blackboard_screenshot')->getClientOriginalName();
        }

        if (empty($data['has_complete_period'])) {
            throw ValidationException::withMessages([
                'file' => 'La distribución debe incluir el periodo y un rango de fechas válido.',
            ]);
        }

        $data['curriculum_imports'] = [];
        if ($request->hasFile('curriculum_pdfs')) {
            $data['curriculum_imports'] = $curriculumImporter->analyze(
                $request->file('curriculum_pdfs'),
                $data['rows']
            );
        }

        $data['blackboard_calendar'] = [];
        $data['calendar_warnings'] = [];

        if ($request->hasFile('blackboard_ics')) {
            $calendarText = file_get_contents($request->file('blackboard_ics')->getRealPath());
            if (!is_string($calendarText) || trim($calendarText) === '') {
                throw ValidationException::withMessages([
                    'blackboard_ics' => 'No se pudo leer el archivo de calendario.',
                ]);
            }

            $calendar = $blackboard->parse(
                $calendarText,
                $data['start_date'],
                $data['end_date'],
                app(CurrentInstitution::class)->get()->timezone ?? config('app.timezone', 'America/Lima')
            );

            $data['blackboard_calendar'] = $visualImporter->matchCalendarEvents($data, $calendar['events']);
            $data['calendar_warnings'] = $calendar['warnings'];
            $unmatchedEvents = collect($data['blackboard_calendar'])->whereIn('match_status', ['unmatched', 'ambiguous'])->count();
            if ($unmatchedEvents > 0) {
                $data['calendar_warnings'][] = "{$unmatchedEvents} eventos no pudieron asociarse de forma única a un curso/modalidad; revisa la vista previa antes de confirmar.";
            }
            $data['blackboard_filename'] = $request->file('blackboard_ics')->getClientOriginalName();
        }

        session(['distribution_import.preview' => $data]);

        return view('distribution.preview', ['data' => $data]);
    }

    public function confirm(
        Request $request,
        CalendarService $calendar,
        GroupStarterCourseService $starterCourses,
        CurriculumImportService $curricula
    ) {
        $data = session('distribution_import.preview');
        abort_unless(is_array($data) && !empty($data['rows']), 419, 'La vista previa expiró. Vuelve a subir el Excel.');

        if (!empty($data['errors'])) {
            return redirect()->route('distribution.create')->withErrors([
                'file' => 'El archivo contiene errores en cursos u horarios. Corrígelos en Excel y vuelve a importarlo.',
            ]);
        }

        $validated = $request->validate([
            'group_name' => 'nullable|string|max:100',
        ]);
        $defaultGroupName = trim((string) (
            $validated['group_name']
            ?? ($data['group_names'][0] ?? 'Grupo principal')
        ));
        if ($defaultGroupName === '') {
            $defaultGroupName = 'Grupo principal';
        }

        $professor = auth()->user()->professor;
        $calendarModalityIds = [];
        $scheduleBlocksImported = 0;
        $modalitiesWithExistingSchedules = 0;
        $groupNamesImported = [];
        $curriculumImportCount = 0;
        $curriculumImportWarnings = [];
        $curriculumByCourseCode = [];
        $userId = auth()->id();

        $cycle = DB::transaction(function () use (
            $data,
            $defaultGroupName,
            $professor,
            &$calendarModalityIds,
            &$scheduleBlocksImported,
            &$modalitiesWithExistingSchedules,
            &$groupNamesImported,
            &$curriculumImportCount,
            &$curriculumImportWarnings,
            &$curriculumByCourseCode,
            $userId,
            $curricula,
            $starterCourses
        ) {
            $cycle = Cycle::firstOrCreate(
                ['professor_id' => $professor->id, 'academic_year' => $data['academic_year'], 'cycle_code' => $data['cycle_code']],
                ['start_date' => $data['start_date'], 'end_date' => $data['end_date'], 'status' => 'active']
            );
            if ($cycle->start_date->gt($data['start_date'])) $cycle->update(['start_date' => $data['start_date']]);
            if ($cycle->end_date->lt($data['end_date'])) $cycle->update(['end_date' => $data['end_date']]);

            // Mantiene sincronizada la creación de grupos con la regla de no dejar
            // un ciclo sin grupos durante una eliminación concurrente.
            Cycle::query()->whereKey($cycle->id)->lockForUpdate()->firstOrFail();

            $groupsByName = [];

            foreach ($data['rows'] as $row) {
                $groupName = mb_strtoupper(trim((string) ($row['group_name'] ?? $defaultGroupName)));
                if ($groupName === '') $groupName = $defaultGroupName;
                $groupKey = mb_strtolower($groupName);

                if (!isset($groupsByName[$groupKey])) {
                    $groupsByName[$groupKey] = TeachingGroup::firstOrCreate(
                        ['cycle_id' => $cycle->id, 'professor_id' => $professor->id, 'name' => $groupName],
                        ['assigned_at' => now()->toDateString(), 'notes' => 'Creado mediante importación de distribución de carga y calendario.']
                    );
                }
                $group = $groupsByName[$groupKey];

                $course = Course::firstOrCreate(
                    ['professor_id' => $professor->id, 'code' => $row['code']],
                    ['name' => $row['name']]
                );
                if ($course->name !== $row['name']) $course->update(['name' => $row['name']]);

                $assignment = $group->assignments()->firstOrCreate(
                    ['course_id' => $course->id],
                    ['assigned_at' => now()->toDateString()]
                );

                $courseCode = (string) $row['code'];
                if (isset($curriculumByCourseCode[$courseCode])) {
                    $assignment->update(['curriculum_id' => $curriculumByCourseCode[$courseCode]->id]);
                } else {
                    $draft = collect($data['curriculum_imports'] ?? [])
                        ->first(fn ($item) =>
                            ($item['status'] ?? null) === 'matched'
                            && ($item['matched_course_code'] ?? null) === $courseCode
                        );

                    if ($draft) {
                        try {
                            $payloadPath = $draft['payload_path'] ?? null;
                            if (!$payloadPath || !Storage::disk('local')->exists($payloadPath)) {
                                throw new RuntimeException('No se encontró el resultado temporal de la malla.');
                            }

                            $payload = json_decode(Storage::disk('local')->get($payloadPath), true, 512, JSON_THROW_ON_ERROR);
                            if (!is_array($payload)) {
                                throw new RuntimeException('La malla temporal no tiene una estructura válida.');
                            }

                            $source = $draft['source'] ?? [];
                            if (!empty($source['text_path']) && Storage::disk('local')->exists($source['text_path'])) {
                                $source['text'] = Storage::disk('local')->get($source['text_path']);
                            }

                            $curriculum = $curricula->importPayload($assignment, $payload, $source, $userId);
                            $curriculumByCourseCode[$courseCode] = $curriculum;
                            $course->assignments()->update(['curriculum_id' => $curriculum->id]);
                            $curriculumImportCount++;
                        } catch (\Throwable $exception) {
                            report($exception);
                            $curriculumImportWarnings[] = 'No se pudo importar la malla '.$draft['filename'].' para '.$course->name.'. Puedes reintentarla desde el curso.';
                        }
                    }
                }

                foreach ($row['modalities'] as $item) {
                    $modality = CourseModality::firstOrNew([
                        'course_assignment_id' => $assignment->id,
                        'modality' => $item['type'],
                    ]);
                    $modality->fill([
                        'nrc' => $item['nrc'] ?: $modality->nrc,
                        'block_code' => $item['block_code'] ?: $modality->block_code,
                        'start_date' => $item['start_date'] ?: $modality->start_date?->toDateString(),
                        'end_date' => $item['end_date'] ?: $modality->end_date?->toDateString(),
                        'curriculum_start_week' => $modality->curriculum_start_week ?: 1,
                        'active' => true,
                        'period_label' => $data['academic_year'].'-'.$data['cycle_code'].'-'.$item['type'],
                    ]);
                    $modality->save();

                    $incomingSchedules = $item['schedules'] ?? [];
                    if ($incomingSchedules) {
                        // No reemplazar horarios ya configurados manualmente ni duplicar
                        // bloques si el mismo archivo se importa nuevamente.
                        if ($modality->schedules()->exists()) {
                            $modalitiesWithExistingSchedules++;
                        } else {
                            $weeklyMinutes = 0;
                            $hasSynchronousBlocks = false;
                            foreach ($incomingSchedules as $schedule) {
                                $blockType = $schedule['block_type'] ?? 'CLASS';
                                $isSynchronous = $blockType === 'CLASS';

                                $modality->schedules()->create([
                                    'day_of_week' => $schedule['day_of_week'],
                                    'start_time' => $schedule['start_time'],
                                    'end_time' => $schedule['end_time'],
                                    'classroom' => $isSynchronous ? ($schedule['classroom'] ?? null) : null,
                                    'block_type' => $blockType,
                                    'instruction_type' => $schedule['instruction_type'] ?? 'THEORY',
                                    'repeat_interval_weeks' => (int) ($schedule['repeat_interval_weeks'] ?? 1),
                                ]);

                                if ($isSynchronous) {
                                    $weeklyMinutes += max(
                                        0,
                                        (int) ((strtotime($schedule['end_time']) - strtotime($schedule['start_time'])) / 60)
                                    ) / max(1, (int) ($schedule['repeat_interval_weeks'] ?? 1));
                                    $hasSynchronousBlocks = true;
                                }

                                $scheduleBlocksImported++;
                            }

                            // total_hours represents synchronous teaching time only.
                            $modality->update(['total_hours' => round($weeklyMinutes / 60, 2)]);
                            if ($modality->start_date && $modality->end_date && $hasSynchronousBlocks) {
                                $calendarModalityIds[] = $modality->id;
                            }
                        }
                    }
                }
            }

            foreach ($groupsByName as $group) {
                // Los cursos importados cuentan como cursos iniciales.
                $starterCourses->ensure($group);
            }

            $groupNamesImported = array_values(array_map(
                fn ($group) => $group->name,
                $groupsByName
            ));

            return $cycle;
        });

        $calendarRebuilt = 0;
        $calendarWarnings = [];
        foreach (array_unique($calendarModalityIds) as $modalityId) {
            try {
                $modality = CourseModality::findOrFail($modalityId);

                if (!empty($data['blackboard_filename'])) {
                    $result = $calendar->rebuildFromBlackboardEvents(
                        $modality,
                        $data['blackboard_calendar'] ?? []
                    );

                    if ($result['scheduled'] > 0) {
                        $calendarRebuilt++;
                    } else {
                        $calendarWarnings[] = 'No hubo eventos Blackboard que coincidieran exactamente con los tramos síncronos de una modalidad. Se conservó su calendario anterior; revisa NRC y horas.';
                    }

                    if (($result['time_conflicts'] ?? 0) > 0) {
                        $calendarWarnings[] = 'Algunos eventos de Blackboard no coincidieron exactamente con los horarios importados y no se convirtieron en sesiones.';
                    }
                } else {
                    $calendar->rebuild($modality);
                    $calendarRebuilt++;
                }
            } catch (\Throwable $exception) {
                report($exception);
                $calendarWarnings[] = 'No se pudo calcular automáticamente el calendario de una modalidad. Revisa su horario y usa «Recalcular calendario».';
            }
        }

        session()->forget('distribution_import.preview');

        $message = 'Importación confirmada: ciclo, '.count($groupNamesImported).' grupos, cursos, NRC y fechas registrados.';
        if ($curriculumImportCount > 0) {
            $message .= " Se importaron {$curriculumImportCount} mallas curriculares automáticamente.";
        }
        $unmatchedCurricula = collect($data['curriculum_imports'] ?? [])
            ->whereNotIn('status', ['matched'])
            ->count();
        if ($unmatchedCurricula > 0) {
            $curriculumImportWarnings[] = "{$unmatchedCurricula} PDF no se asociaron a un curso de forma segura y quedaron sin importar.";
        }
        if ($scheduleBlocksImported > 0) {
            $message .= " También se importaron {$scheduleBlocksImported} bloques horarios.";
            if ($calendarRebuilt > 0) {
                $message .= " Se calcularon los calendarios de {$calendarRebuilt} modalidades.";
            } else {
                $message .= ' Las modalidades sin fechas completas quedan pendientes de cálculo de calendario.';
            }
        } elseif ($modalitiesWithExistingSchedules > 0) {
            $message .= " No se agregaron bloques nuevos porque las modalidades ya tenían horarios; se conservaron los de {$modalitiesWithExistingSchedules} modalidades.";
        } else {
            $message .= ' No se importaron bloques horarios; podrás configurarlos en cada modalidad.';
        }
        if ($scheduleBlocksImported > 0 && $modalitiesWithExistingSchedules > 0) {
            $message .= " También se conservaron los horarios manuales de {$modalitiesWithExistingSchedules} modalidades.";
        }

        $redirect = redirect()->route('cycles.show', $cycle)->with('success', $message);
        if ($calendarWarnings || $curriculumImportWarnings) {
            $redirect->with('warning', implode(' ', array_unique(array_merge($calendarWarnings, $curriculumImportWarnings))));
        }

        return $redirect;
    }
}