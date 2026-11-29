<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseAssignment;
use App\Models\Cycle;
use App\Models\TeachingGroup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BulkCurriculumImportService
{
    public function __construct(
        private CurriculumImportService $curriculum,
        private OpenAIResponsesClient $openAI
    ) {
    }

    /**
     * Analyze several curriculum PDFs and match them against the courses
     * detected in a workload. Nothing is imported into the database here.
     *
     * @param array<int, UploadedFile> $files
     * @param array<int, array<string, mixed>> $workloadRows
     * @return array<int, array<string, mixed>>
     */
    public function analyze(array $files, array $workloadRows): array
    {
        if (count($files) > 30) {
            throw ValidationException::withMessages([
                'curriculum_pdfs' => 'Puedes subir hasta 30 mallas PDF por periodo.',
            ]);
        }

        $totalBytes = array_sum(array_map(fn ($file) => (int) $file->getSize(), $files));
        if ($totalBytes > 100 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'curriculum_pdfs' => 'El total de las mallas no debe superar los 100 MB por importación.',
            ]);
        }

        $results = [];
        $seenHashes = [];

        foreach ($files as $file) {
            $hash = hash_file('sha256', $file->getRealPath());
            if ($hash && isset($seenHashes[$hash])) {
                $results[] = [
                    'filename' => $file->getClientOriginalName(),
                    'status' => 'duplicate',
                    'message' => 'Este mismo PDF ya fue cargado en este lote.',
                    'matched_course_code' => null,
                    'payload_path' => null,
                    'source' => [],
                ];
                continue;
            }

            if ($hash) $seenHashes[$hash] = true;
            $results[] = $this->analyzeOne($file, $workloadRows);
        }

        $matchedByCode = collect($results)
            ->where('status', 'matched')
            ->groupBy('matched_course_code');

        foreach ($matchedByCode as $courseCode => $drafts) {
            if ($drafts->count() < 2) continue;

            foreach ($results as &$draft) {
                if (($draft['status'] ?? null) === 'matched'
                    && ($draft['matched_course_code'] ?? null) === $courseCode) {
                    $draft['status'] = 'ambiguous';
                    $draft['message'] = 'Se detectaron varias mallas para el mismo curso. No se importará ninguna automáticamente.';
                }
            }
            unset($draft);
        }

        return $results;
    }

    private function analyzeOne(UploadedFile $file, array $workloadRows): array
    {
        $relative = $file->store('curricula/bulk-sources/'.auth()->id(), 'local');
        $absolute = Storage::disk('local')->path($relative);
        $textPath = null;

        $source = [
            'filename' => $file->getClientOriginalName(),
            'path' => $relative,
            'sha256' => hash_file('sha256', $absolute),
            'import_mode' => 'bulk_workload',
        ];

        if (!$this->openAI->enabled()) {
            return [
                'filename' => $file->getClientOriginalName(),
                'status' => 'needs_configuration',
                'message' => 'Configura OPENAI_API_KEY para analizar automáticamente esta malla.',
                'matched_course_code' => null,
                'source' => $source,
                'payload_path' => null,
            ];
        }

        try {
            $extracted = $this->curriculum->extractPdf($absolute);
            $textPath = 'curricula/bulk-sources/'.auth()->id().'/'.pathinfo($relative, PATHINFO_FILENAME).'.txt';
            Storage::disk('local')->put($textPath, $extracted['text']);

            $courseName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $course = (new Course())->forceFill([
                'name' => $courseName,
                'code' => null,
            ]);
            $cycle = (new Cycle())->forceFill(['career' => null, 'semester' => null]);
            $group = (new TeachingGroup())->forceFill(['career' => null, 'semester' => null]);
            $group->setRelation('cycle', $cycle);
            $assignment = new CourseAssignment();
            $assignment->setRelation('course', $course);
            $assignment->setRelation('group', $group);

            $generatedAt = now()->toIso8601String();
            $prompt = $this->curriculum->buildPrompt(
                $extracted['text'],
                $assignment,
                $generatedAt,
                $extracted['sections'] ?? []
            );

            $payload = $this->openAI->analyzeFile(
                $absolute,
                'application/pdf',
                $file->getClientOriginalName(),
                $prompt
            );

            $payload['processing'] = array_merge(
                is_array($payload['processing'] ?? null) ? $payload['processing'] : [],
                [
                    'prompt_version' => $this->curriculum->promptVersion(),
                    'prompt_generated_at' => $generatedAt,
                ]
            );
            $payload = $this->curriculum->validatePayload($payload);

            $source = array_merge($source, [
                'text_path' => $textPath,
                'prompt_generated_at' => $generatedAt,
                'prompt_version' => $this->curriculum->promptVersion(),
                'sections' => $extracted['sections'] ?? [],
                'text_extraction_warning' => (bool) ($extracted['text_extraction_warning'] ?? false),
            ]);

            $match = $this->matchCourse($payload, $file->getClientOriginalName(), $workloadRows);
            $jsonToken = bin2hex(random_bytes(20));
            $payloadPath = 'curricula/bulk-pending/'.$jsonToken.'.json';
            Storage::disk('local')->put(
                $payloadPath,
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
            );

            return [
                'filename' => $file->getClientOriginalName(),
                'status' => $match['status'],
                'message' => $match['message'],
                'matched_course_code' => $match['course_code'],
                'matched_course_name' => $match['course_name'],
                'match_candidates' => $match['candidates'],
                'payload_path' => $payloadPath,
                'source' => $source,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return [
                'filename' => $file->getClientOriginalName(),
                'status' => 'failed',
                'message' => 'No se pudo analizar esta malla. El archivo queda guardado y puedes volver a procesarlo.',
                'matched_course_code' => null,
                'payload_path' => null,
                'source' => $source,
            ];
        }
    }

    public function matchCourse(array $payload, string $filename, array $rows): array
    {
        $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
        $identifiers = [
            $metadata['course_name'] ?? '',
            $metadata['module_name'] ?? '',
            $metadata['module_code'] ?? '',
            $metadata['catalog_code'] ?? '',
            $filename,
        ];
        $search = $this->normalize(implode(' ', array_filter($identifiers)));
        $codes = [];

        foreach ($rows as $row) {
            $code = trim((string) ($row['code'] ?? ''));
            $sourceCode = trim((string) ($row['source_code'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            $normalCode = $this->normalize($code);
            $normalSource = $this->normalize($sourceCode);
            $normalName = $this->normalize($name);

            $codeMatch = ($normalCode !== '' && preg_match('/(?:^| )'.preg_quote($normalCode, '/').'(?: |$)/', $search))
                || ($normalSource !== '' && str_contains($search, $normalSource));
            $nameMatch = strlen($normalName) >= 8
                && (str_contains($search, $normalName) || str_contains($normalName, $search));

            if ($codeMatch || $nameMatch) {
                $codes[$code] = [
                    'course_code' => $code,
                    'course_name' => $name,
                ];
            }
        }

        if (count($codes) === 1) {
            $candidate = array_values($codes)[0];
            return [
                'status' => 'matched',
                'message' => 'Malla asociada automáticamente.',
                'course_code' => $candidate['course_code'],
                'course_name' => $candidate['course_name'],
                'candidates' => [],
            ];
        }

        if (count($codes) > 1) {
            return [
                'status' => 'ambiguous',
                'message' => 'La malla coincide con más de un curso. No se asociará automáticamente.',
                'course_code' => null,
                'course_name' => null,
                'candidates' => array_values($codes),
            ];
        }

        return [
            'status' => 'unmatched',
            'message' => 'No se encontró una coincidencia segura por código o nombre.',
            'course_code' => null,
            'course_name' => null,
            'candidates' => [],
        ];
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n']);
        return trim((string) preg_replace('/[^a-z0-9]+/u', ' ', $value));
    }
}
