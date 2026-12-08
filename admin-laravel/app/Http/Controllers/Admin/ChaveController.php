<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\HandlesRichAdminInputs;
use App\Http\Controllers\Controller;
use App\Models\Chave;
use App\Models\ChaveCategoria;
use App\Models\Servidor;
use App\Services\AdminImageUploadService;
use App\Services\AdminLoggerService;
use App\Services\LegacyCacheInvalidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ChaveController extends Controller
{
    use HandlesRichAdminInputs;

    private const IMG_PREFIX = '/assets/chaves/';

    public function index(Request $request): Response
    {
        $servidorId = trim((string) $request->query('servidor_id', ''));
        $categoriaId = trim((string) $request->query('categoria_id', ''));
        $busca = trim((string) $request->query('busca', ''));

        $servidores = Servidor::query()
            ->orderBy('servername')
            ->get(['id', 'servername', 'nome', 'themecolor', 'enabled']);

        $servidoresMap = $servidores->keyBy('id');

        $categorias = ChaveCategoria::query()
            ->withCount('chaves')
            ->orderBy('ordem')
            ->orderBy('nome')
            ->get();

        $categoriasMap = $categorias->keyBy('id');

        $query = Chave::query()
            ->orderByRaw('COALESCE(servidor_id, 0) DESC')
            ->orderBy('preco')
            ->orderBy('id');

        if ($servidorId !== '' && ctype_digit($servidorId)) {
            $query->where('servidor_id', (int) $servidorId);
        }

        if ($categoriaId === 'sem_categoria') {
            $query->whereNull('categoria_id');
        } elseif ($categoriaId !== '' && ctype_digit($categoriaId)) {
            $query->where('categoria_id', (int) $categoriaId);
        }

        if ($busca !== '') {
            $query->where(function ($q) use ($busca): void {
                $q->where('nome', 'like', '%'.$busca.'%')
                    ->orWhere('packageId', 'like', '%'.$busca.'%');
            });
        }

        $chaves = $query->get()->map(function (Chave $c) use ($servidoresMap, $categoriasMap): array {
            $srv = $c->servidor_id ? $servidoresMap->get($c->servidor_id) : null;
            $cat = $c->categoria_id ? $categoriasMap->get($c->categoria_id) : null;

            return [
                'id' => $c->id,
                'servidor_id' => $c->servidor_id,
                'servidor_nome' => $srv?->servername ?? ($c->servidor ?: 'Servidor'),
                'servidor_cor' => $srv?->themecolor ?? '#F59E0B',
                'servidor_enabled' => $srv ? (bool) $srv->enabled : true,
                'categoria_id' => $c->categoria_id,
                'categoria_nome' => $cat?->nome,
                'nome' => $c->nome,
                'imagem' => $c->imagem,
                'packageId' => $c->packageId,
                'preco' => (float) $c->preco,
                'destaque' => (bool) $c->destaque,
                'permite_multiplo' => (bool) $c->permite_multiplo,
                'ativo' => (bool) $c->ativo,
                'cor1' => $c->cor1 ?? '#FFD700',
                'cor2' => $c->cor2 ?? '#FFA500',
                'cor_tipo' => $c->cor_tipo === 'string' ? 'string' : 'colorwheel',
                'cor_string' => $c->cor_string ?? '',
                'vantagens' => is_array($c->vantagens) ? $c->vantagens : [],
                '_versao_hash' => $c->concurrencyHash(),
            ];
        })->values();

        return Inertia::render('Admin/Chaves/Index', [
            'chaves' => $chaves,
            'categorias' => $categorias->map(fn (ChaveCategoria $cat) => [
                'id' => $cat->id,
                'nome' => $cat->nome,
                'slug' => $cat->slug,
                'icone' => $cat->icone,
                'ordem' => (int) $cat->ordem,
                'ativo' => (bool) $cat->ativo,
                'chaves_count' => (int) $cat->chaves_count,
                '_versao_hash' => $cat->concurrencyHash(),
            ])->values(),
            'servidores' => $servidores->map(fn (Servidor $s) => [
                'id' => $s->id,
                'servername' => $s->servername,
                'themecolor' => $s->themecolor ?? '#F59E0B',
                'enabled' => (bool) $s->enabled,
            ])->values(),
            'filters' => [
                'servidor_id' => $servidorId,
                'categoria_id' => $categoriaId,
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
        $data = $this->validateChave($request);
        $imagem = $this->resolveImageField(
            $request,
            $imageUpload,
            null,
            'imagem_upload',
            'imagem_url',
            'remover_imagem',
            'chaves',
            self::IMG_PREFIX,
            $data['nome']
        );

        $packageId = $data['packageId'] !== ''
            ? $data['packageId']
            : $this->generatePackageId($data['nome'], 'chave_');

        $chave = Chave::query()->create([
            'servidor_id' => $data['servidor_id'],
            'servidor' => $data['servidor_nome'],
            'categoria_id' => $data['categoria_id'],
            'nome' => $data['nome'],
            'imagem' => $imagem,
            'packageId' => $packageId,
            'preco' => $data['preco'],
            'destaque' => $data['destaque'],
            'permite_multiplo' => $data['permite_multiplo'],
            'ativo' => $data['ativo'],
            'cor1' => $data['style']['cor1'],
            'cor2' => $data['style']['cor2'],
            'cor_tipo' => $data['style']['cor_tipo'],
            'cor_string' => $data['style']['cor_string'],
            'vantagens' => $data['vantagens'] !== [] ? $data['vantagens'] : null,
            'criado_em' => now('America/Sao_Paulo'),
        ]);

        $logger->log('criar', 'chaves', "Criou pacote '{$chave->nome}' (R$ {$data['preco']})", $chave->id);
        $cache->invalidate('vips', 'chaves');

        return back()->with('success', "Pacote '{$chave->nome}' cadastrado com sucesso!");
    }

    public function update(
        Request $request,
        Chave $chave,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateChave($request);
        $chave = $chave->assertConcurrencyOrAbort($request->input('_versao_hash'));

        $imagem = $this->resolveImageField(
            $request,
            $imageUpload,
            $chave->imagem,
            'imagem_upload',
            'imagem_url',
            'remover_imagem',
            'chaves',
            self::IMG_PREFIX,
            $data['nome']
        );

        $packageId = $data['packageId'] !== ''
            ? $data['packageId']
            : ($chave->packageId ?: $this->generatePackageId($data['nome'], 'chave_'));

        $chave->forceFill([
            'servidor_id' => $data['servidor_id'],
            'servidor' => $data['servidor_nome'],
            'categoria_id' => $data['categoria_id'],
            'nome' => $data['nome'],
            'imagem' => $imagem,
            'packageId' => $packageId,
            'preco' => $data['preco'],
            'destaque' => $data['destaque'],
            'permite_multiplo' => $data['permite_multiplo'],
            'ativo' => $data['ativo'],
            'cor1' => $data['style']['cor1'],
            'cor2' => $data['style']['cor2'],
            'cor_tipo' => $data['style']['cor_tipo'],
            'cor_string' => $data['style']['cor_string'],
            'vantagens' => $data['vantagens'] !== [] ? $data['vantagens'] : null,
        ])->save();

        $logger->log('editar', 'chaves', "Editou pacote '{$chave->nome}' (#{$chave->id})", $chave->id);
        $cache->invalidate('vips', 'chaves');

        return back()->with('success', "Pacote '{$chave->nome}' atualizado com sucesso!");
    }

    public function toggle(
        Chave $chave,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $novo = ! (bool) $chave->ativo;
        $chave->forceFill(['ativo' => $novo])->save();

        $logger->log('toggle', 'chaves', ($novo ? 'Ativou' : 'Desativou')." pacote '{$chave->nome}' (#{$chave->id})", $chave->id);
        $cache->invalidate('vips', 'chaves');

        return back()->with('success', $novo
            ? "Pacote '{$chave->nome}' ativado com sucesso!"
            : "Pacote '{$chave->nome}' desativado com sucesso!");
    }

    public function destroy(
        Chave $chave,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $id = $chave->id;
        $nome = $chave->nome;
        $imagem = $chave->imagem;

        $chave->delete();
        $imageUpload->deleteOld($imagem, '', self::IMG_PREFIX);

        $logger->log('deletar', 'chaves', "Deletou pacote '{$nome}' (#{$id})", $id);
        $cache->invalidate('vips', 'chaves');

        return back()->with('success', "Pacote '{$nome}' excluído com sucesso!");
    }

    public function storeCategoria(
        Request $request,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateCategoria($request);
        $ordem = $data['ordem'] > 0
            ? $data['ordem']
            : ((int) ChaveCategoria::query()->max('ordem') + 1);

        $cat = ChaveCategoria::query()->create([
            'nome' => $data['nome'],
            'slug' => $data['slug'],
            'icone' => $data['icone'],
            'ordem' => $ordem,
            'ativo' => $data['ativo'],
            'criado_em' => now('America/Sao_Paulo'),
        ]);

        $logger->log('criar', 'chaves', "Criou categoria de pacotes '{$cat->nome}'", $cat->id);
        $cache->invalidate('vips', 'chaves');

        return back()->with('success', "Categoria '{$cat->nome}' criada com sucesso!");
    }

    public function updateCategoria(
        Request $request,
        ChaveCategoria $categoria,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateCategoria($request, $categoria->id);
        $categoria = $categoria->assertConcurrencyOrAbort($request->input('_versao_hash'));

        $categoria->forceFill([
            'nome' => $data['nome'],
            'slug' => $data['slug'],
            'icone' => $data['icone'],
            'ordem' => $data['ordem'] > 0 ? $data['ordem'] : $categoria->ordem,
            'ativo' => $data['ativo'],
        ])->save();

        $logger->log('editar', 'chaves', "Editou categoria de pacotes '{$categoria->nome}' (#{$categoria->id})", $categoria->id);
        $cache->invalidate('vips', 'chaves');

        return back()->with('success', "Categoria '{$categoria->nome}' atualizada com sucesso!");
    }

    public function destroyCategoria(
        ChaveCategoria $categoria,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $id = $categoria->id;
        $nome = $categoria->nome;

        DB::transaction(function () use ($categoria): void {
            Chave::query()->where('categoria_id', $categoria->id)->update(['categoria_id' => null]);
            $categoria->delete();
        });

        $logger->log('deletar', 'chaves', "Deletou categoria de pacotes '{$nome}' (#{$id})", $id);
        $cache->invalidate('vips', 'chaves');

        return back()->with('success', "Categoria '{$nome}' excluída com sucesso!");
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateChave(Request $request): array
    {
        $precoRaw = $request->input('preco');
        $catRaw = $request->input('categoria_id');
        $categoriaId = ($catRaw === null || $catRaw === '' || (int) $catRaw <= 0) ? null : (int) $catRaw;

        $request->merge([
            'preco' => is_string($precoRaw) ? str_replace(',', '.', trim($precoRaw)) : $precoRaw,
            'categoria_id' => $categoriaId,
        ]);

        $validated = $request->validate([
            'servidor_id' => ['required', 'integer', 'exists:servidores,id'],
            'categoria_id' => ['nullable', 'integer', 'exists:categorias_pacotes,id'],
            'nome' => ['required', 'string', 'min:2', 'max:100'],
            'packageId' => ['nullable', 'string', 'max:100'],
            'preco' => ['required', 'numeric', 'gt:0'],
            'destaque' => ['boolean'],
            'permite_multiplo' => ['boolean'],
            'ativo' => ['boolean'],
            'imagem_upload' => ['nullable', 'file', 'max:5120'],
        ], [
            'servidor_id.required' => 'Selecione o servidor.',
            'nome.required' => 'Informe o nome do pacote.',
            'preco.gt' => 'O preço deve ser maior que zero.',
        ]);

        $srv = Servidor::query()->findOrFail((int) $validated['servidor_id']);

        return [
            'servidor_id' => $srv->id,
            'servidor_nome' => $srv->servername,
            'categoria_id' => $categoriaId,
            'nome' => trim($validated['nome']),
            'packageId' => trim((string) ($validated['packageId'] ?? '')),
            'preco' => round((float) $validated['preco'], 2),
            'destaque' => $request->boolean('destaque', false),
            'permite_multiplo' => $request->boolean('permite_multiplo', true),
            'ativo' => $request->boolean('ativo', true),
            'style' => $this->parseMcStyleInput($request, '#FFD700', '#FFA500'),
            'vantagens' => $this->parseStringList($request->input('vantagens', [])),
        ];
    }

    /**
     * @return array{nome: string, slug: string, icone: string, ordem: int, ativo: bool}
     */
    protected function validateCategoria(Request $request, ?int $ignoreId = null): array
    {
        $nome = trim((string) $request->input('nome', ''));
        $rawSlug = trim((string) $request->input('slug', ''));
        $slug = Str::slug($rawSlug !== '' ? $rawSlug : $nome);

        $request->merge(['nome' => $nome, 'slug' => $slug]);

        $validated = $request->validate([
            'nome' => ['required', 'string', 'min:2', 'max:60'],
            'slug' => ['required', 'string', 'max:80', Rule::unique('categorias_pacotes', 'slug')->ignore($ignoreId)],
            'icone' => ['nullable', 'string', 'max:60'],
            'ordem' => ['nullable', 'integer', 'min:0'],
            'ativo' => ['boolean'],
        ], [
            'nome.required' => 'Informe o nome da categoria.',
            'slug.unique' => "Já existe uma categoria com o slug '{$slug}'.",
        ]);

        return [
            'nome' => $validated['nome'],
            'slug' => $validated['slug'],
            'icone' => trim((string) ($validated['icone'] ?? '')) ?: 'fa-solid fa-box-open',
            'ordem' => (int) ($validated['ordem'] ?? 0),
            'ativo' => $request->boolean('ativo', true),
        ];
    }
}
