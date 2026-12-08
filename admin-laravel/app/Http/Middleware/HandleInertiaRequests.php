<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $authUser = null;
        $navModules = [];

        if ($user instanceof Usuario && $user->isAdminAtivo()) {
            $equipe = $user->resolvedEquipe();
            $permitidos = $user->modulosPermitidos();

            $authUser = [
                'id' => $user->id,
                'usuario' => $user->usuario,
                'nick' => $equipe?->nick ?? $user->usuario,
                'email' => $user->email,
                'cargo' => $equipe?->cargo,
                'cargo_nivel' => $user->cargoNivel(),
                'modulos' => array_keys($permitidos),
            ];

            foreach ($permitidos as $key => $module) {
                if (($module['sidebar'] ?? true) === false) {
                    continue;
                }
                $navModules[] = [
                    'key' => $key,
                    'label' => $module['label'],
                    'grupo' => $module['grupo'],
                    'href' => $module['href'] ?? '/admin/'.$key,
                    'icon' => $module['icon'] ?? 'fa-solid fa-circle',
                ];
            }
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $authUser,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'navModules' => $navModules,
        ];
    }
}
