<?php
/**
 * Helper para envio, edição e exclusão de mensagens via Webhook do Discord.
 */

function formatarUrlCapaDiscord($capa) {
    if (empty($capa)) {
        return null;
    }

    if (preg_match('#^https?://#i', $capa)) {
        return $capa;
    }

    $baseUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : 'https://redenerds.com.br';
    $caminhoLimpo = preg_replace('#^(\.\./|\./|/)+#', '', $capa);
    return $baseUrl . "/" . $caminhoLimpo;
}

const DISCORD_CURL_TIMEOUT = 10;
const DISCORD_CURL_CONNECT_TIMEOUT = 5;

function discordMensagemIdValido($mensagemID): bool {
    return !empty($mensagemID) && preg_match('/^\d{10,25}$/', (string)$mensagemID) === 1;
}

function discordUltimoErro(?string $definir = null): ?string {
    static $ultimo = null;
    if ($definir !== null) {
        $ultimo = $definir === '' ? null : $definir;
    }
    return $ultimo;
}

function truncarTextoDiscord(string $texto, int $limite): string {
    if (mb_strlen($texto, 'UTF-8') <= $limite) {
        return $texto;
    }
    return rtrim(mb_substr($texto, 0, max(1, $limite - 3), 'UTF-8')) . '...';
}

function discordWebhookUrlValida(string $url): bool {
    return preg_match('#^https://(discord\.com|discordapp\.com)/api/webhooks/\d+/[A-Za-z0-9._-]+/?$#', trim($url)) === 1;
}

