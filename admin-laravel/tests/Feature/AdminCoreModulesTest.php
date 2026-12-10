<?php

namespace Tests\Feature;

use App\Models\AdminLog;
use App\Models\Equipe;
use App\Models\Pedido;
use App\Models\Servidor;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminCoreModulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
    }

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

    public function test_dashboard_is_accessible_to_diretoria_and_forbidden_for_coordenador(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');

        $coord = $this->createAdminUser('CoordDash', 'Coordenador');
        $this->actingAs($coord)->get('/admin/dashboard')->assertForbidden();

        $srv = Servidor::query()->create([
            'servername' => 'Pixelmon',
            'nome' => 'pixelmon',
            'themecolor' => '#3b82f6',
            'enabled' => true,
        ]);

        Pedido::query()->create([
            'txid' => 'TX-100',
            'nick' => 'Steve',
            'servidor_id' => $srv->id,
            'servidor' => 'pixelmon',
            'vip_nome' => 'VIP Lendário',
            'valor' => 50.00,
            'status' => 'pago',
            'metodo_pagamento' => 'pix',
            'criado_em' => now(),
        ]);

        Pedido::query()->create([
            'txid' => 'TX-101',
            'nick' => 'Alex',
            'servidor_id' => $srv->id,
            'servidor' => 'pixelmon',
            'vip_nome' => 'VIP Mestre',
            'valor' => 30.00,
            'status' => 'pendente',
            'metodo_pagamento' => 'cartao',
            'criado_em' => now(),
        ]);

        $diretor = $this->createAdminUser('DiretorDash', 'Diretor');

        $this->withoutVite()
            ->actingAs($diretor)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('kpis.faturamentoMes', 50)
                ->where('kpis.pedidosMes', 1)
                ->where('kpis.totalPedidosPendentes', 1)
                ->where('kpis.ticketMedioMes', 50)
                ->where('kpis.percPix', 100)
                ->has('kpis.vendas7Dias', 7)
                ->has('ultimosPedidos', 2)
            );
    }

    public function test_email_is_accessible_to_all_admin_roles(): void
    {
        $coord = $this->createAdminUser('CoordMail', 'Coordenador');
        $diretor = $this->createAdminUser('DiretorMail', 'Diretor');

        $this->withoutVite()
            ->actingAs($coord)
            ->get('/admin/email')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Email/Index')
                ->where('userEmail', 'coordmail@redenerds.com.br')
                ->where('connected', false)
                ->has('settings', fn (Assert $settings) => $settings
                    ->where('mensagens_por_pagina', 25)
                    ->where('densidade', 'normal')
                    ->etc()
                )
            );

        $this->withoutVite()
            ->actingAs($diretor)
            ->get('/admin/email')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Email/Index')
                ->where('userEmail', 'diretormail@redenerds.com.br')
                ->where('connected', false)
            );
    }

    public function test_logs_can_be_filtered_by_modulo_acao_and_busca(): void
    {
        $coord = $this->createAdminUser('CoordLogs', 'Coordenador');
        $this->actingAs($coord)->get('/admin/logs')->assertForbidden();

        $diretor = $this->createAdminUser('DiretorLogs', 'Diretor');

        AdminLog::query()->create([
            'usuario_id' => $diretor->id,
            'usuario_nome' => 'DiretorLogs',
            'cargo' => 'Diretor',
            'acao' => 'criar',
            'modulo' => 'cupons',
            'descricao' => 'Criou cupom NERD10',
            'ip' => '127.0.0.1',
            'criado_em' => now(),
        ]);

        AdminLog::query()->create([
            'usuario_id' => $diretor->id,
            'usuario_nome' => 'DiretorLogs',
            'cargo' => 'Diretor',
            'acao' => 'login',
            'modulo' => 'auth',
            'descricao' => 'Login no painel administrativo',
            'ip' => '10.0.0.1',
            'criado_em' => now(),
        ]);

        $this->withoutVite()
            ->actingAs($diretor)
            ->get('/admin/logs?modulo=cupons&acao=criar&busca=NERD10')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Logs/Index')
                ->where('filters.modulo', 'cupons')
                ->where('filters.acao', 'criar')
                ->where('filters.busca', 'NERD10')
                ->has('logs.data', 1)
                ->where('logs.data.0.descricao', 'Criou cupom NERD10')
            );
    }

    public function test_conta_password_change_validates_updates_directadmin_and_logs(): void
    {
        config()->set('redenerds.directadmin', [
            'url' => 'https://da.redenerds.test:2222',
            'user' => 'da_admin',
            'key' => 'secret',
            'domain' => 'redenerds.com.br',
        ]);

        Http::fake([
            'https://da.redenerds.test:2222/*' => Http::response('error=0&text=OK', 200),
        ]);

        $user = $this->createAdminUser('ContaUser', 'Coordenador');

        // Wrong current password
        $this->actingAs($user)
            ->post('/admin/conta/password', [
                'senha_atual' => 'Errada@123',
                'nova_senha' => 'NovaSenha!9',
                'nova_senha_confirmation' => 'NovaSenha!9',
            ])
            ->assertSessionHasErrors('senha_atual');

        // Weak new password
        $this->actingAs($user)
            ->post('/admin/conta/password', [
                'senha_atual' => 'Senha@123',
                'nova_senha' => 'fraca',
                'nova_senha_confirmation' => 'fraca',
            ])
            ->assertSessionHasErrors('nova_senha');

        // Valid change
        $this->actingAs($user)
            ->from('/admin/email')
            ->post('/admin/conta/password', [
                'senha_atual' => 'Senha@123',
                'nova_senha' => 'NovaSenha!9',
                'nova_senha_confirmation' => 'NovaSenha!9',
            ])
            ->assertRedirect('/admin/email')
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('NovaSenha!9', $user->senha));

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/CMD_API_EMAIL_POP')
                && ($request['action'] ?? null) === 'modify'
                && ($request['user'] ?? null) === 'contauser'
                && ($request['passwd'] ?? null) === 'NovaSenha!9';
        });

        $this->assertDatabaseHas('admin_logs', [
            'usuario_id' => $user->id,
            'acao' => 'editar',
            'modulo' => 'conta',
        ]);
    }

    public function test_auth_inertia_pages_render_expected_components(): void
    {
        $this->withoutVite()
            ->get('/admin/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Auth/Login'));

        $this->withoutVite()
            ->get('/admin/forgot-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Auth/ForgotPassword'));

        $this->withoutVite()
            ->get('/admin/reset-password/'.str_repeat('a', 64))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Auth/ResetPassword')
                ->where('valid', false)
            );
    }
}
