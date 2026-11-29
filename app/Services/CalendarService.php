<?php
namespace App\Services;

use App\Models\CourseModality;
use App\Models\ClassSession;
use App\Models\GeneratedDocument;
use Carbon\CarbonPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CalendarService
{
    public function rebuild(CourseModality $modality): array
    {
        if (!$modality->active) {
            throw ValidationException::withMessages(['modality' => 'No se puede generar un calendario para una modalidad desactivada.']);
        }

        if (!$modality->start_date || !$modality->end_date || $modality->end_date->lt($modality->start_date)) {
            throw ValidationException::withMessages(['start_date' => 'Indique un inicio y fin válidos para la modalidad.']);
        }
        $schedules = $modality->schedules()->where('block_type', 'CLASS')->orderBy('day_of_week')->orderBy('start_time')->get();
        if ($schedules->isEmpty()) {
            throw ValidationException::withMessages(['schedule' => 'Agregue al menos un horario de clase antes de calcular las sesiones.']);
        }
        $assignment = $modality->assignment()->with(['group','curriculum.weeks.task.operations','curriculum.weeks.contentItems'])->firstOrFail();
        $curriculum = $assignment->curriculum;
        $courseStart = $modality->start_date->copy();
        $courseWeekAnchor = $courseStart->copy()->startOfWeek(\Carbon\Carbon::MONDAY);

        $candidates = [];
        foreach ($schedules as $schedule) {
            $repeatEveryWeeks = max(1, (int) ($schedule->repeat_interval_weeks ?? 1));
            $firstOccurrence = $modality->start_date->copy();
            while ((int) $firstOccurrence->dayOfWeekIso !== (int) $schedule->day_of_week) {
                $firstOccurrence->addDay();
            }

            foreach (CarbonPeriod::create($modality->start_date, $modality->end_date) as $day) {
                if ((int) $day->dayOfWeekIso !== (int) $schedule->day_of_week) continue;

                $weeksSinceFirstOccurrence = intdiv($firstOccurrence->diffInDays($day), 7);
                if ($weeksSinceFirstOccurrence % $repeatEveryWeeks !== 0) continue;

                $key = $day->toDateString();
                $duration = max(0, (int) ((strtotime($schedule->end_time) - strtotime($schedule->start_time)) / 60));
                $candidates[] = ['schedule' => $schedule, 'date' => $key, 'duration' => $duration];
            }
        }

        // One curriculum session and one lesson plan per real class date.
        // If synchronous blocks are split by asynchronous time on the same
        // day, combine only those synchronous minutes into a single session.
        $scheduled = [];
        $usedMinutes = 0;
        $counter = 0;

        foreach ($this->aggregateDailyBlocks($candidates) as $dailyBlock) {
            $counter++;
            $day = \Carbon\Carbon::parse($dailyBlock['date']);
            $sessionWeekStart = $day->copy()->startOfWeek(\Carbon\Carbon::MONDAY);
            $weekOffsetDays = (int) $courseWeekAnchor->diffInDays($sessionWeekStart, false);
            $curriculumWeekNumber = max(1, 1 + intdiv(max(0, $weekOffsetDays), 7));
            $curriculumWeek = $curriculum?->weeks->firstWhere('week_number', $curriculumWeekNumber);

            $scheduled[] = $dailyBlock + [
                'number' => $counter,
                'curriculum_week' => $curriculumWeek,
                'curriculum_week_number' => $curriculumWeekNumber,
            ];
            $usedMinutes += $dailyBlock['duration'];
        }

        $weeklyMinutes = 0;
        foreach ($schedules as $weeklySchedule) {
            $duration = max(0, (int) ((strtotime($weeklySchedule->end_time) - strtotime($weeklySchedule->start_time)) / 60));
            $weeklyMinutes += $duration / max(1, (int) ($weeklySchedule->repeat_interval_weeks ?? 1));
        }
        $weeklyHours = round($weeklyMinutes / 60, 2);
        $weeklyDifference = $modality->total_hours !== null ? round((float) $modality->total_hours - $weeklyHours, 2) : null;
        $activeKeys = [];
        DB::transaction(function () use ($modality, $scheduled, $curriculum, &$activeKeys) {
            // Evita un SELECT por cada sesión: se leen una vez y se reutilizan.
            // Se conserva Eloquent::save() para que AuditObserver siga registrando los cambios.
            $existingSessions = ClassSession::query()
                ->where('course_modality_id', $modality->id)
                ->lockForUpdate()
                ->get()
                ->groupBy(fn ($session) => $session->session_date->toDateString());

            foreach ($scheduled as $row) {
                $key = $row['schedule']->id.'|'.$row['date'];
                $activeKeys[$key] = true;
                $sessionsForDate = $existingSessions->get($row['date'], collect());
                $session = $sessionsForDate->firstWhere('modality_schedule_id', $row['schedule']->id)
                    ?? $sessionsForDate->first(fn ($existing) =>
                        $existing->content_origin === 'manual'
                        && $existing->status !== 'cancelled'
                        && (filled($existing->topic) || filled($existing->objective) || filled($existing->activities) || filled($existing->evidence))
                    )
                    ?? $sessionsForDate->first(fn ($existing) => $existing->status !== 'cancelled')
                    ?? $sessionsForDate->first();

                if (!$session) {
                    $session = new ClassSession([
                        'course_modality_id' => $modality->id,
                        'modality_schedule_id' => $row['schedule']->id,
                        'session_date' => $row['date'],
                    ]);
                }
                $week = $row['curriculum_week'];
                $task = $week?->task;
                $operations = $task?->operations ?? collect();
                $sourceItems = $week?->contentItems ?? collect();
                $approvedSuggestions = $sourceItems->where('source_kind', 'AI_SUGGESTION')->where('approved', true)->filter(function ($item) use ($modality) {
                    $target = $item->metadata['target_modality'] ?? 'BOTH';
                    return $target === 'BOTH' || $target === $modality->modality;
                });
                $planPrefix = $modality->modality === 'TEC' ? 'TEC' : 'TALL';
                $planTopic = $approvedSuggestions->firstWhere('category', $planPrefix.'_TOPIC')?->content;
                $planObjective = $approvedSuggestions->firstWhere('category', $planPrefix.'_OBJECTIVE')?->content;
                $sourceTopic = trim((string) ($week?->source_topic ?? ''));
                $topic = $week?->is_evaluation
                    ? 'Evaluación curricular'
                    : ($planTopic ?: ($sourceTopic ?: ($task?->title ?: null)));
                $activityLines = [];
                if ($week) {
                    $activityLines[] = 'SEMANA DEL CURSO '.$week->week_number.($week->source_week_number ? ' (SEMANA ORIGINAL MALLA '.$week->source_week_number.')' : '');
                    $activityLines[] = 'Horas malla T/P/V: '.($week->hours_theory ?? '—').' / '.($week->hours_practice ?? '—').' / '.($week->hours_virtual ?? '—');
                }
                if ($task) $activityLines[] = $task->task_code.': '.$task->title;
                if ($sourceTopic !== '') $activityLines[] = 'TEMA OFICIAL HOJA DE PROGRAMACIÓN: '.$sourceTopic;
                if ($planTopic) $activityLines[] = 'TEMA '.$planPrefix.': '.$planTopic;
                if ($planObjective) $activityLines[] = 'OBJETIVO '.$planPrefix.': '.$planObjective;
                if ($operations->isNotEmpty()) {
                    $activityLines[] = 'OPERACIONES:';
                    foreach ($operations as $operation) $activityLines[] = $operation->operation_code.' - '.$operation->description;
                }
                foreach (['TECHNOLOGICAL'=>'CONOCIMIENTOS TECNOLÓGICOS','COMPLEMENTARY'=>'CONOCIMIENTOS COMPLEMENTARIOS'] as $category => $label) {
                    $items = $sourceItems->where('category', $category);
                    if ($items->isNotEmpty()) {
                        $activityLines[] = $label.':';
                        foreach ($items as $item) $activityLines[] = '• '.$item->content;
                    }
                }
                foreach ([$planPrefix.'_ACTIVITY'=>'ACTIVIDADES '.$planPrefix,$planPrefix.'_EXERCISE'=>'EJERCICIOS '.$planPrefix,$planPrefix.'_MATERIAL'=>'MATERIALES '.$planPrefix,$planPrefix.'_EVIDENCE'=>'EVIDENCIAS '.$planPrefix] as $category => $label) {
                    $items = $approvedSuggestions->where('category', $category);
                    if ($items->isNotEmpty()) {
                        $activityLines[] = $label.':';
                        foreach ($items as $item) $activityLines[] = '• '.$item->content;
                    }
                }
                foreach (['EXERCISE'=>'EJERCICIOS PROPUESTOS (APROBADOS)','MATERIAL'=>'MATERIALES PROPUESTOS (APROBADOS)','EVIDENCE'=>'EVIDENCIAS PROPUESTAS (APROBADAS)'] as $category => $label) {
                    $items = $approvedSuggestions->where('category', $category);
                    if ($items->isNotEmpty()) {
                        $activityLines[] = $label.':';
                        foreach ($items as $item) $activityLines[] = '• '.$item->content;
                    }
                }
                $blockRanges = $row['blocks']
                    ->map(fn ($schedule) => substr($schedule->start_time, 0, 5).'–'.substr($schedule->end_time, 0, 5))
                    ->all();
                $dailyScheduleNote = count($blockRanges) > 1
                    ? 'Tramos síncronos del día: '.implode(' + ', $blockRanges).'. Se excluyen las horas asincrónicas.'
                    : null;

                $session->fill([
                    'modality_schedule_id' => $row['schedule']->id,
                    'session_number' => $row['number'],
                    'duration_minutes' => $row['duration'],
                    'status' => 'scheduled',
                    'system_note' => $dailyScheduleNote,
                    'source_metadata' => null,
                    'curriculum_week_id' => $week?->id,
                    'curriculum_week_number' => $row['curriculum_week_number'],
                ]);
                $hasManualContent = $session->exists && $session->content_origin === 'manual'
                    && (filled($session->topic) || filled($session->objective) || filled($session->activities) || filled($session->evidence));
                if (!$hasManualContent && $week) {
                    $session->topic = $topic ?: $session->topic;
                    $session->objective = $planObjective ?: ($curriculum?->general_objective ?: $session->objective);
                    $session->activities = $activityLines ? implode("\n", $activityLines) : $session->activities;
                    $session->evidence = $approvedSuggestions->whereIn('category', ['EVIDENCE', $planPrefix.'_EVIDENCE'])->isNotEmpty()
                        ? $approvedSuggestions->whereIn('category', ['EVIDENCE', $planPrefix.'_EVIDENCE'])->pluck('content')->implode("\n")
                        : ($session->evidence ?: null);
                    $session->content_origin = 'curriculum';
                }
                $session->save();
            }
            foreach ($existingSessions->flatten(1) as $session) {
                $key = ($session->modality_schedule_id ?? 0).'|'.$session->session_date->toDateString();
                if (!isset($activeKeys[$key]) && $session->status !== 'cancelled') {
                    $session->update(['status' => 'cancelled', 'system_note' => 'Fuera del calendario recalculado; contenido conservado.']);
                }
            }
            foreach (GeneratedDocument::where('course_modality_id', $modality->id)->get() as $document) {
                $meta = $document->metadata ?? [];
                $meta['stale'] = true;
                $meta['stale_reason'] = 'El calendario de la modalidad fue recalculado después de generar este Excel.';
                $document->update(['metadata' => $meta]);
            }
        });

        return [
            'scheduled' => count($scheduled),
            'class_hours_in_range' => round($usedMinutes / 60, 2),
            'weekly_hours_from_schedule' => $weeklyHours,
            'declared_weekly_hours' => $modality->total_hours !== null ? (float) $modality->total_hours : null,
            'weekly_hours_difference' => $weeklyDifference,
            'curriculum_weeks_mapped' => $curriculum ? $curriculum->weeks->count() : 0,
        ];
    }

    /**
     * Rebuild a modality from real Blackboard event occurrences.
     * The workload distribution still defines which time segments are
     * synchronous; only exact CLASS segment matches may create a session.
     */
    /**
     * Pure schedule matching step used by Blackboard imports and its tests.
     * The caller must load the modality's assignment (course/group) and schedules.
     */
    public function blackboardCandidates(CourseModality $modality, array $events): array
    {
                $assignment = $modality->assignment;
                $course = $assignment->course;
                $groupName = mb_strtoupper(trim((string) $assignment->group->name));
                $courseCode = mb_strtoupper(trim((string) $course->code));
        
                $schedules = $modality->schedules
                    ->where('block_type', 'CLASS')
                    ->values();
        
                $candidates = [];
                $ignoredAsync = 0;
                $ignoredUnmatched = 0;
                $timeConflicts = 0;
        
                foreach ($events as $event) {
                    if (($event['match_status'] ?? null) !== 'matched') {
                        $ignoredUnmatched++;
                        continue;
                    }
        
                    if (
                        mb_strtoupper(trim((string) ($event['matched_group'] ?? ''))) !== $groupName
                        || mb_strtoupper(trim((string) ($event['matched_course_code'] ?? ''))) !== $courseCode
                        || strtoupper((string) ($event['matched_modality'] ?? '')) !== $modality->modality
                    ) {
                        continue;
                    }
        
                    if (($event['is_async'] ?? false) || ($event['matched_block_type'] ?? null) === 'ASYNC') {
                        $ignoredAsync++;
                        continue;
                    }
        
                    if (!empty($event['all_day']) || empty($event['start_time']) || empty($event['end_time'])) {
                        $timeConflicts++;
                        continue;
                    }
        
                    $schedule = $schedules->first(fn ($item) =>
                        (int) $item->day_of_week === (int) ($event['day_of_week'] ?? 0)
                        && substr((string) $item->start_time, 0, 5) === $event['start_time']
                        && substr((string) $item->end_time, 0, 5) === $event['end_time']
                    );
        
                    if (!$schedule) {
                        $timeConflicts++;
                        continue;
                    }
        
                    $date = (string) ($event['date'] ?? '');
                    if (
                        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
                        || $date < $modality->start_date->toDateString()
                        || $date > $modality->end_date->toDateString()
                    ) {
                        $timeConflicts++;
                        continue;
                    }
        
                    $duration = max(0, (int) ((strtotime($event['end_time']) - strtotime($event['start_time'])) / 60));
                    if ($duration === 0) {
                        $timeConflicts++;
                        continue;
                    }
        
                    $candidates[] = [
                        'schedule' => $schedule,
                        'date' => $date,
                        'duration' => $duration,
                        'event' => [
                            'uid' => $event['uid'] ?? null,
                            'source_event_number' => $event['source_event_number'] ?? null,
                            'summary' => $event['summary'] ?? null,
                            'start_at' => $event['start_at'] ?? null,
                            'end_at' => $event['end_at'] ?? null,
                            'timezone' => $event['timezone'] ?? null,
                            'recurrence' => $event['recurrence'] ?? [],
                        ],
                    ];
                }
        
        
        return [
            'candidates' => $candidates,
            'ignored_async' => $ignoredAsync,
            'ignored_unmatched' => $ignoredUnmatched,
            'time_conflicts' => $timeConflicts,
        ];
    }

    public function rebuildFromBlackboardEvents(CourseModality $modality, array $events): array
    {
        if (!$modality->active || !$modality->start_date || !$modality->end_date) {
            throw ValidationException::withMessages([
                'modality' => 'La modalidad necesita estar activa y tener un rango de fechas válido.',
            ]);
        }

        $modality->loadMissing(['assignment.course', 'assignment.group', 'schedules']);
        $assignment = $modality->assignment()->with([
            'group',
            'curriculum.weeks.task.operations',
            'curriculum.weeks.contentItems',
        ])->firstOrFail();
        $matchSummary = $this->blackboardCandidates($modality, $events);
        $candidates = $matchSummary['candidates'];
        $ignoredAsync = $matchSummary['ignored_async'];
        $ignoredUnmatched = $matchSummary['ignored_unmatched'];
        $timeConflicts = $matchSummary['time_conflicts'];

        if (!$candidates) {
            // No destructive change when the feed cannot be matched. Keep the
            // previous calendar until the tutor supplies a recognizable export.
            return [
                'scheduled' => 0,
                'class_hours_in_range' => 0,
                'ignored_async' => $ignoredAsync,
                'ignored_unmatched' => $ignoredUnmatched,
                'time_conflicts' => $timeConflicts,
                'cancelled' => 0,
                'preserved_previous_calendar' => true,
            ];
        }

        // Reuse the existing curriculum-to-session population logic, then
        // reconcile its provisional weekly dates with the real ICS dates.
        $this->rebuild($modality);

        $dailyBlocks = $this->aggregateDailyBlocks($candidates);
        $curriculum = $assignment->curriculum;
        $courseWeekAnchor = $modality->start_date->copy()->startOfWeek(Carbon::MONDAY);
        $activeDates = [];
        $usedMinutes = 0;

        DB::transaction(function () use (
            $modality,
            $dailyBlocks,
            $curriculum,
            $courseWeekAnchor,
            &$activeDates,
            &$usedMinutes
        ): void {
            $existingSessions = ClassSession::query()
                ->where('course_modality_id', $modality->id)
                ->lockForUpdate()
                ->get()
                ->groupBy(fn ($session) => $session->session_date->toDateString());

            foreach ($dailyBlocks as $number => $row) {
                $date = $row['date'];
                $activeDates[$date] = true;
                $sessionsForDate = $existingSessions->get($date, collect());
                $session = $sessionsForDate->firstWhere('modality_schedule_id', $row['schedule']->id)
                    ?? $sessionsForDate->first(fn ($existing) =>
                        $existing->content_origin === 'manual'
                        && $existing->status !== 'cancelled'
                        && (filled($existing->topic) || filled($existing->objective) || filled($existing->activities) || filled($existing->evidence))
                    )
                    ?? $sessionsForDate->first(fn ($existing) => $existing->status !== 'cancelled')
                    ?? $sessionsForDate->first();

                if (!$session) {
                    $session = new ClassSession([
                        'course_modality_id' => $modality->id,
                        'modality_schedule_id' => $row['schedule']->id,
                        'session_date' => $date,
                    ]);
                }

                $day = Carbon::parse($date);
                $sessionWeekStart = $day->copy()->startOfWeek(Carbon::MONDAY);
                $weekOffsetDays = (int) $courseWeekAnchor->diffInDays($sessionWeekStart, false);
                $weekNumber = max(1, 1 + intdiv(max(0, $weekOffsetDays), 7));
                $week = $curriculum?->weeks->firstWhere('week_number', $weekNumber);
                $hasManualContent = $session->exists && $session->content_origin === 'manual'
                    && (filled($session->topic) || filled($session->objective) || filled($session->activities) || filled($session->evidence));

                $ranges = $row['blocks']
                    ->map(fn ($schedule) => substr($schedule->start_time, 0, 5).'–'.substr($schedule->end_time, 0, 5))
                    ->all();

                $session->fill([
                    'modality_schedule_id' => $row['schedule']->id,
                    'session_date' => $date,
                    'session_number' => $number + 1,
                    'duration_minutes' => $row['duration'],
                    'status' => 'scheduled',
                    'system_note' => 'Fecha importada desde Blackboard. Tramos síncronos: '.implode(' + ', $ranges).'.',
                    'source_metadata' => [
                        'source' => 'blackboard_ics',
                        'imported_at' => now()->toIso8601String(),
                        'events' => $row['source_events'] ?? [],
                    ],
                    'curriculum_week_id' => $week?->id,
                    'curriculum_week_number' => $weekNumber,
                ]);

                if (!$hasManualContent && $week) {
                    $task = $week->task;
                    $sourceTopic = trim((string) ($week->source_topic ?? ''));
                    $session->topic = $week->is_evaluation
                        ? 'Evaluación curricular'
                        : ($sourceTopic ?: ($task?->title ?: $session->topic));
                    $session->objective = $curriculum?->general_objective ?: $session->objective;

                    $activityLines = [
                        'SEMANA DEL CURSO '.$week->week_number,
                        'Horas malla T/P/V: '.($week->hours_theory ?? '—').' / '.($week->hours_practice ?? '—').' / '.($week->hours_virtual ?? '—'),
                    ];
                    if ($task) $activityLines[] = $task->task_code.': '.$task->title;
                    if ($sourceTopic !== '') $activityLines[] = 'TEMA OFICIAL HOJA DE PROGRAMACIÓN: '.$sourceTopic;

                    $knowledge = $week->contentItems
                        ->whereIn('category', ['TECHNOLOGICAL', 'COMPLEMENTARY'])
                        ->where('approved', true)
                        ->pluck('content');

                    foreach ($knowledge as $item) {
                        $activityLines[] = '• '.$item;
                    }

                    if ($activityLines) {
                        $session->activities = implode("\n", $activityLines);
                    }
                    $session->content_origin = 'curriculum';
                }

                $session->save();
                $usedMinutes += $row['duration'];
            }

            foreach ($existingSessions->flatten(1) as $session) {
                $date = $session->session_date->toDateString();
                if (!isset($activeDates[$date]) && $session->status !== 'cancelled') {
                    $session->update([
                        'status' => 'cancelled',
                        'system_note' => 'Evento ya no aparece en el calendario Blackboard; contenido conservado.',
                    ]);
                }
            }

            foreach (GeneratedDocument::query()->where('course_modality_id', $modality->id)->get() as $document) {
                $metadata = $document->metadata ?? [];
                $metadata['stale'] = true;
                $metadata['stale_reason'] = 'El calendario real de Blackboard fue actualizado después de generar este Excel.';
                $document->update(['metadata' => $metadata]);
            }
        });

        return [
            'scheduled' => count($dailyBlocks),
            'class_hours_in_range' => round($usedMinutes / 60, 2),
            'ignored_async' => $ignoredAsync,
            'ignored_unmatched' => $ignoredUnmatched,
            'time_conflicts' => $timeConflicts,
            'cancelled' => 0,
        ];
    }

    /**
     * Clear previously generated class dates when a modality no longer has a
     * complete range or synchronous schedule. History is retained as cancelled
     * and generated workbooks are marked stale.
     */
    public function clearScheduledClasses(CourseModality $modality, string $reason): int
    {
        if (!$modality->active) {
            throw ValidationException::withMessages([
                'modality' => 'No se puede modificar el calendario de una modalidad desactivada.',
            ]);
        }

        return DB::transaction(function () use ($modality, $reason): int {
            $sessions = ClassSession::query()
                ->where('course_modality_id', $modality->id)
                ->whereNotIn('status', ['cancelled'])
                ->lockForUpdate()
                ->get();

            foreach ($sessions as $session) {
                $session->update([
                    'status' => 'cancelled',
                    'system_note' => $reason,
                ]);
            }

            foreach (GeneratedDocument::query()
                ->where('course_modality_id', $modality->id)
                ->get() as $document) {
                $metadata = $document->metadata ?? [];
                $metadata['stale'] = true;
                $metadata['stale_reason'] = $reason;
                $document->update(['metadata' => $metadata]);
            }

            return $sessions->count();
        });
    }

    /**
     * Combine synchronous time segments that occur on the same real class day.
     * Asynchronous blocks are excluded before calling this method.
     *
     * @param array<int, array{schedule: mixed, date: string, duration: int}> $candidates
     * @return array<int, array{schedule: mixed, blocks: \\Illuminate\\Support\\Collection, date: string, duration: int}>
     */
    public function aggregateDailyBlocks(array $candidates): array
    {
        return collect($candidates)
            ->groupBy('date')
            ->sortKeys()
            ->map(function ($blocks, string $date): array {
                $blocks = $blocks->sortBy(fn ($row) => $row['schedule']->start_time)->values();

                return [
                    'schedule' => $blocks->first()['schedule'],
                    'blocks' => $blocks->pluck('schedule')->values(),
                    'date' => $date,
                    'duration' => (int) $blocks->sum('duration'),
                    'source_events' => $blocks
                        ->pluck('event')
                        ->filter()
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }
}
