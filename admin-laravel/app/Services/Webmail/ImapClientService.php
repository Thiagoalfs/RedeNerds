<?php

namespace App\Services\Webmail;

use Illuminate\Support\Facades\Log;

class ImapClientService
{
    private int $tagCounter = 0;

    public function __construct(
        private readonly MimeMessageParser $parser
    ) {}

    public function testConnection(string $email, string $password): bool
    {
        $socket = null;
        try {
            $socket = $this->connectAndLogin($email, $password);

            return true;
        } catch (\Throwable) {
            return false;
        } finally {
            $this->disconnect($socket);
        }
    }

    /**
     * @return array<int, array{name: string, label: string, role: string, unread: int, total: int}>
     */
    public function listFolders(string $email, string $password): array
    {
        $socket = $this->connectAndLogin($email, $password);

        try {
            return $this->fetchFoldersWithStatus($socket);
        } finally {
            $this->disconnect($socket);
        }
    }

    /**
     * @return array{
     *     folders: array<int, array{name: string, label: string, role: string, unread: int, total: int}>,
     *     quota: array{used_kb: int, limit_kb: int, percent: float}|null
     * }
     */
    public function listFoldersAndQuota(string $email, string $password): array
    {
        $socket = $this->connectAndLogin($email, $password);

        try {
            return [
                'folders' => $this->fetchFoldersWithStatus($socket),
                'quota' => $this->fetchQuotaInternal($socket),
            ];
        } finally {
            $this->disconnect($socket);
        }
    }

    /**
     * @param  resource  $socket
     * @return array<int, array{name: string, label: string, role: string, unread: int, total: int}>
     */
    protected function fetchFoldersWithStatus($socket): array
    {
        $folders = $this->fetchFoldersInternal($socket);

        foreach ($folders as &$folder) {
            $status = $this->fetchFolderStatus($socket, $folder['name']);
            $folder['total'] = $status['total'];
            $folder['unread'] = $status['unread'];
        }
        unset($folder);

        // Evita duplicatas de pastas padrão (ex.: INBOX.spam e INBOX.Junk ambos como "Spam")
        $standardRoles = ['inbox', 'sent', 'drafts', 'trash', 'spam'];
        $deduped = [];
        $roleIndex = [];

        foreach ($folders as $folder) {
            $role = $folder['role'];
            if (in_array($role, $standardRoles, true)) {
                if (! isset($roleIndex[$role])) {
                    $roleIndex[$role] = count($deduped);
                    $deduped[] = $folder;
                } else {
                    $existingIdx = $roleIndex[$role];
                    $existing = $deduped[$existingIdx];
                    if ($folder['total'] > $existing['total']
                        || ($folder['total'] === $existing['total'] && $folder['unread'] > $existing['unread'])) {
                        $deduped[$existingIdx] = $folder;
                    }
                }
            } else {
                $deduped[] = $folder;
            }
        }

        return $deduped;
    }

    /**
     * @return array{
     *     messages: array<int, array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     last_page: int
     * }
     */
    public function listMessages(
        string $email,
        string $password,
        string $folder = 'INBOX',
        int $page = 1,
        int $perPage = 25,
        string $search = '',
        bool $onlyFlagged = false
    ): array {
        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);
        $folder = $this->sanitizeSingleLine($folder) ?: 'INBOX';
        $search = trim($this->sanitizeSingleLine($search));

        $socket = $this->connectAndLogin($email, $password);

