<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\HandlesRichAdminInputs;
use App\Http\Controllers\Controller;
use App\Jobs\DispatchDiscordNewsJob;
use App\Models\Novidade;
use App\Models\Servidor;
use App\Models\ServidorWebhook;
use App\Services\AdminImageUploadService;
use App\Services\AdminLoggerService;
use App\Services\LegacyCacheInvalidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class NovidadeController extends Controller
{
    use HandlesRichAdminInputs;

    private const CAPA_PREFIX = '/assets/noticias/';

    public function index(Request $request): Response
    {
        $busca = trim((string) $request->query('busca', ''));
        $servidor = trim((string) $request->query('category', ''));

        $servidores = Servidor::query()
            ->orderByRaw("CASE WHEN LOWER(servername) = 'geral' THEN 0 ELSE 1 END")
            ->orderBy('servername')
            ->get(['id', 'servername', 'nome', 'themecolor', 'discord_role_id']);

        $srvByName = [];
        foreach ($servidores as $s) {
            $srvByName[mb_strtolower($s->servername)] = $s;
            if ($s->nome) {
                $srvByName[mb_strtolower($s->nome)] = $s;
            }
        }

        $webhooks = ServidorWebhook::query()
            ->where('webhook_url', '<>', '')
            ->get(['servidor_id', 'categoria']);
        $whMap = [];
        foreach ($servidores as $s) {
            $cats = $webhooks->where('servidor_id', $s->id)->pluck('categoria')->all();
            $whMap[$s->servername] = [
                'Anúncios' => in_array('Anúncios', $cats, true),
                'Atualizações' => in_array('Atualizações', $cats, true),
                'has_role' => ! empty($s->discord_role_id),
            ];
        }

        $query = Novidade::query()->orderByDesc('criado_em')->orderByDesc('id');
        if ($busca !== '') {
            $query->where(function ($q) use ($busca): void {
                $q->where('titulo', 'like', '%'.$busca.'%')
                    ->orWhere('autor', 'like', '%'.$busca.'%')
                    ->orWhere('category', 'like', '%'.$busca.'%');
            });
        }
        if ($servidor !== '') {
            $query->where('category', $servidor);
        }

        $noticias = $query->paginate(15)->withQueryString()->through(function (Novidade $n) use ($srvByName): array {
            $srv = $srvByName[mb_strtolower((string) $n->category)] ?? null;

            return [
                'id' => $n->id,
                'titulo' => $n->titulo,
                'conteudo' => $n->conteudo,
                'autor' => $n->autor,
                'capa' => $n->capa,
                'category' => $n->category ?? 'Geral',
                'categoria_envio' => $n->categoria_envio ?? 'Anúncios',
                'discord_msg_id' => $n->discord_msg_id,
                'servidor_cor' => $srv?->themecolor ?? '#64748b',
                'criado_em_fmt' => $n->criado_em?->format('d/m/Y H:i'),
                '_versao_hash' => $n->concurrencyHash(),
            ];
        });

        return Inertia::render('Admin/Noticias/Index', [
            'noticias' => $noticias,
            'servidores' => $servidores->map(fn (Servidor $s) => [
                'id' => $s->id,
                'servername' => $s->servername,
                'themecolor' => $s->themecolor ?? '#64748b',
            ])->values(),
            'webhooksPorServidor' => $whMap,
            'filters' => [
                'busca' => $busca,
                'category' => $servidor,
            ],
        ]);
    }

    public function store(
        Request $request,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateNovidade($request);
        $capa = $this->resolveImageField(
            $request,
            $imageUpload,
            null,
            'capa_upload',
            'capa_url',
            'remover_capa',
            'noticias',
            self::CAPA_PREFIX,
            $data['titulo']
        );

        if (! $capa) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'capa_upload' => 'Selecione uma imagem de capa para publicar a novidade.',
            ]);
        }

        $autor = $request->user()?->resolvedEquipe()?->nick ?? $request->user()?->usuario ?? 'Admin';

        $novidade = Novidade::query()->create([
            'titulo' => $data['titulo'],
            'conteudo' => $data['conteudo'],
            'autor' => $autor,
            'capa' => $capa,
            'category' => $data['category'],
            'categoria_envio' => $data['categoria_envio'],
            'criado_em' => now('America/Sao_Paulo'),
        ]);

        if ($request->boolean('enviar_webhook')) {
            try {
                DispatchDiscordNewsJob::dispatch(
                    'send',
                    $novidade->id,
                    $request->boolean('marcar_everyone')
                );
            } catch (\Throwable $e) {
                Log::error('Falha ao despachar webhook de criação de novidade: '.$e->getMessage());
            }
        }

        $logger->log('criar', 'noticias', "Criou novidade '{$novidade->titulo}'", $novidade->id);
        $cache->invalidate('novidades');

        return back()->with('success', "Novidade '{$novidade->titulo}' publicada com sucesso!");
    }

    public function update(
        Request $request,
        Novidade $novidade,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateNovidade($request);
        $novidade = $novidade->assertConcurrencyOrAbort($request->input('_versao_hash'));

        $capa = $this->resolveImageField(
            $request,
            $imageUpload,
            $novidade->capa,
            'capa_upload',
            'capa_url',
            'remover_capa',
            'noticias',
            self::CAPA_PREFIX,
            $data['titulo']
        );

        $novidade->forceFill([
            'titulo' => $data['titulo'],
            'conteudo' => $data['conteudo'],
            'capa' => $capa,
            'category' => $data['category'],
            'categoria_envio' => $data['categoria_envio'],
        ])->save();

        if ($request->boolean('enviar_webhook')) {
            try {
                if ($novidade->discord_msg_id) {
                    DispatchDiscordNewsJob::dispatch('edit', $novidade->id);
                } else {
                    DispatchDiscordNewsJob::dispatch(
                        'send',
                        $novidade->id,
                        $request->boolean('marcar_everyone')
                    );
                }
            } catch (\Throwable $e) {
                Log::error('Falha ao despachar webhook de edição de novidade: '.$e->getMessage());
            }
        }

        $logger->log('editar', 'noticias', "Editou novidade '{$novidade->titulo}' (#{$novidade->id})", $novidade->id);
        $cache->invalidate('novidades');

        return back()->with('success', "Novidade '{$novidade->titulo}' atualizada com sucesso!");
    }

    public function destroy(
        Novidade $novidade,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $id = $novidade->id;
        $titulo = $novidade->titulo;
        $capa = $novidade->capa;
        $msgId = $novidade->discord_msg_id;
        $category = $novidade->category;
        $categoriaEnvio = $novidade->categoria_envio;

        $novidade->delete();
        $imageUpload->deleteOld($capa, '', self::CAPA_PREFIX);

        if (! empty($msgId)) {
            try {
                DispatchDiscordNewsJob::dispatch(
                    'delete',
                    null,
                    false,
                    $category,
                    $categoriaEnvio,
                    $msgId
                );
            } catch (\Throwable $e) {
                Log::error('Falha ao despachar webhook de exclusão de novidade: '.$e->getMessage());
            }
        }

        $logger->log('deletar', 'noticias', "Deletou novidade '{$titulo}' (#{$id})", $id);
        $cache->invalidate('novidades');

        return back()->with('success', "Novidade '{$titulo}' excluída com sucesso!");
    }

    /**
     * @return array{titulo: string, conteudo: string, category: string, categoria_envio: string}
     */
    protected function validateNovidade(Request $request): array
    {
        $validated = $request->validate([
            'titulo' => ['required', 'string', 'min:3', 'max:255'],
            'conteudo' => ['required', 'string', 'max:30000'],
            'category' => ['required', 'string', 'max:100'],
            'categoria_envio' => ['required', 'string', 'max:100'],
            'capa_upload' => ['nullable', 'file', 'max:5120'],
            'capa_url' => ['nullable', 'string', 'max:500'],
        ], [
            'titulo.required' => 'Informe o título da novidade.',
            'titulo.min' => 'O título deve ter pelo menos 3 caracteres.',
            'conteudo.required' => 'Informe o conteúdo da novidade.',
            'category.required' => 'Selecione o servidor ou Geral.',
        ]);

        return [
            'titulo' => trim($validated['titulo']),
            'conteudo' => trim($validated['conteudo']),
            'category' => trim($validated['category']),
            'categoria_envio' => trim($validated['categoria_envio']),
        ];
    }
}
