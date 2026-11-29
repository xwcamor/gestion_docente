<?php

return [
    // OPENROUTER_* es la configuración principal. OPENAI_* se conserva
    // únicamente como fallback para instalaciones antiguas.
    'api_key' => env('OPENROUTER_API_KEY', env('OPENAI_API_KEY')),
    'model' => env('OPENROUTER_MODEL', env('OPENAI_MODEL', 'openrouter/free')),
    'base_url' => env('OPENROUTER_BASE_URL', env('OPENAI_BASE_URL', 'https://openrouter.ai/api/v1')),
    'timeout' => (int) env('OPENROUTER_TIMEOUT', env('OPENAI_TIMEOUT', 180)),
    'http_referer' => env('OPENROUTER_HTTP_REFERER', env('APP_URL')),
    'app_name' => env('OPENROUTER_APP_NAME', env('APP_NAME', 'Gestion Docente')),
    // Cloudflare AI is free; Mistral OCR has a separate per-page charge.
    'pdf_engine' => env('OPENROUTER_PDF_ENGINE', 'cloudflare-ai'),
];
