<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Equipe;
use App\Models\EquipeCargo;
use App\Models\Usuario;
use App\Services\AdminLoggerService;
use App\Services\DirectAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UsuarioController extends Controller
{
    public function index(Request $request, DirectAdminService $directAdmin): Response
    {
        /** @var Usuario $actor */
        $actor = $request->user();
        $actorId = $actor->id;
        $actorNivel = $actor->cargoNivel();

        $cargosMap = EquipeCargo::query()->get()->keyBy('nome');
        $usuarios = Usuario::query()->with('equipe')->get();

        $rows = $usuarios->map(function (Usuario $u) use ($cargosMap, $actorId, $actorNivel): array {
            $equipe = $u->resolvedEquipe();
            $cargoNome = $equipe?->cargo;
            $cargoInfo = $cargoNome ? $cargosMap->get($cargoNome) : null;
            $alvoNivel = Usuario::normalizarCargo($cargoNome);
            $ehProprio = $u->id === $actorId;

            return [
                'id' => $u->id,
                'equipe_id' => $u->equipe_id,
                'usuario' => $u->usuario,
                'nick' => $equipe?->nick ?? $u->usuario,
                'email' => $u->email,
                'email_recuperacao' => $ehProprio ? $u->email_recuperacao : null,
                'email_recuperacao_masked' => $this->maskEmail((string) ($u->email_recuperacao ?? '')),
                'admin' => (bool) $u->admin,
                'cargo' => $cargoNome,
                'cargo_cor' => $cargoInfo?->cor ?? '#64748b',
                'cargo_ordem' => $cargoInfo ? (int) $cargoInfo->ordem : 999,
                'eh_proprio' => $ehProprio,
                'pode_editar' => $this->canEditUser($actorNivel, $actorId, $alvoNivel, $u->id),
                'pode_deletar' => $this->canDeleteUser($actorNivel, $actorId, $alvoNivel, $u->id),
                '_versao_hash' => $u->concurrencyHash(),
            ];
        })->sortBy(fn (array $row) => [$row['cargo_ordem'], mb_strtolower($row['usuario'], 'UTF-8')])->values();

        $linkedEquipeIds = $usuarios->pluck('equipe_id')->filter()->all();
        $linkedNicks = $usuarios->pluck('usuario')->map(fn ($n) => mb_strtolower((string) $n, 'UTF-8'))->all();

        $membrosDisponiveis = Equipe::query()
            ->orderBy('nick')
            ->get()
            ->filter(function (Equipe $m) use ($linkedEquipeIds, $linkedNicks, $actorNivel): bool {
                if (in_array($m->id, $linkedEquipeIds, true)) {
                    return false;
                }
                if (in_array(mb_strtolower($m->nick, 'UTF-8'), $linkedNicks, true)) {
                    return false;
                }

                return $this->canCreateForCargo($actorNivel, Usuario::normalizarCargo($m->cargo));
            })
            ->map(fn (Equipe $m) => [
                'id' => $m->id,
                'nick' => $m->nick,
                'cargo' => $m->cargo,
            ])
            ->values();

        $directAdminEmails = [];
        $directAdminError = null;
        try {
            $directAdminEmails = $directAdmin->listEmails();
        } catch (\Throwable $e) {
            $directAdminError = $e->getMessage();
        }

        $usedEmails = $usuarios->pluck('email')
            ->filter()
            ->map(fn ($em) => mb_strtolower((string) $em, 'UTF-8'))
            ->flip();

        $orphanEmails = array_values(array_filter(
            $directAdminEmails,
            fn (string $em): bool => ! $usedEmails->has($em)
        ));

        return Inertia::render('Admin/Usuarios/Index', [
            'usuarios' => $rows,
            'membrosDisponiveis' => $membrosDisponiveis,
            'emailsDirectAdmin' => $directAdminEmails,
            'emailsOrfaos' => $orphanEmails,
            'directAdminConfigured' => $directAdmin->isConfigured(),
            'directAdminError' => $directAdminError,
            'emailDomain' => (string) config('redenerds.directadmin.domain', 'redenerds.com.br'),
        ]);
    }

    public function store(
        Request $request,
        DirectAdminService $directAdmin,
        AdminLoggerService $logger
    ): RedirectResponse {
        $data = $request->validate([
            'equipe_id' => ['nullable', 'integer', 'exists:equipe,id', 'required_without:usuario'],
            'usuario' => ['nullable', 'string', 'max:100', 'required_without:equipe_id'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('usuarios', 'email')],
            'email_recuperacao' => ['nullable', 'email', 'max:255'],
            'senha' => ['required', 'string', 'min:8', 'regex:/[0-9]/', 'regex:/[^A-Za-z0-9]/'],
            'admin' => ['boolean'],
        ], [
            'equipe_id.required_without' => 'Selecione um membro da equipe.',
            'email.unique' => 'Este e-mail já está em uso por outra conta.',
            'senha.min' => 'A senha deve ter no mínimo 8 caracteres.',
            'senha.regex' => 'A senha deve conter pelo menos 1 número e 1 caractere especial.',
        ]);

        $actorNivel = $request->user()->cargoNivel();
        $equipe = ! empty($data['equipe_id']) ? Equipe::query()->find($data['equipe_id']) : null;
        $nick = $equipe ? $equipe->nick : trim((string) $data['usuario']);

        if (! $equipe && $nick !== '') {
            $equipe = Equipe::query()
                ->whereRaw('LOWER(nick) = ?', [mb_strtolower($nick, 'UTF-8')])
                ->first();
        }

        if ($equipe) {
            $alvoNivel = Usuario::normalizarCargo($equipe->cargo);
            if (! $this->canCreateForCargo($actorNivel, $alvoNivel)) {
                abort(403, "Seu cargo não tem permissão para criar conta para {$equipe->cargo}.");
            }
        } elseif (! in_array($actorNivel, ['fundador', 'desenvolvedor'], true)) {
            abort(403, 'Seu cargo não tem permissão para criar conta sem vínculo válido na equipe.');
        }

        $exists = Usuario::query()
            ->when($equipe, fn ($q) => $q->where('equipe_id', $equipe->id)->orWhereRaw('LOWER(usuario) = ?', [mb_strtolower($nick, 'UTF-8')]))
            ->when(! $equipe, fn ($q) => $q->whereRaw('LOWER(usuario) = ?', [mb_strtolower($nick, 'UTF-8')]))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'equipe_id' => 'Este membro já possui uma conta cadastrada.',
            ]);
        }

        $email = ! empty($data['email']) ? mb_strtolower(trim($data['email']), 'UTF-8') : null;
        $emailRec = ! empty($data['email_recuperacao']) ? mb_strtolower(trim($data['email_recuperacao']), 'UTF-8') : null;

        if ($email !== null && $directAdmin->isConfigured()) {
            try {
                if ($request->boolean('vincular_existente')) {
                    $directAdmin->modifyEmail($email, $data['senha']);
                } else {
                    $directAdmin->createEmail($email, $data['senha']);
                }
            } catch (\RuntimeException $e) {
                throw ValidationException::withMessages(['email' => $e->getMessage()]);
            }
        }

        $usuario = Usuario::query()->create([
            'equipe_id' => $equipe?->id,
            'usuario' => $nick,
            'email' => $email,
            'email_recuperacao' => $emailRec,
            'senha' => Hash::make($data['senha']),
            'admin' => $request->boolean('admin', true),
        ]);

        $logger->log('criar', 'usuarios', "Criou usuário admin '{$usuario->usuario}'".($email ? " ({$email})" : ''), $usuario->id);

        return back()->with('success', "Conta criada para '{$usuario->usuario}' com sucesso!");
    }

    public function update(
        Request $request,
        Usuario $usuario,
        DirectAdminService $directAdmin,
        AdminLoggerService $logger
    ): RedirectResponse {
        /** @var Usuario $actor */
        $actor = $request->user();
        $alvoNivel = $usuario->cargoNivel();

        if (! $this->canEditUser($actor->cargoNivel(), $actor->id, $alvoNivel, $usuario->id)) {
            abort(403, 'Seu cargo não tem permissão para editar este usuário.');
        }

        $data = $request->validate([
            'usuario' => ['nullable', 'string', 'max:100'],
            'equipe_id' => ['nullable', 'integer', 'exists:equipe,id'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('usuarios', 'email')->ignore($usuario->id)],
            'email_recuperacao' => ['nullable', 'email', 'max:255'],
            'senha' => ['nullable', 'string', 'min:8', 'regex:/[0-9]/', 'regex:/[^A-Za-z0-9]/'],
            'admin' => ['boolean'],
        ], [
            'email.unique' => 'Este e-mail já está em uso por outra conta.',
            'senha.min' => 'A senha deve ter no mínimo 8 caracteres.',
            'senha.regex' => 'A senha deve conter pelo menos 1 número e 1 caractere especial.',
        ]);

        $usuario = $usuario->assertConcurrencyOrAbort($request->input('_versao_hash'));

        $actorNivel = $actor->cargoNivel();
        $newEquipeId = array_key_exists('equipe_id', $data)
            ? ($data['equipe_id'] !== null ? (int) $data['equipe_id'] : null)
            : $usuario->equipe_id;
        $newNick = ! empty($data['usuario']) ? trim($data['usuario']) : $usuario->usuario;

        if ($newEquipeId !== null && $newEquipeId !== $usuario->equipe_id) {
            $novaEquipe = Equipe::query()->find($newEquipeId);
            $novaNivel = Usuario::normalizarCargo($novaEquipe?->cargo);
            $mesmoCargoProprio = $actor->id === $usuario->id && $novaNivel === $alvoNivel;
            if (! $mesmoCargoProprio && ! $this->canCreateForCargo($actorNivel, $novaNivel)) {
                abort(403, 'Seu cargo não tem permissão para atribuir este membro/cargo.');
            }
        } elseif ($newEquipeId === null && ($usuario->equipe_id !== null || mb_strtolower((string) $newNick, 'UTF-8') !== mb_strtolower((string) $usuario->usuario, 'UTF-8'))) {
            $equipePorNick = trim((string) $newNick) !== ''
                ? Equipe::query()->whereRaw('LOWER(nick) = ?', [mb_strtolower((string) $newNick, 'UTF-8')])->first()
                : null;

            if ($equipePorNick) {
                $novaNivel = Usuario::normalizarCargo($equipePorNick->cargo);
                $mesmoCargoProprio = $actor->id === $usuario->id && $novaNivel === $alvoNivel;
                if (! $mesmoCargoProprio && ! $this->canCreateForCargo($actorNivel, $novaNivel)) {
                    abort(403, "Seu cargo não tem permissão para vincular conta para {$equipePorNick->cargo}.");
                }
            } elseif (! in_array($actorNivel, ['fundador', 'desenvolvedor'], true)) {
                abort(403, 'Seu cargo não tem permissão para desvincular ou alterar o nick sem vínculo válido na equipe.');
            }
        }

        $email = ! empty($data['email']) ? mb_strtolower(trim($data['email']), 'UTF-8') : null;
        $emailRecInput = trim((string) ($data['email_recuperacao'] ?? ''));
        $emailRec = $emailRecInput !== ''
            ? mb_strtolower($emailRecInput, 'UTF-8')
            : ($usuario->id !== $actor->id ? $usuario->email_recuperacao : null);

        $novaSenha = (string) ($data['senha'] ?? '');
        if ($novaSenha !== '' && $email !== null && $directAdmin->isConfigured()) {
            try {
                $directAdmin->modifyEmail($email, $novaSenha);
            } catch (\RuntimeException $e) {
                throw ValidationException::withMessages(['senha' => $e->getMessage()]);
            }
        }

        $updates = [
            'usuario' => ! empty($data['usuario']) ? trim($data['usuario']) : $usuario->usuario,
            'equipe_id' => array_key_exists('equipe_id', $data) ? $data['equipe_id'] : $usuario->equipe_id,
            'email' => $email,
            'email_recuperacao' => $emailRec,
            'admin' => $request->has('admin') ? $request->boolean('admin') : $usuario->admin,
        ];

        if ($novaSenha !== '') {
            $updates['senha'] = Hash::make($novaSenha);
        }

        $usuario->forceFill($updates)->save();

        $logger->log('editar', 'usuarios', "Editou usuário admin '{$usuario->usuario}'", $usuario->id, [
            'email' => $email,
            'alterou_senha' => $novaSenha !== '',
        ]);

        return back()->with('success', "Configurações de '{$usuario->usuario}' atualizadas com sucesso!");
    }

    public function enviarReset(
        Request $request,
        Usuario $usuario,
        AdminLoggerService $logger
    ): RedirectResponse {
        /** @var Usuario $actor */
        $actor = $request->user();
        if (! $this->canEditUser($actor->cargoNivel(), $actor->id, $usuario->cargoNivel(), $usuario->id)) {
            abort(403, 'Seu cargo não tem permissão para enviar redefinição para este usuário.');
        }

        $destino = $this->resolveResetDestination($usuario);
        if ($destino === null) {
            return back()->with('error', 'Este usuário não possui nenhum e-mail válido cadastrado.');
        }

        $token = bin2hex(random_bytes(32));
        $usuario->forceFill([
            'reset_token_hash' => hash('sha256', $token),
            'reset_expira_em' => now()->addHour(),
        ])->save();

        $link = route('admin.password.reset', ['token' => $token]);
        $nick = e($usuario->resolvedEquipe()?->nick ?? $usuario->usuario);
        $linkSafe = e($link);
        $html = "<p>Olá, <strong>{$nick}</strong>.</p>"
            .'<p>Um administrador solicitou a redefinição da sua senha no Painel Administrativo da Rede Nerd.</p>'
            ."<p><a href=\"{$linkSafe}\">Redefinir minha senha</a></p>"
            ."<p>Ou acesse: <code>{$linkSafe}</code></p>"
            .'<p>Este link expira em <strong>1 hora</strong>.</p>';

        try {
            Mail::html($html, function ($message) use ($destino): void {
                $message->to($destino)->subject('Redefinição de Senha - Painel Rede Nerd');
            });
        } catch (\Throwable $e) {
            Log::error('Falha ao enviar reset de senha para user '.$usuario->id.': '.$e->getMessage());

            return back()->with('error', 'Não foi possível enviar o e-mail de redefinição.');
        }

        $destinoExibicao = $usuario->id !== $actor->id ? $this->maskEmail($destino) : $destino;

        $logger->log('reset_senha', 'usuarios', "Enviou e-mail de redefinição de senha para '{$usuario->usuario}' ({$destinoExibicao})", $usuario->id);

        return back()->with('success', "E-mail de redefinição de senha enviado para {$destinoExibicao}!");
    }

    public function destroy(
        Request $request,
        Usuario $usuario,
        AdminLoggerService $logger
    ): RedirectResponse {
        /** @var Usuario $actor */
        $actor = $request->user();
        if (! $this->canDeleteUser($actor->cargoNivel(), $actor->id, $usuario->cargoNivel(), $usuario->id)) {
            $msg = $actor->id === $usuario->id
                ? 'Você não pode excluir a própria conta.'
                : 'Seu cargo não tem permissão para excluir esta conta.';
            abort(403, $msg);
        }

        $nome = $usuario->usuario;
        $id = $usuario->id;
        $usuario->delete();

        $logger->log('deletar', 'usuarios', "Removeu usuário admin '{$nome}'", $id);

        return back()->with('success', "Usuário '{$nome}' removido com sucesso!");
    }

    protected function canCreateForCargo(?string $actorNivel, ?string $targetNivel): bool
    {
        if ($targetNivel === null) {
            return false;
        }
        if (in_array($actorNivel, ['fundador', 'desenvolvedor'], true)) {
            return true;
        }

        return $actorNivel === 'diretor' && $targetNivel === 'coordenador';
    }

    protected function canEditUser(?string $actorNivel, int $actorId, ?string $targetNivel, int $targetId): bool
    {
        if ($actorId <= 0 || $targetId <= 0) {
            return false;
        }
        if (in_array($actorNivel, ['fundador', 'desenvolvedor'], true)) {
            return true;
        }

        return $actorNivel === 'diretor'
            && ! in_array($targetNivel, ['fundador', 'desenvolvedor', 'diretor'], true);
    }

    protected function canDeleteUser(?string $actorNivel, int $actorId, ?string $targetNivel, int $targetId): bool
    {
        if ($actorId <= 0 || $targetId <= 0 || $actorId === $targetId) {
            return false;
        }

        return $this->canEditUser($actorNivel, $actorId, $targetNivel, $targetId);
    }

    protected function resolveResetDestination(Usuario $user): ?string
    {
        foreach ([$user->email_recuperacao, $user->email] as $candidate) {
            $trimmed = trim((string) $candidate);
            if ($trimmed !== '' && filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
                return $trimmed;
            }
        }

        return null;
    }

    protected function maskEmail(string $email): string
    {
        $trimmed = trim($email);
        if ($trimmed === '') {
            return '';
        }
        $pos = strpos($trimmed, '@');
        $local = $pos === false ? $trimmed : substr($trimmed, 0, $pos);
        $domain = $pos === false ? '' : substr($trimmed, $pos);
        if (mb_strlen($local, 'UTF-8') <= 1) {
            return $local.'***'.$domain;
        }

        return mb_substr($local, 0, 1, 'UTF-8').'***'.mb_substr($local, -1, 1, 'UTF-8').$domain;
    }
}
