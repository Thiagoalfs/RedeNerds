<?php

namespace Tests\Feature;

use App\Jobs\DispatchDiscordNewsJob;
use App\Models\Chave;
use App\Models\ChaveCategoria;
use App\Models\Equipe;
use App\Models\Modpack;
use App\Models\ModpackVersao;
use App\Models\Novidade;
use App\Models\Pedido;
use App\Models\Servidor;
use App\Models\Usuario;
use App\Models\Vip;
use App\Models\WikiArtigo;
use App\Models\WikiCategoria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminRichModulesTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(string $nick, string $cargo): Usuario
    {
        $equipe = Equipe::query()->create([
            'nick' => $nick,
            'cargo' => $cargo,
            'criado_em' => now(),
        ]);

        return Usuario::query()->create([
            'equipe_id' => $equipe->id,
            'usuario' => $nick,
            'email' => strtolower($nick).'@redenerds.com.br',
            'senha' => Hash::make('Senha@123'),
            'admin' => true,
        ]);
    }

    private function createFakeZipUploadedFile(string $name = 'pack.zip'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'mpzip_');
        $zip = new \ZipArchive;
        $zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('manifest.json', json_encode(['name' => 'TestPack']));
        $zip->close();

        return new UploadedFile($tmpPath, $name, 'application/zip', null, true);
    }

    public function test_servidores_crud_uploads_concurrency_toggle_and_cache(): void
    {
        Storage::fake('public_assets');
        $coord = $this->createAdminUser('CoordSrv', 'Coordenador');

        $this->actingAs($coord)
            ->post('/admin/servidores', [
                'servername' => 'Cobblemon',
                'ip' => 'cobble.redenerds.com.br',
                'descricao' => 'Servidor de Cobblemon',
                'features' => "Pokémons custom\nGinásios",
                'themecolor' => '#10B981',
                'icon_upload' => UploadedFile::fake()->image('icon.png', 64, 64),
                'bg_upload' => UploadedFile::fake()->image('bg.png', 320, 180),
                'enabled' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $srv = Servidor::query()->where('servername', 'Cobblemon')->firstOrFail();
        $this->assertSame('cobblemon', $srv->nome);
        $this->assertSame(['Pokémons custom', 'Ginásios'], $srv->features);
        $this->assertStringStartsWith('/assets/servidores/icons/', (string) $srv->icon);
        $this->assertStringStartsWith('/assets/servidores/bg/', (string) $srv->bg_image);
        $this->assertSame(4, WikiCategoria::query()->where('servidor_id', $srv->id)->count());
        $this->assertDatabaseHas('site_cache_versions', ['chave' => 'servidores']);

        $this->withoutVite()
            ->actingAs($coord)
            ->get('/admin/servidores')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Servidores/Index')
                ->has('servidores', 1)
            );

        // Concurrency 409
        $this->actingAs($coord)
            ->put("/admin/servidores/{$srv->id}", [
                'servername' => 'Cobblemon 2',
                'ip' => 'cobble.redenerds.com.br',
                'descricao' => 'Desc',
                '_versao_hash' => 'stale-hash',
            ])
            ->assertStatus(409)
            ->assertJson(['conflito' => true]);

        // Valid update & toggle & delete
        $this->actingAs($coord)
            ->put("/admin/servidores/{$srv->id}", [
                'servername' => 'Cobblemon Plus',
                'ip' => 'cobble.redenerds.com.br',
                'descricao' => 'Desc atualizada',
                'themecolor' => '#3B82F6',
                'enabled' => true,
                '_versao_hash' => $srv->concurrencyHash(),
            ])
            ->assertRedirect();

        $this->assertSame('Cobblemon Plus', $srv->fresh()->servername);

        $this->actingAs($coord)->post("/admin/servidores/{$srv->id}/toggle")->assertRedirect();
        $this->assertFalse((bool) $srv->fresh()->enabled);

        $this->actingAs($coord)->delete("/admin/servidores/{$srv->id}")->assertRedirect();
        $this->assertDatabaseMissing('servidores', ['id' => $srv->id]);
    }

    public function test_modpacks_crud_zip_upload_php_rejection_and_version_promotion(): void
    {
        Storage::fake('public_assets');
        Storage::fake('modpacks');

        $coord = $this->createAdminUser('CoordMp', 'Coordenador');

        $this->actingAs($coord)
            ->post('/admin/modpacks', [
                'nome' => 'NerdPack 2026',
                'descricao' => 'Modpack oficial',
                'foto_upload' => UploadedFile::fake()->image('capa.png', 100, 100),
                'ativo' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $mp = Modpack::query()->where('slug', 'nerdpack-2026')->firstOrFail();
        $this->assertDatabaseHas('site_cache_versions', ['chave' => 'modpacks']);

        // Reject .php disguise upload
        $phpFile = UploadedFile::fake()->createWithContent('evil.php', '<?php echo "pwn";');
        $this->actingAs($coord)
            ->post("/admin/modpacks/{$mp->id}/versoes", [
                'versao' => '1.0.0',
                'tipo_origem' => 'upload',
                'arquivo' => $phpFile,
            ])
            ->assertSessionHasErrors('arquivo');
        $this->assertDatabaseCount('modpack_versoes', 0);

        // Accept valid .zip upload
        $zip1 = $this->createFakeZipUploadedFile('nerdpack-1.0.0.zip');
        $this->actingAs($coord)
            ->post("/admin/modpacks/{$mp->id}/versoes", [
                'versao' => '1.0.0',
                'tipo_origem' => 'upload',
                'arquivo' => $zip1,
                'changelog' => 'Release inicial',
                'is_latest' => true,
                'ativo' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $v1 = ModpackVersao::query()->where('modpack_id', $mp->id)->where('versao', '1.0.0')->firstOrFail();
        $this->assertTrue($v1->is_latest);
        $this->assertNotNull($v1->sha256);
        $this->assertSame('assets/modpacks/arquivos/nerdpack-2026/nerdpack-2026-v1.0.0.zip', $v1->arquivo_path);
        Storage::disk('modpacks')->assertExists('nerdpack-2026/nerdpack-2026-v1.0.0.zip');

        // Second version via URL, then promote v1 back
        $this->actingAs($coord)
            ->post("/admin/modpacks/{$mp->id}/versoes", [
                'versao' => '1.1.0',
                'tipo_origem' => 'url',
                'arquivo_url' => 'https://cdn.redenerds.com.br/nerdpack-1.1.0.zip',
                'is_latest' => true,
                'ativo' => true,
            ])
            ->assertRedirect();

        $v2 = ModpackVersao::query()->where('modpack_id', $mp->id)->where('versao', '1.1.0')->firstOrFail();
        $this->assertTrue($v2->is_latest);
        $this->assertFalse($v1->fresh()->is_latest);

        $this->actingAs($coord)->post("/admin/modpacks/versoes/{$v1->id}/promover")->assertRedirect();
        $this->assertTrue($v1->fresh()->is_latest);
        $this->assertFalse($v2->fresh()->is_latest);

        // Concurrency 409 on modpack update
        $this->actingAs($coord)
            ->put("/admin/modpacks/{$mp->id}", [
                'nome' => 'Outro',
                '_versao_hash' => 'bad',
            ])
            ->assertStatus(409);

        // Delete version removes file
        $v1Path = (string) $v1->arquivo_path;
        $this->actingAs($coord)->delete("/admin/modpacks/versoes/{$v1->id}")->assertRedirect();
        Storage::disk('modpacks')->assertMissing($v1Path);
    }

    public function test_novidades_crud_discord_jobs_concurrency_and_cache(): void
    {
        Queue::fake();
        Storage::fake('public_assets');

        $coord = $this->createAdminUser('CoordNews', 'Coordenador');

        $this->actingAs($coord)
            ->post('/admin/noticias', [
                'titulo' => 'Grande Atualização',
                'conteudo' => 'Confira as novidades do servidor.',
                'category' => 'Geral',
                'categoria_envio' => 'Anúncios',
                'capa_upload' => UploadedFile::fake()->image('capa.png', 200, 100),
                'enviar_webhook' => true,
                'marcar_everyone' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $noticia = Novidade::query()->where('titulo', 'Grande Atualização')->firstOrFail();
        $this->assertDatabaseHas('site_cache_versions', ['chave' => 'novidades']);
        Queue::assertPushed(DispatchDiscordNewsJob::class, fn ($job) => $job->action === 'send' && $job->novidadeId === $noticia->id && $job->mentionEveryone);

        // Simulate saved discord message id and edit
        $noticia->forceFill(['discord_msg_id' => '123456789012345678'])->save();

        // Concurrency 409
        $this->actingAs($coord)
            ->put("/admin/noticias/{$noticia->id}", [
                'titulo' => 'Conflito',
                'conteudo' => 'X',
                'category' => 'Geral',
                'categoria_envio' => 'Anúncios',
                '_versao_hash' => 'stale',
            ])
            ->assertStatus(409);

        $this->actingAs($coord)
            ->put("/admin/noticias/{$noticia->id}", [
                'titulo' => 'Grande Atualização v2',
                'conteudo' => 'Conteúdo editado.',
                'category' => 'Geral',
                'categoria_envio' => 'Anúncios',
                'enviar_webhook' => true,
                '_versao_hash' => $noticia->concurrencyHash(),
            ])
            ->assertRedirect();

        Queue::assertPushed(DispatchDiscordNewsJob::class, fn ($job) => $job->action === 'edit' && $job->novidadeId === $noticia->id);

        $this->actingAs($coord)->delete("/admin/noticias/{$noticia->id}")->assertRedirect();
        $this->assertDatabaseMissing('novidades', ['id' => $noticia->id]);
        Queue::assertPushed(DispatchDiscordNewsJob::class, fn ($job) => $job->action === 'delete' && $job->messageId === '123456789012345678');
    }

    public function test_wiki_articles_categories_reorder_inline_upload_and_global_toggle(): void
    {
        Storage::fake('public_assets');
        $coord = $this->createAdminUser('CoordWiki', 'Coordenador');
        $srv = Servidor::query()->create(['servername' => 'Pixelmon', 'nome' => 'pixelmon', 'enabled' => true]);

        // Create two categories
        $this->actingAs($coord)
            ->post('/admin/wiki/categorias', ['servidor_id' => $srv->id, 'nome' => 'Guia Inicial'])
            ->assertRedirect();
        $this->actingAs($coord)
            ->post('/admin/wiki/categorias', ['servidor_id' => $srv->id, 'nome' => 'Comandos'])
            ->assertRedirect();

        $c1 = WikiCategoria::query()->where('nome', 'Guia Inicial')->firstOrFail();
        $c2 = WikiCategoria::query()->where('nome', 'Comandos')->firstOrFail();

        // Reorder c2 up
        $this->actingAs($coord)
            ->post('/admin/wiki/categorias/reorder', ['id' => $c2->id, 'direction' => 'up'])
            ->assertRedirect();
        $this->assertSame(1, $c2->fresh()->ordem);
        $this->assertSame(2, $c1->fresh()->ordem);

        // Inline image upload
        $this->actingAs($coord)
            ->postJson('/admin/wiki/upload-image', [
                'imagem' => UploadedFile::fake()->image('diagram.png', 100, 100),
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        // Create, toggle, delete article
        $this->actingAs($coord)
            ->post('/admin/wiki', [
                'categoria_id' => $c1->id,
                'titulo' => 'Como Começar',
                'conteudo' => '# Bem-vindo',
                'publicado' => true,
            ])
            ->assertRedirect();

        $artigo = WikiArtigo::query()->where('titulo', 'Como Começar')->firstOrFail();
        $this->assertDatabaseHas('site_cache_versions', ['chave' => 'wiki']);

        // Cannot delete category with article
        $this->actingAs($coord)
            ->delete("/admin/wiki/categorias/{$c1->id}")
            ->assertSessionHas('error');

        $this->actingAs($coord)->post("/admin/wiki/{$artigo->id}/toggle")->assertRedirect();
        $this->assertFalse((bool) $artigo->fresh()->publicado);

        // Global toggle
        $this->actingAs($coord)->post('/admin/wiki/toggle-geral')->assertRedirect();
        $this->assertSame('0', DB::table('site_config')->where('chave', 'wiki_habilitada')->value('valor'));

        $this->actingAs($coord)->delete("/admin/wiki/{$artigo->id}")->assertRedirect();
        $this->actingAs($coord)->delete("/admin/wiki/categorias/{$c1->id}")->assertRedirect();
        $this->assertDatabaseMissing('wiki_categorias', ['id' => $c1->id]);
    }

    public function test_pedidos_rbac_filters_and_csv_export(): void
    {
        $coord = $this->createAdminUser('CoordPed', 'Coordenador');
        $this->actingAs($coord)->get('/admin/pedidos')->assertForbidden();
        $this->actingAs($coord)->get('/admin/pedidos/exportar')->assertForbidden();

        $diretor = $this->createAdminUser('DirPed', 'Diretor');
        $srv = Servidor::query()->create(['servername' => 'Skyblock', 'nome' => 'skyblock', 'enabled' => true]);

        Pedido::query()->create([
            'txid' => 'TX100',
            'nick' => '=1+1',
            'destinatario' => 'AmigoGift',
            'servidor_id' => $srv->id,
            'servidor' => 'Skyblock',
            'vip_nome' => 'VIP Nerd',
            'valor' => 49.90,
            'valor_original' => 49.90,
            'status' => 'pago',
            'metodo_pagamento' => 'pix',
            'entregue' => true,
            'criado_em' => '2026-06-15 12:00:00',
        ]);

        Pedido::query()->create([
            'txid' => 'TX200',
            'nick' => 'OutroPlayer',
            'servidor_id' => $srv->id,
            'servidor' => 'Skyblock',
            'vip_nome' => 'VIP Básico',
            'valor' => 19.90,
            'status' => 'pendente',
            'metodo_pagamento' => 'cartao',
            'criado_em' => '2026-06-16 12:00:00',
        ]);

        $this->withoutVite()
            ->actingAs($diretor)
            ->get('/admin/pedidos?status=pago&metodo=pix')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Pedidos/Index')
                ->has('pedidos.data', 1)
                ->where('pedidos.data.0.txid', 'TX100')
            );

        $response = $this->actingAs($diretor)->get('/admin/pedidos/exportar?status=pago');
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('TX100', $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringNotContainsString('TX200', $csv);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'pedidos', 'acao' => 'exportar']);
    }

    public function test_vips_and_chaves_crud_rbac_concurrency_and_cache(): void
    {
        Storage::fake('public_assets');

        $coord = $this->createAdminUser('CoordLoja', 'Coordenador');
        $this->actingAs($coord)->get('/admin/vips')->assertForbidden();
        $this->actingAs($coord)->get('/admin/chaves')->assertForbidden();

        $diretor = $this->createAdminUser('DirLoja', 'Diretor');
        $srv = Servidor::query()->create(['servername' => 'Rankup', 'nome' => 'rankup', 'enabled' => true]);

        // VIP create
        $this->actingAs($diretor)
            ->post('/admin/vips', [
                'servidor_id' => $srv->id,
                'nome' => 'VIP Supremo',
                'preco' => '59,90',
                'duracao_dias' => 30,
                'cor_tipo' => 'colorwheel',
                'cor1' => '#FF5500',
                'cor2' => '#FFAA00',
                'vantagens' => "Fly liberado\nKit diário, semanal e mensal exclusivos",
                'ativo' => true,
            ])
            ->assertRedirect();

        $vip = Vip::query()->where('nome', 'VIP Supremo')->firstOrFail();
        $originalPkg = $vip->packageId;
        $this->assertStringStartsWith('vip_', (string) $originalPkg);
        $this->assertSame(['Fly liberado'], $vip->vantagens);
        $this->assertDatabaseHas('site_cache_versions', ['chave' => 'vips']);

        // VIP concurrency 409 & valid update preserves packageId
        $this->actingAs($diretor)
            ->put("/admin/vips/{$vip->id}", [
                'nome' => 'VIP Conflito',
                'preco' => 60,
                '_versao_hash' => 'stale',
            ])
            ->assertStatus(409);

        $this->actingAs($diretor)
            ->put("/admin/vips/{$vip->id}", [
                'servidor_id' => $srv->id,
                'nome' => 'VIP Supremo II',
                'packageId' => '',
                'preco' => 69.90,
                'duracao_dias' => 30,
                'ativo' => true,
                '_versao_hash' => $vip->concurrencyHash(),
            ])
            ->assertRedirect();

        $this->assertSame($originalPkg, $vip->fresh()->packageId);

        $this->actingAs($diretor)->post("/admin/vips/{$vip->id}/toggle")->assertRedirect();
        $this->assertFalse((bool) $vip->fresh()->ativo);
        $this->actingAs($diretor)->delete("/admin/vips/{$vip->id}")->assertRedirect();
        $this->assertDatabaseMissing('vips', ['id' => $vip->id]);

        // Chave Categoria + Chave create/toggle/delete
        $this->actingAs($diretor)
            ->post('/admin/chaves/categorias', ['nome' => 'Caixas Lendárias', 'ativo' => true])
            ->assertRedirect();
        $cat = ChaveCategoria::query()->where('nome', 'Caixas Lendárias')->firstOrFail();

        $this->actingAs($diretor)
            ->post('/admin/chaves', [
                'servidor_id' => $srv->id,
                'categoria_id' => $cat->id,
                'nome' => 'Chave Dragão',
                'preco' => 14.90,
                'permite_multiplo' => true,
                'imagem_upload' => UploadedFile::fake()->image('key.png', 80, 80),
                'ativo' => true,
            ])
            ->assertRedirect();

        $chave = Chave::query()->where('nome', 'Chave Dragão')->firstOrFail();
        $this->assertDatabaseHas('site_cache_versions', ['chave' => 'chaves']);
        $this->assertDatabaseHas('site_cache_versions', ['chave' => 'vips']);

        $this->actingAs($diretor)->post("/admin/chaves/{$chave->id}/toggle")->assertRedirect();
        $this->assertFalse((bool) $chave->fresh()->ativo);

        $this->actingAs($diretor)->delete("/admin/chaves/categorias/{$cat->id}")->assertRedirect();
        $this->assertNull($chave->fresh()->categoria_id);

        $this->actingAs($diretor)->delete("/admin/chaves/{$chave->id}")->assertRedirect();
        $this->assertDatabaseMissing('chaves', ['id' => $chave->id]);
    }

    public function test_pedidos_auto_expiracao_respeita_limites_pix_e_checkout_pro(): void
    {
        $diretor = $this->createAdminUser('DirExp', 'Diretor');
        $srv = Servidor::query()->create(['servername' => 'Skyblock', 'nome' => 'skyblock', 'enabled' => true]);
        $agora = now('America/Sao_Paulo');

        $pixExpirado = Pedido::query()->create([
            'txid' => 'TX_PIX_OLD',
            'nick' => 'Player1',
            'servidor_id' => $srv->id,
            'servidor' => 'Skyblock',
            'vip_nome' => 'VIP',
            'valor' => 29.90,
            'status' => 'pendente',
            'metodo_pagamento' => 'pix',
            'criado_em' => $agora->copy()->subMinutes(16),
        ]);

        $checkoutProExpirado = Pedido::query()->create([
            'txid' => 'TX_CP_OLD',
            'nick' => 'Player2',
            'servidor_id' => $srv->id,
            'servidor' => 'Skyblock',
            'vip_nome' => 'VIP',
            'valor' => 29.90,
            'status' => 'pendente',
            'metodo_pagamento' => 'checkout_pro',
            'criado_em' => $agora->copy()->subMinutes(125),
        ]);

        $checkoutProAtivo = Pedido::query()->create([
            'txid' => 'TX_CP_OK',
            'nick' => 'Player3',
            'servidor_id' => $srv->id,
            'servidor' => 'Skyblock',
            'vip_nome' => 'VIP',
            'valor' => 29.90,
            'status' => 'pendente',
            'metodo_pagamento' => 'checkout_pro',
            'criado_em' => $agora->copy()->subMinutes(30),
        ]);

        $pixAtivo = Pedido::query()->create([
            'txid' => 'TX_PIX_OK',
            'nick' => 'Player4',
            'servidor_id' => $srv->id,
            'servidor' => 'Skyblock',
            'vip_nome' => 'VIP',
            'valor' => 29.90,
            'status' => 'pendente',
            'metodo_pagamento' => 'pix',
            'criado_em' => $agora->copy()->subMinutes(5),
        ]);

        $this->withoutVite()
            ->actingAs($diretor)
            ->get('/admin/pedidos')
            ->assertOk();

        $this->assertSame('expirado', $pixExpirado->fresh()->status);
        $this->assertSame('expirado', $checkoutProExpirado->fresh()->status);
        $this->assertSame('pendente', $checkoutProAtivo->fresh()->status);
        $this->assertSame('pendente', $pixAtivo->fresh()->status);

        $pixDashboard = Pedido::query()->create([
            'txid' => 'TX_PIX_DASH',
            'nick' => 'Player5',
            'servidor_id' => $srv->id,
            'servidor' => 'Skyblock',
            'vip_nome' => 'VIP',
            'valor' => 19.90,
            'status' => 'pendente',
            'metodo_pagamento' => 'pix',
            'criado_em' => $agora->copy()->subMinutes(20),
        ]);

        $this->withoutVite()
            ->actingAs($diretor)
            ->get('/admin/dashboard')
            ->assertOk();

        $this->assertSame('expirado', $pixDashboard->fresh()->status);
    }

    public function test_javascript_urls_are_rejected_in_servidores_and_chaves(): void
    {
        $coord = $this->createAdminUser('CoordXss', 'Coordenador');
        $diretor = $this->createAdminUser('DirXss', 'Diretor');
        $srv = Servidor::query()->create(['servername' => 'Rankup', 'nome' => 'rankup', 'enabled' => true]);

        $this->actingAs($coord)
            ->post('/admin/servidores', [
                'servername' => 'Servidor XSS',
                'ip' => 'play.redenerds.com.br',
                'descricao' => 'Descrição válida',
                'modpackurl' => 'javascript:alert(1)',
                'enabled' => true,
            ])
            ->assertSessionHasErrors('modpackurl');

        $this->actingAs($coord)
            ->post('/admin/servidores', [
                'servername' => 'Servidor XSS Icon',
                'ip' => 'play.redenerds.com.br',
                'descricao' => 'Descrição válida',
                'icon' => 'javascript:alert(1)',
                'enabled' => true,
            ])
            ->assertSessionHasErrors('icon');

        $this->actingAs($diretor)
            ->post('/admin/chaves', [
                'servidor_id' => $srv->id,
                'nome' => 'Chave XSS',
                'preco' => 19.90,
                'imagem_url' => 'javascript:alert(1)',
                'ativo' => true,
            ])
            ->assertSessionHasErrors('imagem_url');
    }
}
