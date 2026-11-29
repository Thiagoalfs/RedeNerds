<?php
/**
 * delivery_helper.php
 * Helper responsável pelo envio e integração automática de entrega de VIPs e Chaves.
 * As configurações de endpoint (URL e Token) ficam centralizadas exclusivamente no config.php.
 */

if (!defined('DELIVERY_API_URL') && !defined('DELIVERY_SERVERS')) {
    require_once __DIR__ . '/../bootstrap.php';
}

if (!defined('DELIVERY_SERVERS')) {
    define('DELIVERY_SERVERS', []);
}
if (!defined('DELIVERY_API_URL')) {
    define('DELIVERY_API_URL', '');
}
if (!defined('DELIVERY_API_TOKEN')) {
    define('DELIVERY_API_TOKEN', '');
}

require_once __DIR__ . '/config_loja.php';
require_once __DIR__ . '/cupom_helper.php';
require_once __DIR__ . '/discord_loja_helper.php';

if (!function_exists('executarPostEntrega')) {
function executarPostEntrega(string $url, string $token, array $payload): array {
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
    ];
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
        $headers[] = 'X-API-Key: ' . $token;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    if (PHP_VERSION_ID < 80500) {
        @curl_close($ch);
    }

    return [
        'success'   => ($httpCode >= 200 && $httpCode < 300),
        'http_code' => $httpCode,
        'response'  => $response,
        'error'     => $curlError ?: null,
    ];
}
}

if (!function_exists('marcarPedidoEntregue')) {
function marcarPedidoEntregue(PDO $pdo, string $orderId): void {
    if ($orderId === '') {
        return;
    }
    try {
        if (is_numeric($orderId)) {
            $stmt = $pdo->prepare("UPDATE pedidos SET entregue = 1 WHERE id = :id");
            $stmt->execute([':id' => (int)$orderId]);
        } else {
            $stmt = $pdo->prepare("UPDATE pedidos SET entregue = 1 WHERE txid = :txid");
            $stmt->execute([':txid' => $orderId]);
        }
    } catch (Exception $e) {
        error_log("AVISO DELIVERY: Falha ao marcar entregue = 1: " . $e->getMessage());
    }
}
}

/**
 * Envia uma ordem de entrega de produto (VIP / Chave) para a API do servidor Minecraft.
 *
 * @param array|int|string $pedido Dados do pedido (array) ou ID/txid do pedido
 * @param PDO|null $pdo Conexão PDO (opcional)
 * @return array ['success' => bool, 'http_code' => int, 'response' => mixed, 'error' => string|null]
 */
