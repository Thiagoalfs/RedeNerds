<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Servidor;
use App\Models\WikiArtigo;
use App\Models\WikiCategoria;
use App\Services\AdminImageUploadService;
use App\Services\AdminLoggerService;
use App\Services\LegacyCacheInvalidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WikiController extends Controller
{
    public function index(Request $request): Response
    {
        $busca = trim((string) $request->query('busca', ''));
        $servidorId = trim((string) $request->query('servidor_id', ''));
        $categoriaId = trim((string) $request->query('categoria_id', ''));
        $status = trim((string) $request->query('status', ''));

        $servidores = Servidor::query()
            ->orderBy('servername')
            ->get(['id', 'servername', 'nome', 'themecolor', 'enabled']);

        $categorias = WikiCategoria::query()
            ->with('servidor:id,servername,nome,themecolor')
            ->withCount('artigos')
            ->orderBy('servidor_id')
            ->orderBy('ordem')
            ->orderBy('id')
            ->get();

        $artigosQuery = WikiArtigo::query()
            ->with(['categoria.servidor:id,servername,nome,themecolor'])
            ->orderByDesc('id');

        if ($busca !== '') {
            $artigosQuery->where(function ($q) use ($busca): void {
                $q->where('titulo', 'like', '%'.$busca.'%')
                    ->orWhere('autor', 'like', '%'.$busca.'%')
                    ->orWhere('slug', 'like', '%'.$busca.'%');
            });
        }

        if ($categoriaId !== '' && ctype_digit($categoriaId)) {
            $artigosQuery->where('categoria_id', (int) $categoriaId);
        } elseif ($servidorId !== '' && ctype_digit($servidorId)) {
            $catIds = $categorias->where('servidor_id', (int) $servidorId)->pluck('id');
            $artigosQuery->whereIn('categoria_id', $catIds);
        }

        if ($status === 'publicado') {
            $artigosQuery->where('publicado', true);
        } elseif ($status === 'oculto') {
            $artigosQuery->where('publicado', false);
        }

        $wikiVal = DB::table('site_config')->where('chave', 'wiki_habilitada')->value('valor');
        $wikiHabilitada = $wikiVal === null ? true : in_array(strtolower((string) $wikiVal), ['1', 'true'], true);

        return Inertia::render('Admin/Wiki/Index', [
            'artigos' => $artigosQuery->get()->map(function (WikiArtigo $a): array {
                $cat = $a->categoria;
                $srv = $cat?->servidor;

                return [
                    'id' => $a->id,
                    'categoria_id' => $a->categoria_id,
                    'categoria_nome' => $cat?->nome ?? 'Sem categoria',
                    'servidor_id' => $srv?->id,
                    'servidor_nome' => $srv?->servername ?? 'Servidor',
                    'servidor_slug' => $srv?->nome ?? '',
                    'servidor_cor' => $srv?->themecolor ?? '#64748b',
                    'titulo' => $a->titulo,
                    'slug' => $a->slug,
                    'conteudo' => $a->conteudo,
                    'autor' => $a->autor,
                    'publicado' => (bool) $a->publicado,
                    'ordem' => 0,
                    'visualizacoes' => (int) $a->visualizacoes,
                    'criado_em_fmt' => $a->criado_em?->format('d/m/Y H:i'),
                    '_versao_hash' => $a->concurrencyHash(),
                ];
            })->values(),
            'categorias' => $categorias->map(fn (WikiCategoria $c) => [
                'id' => $c->id,
                'servidor_id' => $c->servidor_id,
                'servidor_nome' => $c->servidor?->servername ?? 'Servidor',
                'nome' => $c->nome,
                'slug' => $c->slug,
                'icone' => $c->icone,
                'ordem' => (int) $c->ordem,
                'artigos_count' => (int) $c->artigos_count,
                '_versao_hash' => $c->concurrencyHash(),
            ])->values(),
            'servidores' => $servidores->map(fn (Servidor $s) => [
                'id' => $s->id,
                'servername' => $s->servername,
                'themecolor' => $s->themecolor ?? '#64748b',
            ])->values(),
            'wikiHabilitada' => $wikiHabilitada,
            'filters' => [
                'busca' => $busca,
                'servidor_id' => $servidorId,
                'categoria_id' => $categoriaId,
                'status' => $status,
            ],
        ]);
    }

    public function store(
        Request $request,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateArtigo($request);
        $slug = $this->uniqueArtigoSlug($data['categoria_id'], $data['slug']);
        $autor = $request->user()?->resolvedEquipe()?->nick ?? $request->user()?->usuario ?? 'Admin';

        $agora = now('America/Sao_Paulo');
        $artigo = WikiArtigo::query()->create([
            'categoria_id' => $data['categoria_id'],
            'titulo' => $data['titulo'],
            'slug' => $slug,
            'conteudo' => $data['conteudo'],
            'autor' => $autor,
            'publicado' => $data['publicado'],
            'visualizacoes' => 0,
            'criado_em' => $agora,
            'atualizado_em' => $agora,
        ]);

        $logger->log('criar', 'wiki', "Criou artigo '{$artigo->titulo}'", $artigo->id);
        $cache->invalidate('wiki');

        return back()->with('success', "Artigo '{$artigo->titulo}' criado com sucesso!");
    }

    public function update(
        Request $request,
        WikiArtigo $artigo,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateArtigo($request);
        $artigo = $artigo->assertConcurrencyOrAbort($request->input('_versao_hash'));
        $slug = $this->uniqueArtigoSlug($data['categoria_id'], $data['slug'], $artigo->id);

        $artigo->forceFill([
            'categoria_id' => $data['categoria_id'],
            'titulo' => $data['titulo'],
            'slug' => $slug,
            'conteudo' => $data['conteudo'],
            'publicado' => $data['publicado'],
            'atualizado_em' => now('America/Sao_Paulo'),
        ])->save();

        $logger->log('editar', 'wiki', "Editou artigo '{$artigo->titulo}' (#{$artigo->id})", $artigo->id);
        $cache->invalidate('wiki');

        return back()->with('success', "Artigo '{$artigo->titulo}' atualizado com sucesso!");
    }

    public function toggle(
        WikiArtigo $artigo,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $novo = ! (bool) $artigo->publicado;
        $artigo->forceFill(['publicado' => $novo])->save();

        $logger->log('toggle', 'wiki', ($novo ? 'Publicou' : 'Ocultou')." artigo '{$artigo->titulo}' (#{$artigo->id})", $artigo->id);
        $cache->invalidate('wiki');

        return back()->with('success', $novo
            ? "Artigo '{$artigo->titulo}' publicado!"
            : "Artigo '{$artigo->titulo}' ocultado!");
    }

    public function destroy(
        WikiArtigo $artigo,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $id = $artigo->id;
        $titulo = $artigo->titulo;
        $artigo->delete();

        $logger->log('deletar', 'wiki', "Deletou artigo '{$titulo}' (#{$id})", $id);
        $cache->invalidate('wiki');

        return back()->with('success', "Artigo '{$titulo}' excluído com sucesso!");
    }

    public function toggleGeral(
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $atual = DB::table('site_config')->where('chave', 'wiki_habilitada')->value('valor');
        $estaAtiva = $atual === null ? true : in_array(strtolower((string) $atual), ['1', 'true'], true);
        $novoEstado = ! $estaAtiva;

        DB::table('site_config')->updateOrInsert(
            ['chave' => 'wiki_habilitada'],
            ['valor' => $novoEstado ? '1' : '0']
        );

        $logger->log('toggle', 'wiki', ($novoEstado ? 'Ativou' : 'Ocultou').' a Wiki pública no site');
        $cache->invalidate('wiki');

        return back()->with('success', $novoEstado
            ? 'Wiki pública ativada no site!'
            : 'Wiki pública ocultada no site.');
    }

    public function uploadImage(
        Request $request,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger
    ): JsonResponse {
        $file = $request->file('imagem') ?? $request->file('file') ?? $request->file('image');
        if (! $file) {
            return response()->json(['success' => false, 'erro' => 'Nenhum arquivo de imagem enviado.'], 422);
        }

        $orig = pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME);
        $slug = substr(Str::slug($orig), 0, 40) ?: 'wiki_img';

        try {
            $stored = $imageUpload->store($file, [
                'directory' => 'images/wiki',
                'prefix' => $slug.'_',
                'max_bytes' => 8 * 1024 * 1024,
                'convert_to_webp' => $imageUpload->detectMime((string) $file->getRealPath()) !== 'image/gif',
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'erro' => $e->getMessage()], 422);
        }

        $logger->log('upload', 'wiki', "Enviou imagem da wiki '{$orig}'", null, ['url' => $stored['url']]);

        return response()->json([
            'success' => true,
            'url' => $stored['url'],
            'filename' => $stored['filename'],
        ]);
    }

    public function storeCategoria(
        Request $request,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateCategoria($request);
        $ordem = $data['ordem'] > 0
            ? $data['ordem']
            : ((int) WikiCategoria::query()->where('servidor_id', $data['servidor_id'])->max('ordem') + 1);

        $slug = $this->uniqueCategoriaSlug($data['servidor_id'], Str::slug($data['nome']) ?: 'categoria');

        $cat = WikiCategoria::query()->create([
            'servidor_id' => $data['servidor_id'],
            'nome' => $data['nome'],
            'slug' => $slug,
            'icone' => $data['icone'],
            'ordem' => $ordem,
        ]);

        $logger->log('criar', 'wiki', "Criou categoria da wiki '{$cat->nome}'", $cat->id);
        $cache->invalidate('wiki');

        return back()->with('success', "Categoria '{$cat->nome}' criada com sucesso!");
    }

    public function updateCategoria(
        Request $request,
        WikiCategoria $categoria,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateCategoria($request, $categoria->servidor_id);
        $categoria = $categoria->assertConcurrencyOrAbort($request->input('_versao_hash'));
        $slug = $this->uniqueCategoriaSlug($categoria->servidor_id, Str::slug($data['nome']) ?: 'categoria', $categoria->id);

        $categoria->forceFill([
            'nome' => $data['nome'],
            'slug' => $slug,
            'icone' => $data['icone'],
            'ordem' => $data['ordem'] > 0 ? $data['ordem'] : $categoria->ordem,
        ])->save();

        $logger->log('editar', 'wiki', "Editou categoria da wiki '{$categoria->nome}' (#{$categoria->id})", $categoria->id);
        $cache->invalidate('wiki');

        return back()->with('success', "Categoria '{$categoria->nome}' atualizada com sucesso!");
    }

    public function reorderCategorias(
        Request $request,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $request->validate([
            'id' => ['required', 'integer', 'exists:wiki_categorias,id'],
            'direction' => ['required', 'string', Rule::in(['up', 'down', 'subir', 'descer'])],
        ]);

        $target = WikiCategoria::query()->findOrFail((int) $data['id']);
        $cats = WikiCategoria::query()
            ->where('servidor_id', $target->servidor_id)
            ->orderBy('ordem')
            ->orderBy('id')
            ->get()
            ->values();

        $idx = $cats->search(fn (WikiCategoria $c) => $c->id === $target->id);
        $isUp = in_array($data['direction'], ['up', 'subir'], true);
        $swapIdx = $isUp ? $idx - 1 : $idx + 1;

        if ($idx === false || $swapIdx < 0 || $swapIdx >= $cats->count()) {
            return back();
        }

        DB::transaction(function () use ($cats, $idx, $swapIdx): void {
            $items = $cats->all();
            [$items[$idx], $items[$swapIdx]] = [$items[$swapIdx], $items[$idx]];
            foreach ($items as $pos => $item) {
                $item->forceFill(['ordem' => $pos + 1])->save();
            }
        });

        $logger->log('reordenar', 'wiki', 'Reordenou categorias da wiki');
        $cache->invalidate('wiki');

        return back()->with('success', 'Ordem das categorias atualizada!');
    }

    public function destroyCategoria(
        WikiCategoria $categoria,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $count = $categoria->artigos()->count();
        if ($count > 0) {
            return back()->with('error', "Não é possível excluir '{$categoria->nome}' pois há {$count} artigo(s) vinculado(s).");
        }

        $id = $categoria->id;
        $nome = $categoria->nome;
        $categoria->delete();

        $logger->log('deletar', 'wiki', "Deletou categoria da wiki '{$nome}' (#{$id})", $id);
        $cache->invalidate('wiki');

        return back()->with('success', "Categoria '{$nome}' removida com sucesso!");
    }

    /**
     * @return array{categoria_id: int, titulo: string, slug: string, conteudo: string, publicado: bool, ordem: int}
     */
    protected function validateArtigo(Request $request): array
    {
        $validated = $request->validate([
            'categoria_id' => ['required', 'integer', 'exists:wiki_categorias,id'],
            'titulo' => ['required', 'string', 'min:2', 'max:200'],
            'slug' => ['nullable', 'string', 'max:220'],
            'conteudo' => ['required', 'string', 'max:100000'],
            'publicado' => ['boolean'],
            'ordem' => ['nullable', 'integer', 'min:0'],
        ], [
            'categoria_id.required' => 'Selecione uma categoria.',
            'titulo.required' => 'Informe o título do artigo.',
            'conteudo.required' => 'Informe o conteúdo do artigo.',
        ]);

        $titulo = trim($validated['titulo']);
        $slug = Str::slug(trim((string) ($validated['slug'] ?? '')) ?: $titulo) ?: 'artigo';

        return [
            'categoria_id' => (int) $validated['categoria_id'],
            'titulo' => $titulo,
            'slug' => substr($slug, 0, 200),
            'conteudo' => $validated['conteudo'],
            'publicado' => $request->boolean('publicado', true),
            'ordem' => (int) ($validated['ordem'] ?? 0),
        ];
    }

    /**
     * @return array{servidor_id: int, nome: string, icone: string, ordem: int}
     */
    protected function validateCategoria(Request $request, ?int $fixedServidorId = null): array
    {
        if ($fixedServidorId !== null) {
            $request->merge(['servidor_id' => $fixedServidorId]);
        }

        $validated = $request->validate([
            'servidor_id' => ['required', 'integer', 'exists:servidores,id'],
            'nome' => ['required', 'string', 'min:2', 'max:100'],
            'icone' => ['nullable', 'string', 'max:80'],
            'ordem' => ['nullable', 'integer', 'min:0'],
        ], [
            'servidor_id.required' => 'Selecione o servidor.',
            'nome.required' => 'Informe o nome da categoria.',
        ]);

        return [
            'servidor_id' => (int) $validated['servidor_id'],
            'nome' => trim($validated['nome']),
            'icone' => trim((string) ($validated['icone'] ?? '')) ?: 'fa-solid fa-folder',
            'ordem' => (int) ($validated['ordem'] ?? 0),
        ];
    }

    protected function uniqueArtigoSlug(int $categoriaId, string $baseSlug, ?int $ignoreId = null): string
    {
        $slug = $baseSlug;
        $i = 2;
        while (
            WikiArtigo::query()
                ->where('categoria_id', $categoriaId)
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = substr($baseSlug, 0, 190).'-'.$i++;
        }

        return $slug;
    }

    protected function uniqueCategoriaSlug(int $servidorId, string $baseSlug, ?int $ignoreId = null): string
    {
        $slug = $baseSlug;
        $i = 2;
        while (
            WikiCategoria::query()
                ->where('servidor_id', $servidorId)
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = substr($baseSlug, 0, 110).'-'.$i++;
        }

        return $slug;
    }
}
