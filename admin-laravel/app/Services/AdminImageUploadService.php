<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AdminImageUploadService
{
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png' => 'png',
        'image/x-png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    /**
     * @param  array{
     *   directory?: string,
     *   prefix?: string,
     *   slug?: string|null,
     *   max_bytes?: int,
     *   allowed_mimes?: array<int, string>,
     *   max_width?: int|null,
     *   max_height?: int|null,
     *   resize_max_width?: int|null,
     *   resize_max_height?: int|null,
     *   quality?: int,
     *   convert_to_webp?: bool,
     * }  $options
     * @return array{url: string, path: string, filename: string, mime: string, size: int}
     */
    public function store(UploadedFile $file, array $options = []): array
    {
        if (! $file->isValid()) {
            throw new \InvalidArgumentException('Arquivo de imagem inválido ou corrompido.');
        }

        $maxBytes = (int) ($options['max_bytes'] ?? (5 * 1024 * 1024));
        if ($file->getSize() > $maxBytes) {
            $mb = round($maxBytes / (1024 * 1024), 1);
            throw new \InvalidArgumentException("A imagem excede o tamanho máximo de {$mb}MB.");
        }

        $tmpPath = $file->getRealPath();
        if (! $tmpPath || ! is_file($tmpPath)) {
            throw new \InvalidArgumentException('Arquivo temporário de upload inválido.');
        }

        $mime = $this->detectMime($tmpPath, $file->getMimeType());
        $allowed = $options['allowed_mimes'] ?? array_keys(self::ALLOWED_MIMES);
        if (! isset(self::ALLOWED_MIMES[$mime]) || ! in_array($mime, $allowed, true)) {
            throw new \InvalidArgumentException("Formato de imagem inválido ({$mime}).");
        }

        $maxWidth = $options['max_width'] ?? null;
        $maxHeight = $options['max_height'] ?? null;
        if ($maxWidth !== null || $maxHeight !== null) {
            $dims = @getimagesize($tmpPath);
            if (! is_array($dims)) {
                throw new \InvalidArgumentException('Não foi possível ler as dimensões da imagem.');
            }
            if (($maxWidth !== null && $dims[0] > $maxWidth) || ($maxHeight !== null && $dims[1] > $maxHeight)) {
                throw new \InvalidArgumentException('As dimensões da imagem excedem o limite permitido.');
            }
        }

        $directory = trim((string) ($options['directory'] ?? 'uploads'), '/');
        $prefix = (string) ($options['prefix'] ?? '');
        $slug = ! empty($options['slug']) ? $options['slug'].'-' : '';
        $baseName = $prefix.$slug.bin2hex(random_bytes(8));
        $quality = (int) ($options['quality'] ?? 85);
        $convertToWebp = (bool) ($options['convert_to_webp'] ?? true);

        $disk = Storage::disk('public_assets');

        if ($convertToWebp && function_exists('imagewebp')) {
            $webpBinary = $this->encodeWebp(
                $tmpPath,
                $mime,
                $quality,
                $options['resize_max_width'] ?? null,
                $options['resize_max_height'] ?? null
            );

            if ($webpBinary !== null) {
                $filename = $baseName.'.webp';
                $relativePath = $directory !== '' ? $directory.'/'.$filename : $filename;
                $disk->put($relativePath, $webpBinary);

                return [
                    'url' => '/assets/'.$relativePath,
                    'path' => $relativePath,
                    'filename' => $filename,
                    'mime' => 'image/webp',
                    'size' => strlen($webpBinary),
                ];
            }
        }

        $ext = self::ALLOWED_MIMES[$mime];
        $filename = $baseName.'.'.$ext;
        $relativePath = $directory !== '' ? $directory.'/'.$filename : $filename;
        $disk->put($relativePath, (string) file_get_contents($tmpPath));

        return [
            'url' => '/assets/'.$relativePath,
            'path' => $relativePath,
            'filename' => $filename,
            'mime' => $mime,
            'size' => (int) $file->getSize(),
        ];
    }

    public function deleteOld(?string $currentUrl, string $newUrl, string $publicPrefix): void
    {
        if (! $currentUrl || $currentUrl === $newUrl || ! str_starts_with($currentUrl, $publicPrefix)) {
            return;
        }

        $relative = ltrim(substr($currentUrl, strlen('/assets/')), '/');
        if ($relative !== '') {
            Storage::disk('public_assets')->delete($relative);
        }
    }

    public function detectMime(string $path, ?string $fallback = null): string
    {
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = @finfo_file($finfo, $path);
                if (! empty($mime)) {
                    return strtolower((string) $mime);
                }
            }
        }

        if (function_exists('getimagesize')) {
            $info = @getimagesize($path);
            if (! empty($info['mime'])) {
                return strtolower((string) $info['mime']);
            }
        }

        return $fallback ? strtolower($fallback) : 'application/octet-stream';
    }

    protected function encodeWebp(
        string $sourcePath,
        string $mime,
        int $quality,
        ?int $resizeMaxWidth,
        ?int $resizeMaxHeight
    ): ?string {
        $image = match ($mime) {
            'image/jpeg', 'image/pjpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($sourcePath) : false,
            'image/png', 'image/x-png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($sourcePath) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
            'image/gif' => function_exists('imagecreatefromgif') ? @imagecreatefromgif($sourcePath) : false,
            default => false,
        };

        if (! $image && function_exists('imagecreatefromstring')) {
            $raw = @file_get_contents($sourcePath);
            $image = $raw !== false ? @imagecreatefromstring($raw) : false;
        }

        if (! $image) {
            return null;
        }

        if (($resizeMaxWidth !== null || $resizeMaxHeight !== null) && function_exists('imagesx')) {
            $origW = imagesx($image);
            $origH = imagesy($image);
            $scale = min(
                $resizeMaxWidth ? $resizeMaxWidth / max(1, $origW) : 1.0,
                $resizeMaxHeight ? $resizeMaxHeight / max(1, $origH) : 1.0,
                1.0
            );
            if ($scale < 1.0) {
                $newW = max(1, (int) round($origW * $scale));
                $newH = max(1, (int) round($origH * $scale));
                $resized = imagecreatetruecolor($newW, $newH);
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                imagecopyresampled($resized, $image, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
                imagedestroy($image);
                $image = $resized;
            }
        }

        if (function_exists('imageistruecolor') && ! imageistruecolor($image) && function_exists('imagepalettetotruecolor')) {
            @imagepalettetotruecolor($image);
        }
        if (function_exists('imagealphablending')) {
            @imagealphablending($image, true);
        }
        if (function_exists('imagesavealpha')) {
            @imagesavealpha($image, true);
        }

        ob_start();
        $ok = @imagewebp($image, null, $quality);
        $binary = ob_get_clean();
        imagedestroy($image);

        return ($ok && is_string($binary) && $binary !== '') ? $binary : null;
    }
}