        try {
            $this->selectFolder($socket, $folder, true);

            $uids = $this->searchUids($socket, $search, $onlyFlagged);
            rsort($uids, SORT_NUMERIC);

            $total = count($uids);
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min($page, $lastPage);
            $offset = ($page - 1) * $perPage;
            $pageUids = array_slice($uids, $offset, $perPage);

            if ($pageUids === []) {
                return [
                    'messages' => [],
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                    'last_page' => $lastPage,
                ];
            }

            $uidSet = implode(',', $pageUids);
            $resp = $this->sendCommand(
                $socket,
                "UID FETCH {$uidSet} (UID FLAGS INTERNALDATE RFC822.SIZE BODY.PEEK[HEADER.FIELDS (FROM TO SUBJECT DATE MESSAGE-ID CONTENT-TYPE)])"
            );

            if ($resp['status'] !== 'OK') {
                throw new \RuntimeException('Falha ao listar mensagens da pasta.');
            }

            $byUid = [];
            foreach ($resp['untagged'] as $item) {
                $meta = implode(' ', $item['segments']);
                if (! preg_match('/^\*\s+\d+\s+FETCH\s+\(/i', $meta)) {
                    continue;
                }

                $uid = $this->extractUid($meta);
                if ($uid <= 0) {
                    continue;
                }

                $flags = $this->extractFlags($meta);
                $internalDate = $this->extractInternalDate($meta);
                $size = $this->extractSize($meta);
                $rawHeaders = $item['literals'][0] ?? '';
                $headers = $this->parser->parseRawHeaders($rawHeaders);
                $contentType = strtolower($headers['content-type'] ?? '');

                $byUid[$uid] = [
                    'uid' => $uid,
                    'folder' => $folder,
                    'subject' => $this->parser->decodeHeader($headers['subject'] ?? ''),
                    'from' => $this->parser->parseAddressList($headers['from'] ?? ''),
                    'to' => $this->parser->parseAddressList($headers['to'] ?? ''),
                    'date' => $this->parser->parseDateToIso($headers['date'] ?? '') ?? $internalDate,
                    'size' => $size,
                    'seen' => in_array('\\seen', $flags, true),
                    'flagged' => in_array('\\flagged', $flags, true),
                    'has_attachments' => str_contains($contentType, 'multipart/mixed'),
                    'message_id' => isset($headers['message-id']) ? trim($headers['message-id']) : null,
                ];
            }

            $ordered = [];
            foreach ($pageUids as $uid) {
                if (isset($byUid[$uid])) {
                    $ordered[] = $byUid[$uid];
                }
            }

            return [
                'messages' => $ordered,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => $lastPage,
            ];
        } finally {
            $this->disconnect($socket);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getMessage(string $email, string $password, string $folder, int $uid): ?array
    {
        if ($uid <= 0) {
            return null;
        }

        $folder = $this->sanitizeSingleLine($folder) ?: 'INBOX';
        $socket = $this->connectAndLogin($email, $password);

        try {
            $this->selectFolder($socket, $folder, false);

            $resp = $this->sendCommand($socket, "UID FETCH {$uid} (UID FLAGS INTERNALDATE RFC822.SIZE BODY[])");
            if ($resp['status'] !== 'OK') {
                return null;
            }

            $fetchItem = $this->findFetchItemForUid($resp['untagged'], $uid);
            if ($fetchItem === null) {
                return null;
            }

            $rawMime = $fetchItem['literals'][0] ?? '';
            if ($rawMime === '') {
                return null;
            }

            $meta = implode(' ', $fetchItem['segments']);
            $flags = $this->extractFlags($meta);
            $internalDate = $this->extractInternalDate($meta);
            $size = $this->extractSize($meta);

            $this->sendCommand($socket, "UID STORE {$uid} +FLAGS.SILENT (\\Seen)");

            $parsed = $this->parser->parseMessage($rawMime);

            return [
                'uid' => $uid,
                'folder' => $folder,
                'subject' => $parsed['headers']['subject'],
                'from' => $parsed['headers']['from'],
                'to' => $parsed['headers']['to'],
                'cc' => $parsed['headers']['cc'],
                'bcc' => $parsed['headers']['bcc'],
                'reply_to' => $parsed['headers']['reply_to'],
                'date' => $parsed['headers']['date'] ?? $internalDate,
                'message_id' => $parsed['headers']['message_id'],
                'in_reply_to' => $parsed['headers']['in_reply_to'],
                'references' => $parsed['headers']['references'],
                'size' => $size > 0 ? $size : strlen($rawMime),
                'seen' => true,
                'flagged' => in_array('\\flagged', $flags, true),
                'text' => $parsed['text'],
                'html_sanitized' => $parsed['html_sanitized'],
                'has_external_images' => $parsed['has_external_images'],
                'attachments' => $parsed['attachments'],
            ];
        } finally {
            $this->disconnect($socket);
        }
    }

    /**
     * @return array{filename: string, mime: string, content: string}|null
     */
    public function getAttachment(string $email, string $password, string $folder, int $uid, string $partId): ?array
    {
        if ($uid <= 0 || trim($partId) === '') {
            return null;
        }

        $folder = $this->sanitizeSingleLine($folder) ?: 'INBOX';
        $socket = $this->connectAndLogin($email, $password);

        try {
            $this->selectFolder($socket, $folder, true);

            $resp = $this->sendCommand($socket, "UID FETCH {$uid} (UID BODY.PEEK[])");
            if ($resp['status'] !== 'OK') {
                return null;
            }

            $fetchItem = $this->findFetchItemForUid($resp['untagged'], $uid);
            if ($fetchItem === null) {
                return null;
            }

            $rawMime = $fetchItem['literals'][0] ?? '';
            if ($rawMime === '') {
                return null;
            }

            $parsed = $this->parser->parseMessage($rawMime);
            $attachment = $parsed['raw_attachments'][$partId] ?? null;
            if (! is_array($attachment)) {
                return null;
            }

            return [
                'filename' => (string) $attachment['filename'],
                'mime' => (string) $attachment['mime'],
                'content' => (string) $attachment['content'],
            ];
        } finally {
            $this->disconnect($socket);
        }
    }

    public function setFlag(string $email, string $password, string $folder, int $uid, string $flag, bool $value): bool
    {
        if ($uid <= 0) {
            throw new \InvalidArgumentException('UID inválido.');
        }

        $imapFlag = match (strtolower($flag)) {
            'seen' => '\\Seen',
            'flagged' => '\\Flagged',
            default => throw new \InvalidArgumentException('Flag IMAP não suportada.'),
        };

        $folder = $this->sanitizeSingleLine($folder) ?: 'INBOX';
        $socket = $this->connectAndLogin($email, $password);

        try {
            $this->selectFolder($socket, $folder, false);
            $op = $value ? '+FLAGS.SILENT' : '-FLAGS.SILENT';
            $resp = $this->sendCommand($socket, "UID STORE {$uid} {$op} ({$imapFlag})");

            return $resp['status'] === 'OK';
        } finally {
            $this->disconnect($socket);
        }
    }

    public function moveMessage(string $email, string $password, string $fromFolder, int $uid, string $toFolder): bool
    {
        if ($uid <= 0) {
            throw new \InvalidArgumentException('UID inválido.');
        }

        $fromFolder = $this->sanitizeSingleLine($fromFolder) ?: 'INBOX';
        $toFolder = $this->sanitizeSingleLine($toFolder);
        if ($toFolder === '') {
            throw new \InvalidArgumentException('Pasta de destino inválida.');
        }

        $socket = $this->connectAndLogin($email, $password);

        try {
            return $this->moveMessageOnSocket($socket, $fromFolder, $uid, $toFolder);
        } finally {
            $this->disconnect($socket);
        }
    }

    public function deleteMessage(string $email, string $password, string $folder, int $uid): bool
    {
        if ($uid <= 0) {
            throw new \InvalidArgumentException('UID inválido.');
        }

        $folder = $this->sanitizeSingleLine($folder) ?: 'INBOX';
        $socket = $this->connectAndLogin($email, $password);

        try {
            $folders = $this->fetchFoldersInternal($socket);
            $trashFolder = null;
            foreach ($folders as $f) {
                if ($f['role'] === 'trash') {
                    $trashFolder = $f['name'];
                    break;
                }
            }

            if ($trashFolder !== null && strcasecmp($folder, $trashFolder) !== 0) {
                return $this->moveMessageOnSocket($socket, $folder, $uid, $trashFolder);
            }

            $this->selectFolder($socket, $folder, false);
            $store = $this->sendCommand($socket, "UID STORE {$uid} +FLAGS.SILENT (\\Deleted)");
            if ($store['status'] !== 'OK') {
                return false;
            }

            $expunge = $this->sendCommand($socket, 'EXPUNGE');

            return $expunge['status'] === 'OK';
        } finally {
            $this->disconnect($socket);
        }
    }

    /**
     * @return array{folder: string, uid: ?int}|null
     */
    public function appendToSent(string $email, string $password, string $rawMime): ?array
    {
        if (trim($rawMime) === '') {
            return null;
        }

        $socket = null;
        try {
            $socket = $this->connectAndLogin($email, $password);
            $folders = $this->fetchFoldersInternal($socket);

            $sentFolder = null;
            foreach ($folders as $f) {
                if ($f['role'] === 'sent') {
                    $sentFolder = $f['name'];
                    break;
                }
            }

            if ($sentFolder === null) {
                Log::warning('Webmail: pasta Sent não encontrada para APPEND.');

                return null;
            }

            // Ensure CRLF line endings for IMAP APPEND
            $normalizedMime = preg_replace("/\r\n|\r|\n/", "\r\n", $rawMime) ?? $rawMime;

            $resp = $this->sendCommandWithArguments(
                $socket,
                ['APPEND', ['value' => $sentFolder, 'type' => 'string'], ['value' => '(\\Seen)', 'type' => 'raw'], ['value' => $normalizedMime, 'type' => 'literal']]
            );

            if ($resp['status'] !== 'OK') {
                Log::warning('Webmail: falha ao executar APPEND na pasta Sent.');

                return ['folder' => $sentFolder, 'uid' => null];
            }

            $uid = null;
            if (preg_match('/\[APPENDUID\s+\d+\s+(\d+)\]/i', (string) ($resp['text'] ?? ''), $m)) {
                $uid = (int) $m[1];
            } else {
                // Fallback for servers without UIDPLUS: grab the highest UID in Sent
                try {
                    $this->selectFolder($socket, $sentFolder, true);
                    $search = $this->sendCommand($socket, 'UID SEARCH ALL');
                    if ($search['status'] === 'OK') {
                        $uids = $this->extractSearchUids($search['untagged']);
                        if (! empty($uids)) {
                            $uid = max($uids);
                        }
                    }
                } catch (\Throwable) {
                    $uid = null;
                }
            }

            return ['folder' => $sentFolder, 'uid' => $uid];
        } catch (\Throwable $e) {
            Log::warning('Webmail: erro ao salvar cópia na pasta Sent: '.$e->getMessage());

            return null;
        } finally {
            $this->disconnect($socket);
        }
    }

    /**
     * @return array{used_kb: int, limit_kb: int, percent: float}|null
     */
    public function getQuota(string $email, string $password): ?array
    {
        $socket = null;
        try {
            $socket = $this->connectAndLogin($email, $password);

            return $this->fetchQuotaInternal($socket);
        } catch (\Throwable) {
            return null;
        } finally {
            $this->disconnect($socket);
        }
    }

    /**
     * @param  resource  $socket
     * @return array{used_kb: int, limit_kb: int, percent: float}|null
     */
    protected function fetchQuotaInternal($socket): ?array
    {
        try {
            $resp = $this->sendCommand($socket, 'GETQUOTAROOT "INBOX"');
            if ($resp['status'] !== 'OK') {
                return null;
            }

            foreach ($resp['untagged'] as $item) {
                $line = implode(' ', $item['segments']);
                if (preg_match('/^\*\s+QUOTA\s+.*\bSTORAGE\s+(\d+)\s+(\d+)/i', $line, $m)) {
                    $used = (int) $m[1];
                    $limit = (int) $m[2];
                    if ($limit <= 0) {
                        return null;
                    }

                    return [
                        'used_kb' => $used,
                        'limit_kb' => $limit,
                        'percent' => round(($used / $limit) * 100, 1),
                    ];
                }
            }

            return null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return resource
     */
    protected function connectAndLogin(string $email, string $password)
    {
        $email = $this->sanitizeSingleLine($email);
        if ($email === '' || str_contains($email, "\0")) {
            throw new \InvalidArgumentException('E-mail inválido para conexão IMAP.');
        }

        $cfg = config('redenerds.webmail', []);
        $host = trim((string) ($cfg['imap_host'] ?? ''));
        $port = (int) ($cfg['imap_port'] ?? 993);
        $encryption = strtolower(trim((string) ($cfg['imap_encryption'] ?? 'ssl')));
        $timeout = max(3, (int) ($cfg['timeout'] ?? 12));

        if ($host === '') {
            throw new \RuntimeException('Servidor IMAP não configurado.');
        }

        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
            ],
        ]);

        $transport = $encryption === 'ssl' ? 'ssl' : 'tcp';
        $errno = 0;
        $errstr = '';

        $socket = @stream_socket_client(
            "{$transport}://{$host}:{$port}",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (! is_resource($socket)) {
            throw new \RuntimeException("Não foi possível conectar ao servidor IMAP ({$errno}: {$errstr}).");
        }

        stream_set_timeout($socket, $timeout);

        try {
            $greeting = $this->readLogicalLine($socket);
            $greetingText = implode(' ', $greeting['segments']);
            if (! preg_match('/^\*\s+(OK|PREAUTH)\b/i', $greetingText)) {
                throw new \RuntimeException('Resposta inicial inválida do servidor IMAP.');
            }

            if ($encryption !== 'ssl') {
                $starttls = $this->sendCommand($socket, 'STARTTLS');
                if ($starttls['status'] !== 'OK') {
                    throw new \RuntimeException('Servidor IMAP recusou STARTTLS.');
                }

                $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($cryptoOk !== true) {
                    throw new \RuntimeException('Falha ao estabelecer sessão TLS via STARTTLS.');
                }
            }

            $login = $this->sendCommandWithArguments(
                $socket,
                ['LOGIN', ['value' => $email, 'type' => 'literal'], ['value' => $password, 'type' => 'literal']]
            );

            if ($login['status'] !== 'OK') {
                throw new \RuntimeException('Usuário ou senha do webmail inválidos.');
            }

            return $socket;
        } catch (\Throwable $e) {
            if (is_resource($socket)) {
                @fclose($socket);
            }
            throw $e;
        }
    }

    /**
     * @param  resource|null  $socket
     */
    protected function disconnect($socket): void
    {
        if (! is_resource($socket)) {
            return;
        }

        try {
            $tag = $this->nextTag();
            @fwrite($socket, "{$tag} LOGOUT\r\n");
        } catch (\Throwable) {
            // Ignore errors during logout
        }

        @fclose($socket);
    }

    /**
     * @param  resource  $socket
     * @return array<int, array{name: string, label: string, role: string, unread: int, total: int}>
     */
    protected function fetchFoldersInternal($socket): array
    {
        $resp = $this->sendCommand($socket, 'LIST "" "*"');
        if ($resp['status'] !== 'OK') {
            throw new \RuntimeException('Falha ao listar pastas IMAP.');
        }

        $folders = [];
        $seen = [];

        foreach ($resp['untagged'] as $item) {
            $parsed = $this->parseListItem($item);
            if ($parsed === null) {
                continue;
            }

            if (in_array('\\noselect', $parsed['attributes'], true)) {
                continue;
            }

            $rawName = $parsed['name'];
            if ($rawName === '' || isset($seen[$rawName])) {
                continue;
            }
            $seen[$rawName] = true;

            $role = $this->resolveFolderRole($rawName, $parsed['attributes']);
            $label = $this->resolveFolderLabel($rawName, $role, $parsed['delimiter']);

            $folders[] = [
                'name' => $rawName,
                'label' => $label,
                'role' => $role,
                'unread' => 0,
                'total' => 0,
            ];
        }

        $order = [
            'inbox' => 0,
            'sent' => 1,
            'drafts' => 2,
            'spam' => 3,
            'trash' => 4,
            'other' => 5,
        ];

        usort($folders, static function (array $a, array $b) use ($order): int {
            $pa = $order[$a['role']] ?? 9;
            $pb = $order[$b['role']] ?? 9;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return strnatcasecmp($a['label'], $b['label']);
        });

        return $folders;
    }

    /**
     * @param  resource  $socket
     * @return array{total: int, unread: int}
     */
    protected function fetchFolderStatus($socket, string $folder): array
    {
        try {
            $resp = $this->sendCommandWithArguments(
                $socket,
                ['STATUS', ['value' => $folder, 'type' => 'string'], ['value' => '(MESSAGES UNSEEN)', 'type' => 'raw']]
            );

            if ($resp['status'] !== 'OK') {
                return ['total' => 0, 'unread' => 0];
            }

            foreach ($resp['untagged'] as $item) {
                $line = implode(' ', $item['segments']);
                if (preg_match('/^\*\s+STATUS\s+.*\(([^)]*)\)/i', $line, $m)) {
                    $inner = $m[1];
                    $total = 0;
                    $unread = 0;
                    if (preg_match('/\bMESSAGES\s+(\d+)/i', $inner, $mm)) {
                        $total = (int) $mm[1];
                    }
                    if (preg_match('/\bUNSEEN\s+(\d+)/i', $inner, $um)) {
                        $unread = (int) $um[1];
                    }

                    return ['total' => $total, 'unread' => $unread];
                }
            }
        } catch (\Throwable) {
            // Ignore individual folder status errors
        }

        return ['total' => 0, 'unread' => 0];
    }

    /**
     * @param  resource  $socket
     */
    protected function selectFolder($socket, string $folder, bool $readOnly): void
    {
        $cmd = $readOnly ? 'EXAMINE' : 'SELECT';
        $resp = $this->sendCommandWithArguments(
            $socket,
            [$cmd, ['value' => $folder, 'type' => 'string']]
        );

        if ($resp['status'] !== 'OK') {
            throw new \RuntimeException('Não foi possível abrir a pasta solicitada.');
        }
    }

    /**
     * @param  resource  $socket
     * @return array<int, int>
     */
    protected function searchUids($socket, string $search, bool $onlyFlagged): array
    {
        $args = ['UID', 'SEARCH'];
        $hasNonAscii = $search !== '' && preg_match('/[^\x20-\x7E]/', $search) === 1;

        if ($hasNonAscii) {
            $utf8Args = ['UID', 'SEARCH', 'CHARSET', 'UTF-8'];
            if ($onlyFlagged) {
                $utf8Args[] = 'FLAGGED';
            }
            $utf8Args[] = 'TEXT';
            $utf8Args[] = ['value' => $search, 'type' => 'literal'];

            $resp = $this->sendCommandWithArguments($socket, $utf8Args);
            if ($resp['status'] === 'OK') {
                return $this->extractSearchUids($resp['untagged']);
            }

            // Fallback to ASCII transliterated search if server lacks CHARSET UTF-8
            $asciiSearch = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $search);
            $search = is_string($asciiSearch) ? trim($asciiSearch) : '';
            if ($search === '') {
                return [];
            }
        }

        if ($onlyFlagged) {
            $args[] = 'FLAGGED';
        }
        if ($search !== '') {
            $args[] = 'TEXT';
            $args[] = ['value' => $search, 'type' => 'literal'];
        }
        if (! $onlyFlagged && $search === '') {
            $args[] = 'ALL';
        }

        $resp = $this->sendCommandWithArguments($socket, $args);
        if ($resp['status'] !== 'OK') {
            throw new \RuntimeException('Falha ao pesquisar mensagens no servidor IMAP.');
        }

        return $this->extractSearchUids($resp['untagged']);
    }

