<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

class BlackboardIcsImportService
{
    private const DAYS = [
        'MO' => 1,
        'TU' => 2,
        'WE' => 3,
        'TH' => 4,
        'FR' => 5,
        'SA' => 6,
        'SU' => 7,
    ];

    /**
     * Read a Blackboard iCalendar export and expand its recurring events in
     * the requested period. The output is still a preview; it does not write
     * timetable records or create class sessions.
     *
     * @return array{events: array<int, array<string, mixed>>, warnings: array<int, string>, timezone: string}
     */
    public function parse(
        string $ics,
        ?string $rangeStart = null,
        ?string $rangeEnd = null,
        string $fallbackTimezone = 'America/Lima'
    ): array {
        if (trim($ics) === '' || !str_contains(strtoupper($ics), 'BEGIN:VCALENDAR')) {
            throw ValidationException::withMessages([
                'calendar_file' => 'El archivo no contiene una estructura iCalendar válida de Blackboard.',
            ]);
        }

        try {
            $fallbackZone = new DateTimeZone($fallbackTimezone);
        } catch (\Throwable) {
            $fallbackTimezone = 'America/Lima';
            $fallbackZone = new DateTimeZone($fallbackTimezone);
        }

        $lines = $this->unfoldLines($ics);
        $components = $this->extractEvents($lines);

        if (!$components) {
            throw ValidationException::withMessages([
                'calendar_file' => 'El calendario no contiene eventos VEVENT para importar.',
            ]);
        }

        $from = $rangeStart ? $this->safeDate($rangeStart, $fallbackZone) : null;
        $to = $rangeEnd ? $this->safeDate($rangeEnd, $fallbackZone) : null;

        if ($from && $to && $to < $from) {
            throw ValidationException::withMessages([
                'calendar_file' => 'El rango usado para leer el calendario tiene fechas incompatibles.',
            ]);
        }

        $events = [];
        $warnings = [];
        $seen = [];

        foreach ($components as $index => $component) {
            try {
                $expanded = $this->expandEvent($component, $index + 1, $fallbackZone, $from, $to, $warnings);
            } catch (\Throwable $exception) {
                $warnings[] = 'Evento '.($index + 1).': no se pudo interpretar ('.$exception->getMessage().').';
                continue;
            }

            foreach ($expanded as $event) {
                $key = ($event['uid'] ?: 'event-'.$index).'|'.$event['start_at'];
                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $events[] = $event;
            }
        }

        usort($events, fn (array $a, array $b) => [$a['start_at'], $a['summary']] <=> [$b['start_at'], $b['summary']]);

        if (!$events) {
            $warnings[] = 'No se encontraron eventos con fecha y hora dentro del rango seleccionado.';
        }

        return [
            'events' => $events,
            'warnings' => array_values(array_unique($warnings)),
            'timezone' => $fallbackZone->getName(),
        ];
    }

    private function unfoldLines(string $ics): array
    {
        $rawLines = preg_split('/\r\n|\n|\r/', $ics) ?: [];
        $lines = [];

        foreach ($rawLines as $line) {
            if ($line === '') {
                continue;
            }

            if (($line[0] === ' ' || $line[0] === "\t") && $lines) {
                $last = array_key_last($lines);
                $lines[$last] .= substr($line, 1);
                continue;
            }

            $lines[] = trim($line);
        }

        return $lines;
    }

    private function extractEvents(array $lines): array
    {
        $events = [];
        $current = null;

        foreach ($lines as $line) {
            $upper = strtoupper($line);

            if ($upper === 'BEGIN:VEVENT') {
                $current = [];
                continue;
            }

            if ($upper === 'END:VEVENT') {
                if (is_array($current)) {
                    $events[] = $current;
                }
                $current = null;
                continue;
            }

            if (!is_array($current) || !str_contains($line, ':')) {
                continue;
            }

            [$left, $value] = explode(':', $line, 2);
            $parts = explode(';', $left);
            $name = strtoupper(array_shift($parts));
            $parameters = [];

            foreach ($parts as $part) {
                if (!str_contains($part, '=')) {
                    continue;
                }

                [$key, $parameterValue] = explode('=', $part, 2);
                $parameters[strtoupper($key)] = trim($parameterValue, '"');
            }

            $current[$name][] = [
                'value' => $value,
                'parameters' => $parameters,
            ];
        }

        return $events;
    }

