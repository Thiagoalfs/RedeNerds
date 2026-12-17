<?php
/**
 * criar_checkout_internacional.php
 * Cria a preferência do Mercado Pago Checkout Pro para pagamentos internacionais (sem CPF / cartão internacional)
 * e registra o pedido no banco de dados.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/config_loja.php";
aplicarCorsLoja();

require_once __DIR__ . "/../rate_limiter.php";
exigirRateLimit('loja_criar_checkout_internacional', 5, 60);

require_once __DIR__ . "/../bootstrap.php";
apiTratarPreflight();

require_once __DIR__ . "/../auth_api.php";
require_once __DIR__ . "/../ip_helper.php";
verificarAcessoApi();

$data = apiLerInputJson();
$email = trim(strtolower((string)($data['email'] ?? '')));

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    apiResponderJson(["erro" => "Informe um e-mail válido para continuar."], 400);
}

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

$mpAccessToken = obterMercadoPagoAccessToken();
if (!$mpAccessToken) {
    responder503ServicoIndisponivel("MERCADO_PAGO_ACCESS_TOKEN ausente ou inválido no criar_checkout_internacional.");
}

$txid = "NERD-" . strtoupper(bin2hex(random_bytes(8)));
$siteUrl = obterSiteUrl();
$paisIp = obterPaisIp();

// Registra o pedido localmente antes de chamar o gateway para evitar cobrança sem registro
$dbVipId = ($tipoProduto === 'vip') ? $itemId : null;
$dbChaveId = ($tipoProduto === 'chave') ? $itemId : null;

try {
    $stmtIns = $pdo->prepare("
        INSERT INTO pedidos (
            txid, mp_payment_id, nick, destinatario, payer_email, payer_cpf, pais_ip, tipo_conta, servidor, servidor_id,
            tipo_produto, quantidade, chave_id, vip_id, vip_nome, cupom_codigo, valor, valor_original, desconto_aplicado, 
            valor_total, status, metodo_pagamento, cupom_computado, criado_em
        ) VALUES (
            :txid, NULL, :nick, :destinatario, :email, NULL, :pais_ip, :tipo_conta, :servidor, :servidor_id,
            :tipo_produto, :quantidade, :chave_id, :vip_id, :vip_nome, :cupom_codigo, :valor, :valor_original, :desconto_aplicado,
            :valor_total, 'pendente', 'checkout_pro', 0, NOW()
        )
    ");
    $stmtIns->execute([
        ':txid'              => $txid,
        ':nick'              => $nick,
        ':destinatario'      => $destinatario,
        ':email'             => $email,
        ':pais_ip'           => $paisIp,
        ':tipo_conta'        => $tipoConta,
        ':servidor'          => $servidor,
        ':servidor_id'       => $servidorId,
        ':tipo_produto'      => $tipoProduto,
        ':quantidade'        => $quantidade,
        ':chave_id'          => $dbChaveId,
        ':vip_id'            => $dbVipId,
        ':vip_nome'          => $itemNome,
        ':cupom_codigo'      => $cupomCodigo,
        ':valor'             => $valor,
        ':valor_original'    => $valorOriginal,
        ':desconto_aplicado' => $descontoAplicado,
        ':valor_total'       => $valor
    ]);
} catch (Exception $e) {
    error_log("Erro ao salvar pedido de Checkout Pro antes do gateway: " . $e->getMessage());
    apiResponderJson(["erro" => "Não foi possível registrar o pedido no banco de dados. Tente novamente."], 500);
}

$now = time();
$expiraFrom = date('Y-m-d\TH:i:s.000P', $now - 120);
$expiraTo   = date('Y-m-d\TH:i:s.000P', $now + LOJA_EXPIRACAO_CHECKOUT_PRO_SEG);

$preferencePayload = [
    "items" => [
        [
            "title" => formatarDescricaoCheckout($tipoProduto, $itemNome, $servidor, $nick, $quantidade),
            "quantity" => 1,
            "currency_id" => "BRL",
            "unit_price" => (float)$valor
        ]
    ],
    "payer" => [
        "email" => $email,
        "name" => $nick
    ],
    "payment_methods" => [
        "excluded_payment_types" => [
            ["id" => "ticket"],
            ["id" => "bank_transfer"]
        ],
        "installments" => 1,
        "default_installments" => 1
    ],
    "external_reference" => $txid,
    "statement_descriptor" => "REDENERDS",
    "notification_url" => $siteUrl . "/api/loja/webhook_mercadopago.php",
    "back_urls" => [
        "success" => $siteUrl . "/loja/?txid={$txid}&status=success",
        "failure" => $siteUrl . "/loja/?txid={$txid}&status=failure",
        "pending" => $siteUrl . "/loja/?txid={$txid}&status=pending"
    ],
    "auto_return" => "approved",
    "expires" => true,
    "expiration_date_from" => $expiraFrom,
    "expiration_date_to"   => $expiraTo,
    "metadata" => [
        "txid" => $txid,
        "nick" => $nick,
        "destinatario" => $destinatario,
        "tipo_conta" => $tipoConta,
        "tipo_produto" => $tipoProduto,
        "quantidade" => $quantidade,
        "servidor" => $servidor,
        "item_id" => $itemId,
        "item_nome" => $itemNome,
        "cupom" => $cupomCodigo
    ]
];

$mpRes = mpRequisicao('POST', '/checkout/preferences', $mpAccessToken, $preferencePayload, ["X-Idempotency-Key: {$txid}"], 20);

if ($mpRes['curl_error'] !== '') {
    try { $pdo->prepare("UPDATE pedidos SET status = 'recusado' WHERE txid = :txid AND status = 'pendente' LIMIT 1")->execute([':txid' => $txid]); } catch (Exception $e) {}
    apiResponderJson(["erro" => "Falha ao conectar com o gateway de pagamento: {$mpRes['curl_error']}"], 500);
}

$mpData = $mpRes['data'];
if (!$mpRes['ok'] || !isset($mpData['id'])) {
    try { $pdo->prepare("UPDATE pedidos SET status = 'recusado' WHERE txid = :txid AND status = 'pendente' LIMIT 1")->execute([':txid' => $txid]); } catch (Exception $e) {}
    apiResponderJson(["erro" => mpExtrairErro($mpData, "Falha ao criar preferência de pagamento no Mercado Pago.")], 400);
}

$prefId = (string)$mpData['id'];
$initPoint = (string)($mpData['init_point'] ?? '');

try {
    $pdo->prepare("UPDATE pedidos SET mp_payment_id = :mp_id WHERE txid = :txid LIMIT 1")
        ->execute([':mp_id' => $prefId, ':txid' => $txid]);
} catch (Exception $e) {
    error_log("Erro ao atualizar mp_payment_id de Checkout Pro ({$txid}): " . $e->getMessage());
}

apiResponderJson([
    "success"            => true,
    "txid"               => $txid,
    "preference_id"      => $prefId,
    "init_point"         => $initPoint,
    "nick"               => $nick,
    "tipo_conta"         => $tipoConta,
    "tipo_produto"       => $tipoProduto,
    "quantidade"         => $quantidade,
    "servidor"           => $servidor,
    "vip_nome"           => $itemNome,
    "item_nome"          => $itemNome,
    "valor"              => $valor,
    "valor_original"     => $valorOriginal,
    "desconto_aplicado"  => $descontoAplicado,
    "cupom"              => $cupomCodigo,
    "expira_em"          => date('c', $now + LOJA_EXPIRACAO_CHECKOUT_PRO_SEG)
]);
