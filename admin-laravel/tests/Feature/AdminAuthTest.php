<?php

namespace Tests\Feature;

use App\Models\AdminLog;
use App\Models\Equipe;
use App\Models\Pedido;
use App\Models\Servidor;
use App\Models\Usuario;
use App\Services\LegacyCacheInvalidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        // Register ephemeral test routes to exercise EnsureAdminModuleAccess middleware.
        Route::middleware(['web', 'admin.module:vips'])
            ->get('/_test/admin/vips', fn () => response()->json(['ok' => true]));

        Route::middleware(['web', 'admin.module:servidores'])
            ->get('/_test/admin/servidores', fn () => response()->json(['ok' => true]));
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

    public function test_login_screen_renders_inertia_component(): void
    {
        $response = $this->withoutVite()->get('/admin/login');

        $response->assertOk()
            ->assertSee('Admin\/Auth\/Login', false);
    }

    public function test_admin_can_login_with_nick_and_email(): void
    {
        $diretor = $this->createAdminUser('ThiagoDev', 'Diretor');

        $response = $this->post('/admin/login', [
            'usuario' => 'ThiagoDev',
            'senha' => 'Senha@123',
        ]);

        $this->assertAuthenticatedAs($diretor);
        $response->assertRedirect('/admin/dashboard');
        $this->assertDatabaseHas('admin_logs', [
            'usuario_id' => $diretor->id,
            'acao' => 'login',
            'modulo' => 'auth',
        ]);

        $this->post('/admin/logout');
        $this->assertGuest();

        $coord = $this->createAdminUser('CoordNerd', 'Coordenador');
        $emailResp = $this->post('/admin/login', [
            'usuario' => 'COORDNERD@REDENERDS.COM.BR',
            'senha' => 'Senha@123',
        ]);

        $this->assertAuthenticatedAs($coord);
        $emailResp->assertRedirect('/admin/email');
    }

    public function test_invalid_password_is_rejected_and_logged(): void
    {
        $user = $this->createAdminUser('FundadorNerd', 'Fundador');

        $response = $this->post('/admin/login', [
            'usuario' => 'FundadorNerd',
            'senha' => 'errada',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('usuario');
        $this->assertDatabaseHas('admin_logs', [
            'usuario_id' => $user->id,
            'acao' => 'login_falha',
            'modulo' => 'auth',
        ]);
    }

    public function test_non_admin_and_invalid_cargo_are_blocked(): void
    {
        $this->createAdminUser('SemAdmin', 'Diretor', ['admin' => false]);
        $this->createAdminUser('CargoInvalido', 'Jogador');

        $this->post('/admin/login', [
            'usuario' => 'SemAdmin',
            'senha' => 'Senha@123',
        ])->assertSessionHasErrors('usuario');
        $this->assertGuest();

        $this->post('/admin/login', [
            'usuario' => 'CargoInvalido',
            'senha' => 'Senha@123',
        ])->assertSessionHasErrors('usuario');
        $this->assertGuest();
    }

    public function test_login_rate_limits_after_three_failed_attempts(): void
    {
        $this->createAdminUser('Limitado', 'Diretor');

        for ($i = 0; $i < 3; $i++) {
            $this->post('/admin/login', [
                'usuario' => 'Limitado',
                'senha' => 'errada',
            ])->assertSessionHasErrors('usuario');
        }

        // 4th attempt must be blocked even with the correct password
        $response = $this->post('/admin/login', [
            'usuario' => 'Limitado',
            'senha' => 'Senha@123',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('usuario');
        $this->assertStringContainsString('Muitas tentativas', session('errors')->first('usuario'));
    }

    public function test_login_stores_webmail_secret_and_logout_clears_it_and_logs_action(): void
    {
        $user = $this->createAdminUser('LogoutUser', 'Desenvolvedor');

        $loginResponse = $this->post('/admin/login', [
            'usuario' => 'LogoutUser',
            'senha' => 'Senha@123',
        ]);

        $loginResponse->assertRedirect('/admin/dashboard');
        $encryptedSecret = session('webmail_secret');
        $this->assertIsString($encryptedSecret);
        $this->assertSame('Senha@123', Crypt::decryptString($encryptedSecret));

        $response = $this->post('/admin/logout');

        $this->assertGuest();
        $response->assertRedirect('/admin/login');
        $response->assertSessionMissing('webmail_secret');

        $this->assertTrue(
            AdminLog::query()
                ->where('usuario_id', $user->id)
                ->where('acao', 'logout')
                ->exists()
        );
    }

    public function test_rbac_middleware_enforces_module_permissions(): void
    {
        $this->get('/_test/admin/vips')->assertRedirect('/admin/login');

        $coord = $this->createAdminUser('CoordRbac', 'Coordenador');
        $this->actingAs($coord)->get('/_test/admin/vips')->assertForbidden();
        $this->actingAs($coord)->get('/_test/admin/servidores')->assertOk();

        $diretor = $this->createAdminUser('DiretorRbac', 'Diretor');
        $this->actingAs($diretor)->get('/_test/admin/vips')->assertOk();

        $revoked = $this->createAdminUser('RevokedRbac', 'Diretor', ['admin' => false]);
        $this->actingAs($revoked)->get('/_test/admin/servidores')->assertRedirect('/admin/login');
    }

    public function test_has_concurrency_hash_detects_conflict_with_409(): void
    {
        $srv = Servidor::query()->create([
            'servername' => 'Pixelmon',
            'nome' => 'pixelmon',
            'ip' => 'jogar.redenerds.com.br',
            'descricao' => 'Servidor Pixelmon',
            'features' => ['Ginasios', 'Torneios'],
            'enabled' => true,
        ])->fresh();

        $hash = $srv->concurrencyHash();
        $this->assertSame(24, strlen($hash));

        // Fresh state passes
        $verified = $srv->assertConcurrencyOrAbort($hash);
        $this->assertSame($srv->id, $verified->id);

        // Concurrent edit changes DB state
        Servidor::query()->where('id', $srv->id)->update(['descricao' => 'Alterado por outro admin']);

        try {
            $srv->assertConcurrencyOrAbort($hash);
            $this->fail('Expected HttpResponseException 409 was not thrown.');
        } catch (HttpResponseException $e) {
            $response = $e->getResponse();
            $this->assertSame(409, $response->getStatusCode());
            $data = json_decode((string) $response->getContent(), true);
            $this->assertTrue($data['conflito'] ?? false);
        }
    }

    public function test_password_reset_and_legacy_cache_and_pedido_scopes(): void
    {
        Mail::fake();
        $user = $this->createAdminUser('ResetUser', 'Diretor');

        $this->post('/admin/forgot-password', ['identificador' => 'ResetUser'])
            ->assertRedirect();

        $user->refresh();
        $this->assertNotNull($user->reset_token_hash);

        // Set known token to test reset endpoint
        $rawToken = bin2hex(random_bytes(32));
        $user->forceFill([
            'reset_token_hash' => hash('sha256', $rawToken),
            'reset_expira_em' => now()->addMinutes(30),
        ])->save();

        $this->post('/admin/reset-password', [
            'token' => $rawToken,
            'nova_senha' => 'NovaSenha!9',
            'nova_senha_confirmation' => 'NovaSenha!9',
        ])->assertRedirect('/admin/login');

        $user->refresh();
        $this->assertNull($user->reset_token_hash);
        $this->assertTrue(Hash::check('NovaSenha!9', $user->senha));

        // LegacyCacheInvalidator
        app(LegacyCacheInvalidator::class)->invalidate('vips');
        $this->assertNotNull(DB::table('site_cache_versions')->where('chave', 'vips')->value('versao'));

        // Pedido scopes
        Pedido::query()->create(['txid' => 'TX1', 'nick' => 'P1', 'status' => 'pago', 'criado_em' => now()]);
        Pedido::query()->create(['txid' => 'TX2', 'nick' => 'P2', 'status' => 'pendente', 'criado_em' => now()->subMonths(2)]);

        $this->assertSame(1, Pedido::pagos()->count());
        $this->assertSame(1, Pedido::pendentes()->count());
        $this->assertSame(1, Pedido::doMes()->count());
    }
}