    private function expandEvent(
        array $event,
        int $eventNumber,
        DateTimeZone $fallbackZone,
        ?DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        array &$warnings
    ): array {
        $startProperty = $this->first($event, 'DTSTART');
        if (!$startProperty) {
            $warnings[] = "Evento {$eventNumber}: no contiene DTSTART y fue omitido.";
            return [];
        }

        $start = $this->parseIcsDate($startProperty, $fallbackZone);
        $allDay = ($startProperty['parameters']['VALUE'] ?? '') === 'DATE'
            || preg_match('/^\d{8}$/', $startProperty['value']) === 1;

        $endProperty = $this->first($event, 'DTEND');
        $durationProperty = $this->first($event, 'DURATION');

        if ($endProperty) {
            $end = $this->parseIcsDate($endProperty, new DateTimeZone($start->getTimezone()->getName()));
        } elseif ($durationProperty) {
            $end = $start->modify($this->durationToModify($durationProperty['value']));
        } else {
            $end = $allDay ? $start->modify('+1 day') : $start->modify('+1 hour');
        }

        if ($end <= $start) {
            $warnings[] = "Evento {$eventNumber}: la hora final no es posterior a la inicial.";
            return [];
        }

        $summary = $this->unescapeText($this->first($event, 'SUMMARY')['value'] ?? 'Evento sin título');
        $description = $this->unescapeText($this->first($event, 'DESCRIPTION')['value'] ?? '');
        $location = $this->unescapeText($this->first($event, 'LOCATION')['value'] ?? '');
        $uid = trim((string) ($this->first($event, 'UID')['value'] ?? ''));
        $status = strtoupper((string) ($this->first($event, 'STATUS')['value'] ?? 'CONFIRMED'));

        if ($status === 'CANCELLED') {
            return [];
        }

        $rruleProperty = $this->first($event, 'RRULE');
        $rule = $rruleProperty ? $this->parseRule($rruleProperty['value']) : [];
        $frequency = strtoupper((string) ($rule['FREQ'] ?? ''));
        $interval = max(1, min(52, (int) ($rule['INTERVAL'] ?? 1)));
        $until = isset($rule['UNTIL'])
            ? $this->parseRuleDate($rule['UNTIL'], $start->getTimezone())
            : null;
        $countLimit = isset($rule['COUNT']) ? max(1, (int) $rule['COUNT']) : null;

        if ($frequency && !in_array($frequency, ['DAILY', 'WEEKLY'], true)) {
            $warnings[] = "Evento {$eventNumber} ({$summary}): frecuencia {$frequency} no soportada; solo se conserva su fecha inicial.";
            $frequency = '';
        }

        $excluded = $this->dateExceptions($event, 'EXDATE', $fallbackZone, $start);
        $additionalDates = $this->dateExceptions($event, 'RDATE', $fallbackZone, $start);
        $occurrenceStarts = $this->recurrenceStarts($start, $frequency, $interval, $rule, $until, $countLimit, $to, $warnings, $eventNumber);

        foreach ($additionalDates as $date) {
            $occurrenceStarts[$date->format('Y-m-d\TH:i:sP')] = $date;
        }

        $occurrences = [];
        $durationSeconds = $end->getTimestamp() - $start->getTimestamp();

        foreach ($occurrenceStarts as $occurrenceStart) {
            $exceptionKey = $occurrenceStart->format('Y-m-d\TH:i:s');
            if (isset($excluded[$exceptionKey]) || isset($excluded[$occurrenceStart->format('Y-m-d')])) {
                continue;
            }

            if ($from && $occurrenceStart->format('Y-m-d') < $from->format('Y-m-d')) {
                continue;
            }
            if ($to && $occurrenceStart->format('Y-m-d') > $to->format('Y-m-d')) {
                continue;
            }

            $occurrenceEnd = $occurrenceStart->modify('+'.$durationSeconds.' seconds');
            $occurrences[] = [
                'uid' => $uid,
                'summary' => $summary,
                'description' => $description,
                'location' => $location,
                'status' => $status,
                'all_day' => $allDay,
                'start_at' => $occurrenceStart->format(DateTimeImmutable::ATOM),
                'end_at' => $occurrenceEnd->format(DateTimeImmutable::ATOM),
                'date' => $occurrenceStart->format('Y-m-d'),
                'day_of_week' => (int) $occurrenceStart->format('N'),
                'start_time' => $allDay ? null : $occurrenceStart->format('H:i'),
                'end_time' => $allDay ? null : $occurrenceEnd->format('H:i'),
                'timezone' => $occurrenceStart->getTimezone()->getName(),
                'recurrence' => [
                    'frequency' => $frequency ?: 'ONCE',
                    'interval' => $frequency ? $interval : null,
                    'until' => $until?->format('Y-m-d'),
                    'count' => $countLimit,
                    'days' => $rule['BYDAY'] ?? [],
                ],
                'source_event_number' => $eventNumber,
            ];
        }

        return $occurrences;
    }

