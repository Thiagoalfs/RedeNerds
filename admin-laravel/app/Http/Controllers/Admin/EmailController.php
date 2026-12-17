<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Models\WebmailConfiguracao;
use App\Services\AdminLoggerService;
use App\Services\Webmail\ImapClientService;
use App\Services\Webmail\SmtpSenderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EmailController extends Controller
{
    public function __construct(
        private readonly ImapClientService $imap,
        private readonly SmtpSenderService $smtp,
        private readonly AdminLoggerService $logger
    ) {}

    public function index(Request $request): Response
    {
        /** @var Usuario $user */
        $user = $request->user();
        $userEmail = trim((string) ($user->email ?? ''));

        $settings = WebmailConfiguracao::forUser($user);
        $creds = $this->resolveCredentials($request);

        $connected = false;
        $folders = [];
        $quota = null;
        $connectionError = null;

        if ($creds !== null) {
            try {
                $data = $this->imap->listFoldersAndQuota($creds['email'], $creds['password']);
                $folders = $data['folders'];
                $quota = $data['quota'];
                $connected = true;
            } catch (\Throwable $e) {
                $connectionError = $e->getMessage();
            }
        }

        return Inertia::render('Admin/Email/Index', [
            'userEmail' => $userEmail,
            'connected' => $connected,
            'settings' => $settings,
            'folders' => $folders,
            'quota' => $quota,
            'connectionError' => $connectionError,
        ]);
    }

    public function connect(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'senha' => ['required', 'string'],
        ], [
            'senha.required' => 'Informe a senha da sua caixa de e-mail.',
        ]);

        /** @var Usuario $user */
        $user = $request->user();
        $email = trim((string) ($user->email ?? ''));

        if ($email === '') {
            throw ValidationException::withMessages([
                'senha' => 'Sua conta administrativa não possui um e-mail corporativo vinculado.',
            ]);
        }

        if (! $this->imap->testConnection($email, $data['senha'])) {
            throw ValidationException::withMessages([
                'senha' => 'Não foi possível autenticar no servidor de e-mail. Verifique sua senha.',
            ]);
        }

        $request->session()->put('webmail_secret', Crypt::encryptString($data['senha']));

        $this->logger->log('conectar', 'email', 'Conectou ao cliente de webmail', $user->id, [
            'email' => $email,
        ], $user);

        if ($this->wantsPlainJson($request)) {
            return response()->json(['connected' => true]);
        }

        return back()->with('success', 'Conectado ao webmail com sucesso.');
    }

    public function disconnect(Request $request): JsonResponse|RedirectResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        $request->session()->forget('webmail_secret');

        $this->logger->log('desconectar', 'email', 'Desconectou do cliente de webmail', $user->id, [], $user);

        if ($this->wantsPlainJson($request)) {
            return response()->json(['connected' => false]);
        }

        return back()->with('success', 'Sessão do webmail encerrada.');
    }

    public function messages(Request $request): JsonResponse
    {
        $creds = $this->resolveCredentials($request);
        if ($creds === null) {
            return response()->json(['erro' => 'Sessão do webmail não conectada.'], 401);
        }

        /** @var Usuario $user */
        $user = $request->user();
        $settings = WebmailConfiguracao::forUser($user);

        $folder = trim((string) $request->query('folder', 'INBOX')) ?: 'INBOX';
        $page = max(1, (int) $request->query('page', 1));
        $defaultPerPage = (int) ($settings['mensagens_por_pagina'] ?? 25);
        $perPage = max(1, min(100, (int) $request->query('per_page', $defaultPerPage)));
        $search = trim((string) $request->query('busca', (string) $request->query('search', '')));
        $onlyFlagged = $request->boolean('only_flagged') || $request->boolean('flagged');

        try {
            $result = $this->imap->listMessages(
                $creds['email'],
                $creds['password'],
                $folder,
                $page,
                $perPage,
                $search,
                $onlyFlagged
            );

            if (isset($result['messages']) && is_array($result['messages'])) {
                $result['messages'] = array_map(
                    fn (array $m): array => $this->normalizeMessageForUi($m),
                    $result['messages']
                );
            }

            if ($request->boolean('refresh_folders')) {
                $result['folders'] = $this->imap->listFolders($creds['email'], $creds['password']);
            }

            return response()->json(array_merge(['ok' => true], $result));
        } catch (\Throwable $e) {
            return response()->json(['erro' => $e->getMessage()], 502);
        }
    }

    public function show(Request $request, int $uid): JsonResponse
    {
        $creds = $this->resolveCredentials($request);
        if ($creds === null) {
            return response()->json(['erro' => 'Sessão do webmail não conectada.'], 401);
        }

        $folder = trim((string) $request->query('folder', 'INBOX')) ?: 'INBOX';

        try {
            $message = $this->imap->getMessage($creds['email'], $creds['password'], $folder, $uid);
            if ($message === null) {
                return response()->json(['erro' => 'Mensagem não encontrada.'], 404);
            }

            return response()->json([
                'ok' => true,
                'message' => $this->normalizeMessageForUi($message),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['erro' => $e->getMessage()], 502);
        }
    }

    public function downloadAttachment(Request $request, int $uid, string $part): HttpResponse
    {
        $creds = $this->resolveCredentials($request);
        if ($creds === null) {
            abort(401, 'Sessão do webmail não conectada.');
        }

        if (! preg_match('/^\d+(\.\d+)*$/', $part)) {
            abort(404, 'Anexo inválido.');
        }

        $folder = trim((string) $request->query('folder', 'INBOX')) ?: 'INBOX';
        $attachment = $this->imap->getAttachment($creds['email'], $creds['password'], $folder, $uid, $part);
        if ($attachment === null) {
            abort(404, 'Anexo não encontrado.');
        }

        $safeFilename = str_replace(["\r", "\n", "\0", '"', '/', '\\'], '_', basename($attachment['filename']));
        if ($safeFilename === '') {
            $safeFilename = 'anexo.bin';
        }

        return response($attachment['content'], 200, [
            'Content-Type' => $attachment['mime'] ?: 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$safeFilename.'"; filename*=UTF-8\'\''.rawurlencode($safeFilename),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Length' => (string) strlen($attachment['content']),
        ]);
    }

    public function send(Request $request): JsonResponse|RedirectResponse
    {
        $creds = $this->resolveCredentials($request);
        if ($creds === null) {
            if ($this->wantsPlainJson($request)) {
                return response()->json(['erro' => 'Sessão do webmail não conectada.'], 401);
            }

            throw ValidationException::withMessages([
                'para' => 'Sessão do webmail não conectada.',
            ]);
        }

        $input = $request->all();
        foreach (['para', 'cc', 'cco'] as $field) {
            if (isset($input[$field]) && is_string($input[$field])) {
                $input[$field] = $this->splitRecipientString($input[$field]);
            }
        }

        $maxMb = max(1, (int) config('redenerds.webmail.max_attachment_mb', 20));
        $maxKb = $maxMb * 1024;

        $data = Validator::make($input, [
            'para' => ['required', 'array', 'min:1'],
            'para.*' => ['required', 'email'],
            'cc' => ['nullable', 'array'],
            'cc.*' => ['required', 'email'],
            'cco' => ['nullable', 'array'],
            'cco.*' => ['required', 'email'],
            'assunto' => ['required', 'string', 'max:500'],
            'corpo' => ['required', 'string'],
            'corpo_html' => ['nullable', 'string'],
            'in_reply_to' => ['nullable', 'string', 'max:500'],
            'references' => ['nullable', 'string', 'max:2000'],
            'anexos' => ['nullable', 'array', 'max:10'],
            'anexos.*' => ['file', 'max:'.$maxKb],
        ], [
            'para.required' => 'Informe pelo menos um destinatário.',
            'para.min' => 'Informe pelo menos um destinatário.',
            'para.*.email' => 'Há um endereço de destinatário inválido.',
            'cc.*.email' => 'Há um endereço de cópia (CC) inválido.',
            'cco.*.email' => 'Há um endereço de cópia oculta (CCO) inválido.',
            'assunto.required' => 'Informe o assunto do e-mail.',
            'corpo.required' => 'Escreva a mensagem antes de enviar.',
            'anexos.max' => 'Você pode anexar no máximo 10 arquivos.',
            'anexos.*.max' => "Cada anexo deve ter no máximo {$maxMb} MB.",
        ])->validate();

        /** @var array<int, UploadedFile> $attachments */
        $attachments = array_values(array_filter(
            $request->file('anexos', []) ?? [],
            fn ($f) => $f instanceof UploadedFile
        ));

        $totalBytes = 0;
        foreach ($attachments as $file) {
            $totalBytes += (int) $file->getSize();
        }
        if ($totalBytes > ($maxMb * 1024 * 1024)) {
            throw ValidationException::withMessages([
                'anexos' => "O tamanho total dos anexos não pode exceder {$maxMb} MB.",
            ]);
        }

        /** @var Usuario $user */
        $user = $request->user();
        $settings = WebmailConfiguracao::forUser($user);

        try {
            $rawMime = $this->smtp->send($creds['email'], $creds['password'], [
                'to' => $data['para'],
                'cc' => $data['cc'] ?? [],
                'bcc' => $data['cco'] ?? [],
                'subject' => $data['assunto'],
                'body' => $data['corpo'],
                'html' => $data['corpo_html'] ?? null,
                'from_name' => $settings['nome_exibicao'] ?? null,
                'in_reply_to' => $data['in_reply_to'] ?? null,
                'references' => $data['references'] ?? null,
                'attachments' => $attachments,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Webmail SMTP send failed', [
                'user_id' => $user->id,
                'email' => $creds['email'],
                'error' => $e->getMessage(),
            ]);

            if ($this->wantsPlainJson($request)) {
                return response()->json(['erro' => 'Falha ao enviar e-mail: '.$e->getMessage()], 502);
            }

            throw ValidationException::withMessages([
                'para' => 'Falha ao enviar e-mail: '.$e->getMessage(),
            ]);
        }

        $appended = $this->imap->appendToSent($creds['email'], $creds['password'], $rawMime);

        $this->logger->log('enviar', 'email', 'Enviou e-mail: '.$data['assunto'], $user->id, [
            'para' => $data['para'],
            'cc_count' => count($data['cc'] ?? []),
            'cco_count' => count($data['cco'] ?? []),
            'anexos_count' => count($attachments),
        ], $user);

        if ($this->wantsPlainJson($request)) {
            return response()->json([
                'ok' => true,
                'message' => 'E-mail enviado com sucesso.',
                'sent_folder' => is_array($appended) ? ($appended['folder'] ?? null) : null,
                'sent_uid' => is_array($appended) ? ($appended['uid'] ?? null) : null,
            ]);
        }

        return back()->with('success', 'E-mail enviado com sucesso.');
    }

    public function toggleFlag(Request $request, int $uid): JsonResponse|RedirectResponse
    {
        $creds = $this->resolveCredentials($request);
        if ($creds === null) {
            return response()->json(['erro' => 'Sessão do webmail não conectada.'], 401);
        }

        $data = $request->validate([
            'folder' => ['required', 'string', 'max:255'],
            'flag' => ['required', 'string', 'in:seen,flagged'],
            'value' => ['required', 'boolean'],
        ]);

        try {
            $ok = $this->imap->setFlag(
                $creds['email'],
                $creds['password'],
                $data['folder'],
                $uid,
                $data['flag'],
                (bool) $data['value']
            );
        } catch (\Throwable $e) {
            return response()->json(['erro' => $e->getMessage()], 502);
        }

        if ($this->wantsPlainJson($request)) {
            return response()->json(['ok' => $ok]);
        }

        return back();
    }

    public function move(Request $request, int $uid): JsonResponse|RedirectResponse
    {
        $creds = $this->resolveCredentials($request);
        if ($creds === null) {
            return response()->json(['erro' => 'Sessão do webmail não conectada.'], 401);
        }

        $data = $request->validate([
            'folder' => ['required', 'string', 'max:255'],
            'target_folder' => ['required', 'string', 'max:255'],
        ]);

        try {
            $ok = $this->imap->moveMessage(
                $creds['email'],
                $creds['password'],
                $data['folder'],
                $uid,
                $data['target_folder']
            );
        } catch (\Throwable $e) {
            return response()->json(['erro' => $e->getMessage()], 502);
        }

        /** @var Usuario $user */
        $user = $request->user();
        $this->logger->log('mover', 'email', "Moveu mensagem #{$uid} para {$data['target_folder']}", $user->id, [
            'from' => $data['folder'],
            'to' => $data['target_folder'],
        ], $user);

        if ($this->wantsPlainJson($request)) {
            return response()->json(['ok' => $ok]);
        }

        return back()->with('success', 'Mensagem movida com sucesso.');
    }

    public function destroy(Request $request, int $uid): JsonResponse|RedirectResponse
    {
        $creds = $this->resolveCredentials($request);
        if ($creds === null) {
            return response()->json(['erro' => 'Sessão do webmail não conectada.'], 401);
        }

        $data = $request->validate([
            'folder' => ['required', 'string', 'max:255'],
        ]);

        try {
            $ok = $this->imap->deleteMessage(
                $creds['email'],
                $creds['password'],
                $data['folder'],
                $uid
            );
        } catch (\Throwable $e) {
            return response()->json(['erro' => $e->getMessage()], 502);
        }

        /** @var Usuario $user */
        $user = $request->user();
        $this->logger->log('excluir', 'email', "Excluiu mensagem #{$uid} da pasta {$data['folder']}", $user->id, [
            'folder' => $data['folder'],
        ], $user);

        if ($this->wantsPlainJson($request)) {
            return response()->json(['ok' => $ok]);
        }

        return back()->with('success', 'Mensagem excluída com sucesso.');
    }

    public function updateSettings(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'nome_exibicao' => ['nullable', 'string', 'max:120'],
            'assinatura' => ['nullable', 'string', 'max:50000'],
            'assinatura_tipo' => ['nullable', 'string', 'in:texto,html'],
            'assinatura_em_respostas' => ['required', 'boolean'],
            'mensagens_por_pagina' => ['required', 'integer', 'in:15,25,50'],
            'carregar_imagens_externas' => ['required', 'boolean'],
            'densidade' => ['required', 'string', 'in:compact,normal'],
        ]);

        /** @var Usuario $user */
        $user = $request->user();
        $assinaturaTipo = ($data['assinatura_tipo'] ?? 'texto') === 'html' ? 'html' : 'texto';
        $assinaturaRaw = isset($data['assinatura']) && trim($data['assinatura']) !== ''
            ? $data['assinatura']
            : null;
        if ($assinaturaTipo === 'html' && $assinaturaRaw !== null) {
            $assinaturaRaw = preg_replace('/<\s*script\b[^>]*>.*?<\s*\/\s*script\s*>/is', '', $assinaturaRaw) ?? $assinaturaRaw;
        }

        WebmailConfiguracao::query()->updateOrCreate(
            ['usuario_id' => $user->id],
            [
                'nome_exibicao' => isset($data['nome_exibicao']) && trim($data['nome_exibicao']) !== ''
                    ? trim($data['nome_exibicao'])
                    : null,
                'assinatura' => $assinaturaRaw,
                'assinatura_tipo' => $assinaturaTipo,
                'assinatura_em_respostas' => (bool) $data['assinatura_em_respostas'],
                'mensagens_por_pagina' => (int) $data['mensagens_por_pagina'],
                'carregar_imagens_externas' => (bool) $data['carregar_imagens_externas'],
                'densidade' => $data['densidade'],
            ]
        );

        $this->logger->log('editar', 'email', 'Atualizou configurações do webmail', $user->id, [], $user);

        $settings = WebmailConfiguracao::forUser($user);

        if ($this->wantsPlainJson($request)) {
            return response()->json(['ok' => true, 'settings' => $settings]);
        }

        return back()->with('success', 'Configurações do webmail salvas com sucesso.');
    }

    /**
     * Normaliza formato de mensagem IMAP para o contrato esperado pelo frontend React.
     *
     * @param  array<string, mixed>  $msg
     * @return array<string, mixed>
     */
    protected function normalizeMessageForUi(array $msg): array
    {
        if (isset($msg['from']) && is_array($msg['from'])) {
            if (array_is_list($msg['from'])) {
                $msg['from'] = $msg['from'][0] ?? ['name' => '', 'email' => ''];
            }
        } else {
            $msg['from'] = ['name' => '', 'email' => ''];
        }

        if (! array_key_exists('html', $msg) && array_key_exists('html_sanitized', $msg)) {
            $msg['html'] = $msg['html_sanitized'] !== '' ? $msg['html_sanitized'] : null;
        }

        return $msg;
    }

    /**
     * @return array{email: string, password: string}|null
     */
    protected function resolveCredentials(Request $request): ?array
    {
        $user = $request->user();
        if (! $user instanceof Usuario) {
            return null;
        }

        $email = trim((string) ($user->email ?? ''));
        $encrypted = $request->session()->get('webmail_secret');

        if ($email === '' || ! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            $password = Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            $request->session()->forget('webmail_secret');

            return null;
        }

        if ($password === '') {
            return null;
        }

        return [
            'email' => $email,
            'password' => $password,
        ];
    }

    protected function wantsPlainJson(Request $request): bool
    {
        return $request->expectsJson() && ! $request->header('X-Inertia');
    }

    /**
     * @return array<int, string>
     */
    protected function splitRecipientString(string $raw): array
    {
        $parts = preg_split('/[,;]+/', $raw) ?: [];
        $cleaned = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $cleaned[] = $part;
            }
        }

        return $cleaned;
    }
}