if (!function_exists('enviarEntregaVip')) {
function enviarEntregaVip($pedido, $pdo = null) {
    if (!$pdo) {
        global $pdo;
    }

    if (!is_array($pedido) && $pdo instanceof PDO) {
        $idOrTxid = trim((string)$pedido);
        $col = is_numeric($idOrTxid) ? 'id' : 'txid';
        $stmt = $pdo->prepare("SELECT * FROM pedidos WHERE {$col} = :val LIMIT 1");
        $stmt->execute([':val' => is_numeric($idOrTxid) ? (int)$idOrTxid : $idOrTxid]);
        $pedido = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (empty($pedido) || !is_array($pedido)) {
        error_log("ERRO DELIVERY: Pedido inválido ou não encontrado para entrega.");
        return ['success' => false, 'http_code' => 0, 'response' => null, 'error' => 'Pedido não encontrado'];
    }

    $orderId = (string)($pedido['txid'] ?: ($pedido['orderId'] ?? ($pedido['mp_payment_id'] ?? ($pedido['id'] ?? ''))));

    // Destinatário do presente, se informado; caso contrário, o próprio comprador
    $destinatario = trim((string)($pedido['destinatario'] ?? ''));
    $player = $destinatario !== ''
        ? $destinatario
        : trim((string)($pedido['nick'] ?? ($pedido['player'] ?? '')));

    // Resolve o slug do servidor na tabela servidores
    $serverSlug = '';
    $servidorId = isset($pedido['servidor_id']) && is_numeric($pedido['servidor_id']) ? (int)$pedido['servidor_id'] : 0;
    $rawServidor = trim((string)($pedido['servidor'] ?? ($pedido['server'] ?? '')));

    if ($pdo instanceof PDO) {
        try {
            if ($servidorId > 0) {
                $stmtSrv = $pdo->prepare("SELECT nome FROM servidores WHERE id = :id LIMIT 1");
                $stmtSrv->execute([':id' => $servidorId]);
                $srvRow = $stmtSrv->fetch(PDO::FETCH_ASSOC);
                if ($srvRow && !empty($srvRow['nome'])) {
                    $serverSlug = (string)$srvRow['nome'];
                }
            }
            if ($serverSlug === '' && $rawServidor !== '') {
                $stmtSrv = $pdo->prepare("SELECT nome FROM servidores WHERE servername = :srv OR nome = :srv LIMIT 1");
                $stmtSrv->execute([':srv' => $rawServidor]);
                $srvRow = $stmtSrv->fetch(PDO::FETCH_ASSOC);
                if ($srvRow && !empty($srvRow['nome'])) {
                    $serverSlug = (string)$srvRow['nome'];
                }
            }
        } catch (Exception $e) {
            error_log("AVISO DELIVERY: Erro ao buscar slug do servidor: " . $e->getMessage());
        }
    }

    if ($serverSlug === '') {
        $serverSlug = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $rawServidor));
    }

    // Resolve packageId & quantidade
    $packageId = '';
    $tipoProduto = strtolower(trim((string)($pedido['tipo_produto'] ?? 'vip')));
    $quantidade = max(1, (int)($pedido['quantidade'] ?? 1));

    $vipId = $pedido['vip_id'] ?? null;
    $chaveId = $pedido['chave_id'] ?? null;
    $itemNome = $pedido['vip_nome'] ?? ($pedido['item_nome'] ?? null);
    $tabelaPkg = ($tipoProduto === 'chave' || !empty($chaveId)) ? 'chaves' : 'vips';
    $refIdPkg = ($tabelaPkg === 'chaves') ? $chaveId : $vipId;

    if ($pdo instanceof PDO) {
        try {
            if (!empty($refIdPkg)) {
                $stmtPkg = $pdo->prepare("SELECT packageId FROM {$tabelaPkg} WHERE id = :id LIMIT 1");
                $stmtPkg->execute([':id' => (int)$refIdPkg]);
                $pkgRow = $stmtPkg->fetch(PDO::FETCH_ASSOC);
                if ($pkgRow && !empty($pkgRow['packageId'])) {
                    $packageId = (string)$pkgRow['packageId'];
                }
            }
            if ($packageId === '' && !empty($itemNome)) {
                $stmtPkg = $pdo->prepare("SELECT packageId FROM {$tabelaPkg} WHERE nome = :nome LIMIT 1");
                $stmtPkg->execute([':nome' => $itemNome]);
                $pkgRow = $stmtPkg->fetch(PDO::FETCH_ASSOC);
                if ($pkgRow && !empty($pkgRow['packageId'])) {
                    $packageId = (string)$pkgRow['packageId'];
                }
            }
        } catch (Exception $e) {
            error_log("AVISO DELIVERY: Erro ao buscar packageId da tabela vips/chaves: " . $e->getMessage());
        }
    }

    if ($packageId === '') {
        $packageId = (string)($pedido['packageId'] ?? ($chaveId ?: ($vipId ?? '')));
    }

    // Verifica se o item comprado é um VIP Multiservidor (Rede Toda)
    $isMultiservidor = false;
    if ($pdo instanceof PDO && !empty($vipId)) {
        try {
            $stmtVipCheck = $pdo->prepare("SELECT servidor_id, servidor FROM vips WHERE id = :id LIMIT 1");
            $stmtVipCheck->execute([':id' => (int)$vipId]);
            $vipRowCheck = $stmtVipCheck->fetch(PDO::FETCH_ASSOC);
            if ($vipRowCheck) {
                $vSrvId = !empty($vipRowCheck['servidor_id']) ? (int)$vipRowCheck['servidor_id'] : 0;
                if ($vSrvId === 0 || isServidorGlobal($vipRowCheck['servidor'] ?? '')) {
                    $isMultiservidor = true;
                }
            }
        } catch (Exception $e) {
            error_log("AVISO DELIVERY: Erro ao checar VIP multiservidor: " . $e->getMessage());
        }
    }
    if (!$isMultiservidor && $tipoProduto === 'vip' && ($servidorId === 0 || isServidorGlobal($rawServidor))) {
        $isMultiservidor = true;
    }

    $payload = [
        "server"    => $serverSlug,
        "orderId"   => $orderId,
        "packageId" => $packageId,
        "player"    => $player,
        "quantity"  => $quantidade,
    ];

    if ($isMultiservidor && defined('DELIVERY_SERVERS') && is_array(DELIVERY_SERVERS) && count(DELIVERY_SERVERS) > 0) {
        $respostasMulti = [];
        $errosMulti = [];
        $algumSucesso = false;

        foreach (DELIVERY_SERVERS as $srvKey => $srvConfig) {
            $targetUrl = is_array($srvConfig) ? trim((string)($srvConfig['url'] ?? '')) : '';
            $targetToken = is_array($srvConfig) ? trim((string)($srvConfig['token'] ?? '')) : '';
            if ($targetUrl === '') continue;

            $srvPayload = $payload;
            $srvPayload['server'] = (string)$srvKey;
            $res = executarPostEntrega($targetUrl, $targetToken, $srvPayload);

            $respostasMulti[$srvKey] = $res['response'];
            if ($res['error']) {
                $errosMulti[$srvKey] = $res['error'];
            }

            if ($res['success']) {
                $algumSucesso = true;
                error_log("DELIVERY MULTISERVIDOR SUCESSO: Pedido #{$orderId} ativado em '{$srvKey}' para '{$player}' ({$packageId}) - HTTP {$res['http_code']}");
            } else {
                error_log("DELIVERY MULTISERVIDOR ERRO: Falha ao ativar em '{$srvKey}' para '{$player}' ({$packageId}): HTTP {$res['http_code']} - {$res['error']} - {$res['response']}");
            }
        }

        if ($algumSucesso && $pdo instanceof PDO) {
            marcarPedidoEntregue($pdo, $orderId);
        }

        return [
            'success'   => $algumSucesso,
            'http_code' => $algumSucesso ? 200 : 502,
            'response'  => $respostasMulti,
            'error'     => !empty($errosMulti) ? json_encode($errosMulti) : null,
        ];
    }

    $deliveryUrl = '';
    $deliveryToken = '';

    if (defined('DELIVERY_SERVERS') && is_array(DELIVERY_SERVERS)) {
        $slugNormalizado = strtolower(preg_replace('/[^a-z0-9_-]/', '', $serverSlug));
        foreach (DELIVERY_SERVERS as $srvKey => $srvConfig) {
            $keyNorm = strtolower(preg_replace('/[^a-z0-9_-]/', '', (string)$srvKey));
            if (($keyNorm === $slugNormalizado || strcasecmp((string)$srvKey, $serverSlug) === 0)
                && is_array($srvConfig) && !empty($srvConfig['url'])) {
                $deliveryUrl = trim((string)$srvConfig['url']);
                $deliveryToken = trim((string)($srvConfig['token'] ?? ''));
                break;
            }
        }
    }

    if ($deliveryUrl === '' && defined('DELIVERY_API_URL') && !empty(DELIVERY_API_URL)) {
        $deliveryUrl = trim((string)DELIVERY_API_URL);
        $deliveryToken = defined('DELIVERY_API_TOKEN') ? trim((string)DELIVERY_API_TOKEN) : '';
    }

    if ($deliveryUrl === '') {
        error_log("ERRO DELIVERY: Nenhuma URL de entrega configurada para o servidor '{$serverSlug}' no config.php.");
        return [
            'success'   => false,
            'http_code' => 0,
            'response'  => null,
            'error'     => "URL de entrega não configurada para o servidor '{$serverSlug}' no config.php",
        ];
    }

    $res = executarPostEntrega($deliveryUrl, $deliveryToken, $payload);

    if ($res['success']) {
        error_log("DELIVERY SUCESSO: Pedido #{$orderId} enviado para '{$player}' ({$packageId} no servidor '{$serverSlug}') - HTTP {$res['http_code']}");
        if ($pdo instanceof PDO) {
            marcarPedidoEntregue($pdo, $orderId);
        }
    } else {
        error_log("DELIVERY ERRO: Falha ao enviar Pedido #{$orderId} ({$packageId} no servidor '{$serverSlug}'): HTTP {$res['http_code']} - Erro: {$res['error']} - Resposta: {$res['response']}");
    }

    return $res;
}
}