    private function recurrenceStarts(
        DateTimeImmutable $start,
        string $frequency,
        int $interval,
        array $rule,
        ?DateTimeImmutable $until,
        ?int $countLimit,
        ?DateTimeImmutable $rangeEnd,
        array &$warnings,
        int $eventNumber
    ): array {
        if ($frequency === '') {
            return [$start->format('Y-m-d\TH:i:sP') => $start];
        }

        $hardEnd = $until ?: ($rangeEnd ?: $start->modify('+1 year'));
        if ($hardEnd < $start) {
            return [];
        }

        $maxDate = $hardEnd->modify('+1 day');
        $occurrences = [];
        $sequence = 0;

        if ($frequency === 'DAILY') {
            for ($candidate = $start; $candidate <= $maxDate; $candidate = $candidate->modify("+{$interval} days")) {
                $sequence++;
                $occurrences[$candidate->format('Y-m-d\TH:i:sP')] = $candidate;
                if ($countLimit && $sequence >= $countLimit) {
                    break;
                }
                if (count($occurrences) >= 1200) {
                    $warnings[] = "Evento {$eventNumber}: la recurrencia supera el límite de 1200 fechas; se recortó la vista previa.";
                    break;
                }
            }

            return $occurrences;
        }

        $byDays = array_values(array_unique(array_filter(array_map(
            fn ($day) => strtoupper(trim((string) $day)),
            $rule['BYDAY'] ?? []
        ), fn ($day) => isset(self::DAYS[$day]))));

        if (!$byDays) {
            $byDays = [array_search((int) $start->format('N'), self::DAYS, true)];
        }

        $weekAnchor = $start->modify('monday this week')->setTime(0, 0, 0);

        for ($week = 0; ; $week++) {
            if (count($occurrences) >= 1200) {
                $warnings[] = "Evento {$eventNumber}: la recurrencia supera el límite de 1200 fechas; se recortó la vista previa.";
                break;
            }

            if ($week > 520) {
                break;
            }

            if ($week % $interval !== 0) {
                continue;
            }

            $weekStart = $weekAnchor->modify("+{$week} weeks");
            $weekOccurrences = [];

            foreach ($byDays as $dayCode) {
                $dayOffset = self::DAYS[$dayCode] - 1;
                $candidate = $weekStart
                    ->modify("+{$dayOffset} days")
                    ->setTime(
                        (int) $start->format('H'),
                        (int) $start->format('i'),
                        (int) $start->format('s')
                    )
                    ->setTimezone($start->getTimezone());

                if ($candidate < $start || $candidate > $maxDate) {
                    continue;
                }

                $weekOccurrences[] = $candidate;
            }

            usort($weekOccurrences, fn ($a, $b) => $a <=> $b);

            foreach ($weekOccurrences as $candidate) {
                $sequence++;
                $occurrences[$candidate->format('Y-m-d\TH:i:sP')] = $candidate;

                if ($countLimit && $sequence >= $countLimit) {
                    break 2;
                }
            }

            if ($weekStart > $maxDate) {
                break;
            }
        }

        return $occurrences;
    }