    /**
     * @param  array<int, array{segments: array<int, string>, literals: array<int, string>}>  $untagged
     * @return array<int, int>
     */
    protected function extractSearchUids(array $untagged): array
    {
        $uids = [];
        foreach ($untagged as $item) {
            $line = implode(' ', $item['segments']);
            if (preg_match('/^\*\s+SEARCH\b(.*)$/i', $line, $m)) {
                foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $token) {
                    if (ctype_digit($token) && (int) $token > 0) {
                        $uids[] = (int) $token;
                    }
                }
            }
        }

        return array_values(array_unique($uids));
    }

    /**
     * @param  resource  $socket
     */
    protected function moveMessageOnSocket($socket, string $fromFolder, int $uid, string $toFolder): bool
    {
        $this->selectFolder($socket, $fromFolder, false);

        $copy = $this->sendCommandWithArguments(
            $socket,
            ['UID', 'COPY', (string) $uid, ['value' => $toFolder, 'type' => 'string']]
        );

        if ($copy['status'] !== 'OK') {
            return false;
        }

        $store = $this->sendCommand($socket, "UID STORE {$uid} +FLAGS.SILENT (\\Deleted)");
        if ($store['status'] !== 'OK') {
            return false;
        }

        $expunge = $this->sendCommand($socket, 'EXPUNGE');

        return $expunge['status'] === 'OK';
    }

    /**
     * @param  resource  $socket
     * @return array{status: string, message: string, untagged: array<int, array{segments: array<int, string>, literals: array<int, string>}>}
     */
    protected function sendCommand($socket, string $command): array
    {
        $tag = $this->nextTag();
        $this->writeSocket($socket, "{$tag} {$command}\r\n");

        return $this->readTaggedResponse($socket, $tag);
    }

    /**
     * Envia comando IMAP convertendo argumentos marcados ou com caracteres especiais em literais seguros `{len}\r\n`.
     *
     * @param  resource  $socket
     * @param  array<int, string|array{value: string, type: string}>  $parts
     * @return array{status: string, message: string, untagged: array<int, array{segments: array<int, string>, literals: array<int, string>}>}
     */
    protected function sendCommandWithArguments($socket, array $parts): array
    {
        $tag = $this->nextTag();
        $buffer = $tag;

        foreach ($parts as $part) {
            $buffer .= ' ';

            if (is_string($part)) {
                $buffer .= $part;
                continue;
            }

            $value = $part['value'];
            $type = $part['type'];

            if ($type === 'raw') {
                $buffer .= $value;
                continue;
            }

            $needsLiteral = $type === 'literal'
                || $value === ''
                || preg_match('/[\x00-\x1F\x7F"\\\\{}\x80-\xFF]/', $value) === 1;

            if (! $needsLiteral) {
                $buffer .= '"'.$value.'"';
                continue;
            }

            $len = strlen($value);
            $this->writeSocket($socket, "{$buffer}{{$len}}\r\n");

            // Wait for server continuation "+" before sending literal payload
            $cont = $this->readLogicalLine($socket);
            $contText = implode(' ', $cont['segments']);
            if (! str_starts_with($contText, '+')) {
                if (preg_match('/^'.preg_quote($tag, '/').'\s+(OK|NO|BAD)\b(.*)$/i', $contText, $m)) {
                    return [
                        'status' => strtoupper($m[1]),
                        'message' => trim($m[2]),
                        'untagged' => [],
                    ];
                }

                throw new \RuntimeException('Servidor IMAP não aceitou literal esperado.');
            }

            $this->writeSocket($socket, $value);
            $buffer = '';
        }

        $this->writeSocket($socket, "{$buffer}\r\n");

        return $this->readTaggedResponse($socket, $tag);
    }

    /**
     * @param  resource  $socket
     * @return array{status: string, message: string, untagged: array<int, array{segments: array<int, string>, literals: array<int, string>}>}
     */
    protected function readTaggedResponse($socket, string $tag): array
    {
        $untagged = [];
        $tagPrefix = $tag.' ';

        while (true) {
            $item = $this->readLogicalLine($socket);
            $firstSegment = $item['segments'][0] ?? '';

            if (str_starts_with($firstSegment, $tagPrefix)) {
                $rest = substr($firstSegment, strlen($tagPrefix));
                if (preg_match('/^(OK|NO|BAD)\b(.*)$/i', $rest, $m)) {
                    return [
                        'status' => strtoupper($m[1]),
                        'message' => trim($m[2]),
                        'untagged' => $untagged,
                    ];
                }

                return [
                    'status' => 'BAD',
                    'message' => trim($rest),
                    'untagged' => $untagged,
                ];
            }

            $untagged[] = $item;
        }
    }

    /**
     * @param  resource  $socket
     * @return array{segments: array<int, string>, literals: array<int, string>}
     */
    protected function readLogicalLine($socket): array
    {
        $segments = [];
        $literals = [];

        while (true) {
            $line = fgets($socket);
            if ($line === false) {
                $meta = stream_get_meta_data($socket);
                if (! empty($meta['timed_out'])) {
                    throw new \RuntimeException('Tempo esgotado aguardando resposta do servidor IMAP.');
                }
                throw new \RuntimeException('Conexão encerrada inesperadamente pelo servidor IMAP.');
            }

            $trimmed = rtrim($line, "\r\n");
            $segments[] = $trimmed;

            if (preg_match('/\{(\d+)\}$/', $trimmed, $m)) {
                $literalLen = (int) $m[1];
                $literals[] = $this->readExactBytes($socket, $literalLen);
                continue;
            }

            break;
        }

        return [
            'segments' => $segments,
            'literals' => $literals,
        ];
    }

    /**
     * @param  resource  $socket
     */
    protected function readExactBytes($socket, int $length): string
    {
        $buffer = '';
        $remaining = $length;

        while ($remaining > 0) {
            $chunk = fread($socket, $remaining);
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($socket);
                if (! empty($meta['timed_out'])) {
                    throw new \RuntimeException('Tempo esgotado lendo conteúdo literal IMAP.');
                }
                throw new \RuntimeException('Falha ao ler literal completo do servidor IMAP.');
            }
            $buffer .= $chunk;
            $remaining -= strlen($chunk);
        }

        return $buffer;
    }

    /**
     * @param  resource  $socket
     */
    protected function writeSocket($socket, string $data): void
    {
        $total = strlen($data);
        $written = 0;

        while ($written < $total) {
            $bytes = @fwrite($socket, substr($data, $written));
            if ($bytes === false || $bytes === 0) {
                throw new \RuntimeException('Falha ao enviar comando para o servidor IMAP.');
            }
            $written += $bytes;
        }
    }

    protected function nextTag(): string
    {
        $this->tagCounter++;

        return sprintf('A%04d', $this->tagCounter);
    }

    /**
     * @param  array{segments: array<int, string>, literals: array<int, string>}  $item
     * @return array{attributes: array<int, string>, delimiter: string, name: string}|null
     */
    protected function parseListItem(array $item): ?array
    {
        $first = $item['segments'][0] ?? '';
        if (! preg_match('/^\*\s+LIST\s+\(([^)]*)\)\s+(NIL|"(?:\\\\.|[^"])*")\s*(.*)$/i', $first, $m)) {
            return null;
        }

        $attrsRaw = trim($m[1]);
        $attributes = $attrsRaw === ''
            ? []
            : array_map('strtolower', preg_split('/\s+/', $attrsRaw) ?: []);

        $delimiter = strtoupper($m[2]) === 'NIL' ? '.' : stripcslashes(trim($m[2], '"'));
        $rest = trim($m[3]);

        $name = '';
        if (preg_match('/^\{\d+\}$/', $rest) && isset($item['literals'][0])) {
            $name = $item['literals'][0];
        } elseif (strlen($rest) >= 2 && $rest[0] === '"' && str_ends_with($rest, '"')) {
            $name = stripcslashes(substr($rest, 1, -1));
        } else {
            $name = $rest;
        }

        return [
            'attributes' => $attributes,
            'delimiter' => $delimiter,
            'name' => $name,
        ];
    }

    /**
     * @param  array<int, string>  $attributes
     */
    protected function resolveFolderRole(string $rawName, array $attributes): string
    {
        if (in_array('\\sent', $attributes, true)) {
            return 'sent';
        }
        if (in_array('\\drafts', $attributes, true)) {
            return 'drafts';
        }
        if (in_array('\\trash', $attributes, true)) {
            return 'trash';
        }
        if (in_array('\\junk', $attributes, true) || in_array('\\spam', $attributes, true)) {
            return 'spam';
        }

        $decoded = $this->decodeImapUtf7($rawName);
        $lower = mb_strtolower($decoded, 'UTF-8');

        if ($lower === 'inbox') {
            return 'inbox';
        }

        $short = preg_replace('#^inbox[./]#i', '', $lower) ?? $lower;

        return match ($short) {
            'sent', 'sent messages', 'sent items', 'enviados', 'enviadas' => 'sent',
            'drafts', 'draft', 'rascunhos', 'rascunho' => 'drafts',
            'trash', 'deleted', 'deleted items', 'deleted messages', 'lixeira' => 'trash',
            'junk', 'spam', 'junk e-mail', 'bulk mail', 'lixo eletrônico' => 'spam',
            default => 'other',
        };
    }

    protected function resolveFolderLabel(string $rawName, string $role, string $delimiter): string
    {
        return match ($role) {
            'inbox' => 'Caixa de Entrada',
            'sent' => 'Enviados',
            'drafts' => 'Rascunhos',
            'trash' => 'Lixeira',
            'spam' => 'Spam',
            default => $this->formatOtherFolderLabel($rawName, $delimiter),
        };
    }

    protected function formatOtherFolderLabel(string $rawName, string $delimiter): string
    {
        $decoded = $this->decodeImapUtf7($rawName);
        $prefix = 'INBOX'.$delimiter;
        if (stripos($decoded, $prefix) === 0 && strlen($decoded) > strlen($prefix)) {
            return substr($decoded, strlen($prefix));
        }

        return $decoded;
    }

    protected function decodeImapUtf7(string $name): string
    {
        if (function_exists('mb_convert_encoding')) {
            $decoded = @mb_convert_encoding($name, 'UTF-8', 'UTF7-IMAP');
            if (is_string($decoded) && $decoded !== '') {
                return $decoded;
            }
        }

        return $name;
    }

    /**
     * @param  array<int, array{segments: array<int, string>, literals: array<int, string>}>  $untagged
     * @return array{segments: array<int, string>, literals: array<int, string>}|null
     */
    protected function findFetchItemForUid(array $untagged, int $uid): ?array
    {
        foreach ($untagged as $item) {
            $meta = implode(' ', $item['segments']);
            if (preg_match('/^\*\s+\d+\s+FETCH\s+\(/i', $meta) && $this->extractUid($meta) === $uid) {
                return $item;
            }
        }

        return null;
    }

    protected function extractUid(string $meta): int
    {
        return preg_match('/\bUID\s+(\d+)/i', $meta, $m) ? (int) $m[1] : 0;
    }

    /**
     * @return array<int, string>
     */
    protected function extractFlags(string $meta): array
    {
        if (! preg_match('/\bFLAGS\s+\(([^)]*)\)/i', $meta, $m)) {
            return [];
        }

        $raw = trim($m[1]);
        if ($raw === '') {
            return [];
        }

        return array_map('strtolower', preg_split('/\s+/', $raw) ?: []);
    }

    protected function extractInternalDate(string $meta): ?string
    {
        if (! preg_match('/\bINTERNALDATE\s+"([^"]*)"/i', $meta, $m)) {
            return null;
        }

        return $this->parser->parseDateToIso($m[1]);
    }

    protected function extractSize(string $meta): int
    {
        return preg_match('/\bRFC822\.SIZE\s+(\d+)/i', $meta, $m) ? (int) $m[1] : 0;
    }

    protected function sanitizeSingleLine(string $value): string
    {
        return str_replace(["\r", "\n", "\0"], '', $value);
    }
}
