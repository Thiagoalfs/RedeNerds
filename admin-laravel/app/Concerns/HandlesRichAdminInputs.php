<?php

namespace App\Concerns;

use App\Services\AdminImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait HandlesRichAdminInputs
{
    /**
     * Resolve image field from uploaded file, removal flag, external/asset URL, or current value.
     */
    protected function resolveImageField(
        Request $request,
        AdminImageUploadService $imageUpload,
        ?string $currentUrl,
        string $fileField,
        string $urlField,
        string $removeField,
        string $directory,
        string $publicPrefix,
        string $prefixSlug,
        int $quality = 85
    ): ?string {
        if ($request->hasFile($fileField)) {
            try {
                $stored = $imageUpload->store($request->file($fileField), [
                    'directory' => $directory,
                    'prefix' => Str::slug($prefixSlug, '_').'_',
                    'max_bytes' => 5 * 1024 * 1024,
                    'quality' => $quality,
                ]);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages([$fileField => $e->getMessage()]);
            }

            $imageUpload->deleteOld($currentUrl, $stored['url'], $publicPrefix);

            return $stored['url'];
        }

        if ($request->boolean($removeField)) {
            $imageUpload->deleteOld($currentUrl, '', $publicPrefix);

            return null;
        }

        if ($request->has($urlField)) {
            $url = trim((string) $request->input($urlField, ''));
            if ($url === '') {
                return $currentUrl;
            }
            $isHttpUrl = (bool) filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url) === 1;
            if (! $isHttpUrl && ! str_starts_with($url, '/assets/')) {
                throw ValidationException::withMessages([
                    $urlField => 'Link de imagem inválido. Use http://, https:// ou /assets/.',
                ]);
            }
            $imageUpload->deleteOld($currentUrl, $url, $publicPrefix);

            return $url;
        }

        return $currentUrl;
    }

    /**
     * Parse array or newline-separated list input into clean trimmed strings.
     *
     * @return array<int, string>
     */
    protected function parseStringList(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        }
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn ($v) => trim((string) $v), $raw),
            static fn (string $v) => $v !== ''
        ));
    }

    /**
     * Normalize McStyleEditor payload (colorwheel vs string).
     *
     * @return array{cor_tipo: string, cor1: string, cor2: string, cor_string: string|null}
     */
    protected function parseMcStyleInput(Request $request, string $def1 = '#ffffff', string $def2 = '#ffffff'): array
    {
        $corTipo = $request->input('cor_tipo') === 'string' ? 'string' : 'colorwheel';
        $cor1 = strtoupper(trim((string) $request->input('cor1', $def1)));
        $cor2 = strtoupper(trim((string) $request->input('cor2', $def2)));

        if (preg_match('/^#[0-9A-F]{6}$/', $cor1) !== 1) {
            $cor1 = strtoupper($def1);
        }
        if (preg_match('/^#[0-9A-F]{6}$/', $cor2) !== 1) {
            $cor2 = strtoupper($def2);
        }

        $corString = trim((string) $request->input('cor_string', ''));

        return [
            'cor_tipo' => $corTipo,
            'cor1' => $cor1,
            'cor2' => $cor2,
            'cor_string' => $corString !== '' ? $corString : null,
        ];
    }

    protected function generatePackageId(string $nome, string $prefix): string
    {
        $slug = Str::slug($nome, '_');
        if ($slug === '') {
            $slug = 'pacote';
        }

        return substr($prefix.$slug.'_'.bin2hex(random_bytes(2)), 0, 100);
    }
}
