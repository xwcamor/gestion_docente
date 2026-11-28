<?php

namespace Tests\Feature;

use App\Services\OpenAIResponsesClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OpenAIResponsesClientTest extends TestCase
{
    public function test_pdf_is_sent_as_a_private_responses_api_file_input_and_json_is_parsed(): void
    {
        config([
            'openai.api_key' => 'sk-test',
            'openai.model' => 'gpt-6.2-astra',
            'openai.base_url' => 'https://api.openai.com/v1',
        ]);

        Http::fake([
            'api.openai.com/v1/responses' => Http::response([
                'id' => 'resp_test',
                'status' => 'completed',
                'output' => [
                    [
                        'type' => 'message',
                        'content' => [
                            ['type' => 'output_text', 'text' => '{"schema_version":4,"weeks":[]}'],
                        ],
                    ],
                ],
            ]),
        ]);

        $path = tempnam(sys_get_temp_dir(), 'curriculum-');
        file_put_contents($path, '%PDF-1.4 fake test bytes');

        try {
            $result = app(OpenAIResponsesClient::class)->analyzeFile(
                $path,
                'application/pdf',
                'malla.pdf',
                'Analiza este documento.'
            );
        } finally {
            @unlink($path);
        }

        self::assertSame(4, $result['schema_version']);
        Http::assertSent(function (Request $request): bool {
            $content = $request['input'][0]['content'] ?? [];

            return $request->url() === 'https://api.openai.com/v1/responses'
                && $request->hasHeader('Authorization', 'Bearer sk-test')
                && ($request['store'] ?? true) === false
                && ($request['text']['format']['type'] ?? null) === 'json_object'
                && ($content[1]['type'] ?? null) === 'input_file'
                && str_starts_with((string) ($content[1]['file_data'] ?? ''), 'data:application/pdf;base64,');
        });
    }

    public function test_image_is_sent_as_a_vision_input(): void
    {
        config(['openai.api_key' => 'sk-test']);

        Http::fake([
            'api.openai.com/v1/responses' => Http::response([
                'status' => 'completed',
                'output_text' => '{"groups":[],"courses":[]}',
            ]),
        ]);

        $path = tempnam(sys_get_temp_dir(), 'workload-');
        file_put_contents($path, 'fake image bytes');

        try {
            $result = app(OpenAIResponsesClient::class)->analyzeFile(
                $path,
                'image/png',
                'carga.png',
                'Lee esta distribución horaria.'
            );
        } finally {
            @unlink($path);
        }

        self::assertSame([], $result['groups']);
        Http::assertSent(fn (Request $request) =>
            ($request['input'][0]['content'][1]['type'] ?? null) === 'input_image'
            && str_starts_with((string) ($request['input'][0]['content'][1]['image_url'] ?? ''), 'data:image/png;base64,')
        );
    }

    public function test_analysis_cannot_run_without_a_server_api_key(): void
    {
        config(['openai.api_key' => null]);

        $this->expectException(ValidationException::class);

        app(OpenAIResponsesClient::class)->analyzeFile(
            __FILE__,
            'application/pdf',
            'test.pdf',
            'No debe enviarse.'
        );
    }
}
