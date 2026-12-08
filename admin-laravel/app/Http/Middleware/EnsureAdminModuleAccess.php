<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminModuleAccess
{
    public function handle(Request $request, Closure $next, ?string $modulo = null): Response
    {
        $user = $request->user();

        if (! $user instanceof Usuario || ! $user->isAdminAtivo()) {
            if ($user) {
                Auth::logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
            }

            if ($request->expectsJson()) {
                return response()->json(['erro' => 'Não autenticado.'], 401);
            }

            return redirect()->route('admin.login');
        }

        if ($modulo !== null && $modulo !== '' && ! $user->podeAcessar($modulo)) {
            if ($request->expectsJson()) {
                return response()->json(['erro' => 'Você não tem permissão para acessar este módulo.'], 403);
            }

            abort(403, 'Você não tem permissão para acessar este módulo.');
        }

        return $next($request);
    }
}
