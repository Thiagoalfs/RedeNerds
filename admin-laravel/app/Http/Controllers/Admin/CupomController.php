<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cupom;
use App\Models\Servidor;
use App\Services\AdminLoggerService;
use App\Services\LegacyCacheInvalidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CupomController extends Controller
{
    public function index(Request $request): Response
    {
        $busca = trim((string) $request->query('busca', ''));
        $status = trim((string) $request->query('status', ''));
        $servidorId = trim((string) $request->query('servidor_id', ''));

        $servidores = Servidor::query()
            ->orderBy('servername')
            ->get(['id', 'servername', 'nome', 'themecolor', 'enabled']);

        $servidoresMap = $servidores->keyBy('id');

        $query = Cupom::query()->orderByDesc('criado_em')->orderByDesc('id');

        if ($busca !== '') {
            $query->where('codigo', 'like', '%'.strtoupper($busca).'%');
        }

        if ($servidorId === 'global') {
            $query->whereNull('servidor_id');
        } elseif ($servidorId !== '' && ctype_digit($servidorId)) {
            $query->where('servidor_id', (int) $servidorId);
        }

        $agora = now('America/Sao_Paulo');
        if ($status === 'ativo') {
            $query->where('ativo', true)->where('expira_em', '>=', $agora);
        } elseif ($status === 'inativo') {
            $query->where('ativo', false)->where('expira_em', '>=', $agora);
        } elseif ($status === 'expirado') {
            $query->where('expira_em', '<', $agora);
        }

        $cupons = $query->get()->map(function (Cupom $cupom) use ($servidoresMap): array {
            $srv = $cupom->servidor_id ? $servidoresMap->get($cupom->servidor_id) : null;
            $expirado = $cupom->expira_em !== null && $cupom->expira_em->isPast();

            return [
                'id' => $cupom->id,
                'codigo' => $cupom->codigo,
                'porcentagem_desconto' => (float) $cupom->porcentagem_desconto,
                'servidor_id' => $cupom->servidor_id,
                'servidor_nome' => $srv ? ($srv->nome ?: $srv->servername) : 'Global',
                'servidor_cor' => $srv?->themecolor ?? '#64748b',
                'servidor_enabled' => $srv ? (bool) $srv->enabled : true,
                'expira_em' => $cupom->expira_em?->format('Y-m-d\TH:i'),
                'expira_em_fmt' => $cupom->expira_em?->format('d/m/Y H:i'),
                'expirado' => $expirado,
                'ativo' => (bool) $cupom->ativo,
                'usos_total' => (int) $cupom->usos_total,
                'criado_em_fmt' => $cupom->criado_em?->format('d/m/Y H:i'),
                '_versao_hash' => $cupom->concurrencyHash(),
            ];
        })->values();

        return Inertia::render('Admin/Cupons/Index', [
            'cupons' => $cupons,
            'servidores' => $servidores->map(fn (Servidor $s) => [
                'id' => $s->id,
                'label' => $s->nome ?: $s->servername,
                'themecolor' => $s->themecolor ?? '#64748b',
                'enabled' => (bool) $s->enabled,
            ])->values(),
            'filters' => [
                'busca' => $busca,
                'status' => $status,
                'servidor_id' => $servidorId,
            ],
        ]);
    }

    public function store(
        Request $request,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateCupom($request);

        $cupom = Cupom::query()->create([
            'codigo' => $data['codigo'],
            'porcentagem_desconto' => $data['porcentagem'],
            'servidor_id' => $data['servidor_id'],
            'expira_em' => $data['expira_em'],
            'ativo' => $data['ativo'],
            'usos_total' => 0,
            'criado_em' => now('America/Sao_Paulo'),
        ]);

        $logger->log('criar', 'cupons', "Criou cupom '{$cupom->codigo}' ({$data['porcentagem']}%)", $cupom->id);
        $cache->invalidate('cupons');

        return back()->with('success', "Cupom '{$cupom->codigo}' criado com sucesso!");
    }

    public function update(
        Request $request,
        Cupom $cupom,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateCupom($request, $cupom->id);
        $cupom = $cupom->assertConcurrencyOrAbort($request->input('_versao_hash'));

        $cupom->forceFill([
            'codigo' => $data['codigo'],
            'porcentagem_desconto' => $data['porcentagem'],
            'servidor_id' => $data['servidor_id'],
            'expira_em' => $data['expira_em'],
            'ativo' => $data['ativo'],
        ])->save();

        $logger->log('editar', 'cupons', "Editou cupom '{$cupom->codigo}' (#{$cupom->id}, {$data['porcentagem']}%)", $cupom->id);
        $cache->invalidate('cupons');

        return back()->with('success', "Cupom '{$cupom->codigo}' atualizado com sucesso!");
    }

    public function toggle(
        Cupom $cupom,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $novo = ! (bool) $cupom->ativo;
        $cupom->forceFill(['ativo' => $novo])->save();

        $logger->log('toggle', 'cupons', ($novo ? 'Ativou' : 'Desativou')." cupom '{$cupom->codigo}' (#{$cupom->id})", $cupom->id);
        $cache->invalidate('cupons');

        return back()->with('success', $novo
            ? "Cupom '{$cupom->codigo}' ativado com sucesso!"
            : "Cupom '{$cupom->codigo}' desativado com sucesso!");
    }

    public function destroy(
        Cupom $cupom,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $codigo = $cupom->codigo;
        $id = $cupom->id;
        $cupom->delete();

        $logger->log('deletar', 'cupons', "Deletou cupom '{$codigo}' (#{$id})", $id);
        $cache->invalidate('cupons');

        return back()->with('success', "Cupom '{$codigo}' deletado com sucesso!");
    }

    /**
     * @return array{codigo: string, porcentagem: float, servidor_id: int|null, expira_em: string, ativo: bool}
     */
    protected function validateCupom(Request $request, ?int $ignoreId = null): array
    {
        $rawCodigo = strtoupper(trim((string) $request->input('codigo', '')));
        $cleanCodigo = preg_replace('/[^A-Z0-9_-]/', '', $rawCodigo) ?? '';
        $porcentagem = $request->input('porcentagem', $request->input('porcentagem_desconto'));
        $servidorRaw = $request->input('servidor_id');
        $servidorId = ($servidorRaw === null || $servidorRaw === '' || (int) $servidorRaw <= 0)
            ? null
            : (int) $servidorRaw;

        $request->merge([
            'codigo' => $cleanCodigo,
            'porcentagem' => is_string($porcentagem) ? str_replace(',', '.', $porcentagem) : $porcentagem,
            'servidor_id' => $servidorId,
        ]);

        $validated = $request->validate([
            'codigo' => [
                'required',
                'string',
                'min:2',
                'max:50',
                Rule::unique('cupons', 'codigo')->ignore($ignoreId),
            ],
            'porcentagem' => ['required', 'numeric', 'min:0.1', 'max:100'],
            'servidor_id' => ['nullable', 'integer', 'exists:servidores,id'],
            'expira_em' => ['required', 'date'],
            'ativo' => ['boolean'],
        ], [
            'codigo.required' => 'Informe o código do cupom.',
            'codigo.min' => 'O código deve ter pelo menos 2 caracteres (A-Z, 0-9, _ ou -).',
            'codigo.unique' => "Já existe um cupom cadastrado com o código '{$cleanCodigo}'.",
            'porcentagem.min' => 'A porcentagem de desconto deve ser entre 0.1% e 100%.',
            'porcentagem.max' => 'A porcentagem de desconto deve ser entre 0.1% e 100%.',
            'expira_em.required' => 'Informe a data e hora de expiração.',
        ]);

        return [
            'codigo' => $validated['codigo'],
            'porcentagem' => round((float) $validated['porcentagem'], 2),
            'servidor_id' => $validated['servidor_id'] ?? null,
            'expira_em' => date('Y-m-d H:i:s', strtotime((string) $validated['expira_em'])),
            'ativo' => $request->boolean('ativo', true),
        ];
    }
}
