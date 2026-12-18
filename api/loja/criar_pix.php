<?php
/**
 * criar_pix.php
 * Cria a cobrança PIX via API do Mercado Pago e registra o pedido no banco de dados.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/config_loja.php";
aplicarCorsLoja();

require_once __DIR__ . "/../rate_limiter.php";
exigirRateLimit('loja_criar_pix', 5, 60);

require_once __DIR__ . "/../bootstrap.php";
apiTratarPreflight();

require_once __DIR__ . "/../auth_api.php";
require_once __DIR__ . "/../ip_helper.php";
verificarAcessoApi();

$data = apiLerInputJson();
$pdo = apiExigirPdo();

$checkout = prepararCheckoutLoja($pdo, $data);
if (!$checkout['ok']) {
    apiResponderJson(["erro" => $checkout['erro']], $checkout['status']);
}

$nick = $checkout['nick'];
$destinatario = $checkout['destinatario'];
$tipoConta = $checkout['tipo_conta'];
$servidor = $checkout['servidor'];
$servidorId = $checkout['servidor_id'] ?: null;
$tipoProduto = $checkout['tipo_produto'];
$itemId = $checkout['item_id'];
$itemNome = $checkout['item_nome'];
$quantidade = $checkout['quantidade'];
$valorOriginal = $checkout['valor_original'];
$descontoAplicado = $checkout['desconto_aplicado'];
$valor = $checkout['valor'];
$cupomCodigo = $checkout['cupom_codigo'];

$txid = "NERD-" . strtoupper(bin2hex(random_bytes(8)));

$mpAccessToken = obterMercadoPagoAccessToken();
if (!$mpAccessToken) {
    responder503ServicoIndisponivel("MERCADO_PAGO_ACCESS_TOKEN ausente ou inválido no criar_pix.");
}

$siteUrl = obterSiteUrl();
$paisIp = obterPaisIp();

// Registra o pedido localmente antes de chamar o gateway para evitar cobrança sem registro
$dbVipId = ($tipoProduto === 'vip') ? $itemId : null;
$dbChaveId = ($tipoProduto === 'chave') ? $itemId : null;

try {
    $stmt = $pdo->prepare("
        INSERT INTO pedidos (
            txid, mp_payment_id, nick, destinatario, pais_ip, tipo_conta, servidor, servidor_id,
            tipo_produto, quantidade, chave_id, vip_id, vip_nome, cupom_codigo, 
            valor, valor_original, desconto_aplicado, status, metodo_pagamento, 
            pix_copia_cola, pix_qr_base64, cupom_computado, criado_em
        ) VALUES (
            :txid, NULL, :nick, :destinatario, :pais_ip, :tipo_conta, :servidor, :servidor_id,
            :tipo_produto, :quantidade, :chave_id, :vip_id, :vip_nome, :cupom_codigo, 
            :valor, :valor_original, :desconto_aplicado, 'pendente', 'pix', 
            NULL, NULL, 0, NOW()
        )
    ");
    $stmt->execute([
        ':txid' => $txid,
        ':nick' => $nick,
        ':destinatario' => $destinatario,
        ':pais_ip' => $paisIp,
        ':tipo_conta' => $tipoConta,
        ':servidor' => $servidor,
        ':servidor_id' => $servidorId,
        ':tipo_produto' => $tipoProduto,
        ':quantidade' => $quantidade,
        ':chave_id' => $dbChaveId,
        ':vip_id' => $dbVipId,
        ':vip_nome' => $itemNome,
        ':cupom_codigo' => $cupomCodigo,
        ':valor' => $valor,
        ':valor_original' => $valorOriginal,
        ':desconto_aplicado' => $descontoAplicado
    ]);
} catch (Exception $e) {
    error_log("Erro crítico ao registrar pedido PIX antes do gateway: " . $e->getMessage());
    apiResponderJson(["erro" => "Não foi possível registrar o pedido no banco de dados. Tente novamente."], 500);
}

$dateOfExpiration = (new DateTime('+' . LOJA_EXPIRACAO_PIX_MP_MIN . ' minutes', new DateTimeZone('America/Sao_Paulo')))
    ->format('Y-m-d\TH:i:s.000P');

$nomePagadorRaw = trim((string)($data['nome_pagador'] ?? ''));
$payerFirstName = $nick;
$payerLastName = "Player";
if ($nomePagadorRaw !== '') {
    $partesNome = preg_split('/\s+/', $nomePagadorRaw, 2);
    $payerFirstName = mb_substr($partesNome[0] ?? $nick, 0, 60, 'UTF-8');
    $payerLastName = !empty($partesNome[1]) ? mb_substr($partesNome[1], 0, 60, 'UTF-8') : "Player";
}

$mpPayload = [
    "transaction_amount" => (float)$valor,
    "description" => formatarDescricaoCheckout($tipoProduto, $itemNome, $servidor, $nick, $quantidade),
    "payment_method_id" => "pix",
    "payer" => [
        "email" => "pagamento.{$nick}@redenerds.com.br",
        "first_name" => $payerFirstName,
        "last_name" => $payerLastName
    ],
    "notification_url" => $siteUrl . "/api/loja/webhook_mercadopago.php",
    "external_reference" => $txid,
    "date_of_expiration" => $dateOfExpiration,
    "metadata" => [
        "txid" => $txid,
        "nick" => $nick,
        "destinatario" => $destinatario,
        "tipo_conta" => $tipoConta,
        "tipo_produto" => $tipoProduto,
        "quantidade" => $quantidade,
        "servidor" => $servidor,
        "item_id" => $itemId,
        "item_nome" => $itemNome
    ]
];

$mpRes = mpRequisicao('POST', '/v1/payments', $mpAccessToken, $mpPayload, ["X-Idempotency-Key: {$txid}"], 15);

if ($mpRes['curl_error'] !== '') {
    try { $pdo->prepare("UPDATE pedidos SET status = 'recusado' WHERE txid = :txid AND status = 'pendente' LIMIT 1")->execute([':txid' => $txid]); } catch (Exception $e) {}
    apiResponderJson(["erro" => "Falha ao conectar com o gateway de pagamento: {$mpRes['curl_error']}"], 500);
}

$mpData = $mpRes['data'];
if (!$mpRes['ok'] || !isset($mpData['id'])) {
    try { $pdo->prepare("UPDATE pedidos SET status = 'recusado' WHERE txid = :txid AND status = 'pendente' LIMIT 1")->execute([':txid' => $txid]); } catch (Exception $e) {}
    apiResponderJson(["erro" => mpExtrairErro($mpData, "Erro na criação do PIX no Mercado Pago.")], 400);
}

$mpId = (string)$mpData['id'];
$transactionData = $mpData['point_of_interaction']['transaction_data'] ?? [];
$pixCopiaCola = $transactionData['qr_code'] ?? null;
$pixQrBase64 = $transactionData['qr_code_base64'] ?? null;

try {
    $stmtUp = $pdo->prepare("
        UPDATE pedidos
        SET mp_payment_id = :mp_id,
            pix_copia_cola = :pix_copia_cola,
            pix_qr_base64 = :pix_qr_base64
        WHERE txid = :txid
        LIMIT 1
    ");
    $stmtUp->execute([
        ':mp_id' => $mpId,
        ':pix_copia_cola' => $pixCopiaCola,
        ':pix_qr_base64' => $pixQrBase64,
        ':txid' => $txid
    ]);
} catch (Exception $e) {
    error_log("Erro ao atualizar dados PIX do pedido {$txid}: " . $e->getMessage());
}

apiResponderJson([
    "success" => true,
    "txid" => $txid,
    "mp_id" => $mpId,
    "nick" => $nick,
    "tipo_conta" => $tipoConta,
    "tipo_produto" => $tipoProduto,
    "quantidade" => $quantidade,
    "servidor" => $servidor,
    "vip_nome" => $itemNome,
    "item_nome" => $itemNome,
    "valor" => $valor,
    "valor_original" => $valorOriginal,
    "desconto_aplicado" => $descontoAplicado,
    "cupom" => $cupomCodigo,
    "pix_copia_cola" => $pixCopiaCola,
    "pix_qr_base64" => $pixQrBase64,
    "qr_code" => $pixCopiaCola,
    "qr_code_base64" => $pixQrBase64,
    "expira_em" => date('c', time() + LOJA_EXPIRACAO_PADRAO_SEG)
]);
