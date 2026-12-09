<?php

namespace Tests\Feature;

use App\Models\Cupom;
use App\Models\Equipe;
use App\Models\EquipeCargo;
use App\Models\Parceiro;
use App\Models\Servidor;
use App\Models\ServidorWebhook;
use App\Models\SiteUpload;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminCrudModulesTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(string $nick, string $cargo, array $overrides = []): Usuario
    {
        $equipe = Equipe::query()->create([
            'nick' => $nick,
            'cargo' => $cargo,
            'criado_em' => now(),
        ]);

        return Usuario::query()->create(array_merge([
            'equipe_id' => $equipe->id,
            'usuario' => $nick,
            'email' => strtolower($nick).'@redenerds.com.br',
            'email_recuperacao' => null,
            'senha' => Hash::make('Senha@123'),
            'admin' => true,
        ], $overrides));
    }

    public function test_cupons_crud_filters_rbac_cache_and_logging(): void
    {
        $coord = $this->createAdminUser('CoordCupom', 'Coordenador');
        $this->actingAs($coord)->get('/admin/cupons')->assertForbidden();

        $diretor = $this->createAdminUser('DiretorCupom', 'Diretor');
        $srv = Servidor::query()->create([
            'servername' => 'Pixelmon',
            'nome' => 'pixelmon',
            'themecolor' => '#3b82f6',
            'enabled' => true,
        ]);

        // Create global cupom
        $this->actingAs($diretor)
            ->post('/admin/cupons', [
                'codigo' => 'nerd15',
                'porcentagem' => 15,
                'servidor_id' => 0,
                'expira_em' => now()->addDays(10)->format('Y-m-d\TH:i'),
                'ativo' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $cupom = Cupom::query()->where('codigo', 'NERD15')->firstOrFail();
        $this->assertNull($cupom->servidor_id);
        $this->assertEquals(15.0, (float) $cupom->porcentagem_desconto);
        $this->assertDatabaseHas('site_cache_versions', ['chave' => 'cupons']);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'cupons', 'acao' => 'criar', 'alvo_id' => $cupom->id]);

        // Filter index
        $this->withoutVite()
            ->actingAs($diretor)
            ->get('/admin/cupons?status=ativo&servidor_id=global&busca=NERD')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Cupons/Index')
                ->has('cupons', 1)
                ->where('cupons.0.codigo', 'NERD15')
            );

        // Stale concurrency hash returns 409
        $this->actingAs($diretor)
            ->put("/admin/cupons/{$cupom->id}", [
                'codigo' => 'NERD20',
                'porcentagem' => 20,
                'servidor_id' => $srv->id,
                'expira_em' => now()->addDays(15)->format('Y-m-d\TH:i'),
                'ativo' => true,
                '_versao_hash' => 'stale-hash',
            ])
            ->assertStatus(409)
            ->assertJson(['conflito' => true]);

        // Valid update
        $this->actingAs($diretor)
            ->put("/admin/cupons/{$cupom->id}", [
                'codigo' => 'NERD20',
                'porcentagem' => 20,
                'servidor_id' => $srv->id,
                'expira_em' => now()->addDays(15)->format('Y-m-d\TH:i'),
                'ativo' => true,
                '_versao_hash' => $cupom->concurrencyHash(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $cupom->refresh();
        $this->assertSame('NERD20', $cupom->codigo);
        $this->assertSame($srv->id, $cupom->servidor_id);

        // Toggle
        $this->actingAs($diretor)->post("/admin/cupons/{$cupom->id}/toggle")->assertRedirect();
        $this->assertFalse((bool) $cupom->fresh()->ativo);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'cupons', 'acao' => 'toggle', 'alvo_id' => $cupom->id]);

        // Delete
        $this->actingAs($diretor)->delete("/admin/cupons/{$cupom->id}")->assertRedirect();
        $this->assertDatabaseMissing('cupons', ['id' => $cupom->id]);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'cupons', 'acao' => 'deletar', 'alvo_id' => $cupom->id]);
    }

    public function test_parceiros_crud_with_image_upload_cache_and_logging(): void
    {
        Storage::fake('public_assets');

        $coord = $this->createAdminUser('CoordParceiro', 'Coordenador');

        $this->actingAs($coord)
            ->post('/admin/parceiros', [
                'nome' => 'Criador Teste',
                'youtube' => 'youtube.com/@criador',
                'twitch' => 'https://twitch.tv/criador',
                'foto_upload' => UploadedFile::fake()->image('avatar.png', 100, 100),
                'ativo' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $parceiro = Parceiro::query()->where('nome', 'Criador Teste')->firstOrFail();
        $this->assertSame('https://youtube.com/@criador', $parceiro->youtube);
        $this->assertStringStartsWith('/assets/parceiros/', (string) $parceiro->foto);
        $storedRel = ltrim(substr((string) $parceiro->foto, strlen('/assets/')), '/');
        Storage::disk('public_assets')->assertExists($storedRel);
        $this->assertDatabaseHas('site_cache_versions', ['chave' => 'parceiros']);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'parceiros', 'acao' => 'criar', 'alvo_id' => $parceiro->id]);

        // Index search
        $this->withoutVite()
            ->actingAs($coord)
            ->get('/admin/parceiros?busca=Criador')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Parceiros/Index')
                ->has('parceiros', 1)
            );

        // Update
        $this->actingAs($coord)
            ->put("/admin/parceiros/{$parceiro->id}", [
                'nome' => 'Criador Atualizado',
                'instagram' => 'instagram.com/criador',
                'ativo' => true,
                '_versao_hash' => $parceiro->concurrencyHash(),
            ])
            ->assertRedirect();

        $this->assertSame('Criador Atualizado', $parceiro->fresh()->nome);
        $this->assertSame('https://instagram.com/criador', $parceiro->fresh()->instagram);

        // Toggle
        $this->actingAs($coord)->post("/admin/parceiros/{$parceiro->id}/toggle")->assertRedirect();
        $this->assertFalse((bool) $parceiro->fresh()->ativo);

        // Delete removes file + row
        $this->actingAs($coord)->delete("/admin/parceiros/{$parceiro->id}")->assertRedirect();
        $this->assertDatabaseMissing('parceiros', ['id' => $parceiro->id]);
        Storage::disk('public_assets')->assertMissing($storedRel);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'parceiros', 'acao' => 'deletar', 'alvo_id' => $parceiro->id]);
    }

    public function test_webhooks_lists_geral_and_servers_validates_discord_urls_and_saves(): void
    {
        $coord = $this->createAdminUser('CoordWebhook', 'Coordenador');

        $geral = Servidor::query()->create(['servername' => 'Geral', 'nome' => 'geral', 'enabled' => false]);
        $srv = Servidor::query()->create(['servername' => 'Cobblemon', 'nome' => 'cobblemon', 'enabled' => true]);

        $this->withoutVite()
            ->actingAs($coord)
            ->get('/admin/webhooks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Webhooks/Index')
                ->has('servidores', 2)
                ->where('servidores.0.servername', 'Geral')
            );

        // Invalid webhook URL rejected
        $this->actingAs($coord)
            ->put('/admin/webhooks', [
                'servers' => [
                    [
                        'servidor_id' => $geral->id,
                        'webhook_anuncios' => 'https://example.com/not-discord',
                        'webhook_atualizacoes' => '',
                        'discord_role_id' => '',
                    ],
                ],
            ])
            ->assertSessionHasErrors('servers.0.webhook_anuncios');

        // Valid discord.com & discordapp.com URLs saved + logged
        $this->actingAs($coord)
            ->put('/admin/webhooks', [
                'servers' => [
                    [
                        'servidor_id' => $geral->id,
                        'webhook_anuncios' => 'https://discord.com/api/webhooks/123456789012345678/token_abc',
                        'webhook_atualizacoes' => '',
                        'discord_role_id' => '987654321098765432',
                    ],
                    [
                        'servidor_id' => $srv->id,
                        'webhook_anuncios' => '',
                        'webhook_atualizacoes' => 'https://discordapp.com/api/webhooks/223456789012345678/token_xyz',
                        'discord_role_id' => '',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('servidores_webhooks', [
            'servidor_id' => $geral->id,
            'categoria' => 'Anúncios',
            'webhook_url' => 'https://discord.com/api/webhooks/123456789012345678/token_abc',
        ]);
        $this->assertDatabaseHas('servidores_webhooks', [
            'servidor_id' => $srv->id,
            'categoria' => 'Atualizações',
            'webhook_url' => 'https://discordapp.com/api/webhooks/223456789012345678/token_xyz',
        ]);
        $this->assertSame('987654321098765432', $geral->fresh()->discord_role_id);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'webhooks', 'acao' => 'editar']);
    }

    public function test_upload_sanitizes_folders_stores_image_filters_and_deletes_file(): void
    {
        Storage::fake('public_assets');
        $coord = $this->createAdminUser('CoordUpload', 'Coordenador');

        // Rejects unsafe folder
        $this->actingAs($coord)
            ->post('/admin/upload', [
                'pasta' => '__nova__',
                'nova_pasta' => '../fonts',
                'imagem' => UploadedFile::fake()->image('hack.png', 50, 50),
            ])
            ->assertSessionHasErrors('pasta');

        // Stores in sanitized subfolder
        $this->actingAs($coord)
            ->post('/admin/upload', [
                'pasta' => '__nova__',
                'nova_pasta' => 'eventos/2026',
                'nome_custom' => 'Banner Pascoa',
                'imagem' => UploadedFile::fake()->image('banner.png', 120, 80),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $upload = SiteUpload::query()->where('nome', 'Banner Pascoa')->firstOrFail();
        $this->assertSame('eventos/2026', $upload->pasta);
        $this->assertStringStartsWith('/assets/eventos/2026/', $upload->caminho_publico);

        $rel = ltrim(substr($upload->caminho_publico, strlen('/assets/')), '/');
        Storage::disk('public_assets')->assertExists($rel);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'upload', 'acao' => 'upload', 'alvo_id' => $upload->id]);

        // Filter index
        $this->withoutVite()
            ->actingAs($coord)
            ->get('/admin/upload?pasta=eventos/2026&busca=Pascoa')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Upload/Index')
                ->has('uploads.data', 1)
                ->where('uploads.data.0.nome', 'Banner Pascoa')
            );

        // Delete removes DB + physical file
        $this->actingAs($coord)->delete("/admin/upload/{$upload->id}")->assertRedirect();
        $this->assertDatabaseMissing('site_uploads', ['id' => $upload->id]);
        Storage::disk('public_assets')->assertMissing($rel);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'upload', 'acao' => 'deletar', 'alvo_id' => $upload->id]);
    }

    public function test_equipe_and_cargos_crud_rbac_reorder_and_cache_invalidation(): void
    {
        $c1 = EquipeCargo::query()->create(['nome' => 'Diretor', 'cor' => '#ef4444', 'ordem' => 1]);
        $c2 = EquipeCargo::query()->create(['nome' => 'Coordenador', 'cor' => '#3b82f6', 'ordem' => 2]);

        $coord = $this->createAdminUser('CoordEq', 'Coordenador');
        $diretor = $this->createAdminUser('DiretorEq', 'Diretor');

        // Coordenador cannot manage cargos (equipe_manage) or add Diretor members
        $this->actingAs($coord)->post('/admin/equipe/cargos', ['nome' => 'Helper', 'cor' => '#10b981'])->assertForbidden();
        $this->actingAs($coord)->post('/admin/equipe', ['nick' => 'NovoDir', 'cargo' => 'Diretor'])->assertForbidden();

        // Coordenador CAN add Coordenador member
        $this->actingAs($coord)->post('/admin/equipe', ['nick' => 'NovoCoord', 'cargo' => 'Coordenador'])->assertRedirect();
        $membro = Equipe::query()->where('nick', 'NovoCoord')->firstOrFail();

        // Diretor updates member & syncs Usuario.usuario
        $linkedUser = Usuario::query()->create([
            'equipe_id' => $membro->id,
            'usuario' => 'NovoCoord',
            'email' => 'novocoord@redenerds.com.br',
            'senha' => Hash::make('Senha@123'),
            'admin' => true,
        ]);

        $this->actingAs($diretor)
            ->put("/admin/equipe/{$membro->id}", [
                'nick' => 'CoordRenomeado',
                'cargo' => 'Coordenador',
                '_versao_hash' => $membro->concurrencyHash(),
            ])
            ->assertRedirect();

        $this->assertSame('CoordRenomeado', $membro->fresh()->nick);
        $this->assertSame('CoordRenomeado', $linkedUser->fresh()->usuario);

        // Reorder cargos atomically & check log message
        $this->actingAs($diretor)
            ->post('/admin/equipe/cargos/reorder', ['id' => $c2->id, 'direction' => 'up'])
            ->assertRedirect();

        $this->assertSame(1, $c2->fresh()->ordem);
        $this->assertSame(2, $c1->fresh()->ordem);
        $this->assertDatabaseHas('admin_logs', [
            'modulo' => 'equipe',
            'acao' => 'reordenar',
            'descricao' => 'Reordenou 2 cargo(s) da equipe',
        ]);
        $this->assertDatabaseHas('site_cache_versions', ['chave' => 'equipe']);

        // Cannot delete cargo with linked members
        $this->actingAs($diretor)
            ->delete("/admin/equipe/cargos/{$c2->id}")
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('equipe_cargos', ['id' => $c2->id]);

        // Create and delete empty cargo
        $this->actingAs($diretor)
            ->post('/admin/equipe/cargos', ['nome' => 'Moderador', 'cor' => '#22c55e'])
            ->assertRedirect();
        $modCargo = EquipeCargo::query()->where('nome', 'Moderador')->firstOrFail();

        $this->actingAs($diretor)->delete("/admin/equipe/cargos/{$modCargo->id}")->assertRedirect();
        $this->assertDatabaseMissing('equipe_cargos', ['id' => $modCargo->id]);

        // Delete member
        $this->actingAs($diretor)->delete("/admin/equipe/{$membro->id}")->assertRedirect();
        $this->assertDatabaseMissing('equipe', ['id' => $membro->id]);
    }

    public function test_usuarios_crud_directadmin_reset_email_concurrency_and_rbac(): void
    {
        Mail::fake();

        config()->set('redenerds.directadmin', [
            'url' => 'https://da.redenerds.test:2222',
            'user' => 'da_admin',
            'key' => 'secret',
            'domain' => 'redenerds.com.br',
        ]);

        Http::fake([
            'https://da.redenerds.test:2222/CMD_API_POP*' => Http::response('list%5B%5D=orfao&list%5B%5D=fundadoruser', 200),
            'https://da.redenerds.test:2222/CMD_API_EMAIL_POP*' => Http::response('error=0&text=OK', 200),
        ]);

        $coord = $this->createAdminUser('CoordUser', 'Coordenador');
        $this->actingAs($coord)->get('/admin/usuarios')->assertForbidden();

        $fundador = $this->createAdminUser('FundadorUser', 'Fundador');
        $membro = Equipe::query()->create(['nick' => 'StaffNovo', 'cargo' => 'Coordenador', 'criado_em' => now()]);

        // Index gracefully shows DirectAdmin orphan emails
        $this->withoutVite()
            ->actingAs($fundador)
            ->get('/admin/usuarios')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Usuarios/Index')
                ->where('directAdminConfigured', true)
                ->where('directAdminError', null)
                ->where('emailsOrfaos.0', 'orfao@redenerds.com.br')
            );

        // Create user
        $this->actingAs($fundador)
            ->post('/admin/usuarios', [
                'equipe_id' => $membro->id,
                'usuario' => 'StaffNovo',
                'email' => 'staffnovo@redenerds.com.br',
                'email_recuperacao' => 'staff.pessoal@gmail.com',
                'senha' => 'Forte@123',
                'admin' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $novo = Usuario::query()->where('usuario', 'StaffNovo')->firstOrFail();
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'usuarios', 'acao' => 'criar', 'alvo_id' => $novo->id]);

        // Stale concurrency hash on edit returns 409
        $this->actingAs($fundador)
            ->put("/admin/usuarios/{$novo->id}", [
                'email' => 'staffnovo@redenerds.com.br',
                '_versao_hash' => 'wrong-hash',
            ])
            ->assertStatus(409);

        // Valid edit
        $this->actingAs($fundador)
            ->put("/admin/usuarios/{$novo->id}", [
                'usuario' => 'StaffNovo',
                'email' => 'staffnovo@redenerds.com.br',
                'email_recuperacao' => 'staff.novo@gmail.com',
                'senha' => 'NovaForte!9',
                'admin' => true,
                '_versao_hash' => $novo->concurrencyHash(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('NovaForte!9', $novo->fresh()->senha));
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'usuarios', 'acao' => 'editar', 'alvo_id' => $novo->id]);

        // Enviar reset email
        $this->actingAs($fundador)
            ->post("/admin/usuarios/{$novo->id}/enviar-reset")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($novo->fresh()->reset_token_hash);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'usuarios', 'acao' => 'reset_senha', 'alvo_id' => $novo->id]);

        // Cannot delete self
        $this->actingAs($fundador)->delete("/admin/usuarios/{$fundador->id}")->assertForbidden();

        // Can delete target user
        $this->actingAs($fundador)->delete("/admin/usuarios/{$novo->id}")->assertRedirect();
        $this->assertDatabaseMissing('usuarios', ['id' => $novo->id]);
        $this->assertDatabaseHas('admin_logs', ['modulo' => 'usuarios', 'acao' => 'deletar', 'alvo_id' => $novo->id]);
    }

    public function test_diretor_cannot_escalate_to_fundador_in_usuarios_or_equipe(): void
    {
        EquipeCargo::query()->create(['nome' => 'Fundador', 'cor' => '#f59e0b', 'ordem' => 1]);
        EquipeCargo::query()->create(['nome' => 'Coordenador', 'cor' => '#3b82f6', 'ordem' => 2]);

        $diretor = $this->createAdminUser('DirEsc', 'Diretor');
        $coordUser = $this->createAdminUser('CoordAlvo', 'Coordenador');
        $fundadorSlot = Equipe::query()->create([
            'nick' => 'FundadorAlvo',
            'cargo' => 'Fundador',
            'criado_em' => now(),
        ]);

        // Diretor cannot create user passing Fundador nick without equipe_id
        $this->actingAs($diretor)
            ->post('/admin/usuarios', [
                'usuario' => 'FundadorAlvo',
                'email' => 'fundadoralvo@redenerds.com.br',
                'senha' => 'Forte@123',
                'admin' => true,
            ])
            ->assertForbidden();

        // Diretor cannot edit Coordenador swapping equipe_id to Fundador
        $this->actingAs($diretor)
            ->put("/admin/usuarios/{$coordUser->id}", [
                'equipe_id' => $fundadorSlot->id,
                'email' => $coordUser->email,
                '_versao_hash' => $coordUser->concurrencyHash(),
            ])
            ->assertForbidden();
        $this->assertNotSame($fundadorSlot->id, $coordUser->fresh()->equipe_id);

        // Diretor cannot alter Fundador cargo or delete Fundador in EquipeController
        $this->actingAs($diretor)
            ->put("/admin/equipe/{$fundadorSlot->id}", [
                'nick' => 'FundadorAlvo',
                'cargo' => 'Coordenador',
                '_versao_hash' => $fundadorSlot->concurrencyHash(),
            ])
            ->assertForbidden();

        $this->actingAs($diretor)
            ->delete("/admin/equipe/{$fundadorSlot->id}")
            ->assertForbidden();
        $this->assertDatabaseHas('equipe', ['id' => $fundadorSlot->id, 'cargo' => 'Fundador']);
    }

    public function test_enviar_reset_masks_recovery_email_in_success_message(): void
    {
        Mail::fake();

        $fundador = $this->createAdminUser('FundadorReset', 'Fundador');
        $outro = $this->createAdminUser('CoordReset', 'Coordenador', [
            'email_recuperacao' => 'sigiloso.pessoal@gmail.com',
        ]);

        $this->actingAs($fundador)
            ->post("/admin/usuarios/{$outro->id}/enviar-reset")
            ->assertRedirect()
            ->assertSessionHas('success');

        $msg = (string) session('success');
        $this->assertStringNotContainsString('sigiloso.pessoal@gmail.com', $msg);
        $this->assertStringContainsString('s***l@gmail.com', $msg);
    }

    public function test_coordenador_cannot_delete_zip_via_upload_destroy_by_path(): void
    {
        Storage::fake('public_assets');

        $coord = $this->createAdminUser('CoordZipDel', 'Coordenador');
        Storage::disk('public_assets')->put('eventos/backup.zip', 'fake-zip-content');

        $this->actingAs($coord)
            ->delete('/admin/upload/arquivo', ['caminho' => '/assets/eventos/backup.zip'])
            ->assertRedirect()
            ->assertSessionHas('error');

        Storage::disk('public_assets')->assertExists('eventos/backup.zip');
    }
}
