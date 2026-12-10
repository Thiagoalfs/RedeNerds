<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\AdminLoggerService;
use App\Services\DirectAdminService;
use App\Services\SnappyMailSsoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ContaController extends Controller
{
    public function updatePassword(
        Request $request,
        DirectAdminService $directAdmin,
        AdminLoggerService $logger,
        SnappyMailSsoService $snappyMail
    ): RedirectResponse {
        $data = $request->validate([
            'senha_atual' => ['required', 'string'],
            'nova_senha' => ['required', 'string', 'min:8', 'regex:/[0-9]/', 'regex:/[^A-Za-z0-9]/', 'confirmed'],
        ], [
            'senha_atual.required' => 'Informe sua senha atual.',
            'nova_senha.required' => 'Informe a nova senha.',
            'nova_senha.min' => 'A senha deve ter no mínimo 8 caracteres.',
            'nova_senha.regex' => 'A senha deve conter pelo menos 1 número e 1 caractere especial.',
            'nova_senha.confirmed' => 'A confirmação da nova senha não confere.',
        ]);

        /** @var Usuario $user */
        $user = $request->user();

        if (! Hash::check($data['senha_atual'], (string) $user->senha)) {
            throw ValidationException::withMessages([
                'senha_atual' => 'Senha atual incorreta.',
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

        $logger->log('editar', 'conta', 'Alterou a própria senha', $user->id, [], $user);

        if (! empty($user->email) && ! $snappyMail->authenticate((string) $user->email, $data['nova_senha'])) {
            $snappyMail->clearCookies();
        }

        return back()->with('success', 'Sua senha foi alterada com sucesso!');
    }
}
