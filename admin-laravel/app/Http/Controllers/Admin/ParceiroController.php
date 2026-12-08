<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Parceiro;
use App\Services\AdminImageUploadService;
use App\Services\AdminLoggerService;
use App\Services\LegacyCacheInvalidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ParceiroController extends Controller
{
    private const PUBLIC_PREFIX = '/assets/parceiros/';

    public function index(Request $request): Response
    {
        $busca = trim((string) $request->query('busca', ''));

        $query = Parceiro::query()->orderBy('nome');
        if ($busca !== '') {
            $query->where('nome', 'like', '%'.$busca.'%');
        }

        $parceiros = $query->get()->map(fn (Parceiro $p) => [
            'id' => $p->id,
            'nome' => $p->nome,
            'foto' => $p->foto,
            'youtube' => $p->youtube,
            'tiktok' => $p->tiktok,
            'instagram' => $p->instagram,
            'twitch' => $p->twitch,
            'kick' => $p->kick,
            'ativo' => (bool) $p->ativo,
            'criado_em_fmt' => $p->criado_em?->format('d/m/Y'),
            '_versao_hash' => $p->concurrencyHash(),
        ])->values();

        return Inertia::render('Admin/Parceiros/Index', [
            'parceiros' => $parceiros,
            'filters' => [
                'busca' => $busca,
            ],
        ]);
    }

    public function store(
        Request $request,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateParceiro($request);
        $foto = $this->resolveFoto($request, $imageUpload, null, $data['nome']);

        $parceiro = Parceiro::query()->create([
            'nome' => $data['nome'],
            'foto' => $foto,
            'youtube' => $data['youtube'],
            'tiktok' => $data['tiktok'],
            'instagram' => $data['instagram'],
            'twitch' => $data['twitch'],
            'kick' => $data['kick'],
            'ativo' => $data['ativo'],
            'criado_em' => now('America/Sao_Paulo'),
        ]);

        $logger->log('criar', 'parceiros', "Criou parceiro '{$parceiro->nome}'", $parceiro->id);
        $cache->invalidate('parceiros');

        return back()->with('success', "Parceiro '{$parceiro->nome}' cadastrado com sucesso!");
    }

    public function update(
        Request $request,
        Parceiro $parceiro,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateParceiro($request);
        $parceiro = $parceiro->assertConcurrencyOrAbort($request->input('_versao_hash'));

        $foto = $this->resolveFoto($request, $imageUpload, $parceiro->foto, $data['nome']);

        $parceiro->forceFill([
            'nome' => $data['nome'],
            'foto' => $foto,
            'youtube' => $data['youtube'],
            'tiktok' => $data['tiktok'],
            'instagram' => $data['instagram'],
            'twitch' => $data['twitch'],
            'kick' => $data['kick'],
            'ativo' => $data['ativo'],
        ])->save();

        $logger->log('editar', 'parceiros', "Editou parceiro '{$parceiro->nome}' (#{$parceiro->id})", $parceiro->id);
        $cache->invalidate('parceiros');

        return back()->with('success', "Parceiro '{$parceiro->nome}' atualizado com sucesso!");
    }

    public function toggle(
        Parceiro $parceiro,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $novo = ! (bool) $parceiro->ativo;
        $parceiro->forceFill(['ativo' => $novo])->save();

        $logger->log('toggle', 'parceiros', ($novo ? 'Ativou' : 'Desativou')." parceiro '{$parceiro->nome}' (#{$parceiro->id})", $parceiro->id);
        $cache->invalidate('parceiros');

        return back()->with('success', $novo
            ? "Parceiro '{$parceiro->nome}' ativado com sucesso!"
            : "Parceiro '{$parceiro->nome}' desativado com sucesso!");
    }

    public function destroy(
        Parceiro $parceiro,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $nome = $parceiro->nome;
        $id = $parceiro->id;
        $foto = $parceiro->foto;

        $parceiro->delete();
        $imageUpload->deleteOld($foto, '', self::PUBLIC_PREFIX);

        $logger->log('deletar', 'parceiros', "Deletou parceiro '{$nome}' (#{$id})", $id);
        $cache->invalidate('parceiros');

        return back()->with('success', "Parceiro '{$nome}' excluído com sucesso!");
    }

    /**
     * @return array{nome: string, youtube: string|null, tiktok: string|null, instagram: string|null, twitch: string|null, kick: string|null, ativo: bool}
     */
    protected function validateParceiro(Request $request): array
    {
        $validated = $request->validate([
            'nome' => ['required', 'string', 'max:100'],
            'youtube' => ['nullable', 'string', 'max:255'],
            'tiktok' => ['nullable', 'string', 'max:255'],
            'instagram' => ['nullable', 'string', 'max:255'],
            'twitch' => ['nullable', 'string', 'max:255'],
            'kick' => ['nullable', 'string', 'max:255'],
            'foto_url' => ['nullable', 'string', 'max:500'],
            'foto_upload' => ['nullable', 'file', 'max:5120'],
            'ativo' => ['boolean'],
        ], [
            'nome.required' => 'O nome do parceiro é obrigatório.',
            'nome.max' => 'O nome do parceiro pode ter no máximo 100 caracteres.',
        ]);

        return [
            'nome' => trim($validated['nome']),
            'youtube' => $this->normalizeUrl($validated['youtube'] ?? null),
            'tiktok' => $this->normalizeUrl($validated['tiktok'] ?? null),
            'instagram' => $this->normalizeUrl($validated['instagram'] ?? null),
            'twitch' => $this->normalizeUrl($validated['twitch'] ?? null),
            'kick' => $this->normalizeUrl($validated['kick'] ?? null),
            'ativo' => $request->boolean('ativo', true),
        ];
    }

    protected function resolveFoto(
        Request $request,
        AdminImageUploadService $imageUpload,
        ?string $currentFoto,
        string $nome
    ): ?string {
        if ($request->hasFile('foto_upload')) {
            try {
                $stored = $imageUpload->store($request->file('foto_upload'), [
                    'directory' => 'parceiros',
                    'prefix' => Str::slug($nome, '_').'_',
                    'max_bytes' => 5 * 1024 * 1024,
                    'quality' => 90,
                ]);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['foto_upload' => $e->getMessage()]);
            }

            $imageUpload->deleteOld($currentFoto, $stored['url'], self::PUBLIC_PREFIX);

            return $stored['url'];
        }

        if ($request->boolean('remover_foto')) {
            $imageUpload->deleteOld($currentFoto, '', self::PUBLIC_PREFIX);

            return null;
        }

        $fotoUrl = trim((string) $request->input('foto_url', ''));
        if ($fotoUrl !== '') {
            if (! filter_var($fotoUrl, FILTER_VALIDATE_URL) && ! str_starts_with($fotoUrl, '/assets/')) {
                throw ValidationException::withMessages([
                    'foto_url' => 'Link da foto inválido. Use http://, https:// ou /assets/.',
                ]);
            }
            $imageUpload->deleteOld($currentFoto, $fotoUrl, self::PUBLIC_PREFIX);

            return $fotoUrl;
        }

        return $currentFoto;
    }

    protected function normalizeUrl(?string $url): ?string
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '') {
            return null;
        }

        return preg_match('#^https?://#i', $trimmed)
            ? $trimmed
            : 'https://'.ltrim($trimmed, '/');
    }
}
