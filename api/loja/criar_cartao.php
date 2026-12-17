<?php
/**
 * criar_cartao.php
 * Cria a cobrança de Cartão de Crédito via API do Mercado Pago e registra o pedido no banco de dados.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/config_loja.php";
aplicarCorsLoja();

require_once __DIR__ . "/../rate_limiter.php";
exigirRateLimit('loja_criar_cartao', 5, 60);

require_once __DIR__ . "/../bootstrap.php";
apiTratarPreflight();

require_once __DIR__ . "/../auth_api.php";
require_once __DIR__ . "/delivery_helper.php";
require_once __DIR__ . "/../ip_helper.php";
verificarAcessoApi();

$data = apiLerInputJson();
$cpfLimpo = preg_replace('/\D/', '', trim((string)($data['cpf'] ?? '')));

// 1. VALIDAÇÃO DE DADOS DO CARTÃO
$token = trim((string)($data['token'] ?? ''));
$installments = (int)($data['installments'] ?? 1);
$paymentMethodId = strtolower(trim((string)($data['payment_method_id'] ?? '')));
$issuerId = trim((string)($data['issuer_id'] ?? ''));
$deviceId = trim((string)($data['device_id'] ?? ''));
$cardholderName = trim((string)($data['cardholder_name'] ?? ''));
$email = trim((string)($data['email'] ?? ''));

if ($token === '') {
    apiResponderJson(["erro" => "Não foi possível validar os dados do cartão. Verifique o número, validade e código de segurança."], 400);
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    apiResponderJson(["erro" => "Informe um e-mail válido para receber o comprovante da compra."], 400);
}
if (strlen($cpfLimpo) !== 11) {
    apiResponderJson(["erro" => "Informe um CPF válido (11 dígitos)."], 400);
}
if (strlen($cardholderName) < 3) {
    apiResponderJson(["erro" => "Informe o nome completo do titular impresso no cartão."], 400);
}

$partesNome = preg_split('/\s+/', $cardholderName);
$firstName = array_shift($partesNome);
$lastName = !empty($partesNome) ? implode(' ', $partesNome) : $firstName;

// 2. REVALIDAÇÃO DO PREÇO REAL NO BANCO DE DADOS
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
$valorReal = $checkout['valor'];
$cupomCodigo = $checkout['cupom_codigo'];

function mapearStatusDetailMercadoPago(string $statusDetail): string {
    $mensagens = [
        'cc_rejected_bad_filled_security_code' => 'O código de segurança (CVV) informado está incorreto.',
        'cc_rejected_bad_filled_date'          => 'A data de validade informada está incorreta ou o cartão está vencido.',
        'cc_rejected_bad_filled_other'         => 'Verifique os dados do cartão e tente novamente.',
        'cc_rejected_insufficient_amount'      => 'Saldo ou limite insuficiente no cartão.',
        'cc_rejected_call_for_authorize'       => 'O banco emissor bloqueou a compra. Ligue para seu banco para autorizar.',
        'cc_rejected_card_disabled'            => 'O cartão está bloqueado ou desativado. Entre em contato com seu banco.',
        'cc_rejected_high_risk'                => 'Pagamento recusado pela análise de segurança. Recomendamos pagar via PIX.',
        'cc_rejected_duplicated_payment'       => 'Já existe uma transação idêntica em andamento. Aguarde alguns instantes.',
        'cc_rejected_blacklist'                => 'Não foi possível processar o pagamento com este cartão.',
        'cc_rejected_max_attempts'             => 'Você atingiu o limite de tentativas. Tente novamente mais tarde ou use o PIX.'
    ];

    return $mensagens[$statusDetail] ?? 'Pagamento recusado pela operadora do cartão. Verifique os dados ou utilize o PIX.';
}

$txid = "VIP-CARD-" . strtoupper(bin2hex(random_bytes(6)));

$mpAccessToken = obterMercadoPagoAccessToken();
if (!$mpAccessToken) {
    responder503ServicoIndisponivel("MERCADO_PAGO_ACCESS_TOKEN ausente ou inválido no criar_cartao.");
}

$siteUrl = obterSiteUrl();
$paisIp = obterPaisIp();

$mpId = null;
$mpStatus = 'rejected';
$mpStatusDetail = 'cc_rejected_other';
$totalPagoComJuros = $valorReal;
$cardFirstSix = null;
$cardLastFour = null;

// Registra o pedido localmente antes de cobrar o cartão para evitar cobrança sem registro
$dbVipId = ($tipoProduto === 'vip') ? $itemId : null;
$dbChaveId = ($tipoProduto === 'chave') ? $itemId : null;
$novoPedidoId = 0;

try {
    $stmtPre = $pdo->prepare("
        INSERT INTO pedidos (
            txid, mp_payment_id, nick, destinatario, payer_email, payer_cpf, pais_ip, tipo_conta, servidor, servidor_id,
            tipo_produto, quantidade, chave_id, vip_id, vip_nome, cupom_codigo, valor, valor_original, desconto_aplicado, 
            valor_total, status, status_detail, metodo_pagamento, 
            parcelas, card_first_six_digits, card_last_four_digits, card_payment_method_id, cupom_computado, criado_em, pago_em
        ) VALUES (
            :txid, NULL, :nick, :destinatario, :email, :cpf, :pais_ip, :tipo_conta, :servidor, :servidor_id,
            :tipo_produto, :quantidade, :chave_id, :vip_id, :vip_nome, :cupom_codigo, :valor, :valor_original, :desconto_aplicado, 
            :valor_total, 'pendente', 'pending_gateway', 'cartao',
            :parcelas, NULL, NULL, :method_id, 0, NOW(), NULL
        )
    ");
    $stmtPre->execute([
        ':txid' => $txid,
        ':nick' => $nick,
        ':destinatario' => $destinatario,
        ':email' => $email,
        ':cpf' => $cpfLimpo,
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
        ':valor' => $valorReal,
        ':valor_original' => $valorOriginal,
        ':desconto_aplicado' => $descontoAplicado,
        ':valor_total' => $totalPagoComJuros,
        ':parcelas' => $installments,
        ':method_id' => $paymentMethodId
    ]);
    $novoPedidoId = (int)$pdo->lastInsertId();
} catch (Exception $e) {
    error_log("Erro crítico ao registrar pedido de cartão antes do gateway: " . $e->getMessage());
    apiResponderJson(["erro" => "Não foi possível registrar o pedido no banco de dados. Tente novamente."], 500);
}

$mpPayload = [
    "transaction_amount" => (float)$valorReal,
    "token" => $token,
    "description" => formatarDescricaoCheckout($tipoProduto, $itemNome, $servidor, $nick, $quantidade),
    "installments" => (int)$installments,
    "payment_method_id" => $paymentMethodId,
    "payer" => [
        "email" => $email,
        "first_name" => $firstName,
        "last_name" => $lastName,
        "identification" => [
            "type" => "CPF",
            "number" => $cpfLimpo
        ]
    ],
    "notification_url" => $siteUrl . "/api/loja/webhook_mercadopago.php",
    "external_reference" => $txid,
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
        "cupom" => $cupomCodigo,
        "metodo_pagamento" => "cartao"
    ]
];

if ($issuerId !== '') {
    $mpPayload["issuer_id"] = $issuerId;
}

$extraHeaders = ["X-Idempotency-Key: {$txid}"];
if ($deviceId !== '') {
    $extraHeaders[] = "X-Meli-Session-Id: {$deviceId}";
}

$mpRes = mpRequisicao('POST', '/v1/payments', $mpAccessToken, $mpPayload, $extraHeaders, 20);

if ($mpRes['curl_error'] !== '') {
    try { $pdo->prepare("UPDATE pedidos SET status = 'recusado', status_detail = 'gateway_timeout' WHERE txid = :txid AND status = 'pendente' LIMIT 1")->execute([':txid' => $txid]); } catch (Exception $e) {}
    apiResponderJson(["erro" => "Falha ao conectar com o gateway de pagamento: {$mpRes['curl_error']}"], 500);
}

$mpData = $mpRes['data'];
if (!$mpRes['ok'] || !isset($mpData['id'])) {
    try { $pdo->prepare("UPDATE pedidos SET status = 'recusado', status_detail = 'gateway_error' WHERE txid = :txid AND status = 'pendente' LIMIT 1")->execute([':txid' => $txid]); } catch (Exception $e) {}
    apiResponderJson(["erro" => mpExtrairErro($mpData, "Erro ao processar pagamento com cartão.")], 400);
}

$mpId = (string)$mpData['id'];
$mpStatus = strtolower((string)($mpData['status'] ?? 'rejected'));
$mpStatusDetail = strtolower((string)($mpData['status_detail'] ?? ''));

if (isset($mpData['transaction_details']['total_paid_amount'])) {
    $totalPagoComJuros = (float)$mpData['transaction_details']['total_paid_amount'];
}

if (isset($mpData['card']) && is_array($mpData['card'])) {
    $cardFirstSix = $mpData['card']['first_six_digits'] ?? null;
    $cardLastFour = $mpData['card']['last_four_digits'] ?? null;
}

// 3. ATUALIZAÇÃO DO PEDIDO NO BANCO DE DADOS
$statusBd = ($mpStatus === 'approved') ? 'pago' : (($mpStatus === 'in_process') ? 'pendente' : 'recusado');
$pagoEm = ($statusBd === 'pago') ? date('Y-m-d H:i:s') : null;
$transicaoOcorreu = false;

try {
    if ($statusBd === 'pago') {
        $stmt = $pdo->prepare("
            UPDATE pedidos
            SET mp_payment_id = :mp_id,
                valor_total = :valor_total,
                status = 'pago',
                status_detail = :status_detail,
                card_first_six_digits = :card_six,
                card_last_four_digits = :card_four,
                pago_em = :pago_em
            WHERE txid = :txid AND status <> 'pago'
            LIMIT 1
        ");
        $stmt->execute([
            ':mp_id' => $mpId,
            ':valor_total' => $totalPagoComJuros,
            ':status_detail' => $mpStatusDetail,
            ':card_six' => $cardFirstSix,
            ':card_four' => $cardLastFour,
            ':pago_em' => $pagoEm,
            ':txid' => $txid
        ]);
        $transicaoOcorreu = ($stmt->rowCount() === 1);

        if (!$transicaoOcorreu) {
            // Webhook já venceu a corrida: persiste apenas metadados do cartão sem reentregar
            $stmtMeta = $pdo->prepare("
                UPDATE pedidos
                SET mp_payment_id = COALESCE(mp_payment_id, :mp_id),
                    valor_total = :valor_total,
                    status_detail = :status_detail,
                    card_first_six_digits = :card_six,
                    card_last_four_digits = :card_four
                WHERE txid = :txid
                LIMIT 1
            ");
            $stmtMeta->execute([
                ':mp_id' => $mpId,
                ':valor_total' => $totalPagoComJuros,
                ':status_detail' => $mpStatusDetail,
                ':card_six' => $cardFirstSix,
                ':card_four' => $cardLastFour,
                ':txid' => $txid
            ]);
        }
    } else {
        $stmt = $pdo->prepare("
            UPDATE pedidos
            SET mp_payment_id = :mp_id,
                valor_total = :valor_total,
                status = :status,
                status_detail = :status_detail,
                card_first_six_digits = :card_six,
                card_last_four_digits = :card_four,
                pago_em = :pago_em
            WHERE txid = :txid AND status <> 'pago'
            LIMIT 1
        ");
        $stmt->execute([
            ':mp_id' => $mpId,
            ':valor_total' => $totalPagoComJuros,
            ':status' => $statusBd,
            ':status_detail' => $mpStatusDetail,
            ':card_six' => $cardFirstSix,
            ':card_last_four' => $cardLastFour,
            ':pago_em' => $pagoEm,
            ':txid' => $txid
        ]);
    }
} catch (Exception $e) {
    error_log("Erro crítico ao atualizar pedido de cartão no BD: " . $e->getMessage());
    if ($statusBd === 'pago' && is_array($mpData)) {
        autoRecuperarPedidoMercadoPago($pdo, $txid, $mpId, $mpData);
    }
}

// 4. SE APROVADO IMEDIATAMENTE: EXECUTA PIPELINE ÚNICO PÓS-PAGAMENTO
if ($statusBd === 'pago' && $transicaoOcorreu) {
    finalizarPedidoAprovado($pdo, [
        'id'                => $novoPedidoId ?: $txid,
        'txid'              => $txid,
        'nick'              => $nick,
        'destinatario'      => $destinatario,
        'servidor'          => $servidor,
        'servidor_id'       => $servidorId,
        'tipo_produto'      => $tipoProduto,
        'quantidade'        => $quantidade,
        'chave_id'          => $dbChaveId,
        'vip_id'            => $dbVipId,
        'vip_nome'          => $itemNome,
        'valor'             => $valorReal,
        'valor_total'       => $totalPagoComJuros,
        'parcelas'          => $installments,
        'metodo_pagamento'  => 'cartao',
        'cupom_codigo'      => $cupomCodigo,
        'desconto_aplicado' => $descontoAplicado,
    ]);
}

// 5. RESPOSTA FINAL AO CLIENTE
$basePayload = [
    "success" => true,
    "status" => $mpStatus,
    "txid" => $txid,
    "mp_id" => $mpId,
    "nick" => $nick,
    "destinatario" => $destinatario,
    "tipo_produto" => $tipoProduto,
    "quantidade" => $quantidade,
    "servidor" => $servidor,
    "vip_nome" => $itemNome,
    "item_nome" => $itemNome,
    "valor" => $valorReal,
    "valor_original" => $valorOriginal,
    "desconto_aplicado" => $descontoAplicado,
    "cupom" => $cupomCodigo,
];

if ($mpStatus === 'approved') {
    apiResponderJson($basePayload + [
        "valor_total" => $totalPagoComJuros,
        "parcelas" => $installments,
        "mensagem" => "Pagamento aprovado com sucesso! Seus itens foram liberados no servidor."
    ]);
} elseif ($mpStatus === 'in_process') {
    apiResponderJson($basePayload + [
        "mensagem" => "Pagamento em análise de segurança. Seus itens serão liberados automaticamente assim que o Mercado Pago aprovar."
    ]);
} else {
    apiResponderJson([
        "success" => false,
        "status" => "rejected",
        "status_detail" => $mpStatusDetail,
        "erro" => mapearStatusDetailMercadoPago($mpStatusDetail)
    ], 400);
}