function obterConfigWebhookDiscordPorServidor(?PDO $pdo, string $servidor, string $categoriaEnvio): ?array {
    $db = ($pdo instanceof PDO) ? $pdo : (($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null);
    if (!$db) {
        return null;
    }
    $srv = trim($servidor);
    $cat = trim($categoriaEnvio);
    if ($srv === '' || $cat === '') {
        return null;
    }
    try {
        $stmt = $db->prepare("
            SELECT w.webhook_url, s.discord_role_id
            FROM servidores_webhooks w
            INNER JOIN servidores s ON s.id = w.servidor_id
            WHERE (s.servername = :srv OR s.nome = :srv)
              AND w.categoria = :cat
            LIMIT 1
        ");
        $stmt->execute([':srv' => $srv, ':cat' => $cat]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || trim((string)($row['webhook_url'] ?? '')) === '') {
            return null;
        }
        $roleId = trim((string)($row['discord_role_id'] ?? ''));
        return [
            'url' => trim((string)$row['webhook_url']),
            'role_id' => $roleId !== '' ? $roleId : null,
        ];
    } catch (Throwable $e) {
        error_log("ERRO DISCORD WEBHOOK DB: " . $e->getMessage());
        return null;
    }
}

function obterWebhookDiscordPorServidor(?PDO $pdo, string $servidor, string $categoriaEnvio): ?string {
    $cfg = obterConfigWebhookDiscordPorServidor($pdo, $servidor, $categoriaEnvio);
    return $cfg ? $cfg['url'] : null;
}

function montarEmbedNoticiaDiscord($titulo, $conteudo, $autor, $capa, $servidor): array {
    $embed = [
        "title" => truncarTextoDiscord((string)$titulo, 256),
        "description" => truncarTextoDiscord((string)$conteudo, 4096),
        "color" => 3447003,
        "author" => [
            "name" => truncarTextoDiscord((string)$autor, 256),
            "icon_url" => "https://mc-heads.net/avatar/" . urlencode((string)$autor)
        ],
        "footer" => [
            "text" => truncarTextoDiscord("Servidor: " . $servidor, 2048)
        ],
        "timestamp" => date('c')
    ];

    $urlCapaFormatada = formatarUrlCapaDiscord($capa);
    if (!empty($urlCapaFormatada)) {
        $embed["image"] = ["url" => $urlCapaFormatada];
    }

    return $embed;
}

function executarRequisicaoWebhookDiscord(string $url, string $method, ?array $payload = null, string $contexto = 'envio'): array {
    $headers = ['User-Agent: DiscordBot (Rede Nerd, 1.0)'];
    $json = null;
    if ($payload !== null) {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!$json) {
            error_log("ERRO DISCORD: falha ao converter payload para JSON ({$contexto}).");
            return ['ok' => false, 'httpCode' => 0, 'body' => null];
        }
        $headers[] = 'Content-Type: application/json';
    }

    $ch = curl_init($url);
    $curlOpts = [
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => DISCORD_CURL_CONNECT_TIMEOUT,
        CURLOPT_TIMEOUT => DISCORD_CURL_TIMEOUT,
    ];
    if ($json !== null) {
        $curlOpts[CURLOPT_POSTFIELDS] = $json;
    }
    if (defined('CURLSSLOPT_NATIVE_CA')) {
        $curlOpts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
    }
    curl_setopt_array($ch, $curlOpts);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    if ($curlError) {
        if ($contexto === 'envio') {
            discordUltimoErro("Erro cURL: " . $curlError);
        }
        error_log("ERRO cURL DISCORD ({$contexto}): " . $curlError);
        return ['ok' => false, 'httpCode' => $httpCode, 'body' => null];
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        if ($contexto === 'envio') {
            discordUltimoErro("Discord retornou HTTP {$httpCode}");
        }
        error_log("ERRO DISCORD HTTP {$httpCode} ({$contexto})" . ($contexto === 'envio' ? ": " . $response : '.'));
        return ['ok' => false, 'httpCode' => $httpCode, 'body' => $response];
    }

    return ['ok' => true, 'httpCode' => $httpCode, 'body' => $response];
}

function enviarWebhookDiscord($categoriaEnvio, $titulo, $conteudo, $autor, $capa, $servidor, $marcarEveryone = false, ?PDO $pdo = null) {
    discordUltimoErro('');
    $cfg = obterConfigWebhookDiscordPorServidor($pdo, (string)$servidor, (string)$categoriaEnvio);
    if (!$cfg) {
        discordUltimoErro("Webhook não cadastrado para '{$servidor}' ({$categoriaEnvio}).");
        error_log("ERRO DISCORD: Nenhum webhook cadastrado para '{$servidor}' na categoria '{$categoriaEnvio}'.");
        return null;
    }

    $urlWebhook = $cfg['url'];
    $roleId = $cfg['role_id'];
    $url = $urlWebhook . (strpos($urlWebhook, '?') !== false ? '&wait=true' : '?wait=true');

    $bodyPayload = ['content' => '', 'embeds' => [montarEmbedNoticiaDiscord($titulo, $conteudo, $autor, $capa, $servidor)]];
    if ($marcarEveryone) {
        if (!empty($roleId)) {
            $bodyPayload['content'] = "<@&{$roleId}>";
            $bodyPayload['allowed_mentions'] = ['roles' => [$roleId]];
        } else {
            $bodyPayload['content'] = '@everyone';
        }
    }

    $res = executarRequisicaoWebhookDiscord($url, 'POST', $bodyPayload, 'envio');
    if (!$res['ok'] || !$res['body']) {
        return null;
    }
    $data = json_decode($res['body'], true);
    return $data['id'] ?? null;
}

function editarWebhookDiscord($categoriaEnvio, $mensagemID, $titulo, $conteudo, $autor, $capa, $servidor, ?PDO $pdo = null) {
    $urlWebhook = obterWebhookDiscordPorServidor($pdo, (string)$servidor, (string)$categoriaEnvio);
    if (empty($urlWebhook)) {
        error_log("ERRO DISCORD: nenhum webhook cadastrado para '{$servidor}' ({$categoriaEnvio}).");
        return false;
    }
    if (!discordMensagemIdValido($mensagemID)) {
        error_log("ERRO DISCORD: ID de mensagem inválido para edição.");
        return false;
    }

    $url = rtrim($urlWebhook, '/') . "/messages/" . $mensagemID;
    $payload = ['embeds' => [montarEmbedNoticiaDiscord($titulo, $conteudo, $autor, $capa, $servidor)]];
    return executarRequisicaoWebhookDiscord($url, 'PATCH', $payload, 'edição')['ok'];
}

function deletarWebhookDiscord($categoriaEnvio, $mensagemID, $servidor = '', ?PDO $pdo = null) {
    $urlWebhook = obterWebhookDiscordPorServidor($pdo, (string)$servidor, (string)$categoriaEnvio);
    if (empty($urlWebhook)) {
        error_log("ERRO DISCORD: nenhum webhook cadastrado para '{$servidor}' ({$categoriaEnvio}).");
        return false;
    }
    if (!discordMensagemIdValido($mensagemID)) {
        error_log("ERRO DISCORD: ID de mensagem inválido para exclusão.");
        return false;
    }

    $url = rtrim($urlWebhook, '/') . "/messages/" . $mensagemID;
    return executarRequisicaoWebhookDiscord($url, 'DELETE', null, 'exclusão')['ok'];
}
