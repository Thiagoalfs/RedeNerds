<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Servidor;
use App\Models\ServidorWebhook;
use App\Services\AdminLoggerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WebhookController extends Controller
{
    private const WEBHOOK_REGEX = '#^https://(discord\.com|discordapp\.com)/api/webhooks/\d+/[A-Za-z0-9._-]+/?$#';

    public function index(): Response
    {
        $servidores = Servidor::query()
            ->orderByRaw("CASE WHEN LOWER(servername) = 'geral' THEN 0 ELSE 1 END")
            ->orderByDesc('enabled')
            ->orderBy('servername')
            ->get(['id', 'servername', 'nome', 'icon', 'themecolor', 'enabled', 'discord_role_id']);

        $webhooks = ServidorWebhook::query()->get()->groupBy('servidor_id');

        $rows = $servidores->map(function (Servidor $srv) use ($webhooks): array {
            $byCat = ($webhooks->get($srv->id) ?? collect())->keyBy('categoria');

            return [
                'id' => $srv->id,
                'servername' => $srv->servername,
                'nome' => $srv->nome ?: $srv->servername,
                'icon' => $srv->icon,
                'themecolor' => $srv->themecolor ?? '#3b82f6',
                'enabled' => (bool) $srv->enabled || strcasecmp((string) $srv->servername, 'Geral') === 0,
                'discord_role_id' => (string) ($srv->discord_role_id ?? ''),
                'webhook_anuncios' => (string) ($byCat->get('Anúncios')?->webhook_url ?? ''),
                'webhook_atualizacoes' => (string) ($byCat->get('Atualizações')?->webhook_url ?? ''),
            ];
        })->values();

        return Inertia::render('Admin/Webhooks/Index', [
            'servidores' => $rows,
        ]);
    }

    public function update(Request $request, AdminLoggerService $logger): RedirectResponse
    {
        $validated = $request->validate([
            'servers' => ['required', 'array', 'min:1'],
            'servers.*.servidor_id' => ['required', 'integer', 'exists:servidores,id'],
            'servers.*.webhook_anuncios' => ['nullable', 'string', 'max:500'],
            'servers.*.webhook_atualizacoes' => ['nullable', 'string', 'max:500'],
            'servers.*.discord_role_id' => ['nullable', 'string', 'max:30'],
        ]);

        $errors = [];
        foreach ($validated['servers'] as $idx => $item) {
            foreach (['webhook_anuncios' => 'Anúncios', 'webhook_atualizacoes' => 'Atualizações'] as $field => $catLabel) {
                $url = trim((string) ($item[$field] ?? ''));
                if ($url !== '' && preg_match(self::WEBHOOK_REGEX, $url) !== 1) {
                    $errors["servers.{$idx}.{$field}"] = "URL de webhook inválida para '{$catLabel}'. Use https://discord.com/api/webhooks/...";
                }
            }

            $roleId = trim((string) ($item['discord_role_id'] ?? ''));
            if ($roleId !== '' && preg_match('/^\d{15,25}$/', $roleId) !== 1) {
                $errors["servers.{$idx}.discord_role_id"] = 'ID do cargo inválido. Informe 15 a 25 dígitos.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $updatedNames = [];

        DB::transaction(function () use ($validated, &$updatedNames): void {
            $servidores = Servidor::query()
                ->whereIn('id', collect($validated['servers'])->pluck('servidor_id'))
                ->get()
                ->keyBy('id');

            foreach ($validated['servers'] as $item) {
                $sid = (int) $item['servidor_id'];
                $srv = $servidores->get($sid);
                if (! $srv) {
                    continue;
                }

                $map = [
                    'Anúncios' => trim((string) ($item['webhook_anuncios'] ?? '')),
                    'Atualizações' => trim((string) ($item['webhook_atualizacoes'] ?? '')),
                ];

                foreach ($map as $cat => $url) {
                    if ($url === '') {
                        ServidorWebhook::query()
                            ->where('servidor_id', $sid)
                            ->where('categoria', $cat)
                            ->delete();
                    } else {
                        ServidorWebhook::query()->updateOrCreate(
                            ['servidor_id' => $sid, 'categoria' => $cat],
                            ['webhook_url' => $url, 'atualizado_em' => now('America/Sao_Paulo')]
                        );
                    }
                }

                $roleId = trim((string) ($item['discord_role_id'] ?? ''));
                $srv->forceFill(['discord_role_id' => $roleId !== '' ? $roleId : null])->save();
                $updatedNames[] = $srv->servername;
            }
        });

        $logger->log(
            'editar',
            'webhooks',
            'Atualizou configurações de webhooks ('.count($updatedNames).' servidor(es))',
            null,
            ['servidores' => $updatedNames]
        );

        return back()->with('success', 'Webhooks atualizados com sucesso!');
    }
}
