<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\HandlesRichAdminInputs;
use App\Http\Controllers\Controller;
use App\Models\Servidor;
use App\Models\WikiCategoria;
use App\Services\AdminImageUploadService;
use App\Services\AdminLoggerService;
use App\Services\LegacyCacheInvalidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ServidorController extends Controller
{
    use HandlesRichAdminInputs;

    private const ICON_PREFIX = '/assets/servidores/icons/';

    private const BG_PREFIX = '/assets/servidores/bg/';

    public function index(Request $request): Response
    {
        $busca = trim((string) $request->query('busca', ''));

        $query = Servidor::query()->orderByDesc('enabled')->orderBy('servername');
        if ($busca !== '') {
            $query->where(function ($q) use ($busca): void {
                $q->where('servername', 'like', '%'.$busca.'%')
                    ->orWhere('nome', 'like', '%'.$busca.'%')
                    ->orWhere('ip', 'like', '%'.$busca.'%');
            });
        }

        $servidores = $query->get()->map(fn (Servidor $s) => [
            'id' => $s->id,
            'servername' => $s->servername,
            'nome' => $s->nome ?? '',
            'title' => $s->title ?? '',
            'icon' => $s->icon ?? '/assets/images/logo.webp',
            'bg_image' => $s->bg_image ?? '',
            'descricao' => $s->descricao ?? '',
            'features' => is_array($s->features) ? $s->features : [],
            'modpackurl' => $s->modpackurl ?? '',
            'ip' => $s->ip ?? '',
            'themecolor' => $s->themecolor ?? '#B971DA',
            'enabled' => (bool) $s->enabled,
            '_versao_hash' => $s->concurrencyHash(),
        ])->values();

        return Inertia::render('Admin/Servidores/Index', [
            'servidores' => $servidores,
            'filters' => [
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
        $data = $this->validateServidor($request);
        $icon = $this->resolveIcon($request, $imageUpload, null, $data['servername']) ?? '/assets/images/logo.webp';
        $bg = $this->resolveImageField(
            $request,
            $imageUpload,
            null,
            'bg_upload',
            'bg_image',
            'remover_bg',
            'servidores/bg',
            self::BG_PREFIX,
            $data['servername']
        );

        $servidor = DB::transaction(function () use ($data, $icon, $bg): Servidor {
            $srv = Servidor::query()->create([
                'servername' => $data['servername'],
                'nome' => $data['nome'],
                'title' => $data['title'],
                'icon' => $icon,
                'bg_image' => $bg,
                'descricao' => $data['descricao'],
                'features' => $data['features'],
                'modpackurl' => $data['modpackurl'],
                'ip' => $data['ip'],
                'themecolor' => $data['themecolor'],
                'enabled' => $data['enabled'],
                'created_at' => now('America/Sao_Paulo'),
            ]);

            $this->seedDefaultWikiCategories($srv->id);

            return $srv;
        });

        $logger->log('criar', 'servidores', "Criou servidor '{$servidor->servername}'", $servidor->id);
        $cache->invalidate('servidores');

        return back()->with('success', "Servidor '{$servidor->servername}' cadastrado com sucesso!");
    }

    public function update(
        Request $request,
        Servidor $servidor,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $data = $this->validateServidor($request);
        $servidor = $servidor->assertConcurrencyOrAbort($request->input('_versao_hash'));

        $icon = $this->resolveIcon($request, $imageUpload, $servidor->icon, $data['servername']) ?? '/assets/images/logo.webp';
        $bg = $this->resolveImageField(
            $request,
            $imageUpload,
            $servidor->bg_image,
            'bg_upload',
            'bg_image',
            'remover_bg',
            'servidores/bg',
            self::BG_PREFIX,
            $data['servername']
        );

        $servidor->forceFill([
            'servername' => $data['servername'],
            'nome' => $data['nome'],
            'title' => $data['title'],
            'icon' => $icon,
            'bg_image' => $bg,
            'descricao' => $data['descricao'],
            'features' => $data['features'],
            'modpackurl' => $data['modpackurl'],
            'ip' => $data['ip'],
            'themecolor' => $data['themecolor'],
            'enabled' => $data['enabled'],
        ])->save();

        $logger->log('editar', 'servidores', "Editou servidor '{$servidor->servername}' (#{$servidor->id})", $servidor->id);
        $cache->invalidate('servidores');

        return back()->with('success', "Servidor '{$servidor->servername}' atualizado com sucesso!");
    }

    public function toggle(
        Servidor $servidor,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $novo = ! (bool) $servidor->enabled;
        $servidor->forceFill(['enabled' => $novo])->save();

        $logger->log(
            'toggle',
            'servidores',
            ($novo ? 'Ativou' : 'Ocultou')." servidor '{$servidor->servername}' (#{$servidor->id})",
            $servidor->id
        );
        $cache->invalidate('servidores');

        return back()->with('success', $novo
            ? "Servidor '{$servidor->servername}' agora está visível!"
            : "Servidor '{$servidor->servername}' foi ocultado.");
    }

    public function destroy(
        Servidor $servidor,
        AdminImageUploadService $imageUpload,
        AdminLoggerService $logger,
        LegacyCacheInvalidator $cache
    ): RedirectResponse {
        $nome = $servidor->servername;
        $id = $servidor->id;
        $icon = $servidor->icon;
        $bg = $servidor->bg_image;

        $servidor->delete();
        $imageUpload->deleteOld($icon, '', self::ICON_PREFIX);
        $imageUpload->deleteOld($bg, '', self::BG_PREFIX);

        $logger->log('deletar', 'servidores', "Deletou servidor '{$nome}' (#{$id})", $id);
        $cache->invalidate('servidores');

        return back()->with('success', "Servidor '{$nome}' excluído com sucesso!");
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateServidor(Request $request): array
    {
        $validated = $request->validate([
            'servername' => ['required', 'string', 'min:2', 'max:100'],
            'nome' => ['nullable', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:150'],
            'ip' => ['required', 'string', 'max:150'],
            'descricao' => ['required', 'string', 'max:2000'],
            'modpackurl' => ['nullable', 'string', 'max:500'],
            'themecolor' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'icon' => ['nullable', 'string', 'max:255'],
            'bg_image' => ['nullable', 'string', 'max:255'],
            'icon_upload' => ['nullable', 'file', 'max:5120'],
            'bg_upload' => ['nullable', 'file', 'max:5120'],
            'enabled' => ['boolean'],
        ], [
            'servername.required' => 'Informe o nome do servidor.',
            'servername.min' => 'O nome do servidor deve ter pelo menos 2 caracteres.',
            'ip.required' => 'Informe o IP de conexão do servidor.',
            'descricao.required' => 'Informe uma descrição para o servidor.',
            'themecolor.regex' => 'Cor do tema inválida. Use formato hexadecimal (#RRGGBB).',
        ]);

        $servername = trim($validated['servername']);
        $nome = Str::slug(trim((string) ($validated['nome'] ?? '')) ?: $servername);
        $features = $this->parseStringList($request->input('features', []));
        if ($features === []) {
            $features = ['Economia balanceada e jogabilidade aprimorada'];
        }

        $modpackUrl = trim((string) ($validated['modpackurl'] ?? ''));
        if ($modpackUrl !== '' && (! filter_var($modpackUrl, FILTER_VALIDATE_URL) || preg_match('#^https?://#i', $modpackUrl) !== 1)) {
            throw ValidationException::withMessages([
                'modpackurl' => 'URL do modpack inválida. Informe uma URL iniciando com http:// ou https://.',
            ]);
        }

        return [
            'servername' => $servername,
            'nome' => substr($nome, 0, 100),
            'title' => trim((string) ($validated['title'] ?? '')) ?: $servername,
            'ip' => trim($validated['ip']),
            'descricao' => trim($validated['descricao']),
            'features' => $features,
            'modpackurl' => $modpackUrl !== '' ? $modpackUrl : null,
            'themecolor' => strtoupper($validated['themecolor'] ?? '#B971DA'),
            'enabled' => $request->boolean('enabled', true),
        ];
    }

    protected function resolveIcon(
        Request $request,
        AdminImageUploadService $imageUpload,
        ?string $currentIcon,
        string $servername
    ): ?string {
        if ($request->hasFile('icon_upload')) {
            try {
                $stored = $imageUpload->store($request->file('icon_upload'), [
                    'directory' => 'servidores/icons',
                    'prefix' => Str::slug($servername, '_').'_',
                    'max_bytes' => 5 * 1024 * 1024,
                    'quality' => 90,
                ]);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['icon_upload' => $e->getMessage()]);
            }

            $imageUpload->deleteOld($currentIcon, $stored['url'], self::ICON_PREFIX);

            return $stored['url'];
        }

        if ($request->boolean('remover_icon')) {
            $imageUpload->deleteOld($currentIcon, '', self::ICON_PREFIX);

            return null;
        }

        if ($request->has('icon')) {
            $val = trim((string) $request->input('icon', ''));
            if ($val !== '') {
                $isHttpUrl = (bool) filter_var($val, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $val) === 1;
                if (! $isHttpUrl && ! str_starts_with($val, '/assets/')) {
                    throw ValidationException::withMessages([
                        'icon' => 'Link do ícone inválido. Use http://, https:// ou /assets/.',
                    ]);
                }
                $imageUpload->deleteOld($currentIcon, $val, self::ICON_PREFIX);

                return $val;
            }
        }

        return $currentIcon;
    }

    protected function seedDefaultWikiCategories(int $servidorId): void
    {
        $defaults = [
            ['nome' => 'Primeiros Passos', 'slug' => 'primeiros-passos', 'icone' => 'fa-solid fa-compass', 'ordem' => 1],
            ['nome' => 'Máquinas & Energia', 'slug' => 'maquinas-energia', 'icone' => 'fa-solid fa-gears', 'ordem' => 2],
            ['nome' => 'Magia & Alquimia', 'slug' => 'magia-alquimia', 'icone' => 'fa-solid fa-wand-magic-sparkles', 'ordem' => 3],
            ['nome' => 'Terrenos & Comandos', 'slug' => 'terrenos-comandos', 'icone' => 'fa-solid fa-shield-halved', 'ordem' => 4],
        ];

        foreach ($defaults as $cat) {
            WikiCategoria::query()->firstOrCreate(
                ['servidor_id' => $servidorId, 'slug' => $cat['slug']],
                [
                    'nome' => $cat['nome'],
                    'icone' => $cat['icone'],
                    'ordem' => $cat['ordem'],
                    'criado_em' => now('America/Sao_Paulo'),
                ]
            );
        }
    }
}
