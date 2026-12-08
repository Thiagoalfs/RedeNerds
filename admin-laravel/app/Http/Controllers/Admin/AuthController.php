<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\AdminLoggerService;
use App\Services\DirectAdminService;
use App\Services\SnappyMailSsoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function showLogin(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user instanceof Usuario && $user->isAdminAtivo()) {
            return redirect($user->paginaInicial());
        }

        return Inertia::render('Admin/Auth/Login');
    }

    public function login(
        Request $request,
        AdminLoggerService $logger,
        SnappyMailSsoService $snappyMail
    ): RedirectResponse {
        $data = $request->validate([
            'usuario' => ['required', 'string', 'max:255'],
            'senha' => ['required', 'string'],
        ], [
            'usuario.required' => 'Preencha todos os campos.',
            'senha.required' => 'Preencha todos os campos.',
        ]);

        $identificador = trim($data['usuario']);
        $senha = $data['senha'];
        $throttleKey = mb_strtolower($identificador, 'UTF-8').'|'.$request->ip();

        $maxAttempts = (int) config('redenerds.auth.max_login_attempts', 3);
        $decaySeconds = (int) config('redenerds.auth.lockout_minutes', 15) * 60;

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($throttleKey) / 60));
            $logger->log('login_falha', 'auth', 'Tentativa de login bloqueada para "'.$identificador.'"', null, ['bloqueado' => true], null, $identificador);

            throw ValidationException::withMessages([
                'usuario' => "Muitas tentativas. Tente novamente em {$minutes} ".($minutes === 1 ? 'minuto.' : 'minutos.'),
            ]);
        }

        $identLower = mb_strtolower($identificador, 'UTF-8');
        $user = Usuario::query()
            ->with('equipe')
            ->whereRaw('LOWER(usuario) = ?', [$identLower])
            ->orWhere(function ($q) use ($identLower): void {
                $q->whereNotNull('email')
                    ->where('email', '!=', '')
                    ->whereRaw('LOWER(email) = ?', [$identLower]);
            })
            ->first();

        if (! $user || ! Hash::check($senha, (string) $user->senha) || ! $user->isAdminAtivo()) {
            RateLimiter::hit($throttleKey, $decaySeconds);
            $attempts = RateLimiter::attempts($throttleKey);

            $logger->log(
                'login_falha',
                'auth',
                'Tentativa de login falha para "'.$identificador.'"',
                $user?->id,
                ['tentativa' => $attempts],
                $user,
                $identificador
            );

            $message = $attempts >= $maxAttempts
                ? 'Muitas tentativas. Tente novamente em '.config('redenerds.auth.lockout_minutes', 15).' minutos.'
                : "Usuário ou senha inválidos. Tentativa {$attempts} de {$maxAttempts}.";

            throw ValidationException::withMessages([
                'usuario' => $message,
            ]);
        }

        RateLimiter::clear($throttleKey);
        Auth::login($user);
        $request->session()->regenerate();

        $logger->log('login', 'auth', 'Login no painel administrativo', $user->id, [], $user);

        if (empty($user->email) || ! $snappyMail->authenticate((string) $user->email, $senha)) {
            $snappyMail->clearCookies();
        }

        return redirect()->intended($user->paginaInicial());
    }

    public function logout(
        Request $request,
        AdminLoggerService $logger,
        SnappyMailSsoService $snappyMail
    ): RedirectResponse {
        $user = $request->user();
        if ($user instanceof Usuario) {
            $logger->log('logout', 'auth', 'Logout do painel administrativo', $user->id, [], $user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $snappyMail->clearCookies();

        return redirect()->route('admin.login');
    }

    public function showForgotPassword(): Response
    {
        return Inertia::render('Admin/Auth/ForgotPassword');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'identificador' => ['required', 'string', 'max:255'],
        ], [
            'identificador.required' => 'Informe seu usuário ou e-mail da empresa.',
        ]);

        $throttleKey = 'admin-forgot|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'identificador' => 'Muitas solicitações. Aguarde alguns minutos antes de tentar novamente.',
            ]);
        }
        RateLimiter::hit($throttleKey, 300);

        $identLower = mb_strtolower(trim($data['identificador']), 'UTF-8');
        $user = Usuario::query()
            ->with('equipe')
            ->whereRaw('LOWER(usuario) = ?', [$identLower])
            ->orWhere(function ($q) use ($identLower): void {
                $q->whereNotNull('email')
                    ->where('email', '!=', '')
                    ->whereRaw('LOWER(email) = ?', [$identLower]);
            })
            ->first();

        if ($user && $user->isAdminAtivo()) {
            $destino = $this->resolveResetDestination($user);
            if ($destino !== null) {
                $token = bin2hex(random_bytes(32));
                $user->forceFill([
                    'reset_token_hash' => hash('sha256', $token),
                    'reset_expira_em' => now()->addHour(),
                ])->save();

                $link = route('admin.password.reset', ['token' => $token]);
                $nick = e($user->resolvedEquipe()?->nick ?? $user->usuario);
                $linkSafe = e($link);
                $html = "<p>Olá, <strong>{$nick}</strong>.</p>"
                    .'<p>Foi solicitada a redefinição da sua senha no Painel Administrativo da Rede Nerd.</p>'
                    ."<p><a href=\"{$linkSafe}\">Redefinir minha senha</a></p>"
                    ."<p>Ou acesse: <code>{$linkSafe}</code></p>"
                    .'<p>Este link expira em <strong>1 hora</strong> e pode ser usado apenas uma vez.</p>';

                try {
                    Mail::html($html, function ($message) use ($destino): void {
                        $message->to($destino)->subject('Redefinição de Senha - Painel Rede Nerd');
                    });
                } catch (\Throwable $e) {
                    Log::error('Falha ao enviar reset de senha para user '.$user->id.': '.$e->getMessage());
                }
            }
        }

        // Mensagem neutra para não revelar existência de conta nem e-mail de recuperação.
        return back()->with('success', 'Se a conta existir e tiver acesso ao painel, enviamos um link de redefinição para o e-mail cadastrado.');
    }

    public function showResetPassword(string $token): Response
    {
        $user = $this->findUserByValidResetToken($token);

        return Inertia::render('Admin/Auth/ResetPassword', [
            'token' => $token,
            'valid' => $user !== null,
            'nick' => $user ? ($user->resolvedEquipe()?->nick ?? $user->usuario) : null,
        ]);
    }

    public function resetPassword(
        Request $request,
        DirectAdminService $directAdmin,
        AdminLoggerService $logger
    ): RedirectResponse {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'nova_senha' => ['required', 'string', 'min:8', 'regex:/[0-9]/', 'regex:/[^A-Za-z0-9]/', 'confirmed'],
        ], [
            'nova_senha.min' => 'A senha deve ter no mínimo 8 caracteres.',
            'nova_senha.regex' => 'A senha deve conter pelo menos 1 número e 1 caractere especial.',
            'nova_senha.confirmed' => 'As senhas não conferem.',
        ]);

        $user = $this->findUserByValidResetToken($data['token']);
        if (! $user) {
            throw ValidationException::withMessages([
                'token' => 'Link de redefinição inválido ou expirado.',
            ]);
        }

        if (! empty($user->email)) {
            try {
                $directAdmin->modifyEmail((string) $user->email, $data['nova_senha']);
            } catch (\RuntimeException $e) {
                throw ValidationException::withMessages([
                    'nova_senha' => $e->getMessage(),
                ]);
            }
        }

        $user->forceFill([
            'senha' => Hash::make($data['nova_senha']),
            'reset_token_hash' => null,
            'reset_expira_em' => null,
        ])->save();

        $logger->log('reset_senha', 'auth', 'Redefiniu a senha via link de recuperação', $user->id, [], $user);

        return redirect()->route('admin.login')->with('success', 'Senha redefinida com sucesso! Você já pode entrar no painel.');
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

    protected function findUserByValidResetToken(string $token): ?Usuario
    {
        if (strlen($token) !== 64 || ! ctype_xdigit($token)) {
            return null;
        }

        return Usuario::query()
            ->with('equipe')
            ->where('reset_token_hash', hash('sha256', $token))
            ->whereNotNull('reset_expira_em')
            ->where('reset_expira_em', '>', now())
            ->first();
    }
}
