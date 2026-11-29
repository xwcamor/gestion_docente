<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class OpenAIResponsesClient
{
    public function enabled(): bool
    {
        return filled(config('openai.api_key'));
    }

    public function analyzeFile(string $path, string $mimeType, string $filename, string $instructions): array
    {
        return $this->analyzeFiles([
            ['path' => $path, 'mime_type' => $mimeType, 'filename' => $filename],
        ], $instructions);
    }

    /**
     * Send several source files in one multimodal Responses API request.
     * All prompts, uploads and structured results stay in the application.
     *
     * @param array<int, array{path:string,mime_type:string,filename:string}> $files
     */
    public function analyzeFiles(array $files, string $instructions, string $errorField = 'curriculum_pdf'): array
    {
        $apiKey = config('openai.api_key');

        if (blank($apiKey)) {
            throw ValidationException::withMessages([
                $errorField => 'La IA todavía no está configurada. Define OPENAI_API_KEY en el .env del servidor y vuelve a intentarlo.',
            ]);
        }

        if (!$files) {
            throw ValidationException::withMessages([
                $errorField => 'Adjunta al menos un archivo para analizar.',
            ]);
        }

        $content = [
            ['type' => 'input_text', 'text' => $instructions],
        ];

        foreach ($files as $file) {
            $path = (string) ($file['path'] ?? '');
            $mimeType = strtolower((string) ($file['mime_type'] ?? ''));
            $filename = (string) ($file['filename'] ?? basename($path));

            if (!is_file($path) || !is_readable($path)) {
                throw ValidationException::withMessages([
                    $errorField => 'No se pudo abrir uno de los archivos originales para enviarlo al análisis.',
                ]);
            }

            $bytes = file_get_contents($path);
            if ($bytes === false || $bytes === '') {
                throw ValidationException::withMessages([
                    $errorField => 'Uno de los archivos está vacío o no se pudo leer.',
                ]);
            }

            if ($mimeType === 'application/pdf') {
                $content[] = [
                    'type' => 'input_file',
                    'filename' => $filename,
                    'file_data' => 'data:application/pdf;base64,'.base64_encode($bytes),
                    'detail' => 'high',
                ];
            } elseif (in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $content[] = [
                    'type' => 'input_image',
                    'image_url' => 'data:'.$mimeType.';base64,'.base64_encode($bytes),
                    'detail' => 'high',
                ];
            } else {
                throw ValidationException::withMessages([
                    $errorField => 'La IA acepta PDF, JPG, PNG o WEBP para este análisis.',
                ]);
            }
        }

        $url = rtrim((string) config('openai.base_url'), '/').'/responses';

        try {
            $response = Http::acceptJson()
                ->withToken($apiKey)
                ->connectTimeout(15)
                ->timeout(max(30, (int) config('openai.timeout', 180)))
                ->retry(2, 700, throw: false)
                ->post($url, [
                    'model' => config('openai.model', 'gpt-6.2-astra'),
                    'store' => false,
                    'max_output_tokens' => 20000,
                    'text' => ['format' => ['type' => 'json_object']],
                    'input' => [
                        ['role' => 'user', 'content' => $content],
                    ],
                ]);
        } catch (ConnectionException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                $errorField => 'No se pudo conectar con el servicio de IA. Comprueba Internet y la configuración del servidor.',
            ]);
        }

        if (!$response->successful()) {
            $message = (string) data_get($response->json(), 'error.message', '');
            report(new \RuntimeException('OpenAI Responses API returned HTTP '.$response->status().': '.$message));

            throw ValidationException::withMessages([
                $errorField => $response->status() === 401
                    ? 'La clave OPENAI_API_KEY no es válida o no tiene acceso a la API.'
                    : 'El servicio de IA no pudo analizar los archivos. Revisa la configuración, el límite de uso o vuelve a intentar.',
            ]);
        }

        $body = $response->json();
        if (($body['status'] ?? 'completed') !== 'completed') {
            throw ValidationException::withMessages([
                $errorField => 'El análisis de IA no terminó correctamente. Vuelve a intentarlo con los mismos archivos.',
            ]);
        }

        $outputText = $this->extractOutputText($body);
        if ($outputText === null) {
            throw ValidationException::withMessages([
                $errorField => 'La IA no devolvió un resultado estructurado. Vuelve a intentarlo o revisa los archivos originales.',
            ]);
        }

        $outputText = trim($outputText);
        if (preg_match('/^\x60\x60\x60(?:json)?\s*(.*?)\s*\x60\x60\x60$/is', $outputText, $matches)) {
            $outputText = trim($matches[1]);
        }

        try {
            $result = json_decode($outputText, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            report($exception);
            throw ValidationException::withMessages([
                $errorField => 'La respuesta de IA no contiene un JSON válido. No se guardó ningún dato.',
            ]);
        }

        if (!is_array($result)) {
            throw ValidationException::withMessages([
                $errorField => 'La respuesta de IA no tiene la estructura esperada.',
            ]);
        }

        return $result;
    }

    private function extractOutputText(array $response): ?string
    {
        if (is_string($response['output_text'] ?? null)) {
            return $response['output_text'];
        }

        foreach ($response['output'] ?? [] as $item) {
            if (($item['type'] ?? null) !== 'message') {
                continue;
            }

            foreach ($item['content'] ?? [] as $content) {
                if (($content['type'] ?? null) === 'output_text' && is_string($content['text'] ?? null)) {
                    return $content['text'];
                }
            }
        }

        return null;
    }
}
