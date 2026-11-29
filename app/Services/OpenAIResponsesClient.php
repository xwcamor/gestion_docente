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
                $errorField => 'La IA todavía no está configurada. Define OPENROUTER_API_KEY en el .env del servidor y vuelve a intentarlo.',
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

        $baseUrl = rtrim((string) config('openai.base_url'), '/');
        $url = $baseUrl.'/responses';
        $hasPdf = collect($files)->contains(
            fn (array $file) => strtolower((string) ($file['mime_type'] ?? '')) === 'application/pdf'
        );
        $payload = [
            'model' => config('openai.model', 'openrouter/free'),
            'store' => false,
            'max_output_tokens' => 20000,
            'text' => ['format' => ['type' => 'json_object']],
            'input' => [
                ['role' => 'user', 'content' => $content],
            ],
        ];

        // The Cloudflare PDF parser is free on OpenRouter. Mistral OCR is an
        // optional paid engine, so it is never selected implicitly here.
        $pdfEngine = trim((string) config('openai.pdf_engine', 'cloudflare-ai'));
        if ($hasPdf && $pdfEngine !== '') {
            $payload['plugins'] = [[
                'id' => 'file-parser',
                'pdf' => ['engine' => $pdfEngine],
            ]];
        }

        $headers = array_filter([
            'HTTP-Referer' => config('openai.http_referer'),
            'X-Title' => config('openai.app_name', 'Gestion Docente'),
        ], fn ($value) => is_string($value) && trim($value) !== '');

        try {
            $request = Http::acceptJson()
                ->withToken($apiKey)
                ->withHeaders($headers)
                ->connectTimeout(15)
                ->timeout(max(30, (int) config('openai.timeout', 180)));

            // Free-tier requests count against provider limits. Avoid automatic
            // retries that could consume several requests for one user action.
            $response = $request->post($url, $payload);
        } catch (ConnectionException $exception) {
            report($exception);

            throw ValidationException::withMessages([
                $errorField => 'No se pudo conectar con el servicio de IA. Comprueba Internet y la configuración del servidor.',
            ]);
        }

        if (!$response->successful()) {
            $message = (string) data_get($response->json(), 'error.message', '');
            report(new \RuntimeException('OpenRouter Responses API returned HTTP '.$response->status().': '.$message));

            $userMessage = match ($response->status()) {
                401 => 'La clave OPENROUTER_API_KEY no es válida. Comprueba el valor en el .env.',
                402 => 'OpenRouter no tiene créditos suficientes para esta solicitud. Comprueba que el modelo seleccionado sea gratuito.',
                404 => 'El modelo o la ruta solicitada no está disponible en OpenRouter. Revisa OPENROUTER_MODEL.',
                413 => 'Los archivos son demasiado grandes para una sola solicitud. Reduce el tamaño o divide la importación.',
                429 => 'OpenRouter alcanzó el límite temporal o diario de solicitudes gratuitas. Espera a que se restablezca el límite o selecciona otro modelo gratuito.',
                default => 'OpenRouter no pudo analizar los archivos. Revisa el modelo, los límites de uso y vuelve a intentar.',
            };

            throw ValidationException::withMessages([$errorField => $userMessage]);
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
