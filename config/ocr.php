<?php

return [
    // Optional local OCR. If Tesseract is unavailable, image vision still runs.
    'tesseract_binary' => env('TESSERACT_BINARY', 'tesseract'),
    'language' => env('TESSERACT_LANG', 'spa+eng'),
    'timeout' => (int) env('TESSERACT_TIMEOUT', 30),
];
