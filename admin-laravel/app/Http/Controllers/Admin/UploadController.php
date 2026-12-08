<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteUpload;
use App\Services\AdminImageUploadService;
use App\Services\AdminLoggerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UploadController extends Controller
{
    public function index(Request $request): Response
    {
        $pastaFiltro = $this->normalizeFolder((string) $request->query('pasta', '')) ?? '';
        $busca = trim((string) $request->query('busca', ''));

        $query = SiteUpload::query()->orderByDesc('criado_em')->orderByDesc('id');

        if ($pastaFiltro !== '') {
            $query->where('pasta', $pastaFiltro);
        }

        if ($busca !== '') {
            $like = '%'.$busca.'%';
            $query->where(function ($q) use ($like): void {
                $q->where('nome', 'like', $like)
                    ->orWhere('caminho_publico', 'like', $like)
                    ->orWhere('pasta', 'like', $like)
                    ->orWhere('autor_nome', 'like', $like);
            });
        }

        $baseUrl = rtrim((string) config('redenerds.site_url', 'https://redenerds.com.br'), '/');

        $uploads = $query->paginate(15)->withQueryString()->through(fn (SiteUpload $u) => [
            'id' => $u->id,
            'nome' => $u->nome,
            'pasta' => $u->pasta,
            'caminho_publico' => $u->caminho_publico,
            'url_completa' => $baseUrl.$u->caminho_publico,
            'tamanho_bytes' => (int) $u->tamanho_bytes,
            'autor_nome' => $u->autor_nome,
            'criado_em_fmt' => $u->criado_em?->format('d/m/Y H:i'),
        ]);

        return Inertia::render('Admin/Upload/Index', [
            'uploads' => $uploads,
            'pastas' => $this->listAvailableFolders(),
            'filters' => [
                'pasta' => $pastaFiltro,
                'busca' => $busca,
            ],
        ]);
    }

    public function store(
        Request $request,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger
    ): RedirectResponse {
        $request->validate([
            'pasta' => ['required', 'string', 'max:80'],
            'nova_pasta' => ['nullable', 'string', 'max:80'],
            'nome_custom' => ['nullable', 'string', 'max:160'],
            'imagem' => ['required', 'file', 'max:10240'],
        ], [
            'imagem.required' => 'Selecione uma imagem para enviar.',
            'imagem.max' => 'A imagem deve ter no máximo 10MB.',
        ]);

        $pastaRaw = (string) $request->input('pasta');
        $pastaAlvo = $pastaRaw === '__nova__'
            ? (string) $request->input('nova_pasta', '')
            : $pastaRaw;

        $pasta = $this->normalizeFolder($pastaAlvo);
        if ($pasta === null) {
            throw ValidationException::withMessages([
                'pasta' => 'Pasta inválida. Use apenas letras, números, hífen, underline ou subpastas dentro de assets/.',
            ]);
        }

        $file = $request->file('imagem');
        $nomeCustom = trim((string) $request->input('nome_custom', ''));
        $nomeOriginal = pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME);
        $slug = Str::slug($nomeCustom !== '' ? $nomeCustom : ($nomeOriginal ?: 'imagem'));
        if ($slug === '') {
            $slug = 'imagem';
        }
        $slug = substr($slug, 0, 60);

        try {
            $stored = $imageUpload->store($file, [
                'directory' => $pasta,
                'slug' => $slug,
                'max_bytes' => 10 * 1024 * 1024,
                'quality' => 88,
            ]);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['imagem' => $e->getMessage()]);
        }

        $user = $request->user();
        $autorNome = trim((string) ($user?->resolvedEquipe()?->nick ?? $user?->usuario ?? 'Admin'));
        $nomeExibicao = mb_substr($nomeCustom !== '' ? $nomeCustom : (string) $file->getClientOriginalName(), 0, 160, 'UTF-8');

        $upload = SiteUpload::query()->create([
            'nome' => $nomeExibicao,
            'pasta' => $pasta,
            'caminho_publico' => $stored['url'],
            'tamanho_bytes' => $stored['size'],
            'usuario_id' => $user?->id,
            'autor_nome' => mb_substr($autorNome !== '' ? $autorNome : 'Admin', 0, 100, 'UTF-8'),
            'criado_em' => now('America/Sao_Paulo'),
        ]);

        $logger->log('upload', 'upload', "Enviou imagem '{$upload->nome}' em {$upload->caminho_publico}", $upload->id);

        return back()->with('success', 'Imagem enviada com sucesso!');
    }

    public function destroy(SiteUpload $upload, AdminLoggerService $logger): RedirectResponse
    {
        $nome = $upload->nome;
        $caminho = $upload->caminho_publico;
        $id = $upload->id;

        if (str_starts_with($caminho, '/assets/')) {
            $relative = ltrim(substr($caminho, strlen('/assets/')), '/');
            if ($relative !== '' && ! str_contains($relative, '..')) {
                Storage::disk('public_assets')->delete($relative);
            }
        }

        $upload->delete();
        $logger->log('deletar', 'upload', "Deletou imagem '{$nome}' ({$caminho})", $id);

        return back()->with('success', "Imagem '{$nome}' excluída com sucesso!");
    }

    protected function normalizeFolder(string $pasta): ?string
    {
        $clean = trim(str_replace('\\', '/', $pasta), "/ \t\n\r\0\x0B");
        if ($clean === '' || strlen($clean) > 80 || str_contains($clean, '..') || str_contains($clean, "\0")) {
            return null;
        }
        if (preg_match('/^[a-zA-Z0-9_-]+(?:\/[a-zA-Z0-9_-]+)*$/', $clean) !== 1) {
            return null;
        }
        $first = strtolower(explode('/', $clean, 2)[0]);
        if ($first === 'fonts') {
            return null;
        }

        return $clean;
    }

    /**
     * @return array<int, string>
     */
    protected function listAvailableFolders(): array
    {
        $folders = [];

        try {
            foreach (Storage::disk('public_assets')->allDirectories() as $dir) {
                $norm = $this->normalizeFolder((string) $dir);
                if ($norm !== null) {
                    $folders[] = $norm;
                }
            }
        } catch (\Throwable) {
            // Disk root may not exist yet in fresh test environments.
        }

        foreach (SiteUpload::query()->distinct()->pluck('pasta') as $dbPasta) {
            $norm = $this->normalizeFolder((string) $dbPasta);
            if ($norm !== null) {
                $folders[] = $norm;
            }
        }

        if ($folders === []) {
            $folders = ['images', 'novidades', 'servidores'];
        }

        $folders = array_values(array_unique($folders));
        sort($folders, SORT_NATURAL | SORT_FLAG_CASE);

        return $folders;
    }
}
