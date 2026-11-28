<?php

namespace App\Http\Controllers;

use App\Models\CourseModality;
use App\Services\CalendarService;
use App\Services\ExcelDocumentService;
use App\Services\WeeklyScheduleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class CourseModalityController extends Controller
{
    public function show(CourseModality $modality, ExcelDocumentService $excelDocuments)
    {
        $this->owned($modality);
        $modality->load(['assignment.course', 'assignment.group.cycle', 'schedules']);

        $enrollmentsCount = $modality->enrollments()->count();
        $sessionCount = $modality->sessions()->count();
        $scheduledSessionCount = $modality->sessions()->where('status', 'scheduled')->count();
        $documentCount = $modality->documents()->count();
        $hasCurriculumTopics = $excelDocuments->hasCurriculumTopics($modality);

        $hasCourseDates = $modality->start_date !== null && $modality->end_date !== null;
        $allSchedules = $modality->schedules
            ->sortBy(fn ($schedule) => sprintf('%d|%s', $schedule->day_of_week, $schedule->start_time))
            ->values();
        $classSchedules = $allSchedules->where('block_type', 'CLASS')->values();
        $asyncSchedules = $allSchedules->where('block_type', 'ASYNC')->values();
        $hasAnySchedule = $classSchedules->isNotEmpty();
        $hasClassSchedule = $hasAnySchedule;
        $schedulesByDay = $allSchedules->groupBy('day_of_week');
        $weeklyMinutes = $classSchedules->sum(
            fn ($schedule) => $schedule->duration_minutes / max(1, (int) ($schedule->repeat_interval_weeks ?? 1))
        );
        $asyncWeeklyMinutes = $asyncSchedules->sum(
            fn ($schedule) => $schedule->duration_minutes / max(1, (int) ($schedule->repeat_interval_weeks ?? 1))
        );
        $weeklyHoursCalculated = round($weeklyMinutes / 60, 2);
        $asyncWeeklyHoursCalculated = round($asyncWeeklyMinutes / 60, 2);
        $sessionsWithContentCount = $modality->sessions()
            ->where('status', 'scheduled')
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->whereNotNull('topic')->where('topic', '<>', '');
                })->orWhere(function ($q) {
                    $q->whereNotNull('objective')->where('objective', '<>', '');
                })->orWhere(function ($q) {
                    $q->whereNotNull('activities')->where('activities', '<>', '');
                })->orWhere(function ($q) {
                    $q->whereNotNull('evidence')->where('evidence', '<>', '');
                });
            })
            ->count();
        $calendarStatus = $hasCourseDates && $hasAnySchedule && $scheduledSessionCount > 0
            ? 'complete'
            : (($hasCourseDates || $hasAnySchedule) ? 'partial' : 'pending');
        $studentsStatus = $enrollmentsCount > 0 ? 'complete' : 'pending';
        $documentsStatus = $documentCount > 0 ? 'complete' : 'pending';
        $sessionsStatus = $scheduledSessionCount === 0
            ? 'pending'
            : ($sessionsWithContentCount >= $scheduledSessionCount ? 'complete' : 'partial');

        $sessions = $modality->sessions()
            ->orderBy('session_date')
            ->orderBy('session_number')
            ->paginate(25, ['*'], 'sessions_page')
            ->withQueryString();

        $documents = $modality->documents()
            ->latest()
            ->paginate(10, ['*'], 'documents_page')
            ->withQueryString();

        return view('modalities.show', compact(
            'modality',
            'schedulesByDay',
            'weeklyHoursCalculated',
            'asyncWeeklyHoursCalculated',
            'asyncSchedules',
            'enrollmentsCount',
            'sessionCount',
            'scheduledSessionCount',
            'documentCount',
            'hasCurriculumTopics',
            'calendarStatus',
            'hasCourseDates',
            'studentsStatus',
            'documentsStatus',
            'sessionsStatus',
            'hasClassSchedule',
            'hasAnySchedule',
            'sessionsWithContentCount',
            'sessions',
            'documents'
        ));
    }

    public function update(Request $request, CourseModality $modality, CalendarService $calendar)
    {
        $this->owned($modality);

        $data = $request->validate([
            'nrc' => 'nullable|string|max:30',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'schedules_present' => 'nullable|in:1',
            'schedules' => 'nullable|array',
            'schedules.*.days' => 'nullable|array',
            'schedules.*.days.*' => 'integer|min:1|max:7',
            'schedules.*.day_of_week' => 'nullable|integer|min:1|max:7',
            'schedules.*.start_time' => 'nullable|date_format:H:i',
            'schedules.*.end_time' => 'nullable|date_format:H:i',
            'schedules.*.block_type' => 'nullable|in:CLASS,ASYNC',
            'schedules.*.classroom' => 'nullable|string|max:100',
            'schedules.*.instruction_type' => 'nullable|in:THEORY,LAB',
            'schedules.*.repeat_interval_weeks' => 'nullable|integer|min:1|max:52',
            // Compatibilidad temporal con el formulario anterior.
            'days' => 'nullable|array',
            'days.*' => 'integer|min:1|max:7',
            'start_time' => 'nullable|date_format:H:i',
            'end_time' => 'nullable|date_format:H:i',
            'classroom' => 'nullable|string|max:100',
        ]);

        $scheduleSummary = app(WeeklyScheduleService::class)->normalize(
            $request->has('schedules_present')
                ? ($data['schedules'] ?? [])
                : collect($data['days'] ?? [])->map(fn ($day) => [
                    'days' => [(int) $day],
                    'start_time' => $data['start_time'] ?? null,
                    'end_time' => $data['end_time'] ?? null,
                    'classroom' => $data['classroom'] ?? null,
                    'instruction_type' => 'THEORY',
                    'repeat_interval_weeks' => 1,
                    'block_type' => 'CLASS',
                ])->all()
        );
        $normalizedSchedules = $scheduleSummary['schedules'];
        $weeklyHours = $scheduleSummary['class_hours'];
        $asyncWeeklyHours = $scheduleSummary['async_hours'];
        $hasClassSchedules = collect($normalizedSchedules)->contains(
            fn ($schedule) => $schedule['block_type'] === 'CLASS'
        );

        DB::transaction(function () use ($modality, $data, $normalizedSchedules, $weeklyHours) {
            $modality->update([
                'nrc' => $data['nrc'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'total_hours' => $weeklyHours,
                'curriculum_start_week' => 1,
            ]);

            // Persist both synchronous class blocks and asynchronous periods.
            // CalendarService deliberately reads only CLASS blocks.
            $modality->schedules()->delete();
            foreach ($normalizedSchedules as $schedule) {
                $modality->schedules()->create($schedule);
            }
        });

        $calendarMessage = 'Datos guardados. Horas síncronas: '.number_format($weeklyHours, 2)
            .' h/semana. Horas asincrónicas (no generan sesiones): '.number_format($asyncWeeklyHours, 2).' h/semana.';

        if ($modality->start_date && $modality->end_date && $hasClassSchedules) {
            $result = $calendar->rebuild($modality);
            $calendarMessage .= " Se programaron {$result['scheduled']} días reales de clase. Los Excel anteriores quedaron marcados para regeneración.";
        } else {
            $reason = $asyncWeeklyHours > 0
                ? 'La modalidad quedó sin clases síncronas calculables. Las horas asincrónicas se conservan y no generan sesiones.'
                : 'La modalidad necesita un rango de fechas y al menos un bloque síncrono. Las sesiones anteriores se conservan como canceladas.';
            $cancelled = $calendar->clearScheduledClasses($modality, $reason);

            if ($asyncWeeklyHours > 0) {
                $calendarMessage .= ' Se conservaron las horas asincrónicas. No se generarán planes hasta configurar clases síncronas.';
            } else {
                $calendarMessage .= ' Completa el rango de fechas y agrega al menos un bloque de clase para generar las sesiones.';
            }

            if ($cancelled > 0) {
                $calendarMessage .= " Se marcaron {$cancelled} sesiones anteriores como canceladas y los Excel existentes como desactualizados.";
            }
        }

        return redirect()->route('modalities.show', $modality)->with('success', $calendarMessage);
    }

    public function rebuild(CourseModality $modality, CalendarService $calendar)
    {
        $this->owned($modality);
        $result = $calendar->rebuild($modality);

        $message = "Calendario actualizado: {$result['scheduled']} clases síncronas; {$result['class_hours_in_range']} horas programadas en el rango. Las horas asincrónicas no generan sesiones.";
        if ($result['weekly_hours_difference'] !== null && abs($result['weekly_hours_difference']) > 0.01) {
            $message .= " La carga semanal calculada es {$result['weekly_hours_from_schedule']} h y la declarada es {$result['declared_weekly_hours']} h; revisa la diferencia.";
        }

        return redirect()->route('modalities.show', $modality)->with('success', $message);
    }

    private function owned(CourseModality $modality): void
    {
        abort_unless($modality->active, 404);
        abort_unless(
            $modality->assignment()
                ->whereHas('group', fn ($query) => $query->where('professor_id', auth()->user()->professor->id))
                ->exists(),
            404
        );
    }
}
