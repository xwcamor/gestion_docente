<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class WeeklyScheduleService
{
    private const DAYS = [
        1 => 'lunes',
        2 => 'martes',
        3 => 'miércoles',
        4 => 'jueves',
        5 => 'viernes',
        6 => 'sábado',
        7 => 'domingo',
    ];

    /**
     * Normalize editable weekly blocks and keep synchronous time separate
     * from asynchronous learning time.
     *
     * @return array{ schedules: array<int, array<string, mixed>>, class_minutes: int, async_minutes: int, class_hours: float, async_hours: float }
     */
    public function normalize(array $rows): array
    {
        $normalized = [];

        foreach ($rows as $index => $row) {
            $hasValues = !empty($row['days'] ?? [])
                || filled($row['day_of_week'] ?? null)
                || filled($row['start_time'] ?? null)
                || filled($row['end_time'] ?? null)
                || filled($row['classroom'] ?? null);

            if (!$hasValues) {
                continue;
            }

            $blockType = strtoupper(trim((string) ($row['block_type'] ?? 'CLASS')));
            if (!in_array($blockType, ['CLASS', 'ASYNC'], true)) {
                throw ValidationException::withMessages([
                    "schedules.{$index}.block_type" => 'Selecciona clase síncrona u horas asincrónicas.',
                ]);
            }

            $days = array_values(array_unique(array_map('intval', $row['days'] ?? [])));
            if (!$days && filled($row['day_of_week'] ?? null)) {
                $days = [(int) $row['day_of_week']];
            }

            if (!$days || blank($row['start_time'] ?? null) || blank($row['end_time'] ?? null)) {
                throw ValidationException::withMessages([
                    "schedules.{$index}.days" => 'Selecciona al menos un día e indica la hora de inicio y fin del bloque.',
                ]);
            }

            $start = (string) $row['start_time'];
            $end = (string) $row['end_time'];

            if ($end <= $start) {
                throw ValidationException::withMessages([
                    "schedules.{$index}.end_time" => 'La hora de fin debe ser posterior a la hora de inicio.',
                ]);
            }

            $startMinute = (int) substr($start, 3, 2);
            $endMinute = (int) substr($end, 3, 2);
            if ($startMinute % 15 !== 0 || $endMinute % 15 !== 0) {
                throw ValidationException::withMessages([
                    "schedules.{$index}.start_time" => 'Usa intervalos de 15 minutos (por ejemplo, 09:00, 09:15 o 09:30).',
                ]);
            }

            $interval = max(1, (int) ($row['repeat_interval_weeks'] ?? 1));
            $instructionType = strtoupper(trim((string) ($row['instruction_type'] ?? 'THEORY')));
            if (!in_array($instructionType, ['THEORY', 'LAB'], true)) {
                $instructionType = 'THEORY';
            }

            foreach ($days as $day) {
                if (!isset(self::DAYS[$day])) {
                    throw ValidationException::withMessages([
                        "schedules.{$index}.days" => 'El bloque contiene un día de la semana no válido.',
                    ]);
                }

                $normalized[] = [
                    'day_of_week' => $day,
                    'start_time' => $start,
                    'end_time' => $end,
                    'classroom' => $blockType === 'CLASS' ? ($row['classroom'] ?? null) : null,
                    'instruction_type' => $instructionType,
                    'repeat_interval_weeks' => $interval,
                    'block_type' => $blockType,
                ];
            }
        }

        foreach (collect($normalized)->groupBy('day_of_week') as $day => $blocks) {
            $ordered = $blocks->sortBy('start_time')->values();

            for ($index = 1; $index < $ordered->count(); $index++) {
                if ($ordered[$index]['start_time'] < $ordered[$index - 1]['end_time']) {
                    throw ValidationException::withMessages([
                        'schedules' => 'Hay bloques que se cruzan el mismo día. Revisa el horario del '.self::DAYS[$day].'.',
                    ]);
                }
            }
        }

        $classMinutes = 0;
        $asyncMinutes = 0;

        foreach ($normalized as $schedule) {
            $duration = max(0, (int) ((strtotime($schedule['end_time']) - strtotime($schedule['start_time'])) / 60));
            $weeklyDuration = (int) round($duration / max(1, $schedule['repeat_interval_weeks']));

            if ($schedule['block_type'] === 'CLASS') {
                $classMinutes += $weeklyDuration;
            } else {
                $asyncMinutes += $weeklyDuration;
            }
        }

        return [
            'schedules' => $normalized,
            'class_minutes' => $classMinutes,
            'async_minutes' => $asyncMinutes,
            'class_hours' => round($classMinutes / 60, 2),
            'async_hours' => round($asyncMinutes / 60, 2),
        ];
    }
}