    private function dateExceptions(array $event, string $property, DateTimeZone $fallbackZone, DateTimeImmutable $start): array
    {
        $dates = [];

        foreach ($event[$property] ?? [] as $entry) {
            foreach (explode(',', (string) $entry['value']) as $value) {
                $date = $this->parseIcsDate([
                    'value' => $value,
                    'parameters' => $entry['parameters'] ?? [],
                ], $fallbackZone);
                $dates[$date->format('Y-m-d\TH:i:s')] = $date;
                $dates[$date->format('Y-m-d')] = $date;
            }
        }

        return $dates;
    }

    private function parseRule(string $rule): array
    {
        $parts = [];

        foreach (explode(';', strtoupper($rule)) as $part) {
            if (!str_contains($part, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $part, 2);
            $parts[$key] = $key === 'BYDAY' ? explode(',', $value) : $value;
        }

        return $parts;
    }

    private function parseRuleDate(string $value, DateTimeZone $timezone): DateTimeImmutable
    {
        return $this->parseIcsDate(['value' => $value, 'parameters' => []], $timezone);
    }

    private function parseIcsDate(array $property, DateTimeZone $fallbackZone): DateTimeImmutable
    {
        $value = trim((string) ($property['value'] ?? ''));
        $parameters = $property['parameters'] ?? [];
        $timezoneName = $parameters['TZID'] ?? $fallbackZone->getName();

        $isUtc = str_ends_with($value, 'Z');
        if ($isUtc) {
            $timezoneName = 'UTC';
            $value = substr($value, 0, -1);
        }

        try {
            $timezone = new DateTimeZone($timezoneName);
        } catch (\Throwable) {
            $timezone = $fallbackZone;
        }

        $formats = preg_match('/^\d{8}$/', $value)
            ? ['!Ymd']
            : ['!Ymd\THis', '!Ymd\THi'];

        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value, $timezone);
            if ($date instanceof DateTimeImmutable) {
                return $isUtc ? $date->setTimezone($fallbackZone) : $date;
            }
        }

        throw new \InvalidArgumentException('fecha iCalendar inválida');
    }

    private function durationToModify(string $duration): string
    {
        if (preg_match('/^P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', strtoupper($duration), $matches)) {
            $weeks = (int) ($matches[1] ?? 0);
            $days = (int) ($matches[2] ?? 0) + ($weeks * 7);
            $hours = (int) ($matches[3] ?? 0);
            $minutes = (int) ($matches[4] ?? 0);
            $seconds = (int) ($matches[5] ?? 0);

            return sprintf('+%d days %d hours %d minutes %d seconds', $days, $hours, $minutes, $seconds);
        }

        throw new \InvalidArgumentException('DURATION inválida');
    }

    private function safeDate(string $value, DateTimeZone $timezone): DateTimeImmutable
    {
        return new DateTimeImmutable($value.' 00:00:00', $timezone);
    }

    private function first(array $event, string $key): ?array
    {
        return $event[$key][0] ?? null;
    }

    private function unescapeText(string $value): string
    {
        return str_replace(
            ['\\n', '\\N', '\\,', '\\;', '\\\\'],
            ["\n", "\n", ',', ';', '\\'],
            $value
        );
    }
}
