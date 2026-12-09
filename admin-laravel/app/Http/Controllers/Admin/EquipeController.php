<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Equipe;
use App\Models\EquipeCargo;
use App\Models\Usuario;
use App\Services\AdminLoggerService;
use App\Services\LegacyCacheInvalidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EquipeController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var Usuario $actor */
        $actor = $request->user();
        $actorNivel = $actor->cargoNivel();

        $cargos = EquipeCargo::query()
            ->withCount('membros')
            ->orderBy('ordem')
            ->orderBy('id')
            ->get();

        $membros = Equipe::query()->orderBy('id')->get();
        $cargoOrderMap = $cargos->pluck('ordem', 'nome');
        $cargoColorMap = $cargos->pluck('cor', 'nome');

        $membrosSorted = $membros->sortBy(function (Equipe $m) use ($cargoOrderMap): array {
            return [$cargoOrderMap->get($m->cargo, 999), $m->id];
        })->values();

        return Inertia::render('Admin/Equipe/Index', [
            'membros' => $membrosSorted->map(fn (Equipe $m) => [
                'id' => $m->id,
                'nick' => $m->nick,
                'cargo' => $m->cargo,
                'cargo_cor' => $cargoColorMap->get($m->cargo, '#27acff'),
                'can_manage' => $this->canManageMemberCargo($actorNivel, $m->cargo),
                '_versao_hash' => $m->concurrencyHash(),
            ])->values(),
            'cargos' => $cargos->map(fn (EquipeCargo $c) => [
                'id' => $c->id,
                'nome' => $c->nome,
                'cor' => $c->cor,
                'ordem' => (int) $c->ordem,
                'membros_count' => (int) $c->membros_count,
                'assignable' => $this->canManageMemberCargo($actorNivel, $c->nome),
                '_versao_hash' => $c->concurrencyHash(),
            ])->values(),
            'canManageCargos' => $actor->podeAcessar('equipe_manage'),
        ]);
    }

    public function store(
        Request $request,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $request->validate([
            'nick' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{2,16}$/'],
            'cargo' => ['required', 'string', 'exists:equipe_cargos,nome'],
        ], [
            'nick.required' => 'O campo Nick é obrigatório.',
            'nick.regex' => 'Nick inválido. Use entre 2 e 16 caracteres alfanuméricos.',
            'cargo.required' => 'Selecione um cargo.',
            'cargo.exists' => 'Cargo inválido ou não cadastrado.',
        ]);

        if (! $this->canManageMemberCargo($request->user()->cargoNivel(), $data['cargo'])) {
            abort(403, 'Seu cargo não pode adicionar membros à Diretoria ou Fundadores.');
        }

        $membro = Equipe::query()->create([
            'nick' => $data['nick'],
            'cargo' => $data['cargo'],
            'criado_em' => now('America/Sao_Paulo'),
        ]);

        $logger->log('criar', 'equipe', "Adicionou membro '{$membro->nick}' ({$membro->cargo}) à equipe", $membro->id);
        $cache->invalidate('equipe');

        return back()->with('success', "Membro '{$membro->nick}' adicionado com sucesso!");
    }

    public function update(
        Request $request,
        Equipe $equipe,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $request->validate([
            'nick' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{2,16}$/'],
            'cargo' => ['required', 'string', 'exists:equipe_cargos,nome'],
        ], [
            'nick.regex' => 'Nick inválido. Use entre 2 e 16 caracteres alfanuméricos.',
            'cargo.exists' => 'Cargo inválido ou não cadastrado.',
        ]);

        $actorNivel = $request->user()->cargoNivel();
        if (! $this->canManageMemberCargo($actorNivel, $equipe->cargo) || ! $this->canManageMemberCargo($actorNivel, $data['cargo'])) {
            abort(403, 'Seu cargo não pode alterar membros ou atribuir cargos da Diretoria/Fundadores.');
        }

        $equipe = $equipe->assertConcurrencyOrAbort($request->input('_versao_hash'));

        DB::transaction(function () use ($equipe, $data): void {
            $equipe->forceFill([
                'nick' => $data['nick'],
                'cargo' => $data['cargo'],
            ])->save();

            Usuario::query()
                ->where('equipe_id', $equipe->id)
                ->update(['usuario' => $data['nick']]);
        });

        $logger->log('editar', 'equipe', "Editou membro '{$equipe->nick}' ({$equipe->cargo}, #{$equipe->id})", $equipe->id);
        $cache->invalidate('equipe');

        return back()->with('success', "Membro '{$equipe->nick}' atualizado com sucesso!");
    }

    public function destroy(
        Request $request,
        Equipe $equipe,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        if (! $this->canManageMemberCargo($request->user()->cargoNivel(), $equipe->cargo)) {
            abort(403, 'Seu cargo não pode remover membros da Diretoria ou Fundadores.');
        }

        $nick = $equipe->nick;
        $id = $equipe->id;
        $equipe->delete();

        $logger->log('deletar', 'equipe', "Removeu membro '{$nick}' (#{$id}) da equipe", $id);
        $cache->invalidate('equipe');

        return back()->with('success', "Membro '{$nick}' removido com sucesso!");
    }

    public function storeCargo(
        Request $request,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateCargo($request);
        $actorNivel = $request->user()->cargoNivel();
        if (! in_array($actorNivel, ['fundador', 'desenvolvedor'], true)
            && in_array(Usuario::normalizarCargo($data['nome']), ['fundador', 'desenvolvedor', 'diretor'], true)) {
            abort(403, 'Seu cargo não tem permissão para criar cargos da Diretoria, Desenvolvimento ou Fundação.');
        }

        $ordem = $data['ordem'] > 0
            ? $data['ordem']
            : ((int) EquipeCargo::query()->max('ordem') + 1);

        $cargo = EquipeCargo::query()->create([
            'nome' => $data['nome'],
            'cor' => $data['cor'],
            'ordem' => $ordem,
            'criado_em' => now('America/Sao_Paulo'),
        ]);

        $logger->log('criar', 'equipe', "Criou cargo '{$cargo->nome}'", $cargo->id);
        $cache->invalidate('equipe');

        return back()->with('success', "Cargo '{$cargo->nome}' criado com sucesso!");
    }

    public function updateCargo(
        Request $request,
        EquipeCargo $cargo,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateCargo($request, $cargo->id);
        $actorNivel = $request->user()->cargoNivel();
        $cargosRestritos = ['fundador', 'desenvolvedor', 'diretor'];
        if (! in_array($actorNivel, ['fundador', 'desenvolvedor'], true)
            && (in_array(Usuario::normalizarCargo($cargo->nome), $cargosRestritos, true)
                || in_array(Usuario::normalizarCargo($data['nome']), $cargosRestritos, true))) {
            abort(403, 'Seu cargo não tem permissão para editar cargos da Diretoria, Desenvolvimento ou Fundação.');
        }

        $cargo = $cargo->assertConcurrencyOrAbort($request->input('_versao_hash'));
        $oldName = $cargo->nome;

        DB::transaction(function () use ($cargo, $data, $oldName): void {
            $cargo->forceFill([
                'nome' => $data['nome'],
                'cor' => $data['cor'],
                'ordem' => $data['ordem'],
            ])->save();

            if ($oldName !== $data['nome']) {
                Equipe::query()
                    ->where('cargo', $oldName)
                    ->update(['cargo' => $data['nome']]);
            }
        });

        $logger->log('editar', 'equipe', "Editou cargo '{$cargo->nome}' (#{$cargo->id})", $cargo->id);
        $cache->invalidate('equipe');

        return back()->with('success', "Cargo '{$cargo->nome}' atualizado com sucesso!");
    }

    public function reorderCargos(
        Request $request,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $request->validate([
            'id' => ['required', 'integer', 'exists:equipe_cargos,id'],
            'direction' => ['required', 'string', Rule::in(['up', 'down', 'subir', 'descer'])],
        ]);

        $cargos = EquipeCargo::query()->orderBy('ordem')->orderBy('id')->get()->values();
        $idx = $cargos->search(fn (EquipeCargo $c) => $c->id === (int) $data['id']);
        $isUp = in_array($data['direction'], ['up', 'subir'], true);
        $targetIdx = $isUp ? $idx - 1 : $idx + 1;

        if ($idx === false || $targetIdx < 0 || $targetIdx >= $cargos->count()) {
            return back();
        }

        DB::transaction(function () use ($cargos, $idx, $targetIdx): void {
            $items = $cargos->all();
            [$items[$idx], $items[$targetIdx]] = [$items[$targetIdx], $items[$idx]];

            foreach ($items as $pos => $item) {
                $item->forceFill(['ordem' => $pos + 1])->save();
            }
        });

        $logger->log('reordenar', 'equipe', 'Reordenou 2 cargo(s) da equipe');
        $cache->invalidate('equipe');

        return back()->with('success', 'Ordem dos cargos atualizada com sucesso!');
    }

    public function destroyCargo(
        Request $request,
        EquipeCargo $cargo,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $actorNivel = $request->user()->cargoNivel();
        if (! in_array($actorNivel, ['fundador', 'desenvolvedor'], true)
            && in_array(Usuario::normalizarCargo($cargo->nome), ['fundador', 'desenvolvedor', 'diretor'], true)) {
            abort(403, 'Seu cargo não tem permissão para excluir cargos da Diretoria, Desenvolvimento ou Fundação.');
        }

        $membrosCount = Equipe::query()->where('cargo', $cargo->nome)->count();
        if ($membrosCount > 0) {
            return back()->with('error', "Não é possível excluir o cargo '{$cargo->nome}' pois existem {$membrosCount} membro(s) vinculados a ele.");
        }

        $nome = $cargo->nome;
        $id = $cargo->id;
        $cargo->delete();

        $logger->log('deletar', 'equipe', "Deletou cargo '{$nome}' (#{$id})", $id);
        $cache->invalidate('equipe');

        return back()->with('success', "Cargo '{$nome}' removido com sucesso!");
    }

    protected function canManageMemberCargo(?string $actorNivel, ?string $targetCargo): bool
    {
        if (in_array($actorNivel, ['fundador', 'desenvolvedor'], true)) {
            return true;
        }

        if (in_array($actorNivel, ['diretor', 'coordenador'], true)) {
            return ! in_array(Usuario::normalizarCargo($targetCargo), ['fundador', 'desenvolvedor', 'diretor'], true);
        }

        return false;
    }

    /**
     * @return array{nome: string, cor: string, ordem: int}
     */
    protected function validateCargo(Request $request, ?int $ignoreId = null): array
    {
        $nome = trim((string) $request->input('nome', ''));
        $request->merge(['nome' => $nome]);

        $validated = $request->validate([
            'nome' => [
                'required',
                'string',
                'max:100',
                Rule::unique('equipe_cargos', 'nome')->ignore($ignoreId),
            ],
            'cor' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'ordem' => ['nullable', 'integer', 'min:0'],
        ], [
            'nome.required' => 'O nome do cargo é obrigatório.',
            'nome.unique' => 'Já existe um cargo com este nome.',
            'cor.regex' => 'Cor inválida. Use formato hexadecimal (#RRGGBB).',
        ]);

        return [
            'nome' => $validated['nome'],
            'cor' => $validated['cor'] ?: '#27acff',
            'ordem' => (int) ($validated['ordem'] ?? 0),
        ];
    }
}
