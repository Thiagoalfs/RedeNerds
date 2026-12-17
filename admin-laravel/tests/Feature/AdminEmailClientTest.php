<?php

namespace Tests\Feature;

use App\Models\Equipe;
use App\Models\Usuario;
use App\Models\WebmailConfiguracao;
use App\Services\Webmail\ImapClientService;
use App\Services\Webmail\MimeMessageParser;
use App\Services\Webmail\SmtpSenderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminEmailClientTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(string $nick = 'MailAdmin', string $cargo = 'Diretor'): Usuario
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
            'email_recuperacao' => null,
            'senha' => Hash::make('Senha@123'),
            'admin' => true,
        ]);
    }

    public function test_unauthenticated_access_redirects_to_login(): void
    {
        $this->get('/admin/email')->assertRedirect('/admin/login');
        $this->get('/admin/email/mensagens')->assertRedirect('/admin/login');
        $this->post('/admin/email/enviar', [])->assertRedirect('/admin/login');
        $this->post('/admin/email/configuracoes', [])->assertRedirect('/admin/login');
    }

    public function test_mime_parser_sanitizes_html_and_detects_external_images(): void
    {
        $parser = new MimeMessageParser();

        $dirtyHtml = <<<'HTML'
<div>
    <p>Olá equipe!</p>
    <script>alert('xss')</script>
    <iframe src="https://evil.test"></iframe>
    <img src="https://cdn.example.com/banner.png" onerror="alert(1)" onload="evil()" alt="Banner">
    <a href="javascript:alert(2)" onclick="steal()">Link Malicioso</a>
    <a href="https://redenerds.com.br">Link Seguro</a>
    <form action="data:text/html,<script>1</script>"><input type="text"></form>
</div>
HTML;

        $result = $parser->sanitizeHtml($dirtyHtml);

        $this->assertTrue($result['has_external_images']);
        $this->assertStringContainsString('Olá equipe!', $result['html']);
        $this->assertStringNotContainsString('<script', $result['html']);
        $this->assertStringNotContainsString('<iframe', $result['html']);
        $this->assertStringNotContainsString('<form', $result['html']);
        $this->assertStringNotContainsString('onerror', $result['html']);
        $this->assertStringNotContainsString('onload', $result['html']);
        $this->assertStringNotContainsString('onclick', $result['html']);
        $this->assertStringNotContainsString('javascript:', $result['html']);
        $this->assertStringNotContainsString('data:text/html', $result['html']);
        $this->assertStringContainsString('target="_blank"', $result['html']);
        $this->assertStringContainsString('rel="noopener noreferrer"', $result['html']);

        $safeResult = $parser->sanitizeHtml('<p>Sem imagens externas</p>');
        $this->assertFalse($safeResult['has_external_images']);
    }

    public function test_webmail_endpoints_work_with_mocked_imap_and_smtp_services(): void
    {
        $user = $this->createAdminUser('TesterMail', 'Coordenador');
        $session = ['webmail_secret' => Crypt::encryptString('Segredo@123')];

        $this->mock(ImapClientService::class, function ($mock) {
            $mock->shouldReceive('listMessages')
                ->once()
                ->with('testermail@redenerds.com.br', 'Segredo@123', 'INBOX', 1, 25, '', false)
                ->andReturn([
                    'messages' => [
                        [
                            'uid' => 42,
                            'folder' => 'INBOX',
                            'subject' => 'Bem-vindo à Rede Nerds',
                            'from' => [['name' => 'Suporte', 'email' => 'suporte@redenerds.com.br']],
                            'to' => [['name' => 'Tester', 'email' => 'testermail@redenerds.com.br']],
                            'date' => '2026-12-10T12:00:00+00:00',
                            'size' => 1024,
                            'seen' => false,
                            'flagged' => false,
                            'has_attachments' => false,
                            'message_id' => '<msg-42@redenerds.com.br>',
                        ],
                    ],
                    'total' => 1,
                    'page' => 1,
                    'per_page' => 25,
                    'last_page' => 1,
                ]);

            $mock->shouldReceive('getMessage')
                ->once()
                ->with('testermail@redenerds.com.br', 'Segredo@123', 'INBOX', 42)
                ->andReturn([
                    'uid' => 42,
                    'folder' => 'INBOX',
                    'subject' => 'Bem-vindo à Rede Nerds',
                    'from' => [['name' => 'Suporte', 'email' => 'suporte@redenerds.com.br']],
                    'to' => [['name' => 'Tester', 'email' => 'testermail@redenerds.com.br']],
                    'cc' => [],
                    'bcc' => [],
                    'reply_to' => [],
                    'date' => '2026-12-10T12:00:00+00:00',
                    'message_id' => '<msg-42@redenerds.com.br>',
                    'in_reply_to' => null,
                    'references' => null,
                    'size' => 1024,
                    'seen' => true,
                    'flagged' => false,
                    'text' => 'Conteúdo em texto puro',
                    'html_sanitized' => '<p>Conteúdo HTML</p>',
                    'has_external_images' => false,
                    'attachments' => [],
                ]);

            $mock->shouldReceive('appendToSent')
                ->once()
                ->with('testermail@redenerds.com.br', 'Segredo@123', "Subject: Teste\r\n\r\nCorpo");

            $mock->shouldReceive('setFlag')
                ->once()
                ->with('testermail@redenerds.com.br', 'Segredo@123', 'INBOX', 42, 'flagged', true)
                ->andReturn(true);

            $mock->shouldReceive('moveMessage')
                ->once()
                ->with('testermail@redenerds.com.br', 'Segredo@123', 'INBOX', 42, 'INBOX.Arquivo')
                ->andReturn(true);

            $mock->shouldReceive('deleteMessage')
                ->once()
                ->with('testermail@redenerds.com.br', 'Segredo@123', 'INBOX', 42)
                ->andReturn(true);
        });

        $this->mock(SmtpSenderService::class, function ($mock) {
            $mock->shouldReceive('send')
                ->once()
                ->andReturn("Subject: Teste\r\n\r\nCorpo");
        });

        // GET /admin/email/mensagens
        $this->actingAs($user)
            ->withSession($session)
            ->getJson('/admin/email/mensagens')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('messages.0.uid', 42)
            ->assertJsonPath('messages.0.from.email', 'suporte@redenerds.com.br')
            ->assertJsonPath('messages.0.subject', 'Bem-vindo à Rede Nerds');

        // GET /admin/email/mensagens/{uid}
        $this->actingAs($user)
            ->withSession($session)
            ->getJson('/admin/email/mensagens/42?folder=INBOX')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('message.uid', 42)
            ->assertJsonPath('message.html', '<p>Conteúdo HTML</p>')
            ->assertJsonPath('message.html_sanitized', '<p>Conteúdo HTML</p>');

        // POST /admin/email/enviar
        $this->actingAs($user)
            ->withSession($session)
            ->postJson('/admin/email/enviar', [
                'para' => ['destino@redenerds.com.br'],
                'cc' => ['copia@redenerds.com.br'],
                'assunto' => 'Assunto de Teste',
                'corpo' => '<p>Olá mundo</p>',
                'anexos' => [UploadedFile::fake()->create('relatorio.pdf', 120, 'application/pdf')],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // POST /admin/email/mensagens/{uid}/flag
        $this->actingAs($user)
            ->withSession($session)
            ->postJson('/admin/email/mensagens/42/flag', [
                'folder' => 'INBOX',
                'flag' => 'flagged',
                'value' => true,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // POST /admin/email/mensagens/{uid}/mover
        $this->actingAs($user)
            ->withSession($session)
            ->postJson('/admin/email/mensagens/42/mover', [
                'folder' => 'INBOX',
                'target_folder' => 'INBOX.Arquivo',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // POST /admin/email/mensagens/{uid}/excluir
        $this->actingAs($user)
            ->withSession($session)
            ->postJson('/admin/email/mensagens/42/excluir', [
                'folder' => 'INBOX',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_update_settings_validates_and_persists_user_preferences(): void
    {
        $user = $this->createAdminUser('PrefsUser', 'Coordenador');

        // Invalid values
        $this->actingAs($user)
            ->postJson('/admin/email/configuracoes', [
                'nome_exibicao' => 'Equipe',
                'assinatura' => 'Atenciosamente',
                'assinatura_em_respostas' => false,
                'mensagens_por_pagina' => 99,
                'carregar_imagens_externas' => true,
                'densidade' => 'gigante',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mensagens_por_pagina', 'densidade']);

        // Valid values
        $this->actingAs($user)
            ->postJson('/admin/email/configuracoes', [
                'nome_exibicao' => 'Equipe Rede Nerds',
                'assinatura' => '<p>Atenciosamente,<br>Equipe</p>',
                'assinatura_em_respostas' => false,
                'mensagens_por_pagina' => 50,
                'carregar_imagens_externas' => true,
                'densidade' => 'compact',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('settings.nome_exibicao', 'Equipe Rede Nerds')
            ->assertJsonPath('settings.mensagens_por_pagina', 50)
            ->assertJsonPath('settings.carregar_imagens_externas', true)
            ->assertJsonPath('settings.densidade', 'compact');

        $this->assertDatabaseHas('webmail_configuracoes', [
            'usuario_id' => $user->id,
            'nome_exibicao' => 'Equipe Rede Nerds',
            'assinatura_em_respostas' => 0,
            'mensagens_por_pagina' => 50,
            'carregar_imagens_externas' => 1,
            'densidade' => 'compact',
        ]);

        $loaded = WebmailConfiguracao::forUser($user);
        $this->assertSame(50, $loaded['mensagens_por_pagina']);
        $this->assertSame('compact', $loaded['densidade']);
    }

    public function test_smtp_sender_embeds_inline_cid_images_and_ignores_external_hosts(): void
    {
        $sender = new SmtpSenderService();
        $email = (new \Symfony\Component\Mime\Email())
            ->from('thiago@redenerds.com.br')
            ->to('destino@example.com')
            ->subject('Teste CID');

        $pixelBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $html = '<div><img src="data:image/png;base64,'.$pixelBase64.'" alt="Logo"><img src="https://evil.example/track.png" alt="Externo"></div>';

        $processed = $sender->embedInlineImages($email, $html);
        $email->html($processed);
        $mime = $email->toString();

        $this->assertStringContainsString('src="cid:inline-img-1.png"', $processed);
        $this->assertStringContainsString('src="https://evil.example/track.png"', $processed);
        $this->assertStringContainsString('multipart/related', $mime);
        $this->assertStringContainsString('Content-Disposition: inline', $mime);
        $this->assertCount(1, $email->getAttachments());
    }

    public function test_index_loads_folders_and_quota_via_single_imap_call(): void
    {
        $user = $this->createAdminUser('InboxAdmin', 'Coordenador');
        $session = ['webmail_secret' => Crypt::encryptString('Segredo@123')];

        $this->mock(ImapClientService::class, function ($mock) {
            $mock->shouldReceive('listFoldersAndQuota')
                ->once()
                ->with('inboxadmin@redenerds.com.br', 'Segredo@123')
                ->andReturn([
                    'folders' => [
                        ['name' => 'INBOX', 'label' => 'Caixa de entrada', 'role' => 'inbox', 'unread' => 2, 'total' => 10],
                    ],
                    'quota' => ['used_kb' => 512, 'limit_kb' => 1024, 'percent' => 50.0],
                ]);
        });

        $this->actingAs($user)
            ->withSession($session)
            ->get('/admin/email')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Email/Index')
                ->where('connected', true)
                ->where('folders.0.name', 'INBOX')
                ->where('quota.percent', 50)
            );
    }

    public function test_imap_list_folders_and_quota_reuses_one_connection_and_ignores_quota_errors(): void
    {
        $service = \Mockery::mock(ImapClientService::class, [new MimeMessageParser()])
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $fakeSocket = fopen('php://memory', 'r+');
        $service->shouldReceive('connectAndLogin')->once()->andReturn($fakeSocket);
        $service->shouldReceive('disconnect')->once()->with($fakeSocket);
        $service->shouldReceive('fetchFoldersWithStatus')->once()->with($fakeSocket)->andReturn([
            ['name' => 'INBOX', 'label' => 'Caixa de entrada', 'role' => 'inbox', 'unread' => 0, 'total' => 1],
        ]);
        $service->shouldReceive('sendCommand')->once()->with($fakeSocket, 'GETQUOTAROOT "INBOX"')
            ->andThrow(new \RuntimeException('QUOTA unsupported'));

        $result = $service->listFoldersAndQuota('user@redenerds.com.br', 'secret');
        fclose($fakeSocket);

        $this->assertCount(1, $result['folders']);
        $this->assertNull($result['quota']);
    }
}