/**
 * Executa o pipeline pós-pagamento para um pedido recém-aprovado:
 * cômputo idempotente de cupom, notificação no Discord e despacho para o servidor.
 */
if (!function_exists('finalizarPedidoAprovado')) {
function finalizarPedidoAprovado(PDO $pdo, array $pedido): void {
    $txid = trim((string)($pedido['txid'] ?? ''));
    if ($txid !== '') {
        registrarUsoCupomSePago($pdo, $txid);
    }

    try {
        enviarNotificacaoCompraDiscord($pdo, $pedido);
    } catch (Throwable $e) {
        error_log("Erro ao disparar webhook Discord ({$txid}): " . $e->getMessage());
    }

    try {
        enviarEntregaVip($pedido, $pdo);
    } catch (Throwable $e) {
        error_log("Erro ao disparar entrega VIP ({$txid}): " . $e->getMessage());
    }
}
}

/**
 * Re-tenta a entrega de todos os pedidos pagos e ainda não entregues.
 * Pode ser chamado via cron ou pelo painel admin.
 */
if (!function_exists('retentarEntregasPendentes')) {
function retentarEntregasPendentes(PDO $pdo, int $limite = 20): array {
    $limiteInt = max(1, min(100, $limite));
    $stmt = $pdo->prepare("
        SELECT * FROM pedidos 
        WHERE status = 'pago' AND (entregue = 0 OR entregue IS NULL)
        ORDER BY id DESC LIMIT {$limiteInt}
    ");
    $stmt->execute();
    $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $resultados = [];
    foreach ($pedidos as $p) {
        $res = enviarEntregaVip($p, $pdo);
        $resultados[$p['txid'] ?? $p['id']] = $res['success'];
    }
    return $resultados;
}
}
