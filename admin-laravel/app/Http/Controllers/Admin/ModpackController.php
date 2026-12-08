<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\HandlesRichAdminInputs;
use App\Http\Controllers\Controller;
use App\Models\Modpack;
use App\Models\ModpackVersao;
use App\Services\AdminImageUploadService;
use App\Services\AdminLoggerService;
use App\Services\LegacyCacheInvalidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ModpackController extends Controller
{
    use HandlesRichAdminInputs;

    private const FOTO_PREFIX = '/assets/modpacks/capas/';

    private const BANNER_PREFIX = '/assets/modpacks/banners/';

    private const ZIP_MIMES = [
        'application/zip',
        'application/x-zip-compressed',
        'application/x-zip',
        'multipart/x-zip',
    ];

    public function index(Request $request): Response
    {
        $busca = trim((string) $request->query('busca', ''));
        $status = trim((string) $request->query('status', ''));

        $query = Modpack::query()
            ->withCount('versoes')
            ->with(['versoes' => fn ($q) => $q->orderByDesc('is_latest')->orderByDesc('created_at')->orderByDesc('id')])
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        if ($busca !== '') {
            $query->where(function ($q) use ($busca): void {
                $q->where('nome', 'like', '%'.$busca.'%')
                    ->orWhere('slug', 'like', '%'.$busca.'%');
            });
        }

        if ($status === 'ativo') {
            $query->where('ativo', true);
        } elseif ($status === 'inativo') {
            $query->where('ativo', false);
        }

        $siteUrl = rtrim((string) config('redenerds.site_url', 'https://redenerds.com.br'), '/');

        $modpacks = $query->get()->map(function (Modpack $m) use ($siteUrl): array {
            $versoes = $m->versoes;
            $atual = $versoes->first(fn (ModpackVersao $v) => $v->ativo && $v->is_latest)
                ?? $versoes->first(fn (ModpackVersao $v) => $v->ativo);

            return [
                'id' => $m->id,
                'nome' => $m->nome,
                'slug' => $m->slug,
                'descricao' => $m->descricao ?? '',
                'foto' => $m->foto,
                'banner' => $m->banner,
                'ativo' => (bool) $m->ativo,
                'downloads_total' => (int) $m->downloads_total,
                'criado_por' => $m->criado_por,
                'versoes_count' => (int) $m->versoes_count,
                'versao_atual' => $atual?->versao,
                'api_url' => "{$siteUrl}/api/modpacks/{$m->slug}",
                'download_url' => "{$siteUrl}/api/modpacks/{$m->slug}/download",
                'updated_at_fmt' => $m->updated_at?->format('d/m/Y H:i'),
                '_versao_hash' => $m->concurrencyHash(),
                'versoes' => $versoes->map(fn (ModpackVersao $v) => [
                    'id' => $v->id,
                    'modpack_id' => $v->modpack_id,
                    'versao' => $v->versao,
                    'changelog' => $v->changelog ?? '',
                    'tipo_origem' => $v->tipo_origem,
                    'arquivo_path' => $v->arquivo_path,
                    'arquivo_url' => $v->arquivo_url,
                    'nome_arquivo' => $v->nome_arquivo,
                    'tamanho_bytes' => $v->tamanho_bytes,
                    'sha256' => $v->sha256,
                    'is_latest' => (bool) $v->is_latest,
                    'ativo' => (bool) $v->ativo,
                    'downloads' => (int) $v->downloads,
                    'criado_por' => $v->criado_por,
                    'created_at_fmt' => $v->created_at?->format('d/m/Y H:i'),
                ])->values(),
            ];
        })->values();

        return Inertia::render('Admin/Modpacks/Index', [
            'modpacks' => $modpacks,
            'apiListaUrl' => "{$siteUrl}/api/modpacks",
            'filters' => [
                'busca' => $busca,
                'status' => $status,
            ],
        ]);
    }

    public function store(
        Request $request,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateModpack($request);
        $foto = $this->resolveImageField($request, $imageUpload, null, 'foto_upload', 'foto_url', 'remover_foto', 'modpacks/capas', self::FOTO_PREFIX, $data['slug']);
        $banner = $this->resolveImageField($request, $imageUpload, null, 'banner_upload', 'banner_url', 'remover_banner', 'modpacks/banners', self::BANNER_PREFIX, $data['slug']);

        $autor = $request->user()?->resolvedEquipe()?->nick ?? $request->user()?->usuario;

        $modpack = Modpack::query()->create([
            'nome' => $data['nome'],
            'slug' => $data['slug'],
            'descricao' => $data['descricao'],
            'foto' => $foto,
            'banner' => $banner,
            'ativo' => $data['ativo'],
            'downloads_total' => 0,
            'criado_por' => $autor,
        ]);

        $logger->log('criar', 'modpacks', "Criou modpack '{$modpack->nome}' ({$modpack->slug})", $modpack->id);
        $cache->invalidate('modpacks');

        return back()->with('success', "Modpack '{$modpack->nome}' criado com sucesso!");
    }

    public function update(
        Request $request,
        Modpack $modpack,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateModpack($request, $modpack->id);
        $modpack = $modpack->assertConcurrencyOrAbort($request->input('_versao_hash'));

        $foto = $this->resolveImageField($request, $imageUpload, $modpack->foto, 'foto_upload', 'foto_url', 'remover_foto', 'modpacks/capas', self::FOTO_PREFIX, $data['slug']);
        $banner = $this->resolveImageField($request, $imageUpload, $modpack->banner, 'banner_upload', 'banner_url', 'remover_banner', 'modpacks/banners', self::BANNER_PREFIX, $data['slug']);

        $modpack->forceFill([
            'nome' => $data['nome'],
            'slug' => $data['slug'],
            'descricao' => $data['descricao'],
            'foto' => $foto,
            'banner' => $banner,
            'ativo' => $data['ativo'],
        ])->save();

        $logger->log('editar', 'modpacks', "Editou modpack '{$modpack->nome}' (#{$modpack->id})", $modpack->id);
        $cache->invalidate('modpacks');

        return back()->with('success', "Modpack '{$modpack->nome}' atualizado com sucesso!");
    }

    public function toggle(
        Modpack $modpack,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $novo = ! (bool) $modpack->ativo;
        $modpack->forceFill(['ativo' => $novo])->save();

        $logger->log('toggle', 'modpacks', ($novo ? 'Ativou' : 'Desativou')." modpack '{$modpack->nome}' (#{$modpack->id})", $modpack->id);
        $cache->invalidate('modpacks');

        return back()->with('success', $novo
            ? "Modpack '{$modpack->nome}' ativado com sucesso!"
            : "Modpack '{$modpack->nome}' desativado com sucesso!");
    }

    public function destroy(
        Modpack $modpack,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $nome = $modpack->nome;
        $id = $modpack->id;
        $foto = $modpack->foto;
        $banner = $modpack->banner;
        $paths = $modpack->versoes()->pluck('arquivo_path')->filter()->all();

        DB::transaction(function () use ($modpack): void {
            $modpack->versoes()->delete();
            $modpack->delete();
        });

        foreach ($paths as $path) {
            $this->deleteSafeModpackFile((string) $path);
        }
        $imageUpload->deleteOld($foto, '', self::FOTO_PREFIX);
        $imageUpload->deleteOld($banner, '', self::BANNER_PREFIX);

        $logger->log('deletar', 'modpacks', "Deletou modpack '{$nome}' (#{$id})", $id);
        $cache->invalidate('modpacks');

        return back()->with('success', "Modpack '{$nome}' excluído com sucesso!");
    }

    public function storeVersao(
        Request $request,
        Modpack $modpack,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $versao = trim((string) $request->input('versao', ''));
        $request->merge(['versao' => $versao]);

        $validated = $request->validate([
            'versao' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9._+-]{1,50}$/',
                Rule::unique('modpack_versoes', 'versao')->where('modpack_id', $modpack->id),
            ],
            'changelog' => ['nullable', 'string', 'max:10000'],
            'tipo_origem' => ['nullable', 'string', Rule::in(['upload', 'url'])],
            'arquivo_url' => ['nullable', 'string', 'max:500'],
            'nome_arquivo' => ['nullable', 'string', 'max:255'],
            'is_latest' => ['boolean'],
            'ativo' => ['boolean'],
        ], [
            'versao.required' => 'Informe o número da versão (ex: 1.0.0).',
            'versao.regex' => 'Versão inválida. Use apenas letras, números, ".", "_", "+" ou "-".',
            'versao.unique' => "A versão '{$versao}' já existe para este modpack.",
        ]);

        if ($versao === '.' || str_contains($versao, '..')) {
            throw ValidationException::withMessages(['versao' => 'Versão inválida.']);
        }

        $tipoOrigem = $validated['tipo_origem'] ?? 'upload';
        $ativo = $request->boolean('ativo', true);
        $isLatestReq = $request->boolean('is_latest', true);
        $arquivoPath = null;
        $arquivoUrl = null;
        $nomeArquivo = '';
        $tamanhoBytes = null;
        $sha256 = null;

        if ($tipoOrigem === 'upload') {
            $file = $request->file('arquivo');
            if (! $file || ! $file->isValid()) {
                throw ValidationException::withMessages(['arquivo' => 'Envie um arquivo .zip válido para o modpack.']);
            }

            $ext = strtolower($file->getClientOriginalExtension());
            $tmpPath = $file->getRealPath();
            if ($ext !== 'zip' || ! $tmpPath || ! is_file($tmpPath)) {
                throw ValidationException::withMessages(['arquivo' => 'Apenas arquivos .zip são permitidos para modpacks.']);
            }

            $mime = $this->detectFileMime($tmpPath);
            if (! in_array($mime, self::ZIP_MIMES, true)) {
                throw ValidationException::withMessages(['arquivo' => "Arquivo inválido ({$mime}). Envie um pacote .zip válido."]);
            }

            $safeSlug = preg_replace('/[^a-z0-9_-]/', '', strtolower($modpack->slug)) ?: 'modpack';
            $safeVer = preg_replace('/[^A-Za-z0-9._-]/', '_', $versao) ?: '1';
            $nomeArquivo = "{$safeSlug}-v{$safeVer}.zip";
            $diskRelPath = "{$safeSlug}/{$nomeArquivo}";
            $arquivoPath = "assets/modpacks/arquivos/{$diskRelPath}";

            if (str_contains($diskRelPath, '..')) {
                throw ValidationException::withMessages(['arquivo' => 'Caminho de arquivo inválido.']);
            }

            $sha256 = hash_file('sha256', $tmpPath) ?: null;
            $tamanhoBytes = (int) filesize($tmpPath);

            Storage::disk('modpacks')->put($diskRelPath, (string) file_get_contents($tmpPath));
        } else {
            $arquivoUrl = trim((string) ($validated['arquivo_url'] ?? ''));
            if ($arquivoUrl === '' || ! filter_var($arquivoUrl, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $arquivoUrl)) {
                throw ValidationException::withMessages([
                    'arquivo_url' => 'Informe uma URL externa válida iniciando com http:// ou https://.',
                ]);
            }
            $customName = trim((string) ($validated['nome_arquivo'] ?? ''));
            $urlBase = basename((string) parse_url($arquivoUrl, PHP_URL_PATH));
            $nomeArquivo = substr($customName !== '' ? $customName : ($urlBase !== '' && $urlBase !== '/' ? $urlBase : "{$modpack->slug}-v{$versao}.zip"), 0, 255);
        }

        $autor = $request->user()?->resolvedEquipe()?->nick ?? $request->user()?->usuario;

        $versaoRow = DB::transaction(function () use (
            $modpack,
            $versao,
            $validated,
            $tipoOrigem,
            $arquivoPath,
            $arquivoUrl,
            $nomeArquivo,
            $tamanhoBytes,
            $sha256,
            $ativo,
            $isLatestReq,
            $autor
        ): ModpackVersao {
            $hasActive = ModpackVersao::query()
                ->where('modpack_id', $modpack->id)
                ->where('ativo', true)
                ->lockForUpdate()
                ->exists();

            $markLatest = $ativo && ($isLatestReq || ! $hasActive);
            if ($markLatest) {
                ModpackVersao::query()->where('modpack_id', $modpack->id)->update(['is_latest' => false]);
            }

            $created = ModpackVersao::query()->create([
                'modpack_id' => $modpack->id,
                'versao' => $versao,
                'changelog' => trim((string) ($validated['changelog'] ?? '')) ?: null,
                'tipo_origem' => $tipoOrigem,
                'arquivo_path' => $arquivoPath,
                'arquivo_url' => $arquivoUrl,
                'nome_arquivo' => $nomeArquivo,
                'tamanho_bytes' => $tamanhoBytes,
                'sha256' => $sha256,
                'is_latest' => $markLatest,
                'ativo' => $ativo,
                'downloads' => 0,
                'criado_por' => $autor,
            ]);

            $modpack->touch();

            return $created;
        });

        $logger->log('criar', 'modpacks', "Publicou versão '{$versao}' no modpack '{$modpack->nome}' (#{$modpack->id})", $versaoRow->id);
        $cache->invalidate('modpacks');

        return back()->with('success', "Versão '{$versao}' publicada com sucesso!");
    }

    public function updateVersao(
        Request $request,
        ModpackVersao $versao,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $validated = $request->validate([
            'changelog' => ['nullable', 'string', 'max:10000'],
            'arquivo_url' => ['nullable', 'string', 'max:500'],
            'ativo' => ['boolean'],
        ]);

        $ativo = $request->boolean('ativo', true);
        $updates = [
            'changelog' => trim((string) ($validated['changelog'] ?? '')) ?: null,
            'ativo' => $ativo,
        ];

        if ($versao->tipo_origem === 'url' && $request->filled('arquivo_url')) {
            $url = trim((string) $validated['arquivo_url']);
            if (! filter_var($url, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $url)) {
                throw ValidationException::withMessages(['arquivo_url' => 'URL externa inválida.']);
            }
            $updates['arquivo_url'] = $url;
        }

        if (! $ativo && $versao->is_latest) {
            $updates['is_latest'] = false;
        }

        DB::transaction(function () use ($versao, $updates): void {
            $versao->forceFill($updates)->save();
            $versao->modpack?->touch();
        });

        $logger->log('editar', 'modpacks', "Editou versão '{$versao->versao}' (#{$versao->id})", $versao->id);
        $cache->invalidate('modpacks');

        return back()->with('success', "Versão '{$versao->versao}' atualizada!");
    }

    public function promoverVersao(
        ModpackVersao $versao,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        DB::transaction(function () use ($versao): void {
            ModpackVersao::query()
                ->where('modpack_id', $versao->modpack_id)
                ->update(['is_latest' => false]);

            $versao->forceFill([
                'is_latest' => true,
                'ativo' => true,
            ])->save();

            $versao->modpack?->touch();
        });

        $logger->log('editar', 'modpacks', "Definiu versão '{$versao->versao}' como atual (#{$versao->id})", $versao->id);
        $cache->invalidate('modpacks');

        return back()->with('success', "Versão '{$versao->versao}' definida como versão atual!");
    }

    public function destroyVersao(
        ModpackVersao $versao,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $label = $versao->versao;
        $id = $versao->id;
        $modpackId = $versao->modpack_id;
        $wasLatest = (bool) $versao->is_latest;
        $filePath = $versao->arquivo_path;

        DB::transaction(function () use ($versao, $modpackId, $wasLatest): void {
            $versao->delete();

            if ($wasLatest) {
                $next = ModpackVersao::query()
                    ->where('modpack_id', $modpackId)
                    ->where('ativo', true)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->first();
                $next?->forceFill(['is_latest' => true])->save();
            }

            Modpack::query()->where('id', $modpackId)->update(['updated_at' => now()]);
        });

        if ($filePath) {
            $this->deleteSafeModpackFile($filePath);
        }

        $logger->log('deletar', 'modpacks', "Removeu versão '{$label}' (#{$id})", $id);
        $cache->invalidate('modpacks');

        return back()->with('success', "Versão '{$label}' removida com sucesso!");
    }

    /**
     * @return array{nome: string, slug: string, descricao: string|null, ativo: bool}
     */
    protected function validateModpack(Request $request, ?int $ignoreId = null): array
    {
        $nome = trim((string) $request->input('nome', ''));
        $rawSlug = trim((string) $request->input('slug', ''));
        $slug = Str::slug($rawSlug !== '' ? $rawSlug : $nome);

        $request->merge(['nome' => $nome, 'slug' => $slug]);

        $validated = $request->validate([
            'nome' => ['required', 'string', 'min:2', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('modpacks', 'slug')->ignore($ignoreId),
            ],
            'descricao' => ['nullable', 'string', 'max:5000'],
            'foto_upload' => ['nullable', 'file', 'max:5120'],
            'banner_upload' => ['nullable', 'file', 'max:5120'],
            'ativo' => ['boolean'],
        ], [
            'nome.required' => 'Informe o nome do modpack.',
            'slug.unique' => "Já existe um modpack com o slug '{$slug}'.",
        ]);

        return [
            'nome' => $validated['nome'],
            'slug' => $validated['slug'],
            'descricao' => trim((string) ($validated['descricao'] ?? '')) ?: null,
            'ativo' => $request->boolean('ativo', true),
        ];
    }

    protected function detectFileMime(string $path): string
    {
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = @finfo_file($finfo, $path);
                if (is_string($mime) && $mime !== '') {
                    return strtolower(trim($mime));
                }
            }
        }

        return 'application/octet-stream';
    }

    protected function deleteSafeModpackFile(string $relativePath): void
    {
        $clean = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (str_starts_with($clean, 'assets/modpacks/arquivos/')) {
            $clean = substr($clean, strlen('assets/modpacks/arquivos/'));
        }
        if ($clean === '' || str_contains($clean, '..')) {
            return;
        }
        Storage::disk('modpacks')->delete($clean);
    }
}
