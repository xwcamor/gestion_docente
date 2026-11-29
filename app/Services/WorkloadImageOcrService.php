<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class WorkloadImageOcrService
{
    /**
     * Extract supporting text from an image using local Tesseract OCR.
     * When Tesseract is not installed, return null and let the vision model
     * continue using the original image without blocking the import.
     */
    public function extract(string $path, string $mimeType): ?string
    {
        if (!is_file($path) || !in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        $binary = trim((string) config('ocr.tesseract_binary', 'tesseract'));
        if ($binary === '') {
            return null;
        }

        $ocrPath = $path;
        $temporaryPath = null;

        try {
            [$ocrPath, $temporaryPath] = $this->prepareImage($path);

            $language = trim((string) config('ocr.language', 'spa+eng')) ?: 'eng';
            $process = $this->runTesseract($binary, $ocrPath, $language);

            // Some Windows installations contain only the English language pack.
            if (!$process->isSuccessful() && $language !== 'eng') {
                $process = $this->runTesseract($binary, $ocrPath, 'eng');
            }

            if (!$process->isSuccessful()) {
                return null;
            }

            $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', ' ', $process->getOutput());
            $text = trim((string) $text);

            return $text === '' ? null : mb_substr($text, 0, 24000);
        } catch (\Throwable) {
            // OCR is an optional enhancement, never a hard dependency.
            return null;
        } finally {
            if ($temporaryPath && is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    private function runTesseract(string $binary, string $path, string $language): Process
    {
        $process = new Process([
            $binary,
            $path,
            'stdout',
            '-l',
            $language,
            '--psm',
            '6',
        ]);
        $process->setTimeout(max(5, (int) config('ocr.timeout', 30)));
        $process->run();

        return $process;
    }

    /**
     * Upscale small screenshots for better OCR. Keep the original image as
     * fallback when GD is unavailable or the source cannot be decoded.
     *
     * @return array{0:string,1:?string}
     */
    private function prepareImage(string $path): array
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagepng')) {
            return [$path, null];
        }

        $bytes = @file_get_contents($path);
        if (!is_string($bytes) || $bytes === '') {
            return [$path, null];
        }

        $source = @imagecreatefromstring($bytes);
        if (!$source) {
            return [$path, null];
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(3, max(1, (int) ceil(1800 / max($width, $height))));

        if ($scale <= 1) {
            imagedestroy($source);

            return [$path, null];
        }

        $target = imagecreatetruecolor($width * $scale, $height * $scale);
        if (!$target) {
            imagedestroy($source);

            return [$path, null];
        }

        $white = imagecolorallocate($target, 255, 255, 255);
        imagefill($target, 0, 0, $white);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width * $scale, $height * $scale, $width, $height);
        imagefilter($target, IMG_FILTER_GRAYSCALE);
        imagefilter($target, IMG_FILTER_CONTRAST, -15);

        $temporaryBase = tempnam(sys_get_temp_dir(), 'gestion-docente-ocr-');
        if ($temporaryBase === false) {
            imagedestroy($target);
            imagedestroy($source);

            return [$path, null];
        }

        @unlink($temporaryBase);
        $temporaryPath = $temporaryBase.'.png';
        $saved = @imagepng($target, $temporaryPath, 6);

        imagedestroy($target);
        imagedestroy($source);

        if (!$saved) {
            @unlink($temporaryPath);

            return [$path, null];
        }

        return [$temporaryPath, $temporaryPath];
    }
}
