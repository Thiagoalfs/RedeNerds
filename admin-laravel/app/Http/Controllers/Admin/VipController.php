<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\HandlesRichAdminInputs;
use App\Http\Controllers\Controller;
use App\Models\Servidor;
use App\Models\Vip;
use App\Services\AdminImageUploadService;
use App\Services\AdminLoggerService;
use App\Services\LegacyCacheInvalidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VipController extends Controller
{
    use HandlesRichAdminInputs;

    private const KIT_PREFIX = '/assets/vips/kits/';

    public function index(Request $request): Response
    {
        $servidorId = trim((string) $request->query('servidor_id', ''));
        $busca = trim((string) $request->query('busca', ''));

        $servidores = Servidor::query()
            ->orderBy('servername')
            ->get(['id', 'servername', 'nome', 'themecolor', 'enabled']);

        $servidoresMap = $servidores->keyBy('id');

        $query = Vip::query()
            ->orderByRaw('COALESCE(servidor_id, 0) DESC')
            ->orderBy('preco')
            ->orderBy('id');

        if ($servidorId === 'global') {
            $query->whereNull('servidor_id');
        } elseif ($servidorId !== '' && ctype_digit($servidorId)) {
            $query->where('servidor_id', (int) $servidorId);
        }

        if ($busca !== '') {
            $query->where(function ($q) use ($busca): void {
                $q->where('nome', 'like', '%'.$busca.'%')
                    ->orWhere('packageId', 'like', '%'.$busca.'%');
            });
        }

        $vips = $query->get()->map(function (Vip $v) use ($servidoresMap): array {
            $srv = $v->servidor_id ? $servidoresMap->get($v->servidor_id) : null;
            $srvNome = $srv ? $srv->servername : ($v->servidor ?: 'Global');

            return [
                'id' => $v->id,
                'servidor_id' => $v->servidor_id,
                'servidor_nome' => $srvNome,
                'servidor_cor' => $srv?->themecolor ?? '#B971DA',
                'servidor_enabled' => $srv ? (bool) $srv->enabled : true,
                'nome' => $v->nome,
                'packageId' => $v->packageId ?? '',
                'preco' => (float) $v->preco,
                'duracao_dias' => (int) $v->duracao_dias,
                'destaque' => (bool) $v->destaque,
                'ativo' => (bool) $v->ativo,
                'cor1' => $v->cor1 ?? '#ffffff',
                'cor2' => $v->cor2 ?? '#ffffff',
                'cor_tipo' => $v->cor_tipo === 'string' ? 'string' : 'colorwheel',
                'cor_string' => $v->cor_string ?? '',
                'imagem_kit' => $v->imagem_kit,
                'vantagens' => $this->filterFixedVipBenefits(is_array($v->vantagens) ? $v->vantagens : []),
                '_versao_hash' => $v->concurrencyHash(),
            ];
        })->values();

        return Inertia::render('Admin/Vips/Index', [
            'vips' => $vips,
            'servidores' => $servidores->map(fn (Servidor $s) => [
                'id' => $s->id,
                'servername' => $s->servername,
                'themecolor' => $s->themecolor ?? '#B971DA',
                'enabled' => (bool) $s->enabled,
            ])->values(),
            'filters' => [
                'servidor_id' => $servidorId,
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
        $data = $this->validateVip($request);
        $imagemKit = $this->resolveImageField(
            $request,
            $imageUpload,
            null,
            'imagem_kit_upload',
            'imagem_kit_url',
            'remover_imagem_kit',
            'vips/kits',
            self::KIT_PREFIX,
            $data['nome']
        );

        $packageId = $data['packageId'] !== ''
            ? $data['packageId']
            : $this->generatePackageId($data['nome'], 'vip_');

        $vip = Vip::query()->create([
            'servidor_id' => $data['servidor_id'],
            'servidor' => $data['servidor_nome'],
            'nome' => $data['nome'],
            'packageId' => $packageId,
            'preco' => $data['preco'],
            'duracao_dias' => $data['duracao_dias'],
            'destaque' => $data['destaque'],
            'ativo' => $data['ativo'],
            'cor1' => $data['style']['cor1'],
            'cor2' => $data['style']['cor2'],
            'cor_tipo' => $data['style']['cor_tipo'],
            'cor_string' => $data['style']['cor_string'],
            'imagem_kit' => $imagemKit,
            'vantagens' => $data['vantagens'],
        ]);

        $logger->log('criar', 'vips', "Criou VIP '{$vip->nome}' (R$ {$data['preco']})", $vip->id);
        $cache->invalidate('vips');

        return back()->with('success', "Pacote VIP '{$vip->nome}' cadastrado com sucesso!");
    }

    public function update(
        Request $request,
        Vip $vip,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateVip($request);
        $vip = $vip->assertConcurrencyOrAbort($request->input('_versao_hash'));

        $imagemKit = $this->resolveImageField(
            $request,
            $imageUpload,
            $vip->imagem_kit,
            'imagem_kit_upload',
            'imagem_kit_url',
            'remover_imagem_kit',
            'vips/kits',
            self::KIT_PREFIX,
            $data['nome']
        );

        $packageId = $data['packageId'] !== ''
            ? $data['packageId']
            : ($vip->packageId ?: $this->generatePackageId($data['nome'], 'vip_'));

        $vip->forceFill([
            'servidor_id' => $data['servidor_id'],
            'servidor' => $data['servidor_nome'],
            'nome' => $data['nome'],
            'packageId' => $packageId,
            'preco' => $data['preco'],
            'duracao_dias' => $data['duracao_dias'],
            'destaque' => $data['destaque'],
            'ativo' => $data['ativo'],
            'cor1' => $data['style']['cor1'],
            'cor2' => $data['style']['cor2'],
            'cor_tipo' => $data['style']['cor_tipo'],
            'cor_string' => $data['style']['cor_string'],
            'imagem_kit' => $imagemKit,
            'vantagens' => $data['vantagens'],
        ])->save();

        $logger->log('editar', 'vips', "Editou VIP '{$vip->nome}' (#{$vip->id})", $vip->id);
        $cache->invalidate('vips');

        return back()->with('success', "Pacote VIP '{$vip->nome}' atualizado com sucesso!");
    }

    public function toggle(
        Vip $vip,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $novo = ! (bool) $vip->ativo;
        $vip->forceFill(['ativo' => $novo])->save();

        $logger->log('toggle', 'vips', ($novo ? 'Ativou' : 'Desativou')." VIP '{$vip->nome}' (#{$vip->id})", $vip->id);
        $cache->invalidate('vips');

        return back()->with('success', $novo
            ? "Pacote VIP '{$vip->nome}' ativado com sucesso!"
            : "Pacote VIP '{$vip->nome}' desativado com sucesso!");
    }

    public function destroy(
        Vip $vip,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $id = $vip->id;
        $nome = $vip->nome;
        $kit = $vip->imagem_kit;

        $vip->delete();
        $imageUpload->deleteOld($kit, '', self::KIT_PREFIX);

        $logger->log('deletar', 'vips', "Deletou VIP '{$nome}' (#{$id})", $id);
        $cache->invalidate('vips');

        return back()->with('success', "Pacote VIP '{$nome}' excluído com sucesso!");
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateVip(Request $request): array
    {
        $precoRaw = $request->input('preco');
        $srvRaw = $request->input('servidor_id');
        $servidorId = ($srvRaw === null || $srvRaw === '' || (int) $srvRaw <= 0) ? null : (int) $srvRaw;

        $request->merge([
            'preco' => is_string($precoRaw) ? str_replace(',', '.', trim($precoRaw)) : $precoRaw,
            'servidor_id' => $servidorId,
        ]);

        $validated = $request->validate([
            'servidor_id' => ['nullable', 'integer', 'exists:servidores,id'],
            'nome' => ['required', 'string', 'min:2', 'max:100'],
            'packageId' => ['nullable', 'string', 'max:100'],
            'preco' => ['required', 'numeric', 'gt:0'],
            'duracao_dias' => ['nullable', 'integer', 'min:0'],
            'destaque' => ['boolean'],
            'ativo' => ['boolean'],
            'imagem_kit_upload' => ['nullable', 'file', 'max:5120'],
        ], [
            'nome.required' => 'Informe o nome do pacote VIP.',
            'preco.gt' => 'O preço deve ser maior que zero.',
        ]);

        $srv = $servidorId ? Servidor::query()->find($servidorId) : null;
        $vantagens = $this->filterFixedVipBenefits($this->parseStringList($request->input('vantagens', [])));

        return [
            'servidor_id' => $servidorId,
            'servidor_nome' => $srv?->servername,
            'nome' => trim($validated['nome']),
            'packageId' => trim((string) ($validated['packageId'] ?? '')),
            'preco' => round((float) $validated['preco'], 2),
            'duracao_dias' => (int) ($validated['duracao_dias'] ?? 30),
            'destaque' => $request->boolean('destaque', false),
            'ativo' => $request->boolean('ativo', true),
            'style' => $this->parseMcStyleInput($request, '#ffffff', '#ffffff'),
            'vantagens' => $vantagens,
        ];
    }

    /**
     * Remove benefícios fixos renderizados automaticamente pela loja (TAG na tablist e Kit).
     *
     * @param  array<int, mixed>  $items
     * @return array<int, string>
     */
    protected function filterFixedVipBenefits(array $items): array
    {
        return array_values(array_filter(
            array_map(static fn ($v) => trim((string) $v), $items),
            static fn (string $v): bool => $v !== ''
                && preg_match('/^\s*tag\s+\[.*?\]\s+na\s+tablist\s*$/iu', $v) !== 1
                && preg_match('/^\s*kit\s+di[aá]rio,\s*semanal\s+e\s+mensal\b/iu', $v) !== 1
        ));
    }
}
