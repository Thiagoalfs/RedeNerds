<?php
/**
 * webhook_mercadopago.php
 * Endpoint de recebimento de notificações IPN/Webhook do Mercado Pago.
 * Implementa transição atômica e idempotente para evitar duplicações de entrega/notificações.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/../bootstrap.php";
require_once __DIR__ . "/config_loja.php";
require_once __DIR__ . "/delivery_helper.php";

$bodyData = apiLerInputJson();

$paymentId = $_GET['data_id'] 
    ?? ($_GET['data']['id'] 
    ?? ($_GET['id'] 
    ?? ($bodyData['data']['id'] 
    ?? ($bodyData['id'] ?? null))));

$type = $_GET['type'] ?? ($bodyData['type'] ?? ($bodyData['action'] ?? 'payment'));

if (!$paymentId || (strpos((string)$type, 'payment') === false)) {
    apiResponderJson(["status" => "ignored"]);
}

// Validação de Assinatura Criptográfica (x-signature / x-request-id)
$webhookSecret = defined('MERCADO_PAGO_WEBHOOK_SECRET') ? trim((string)MERCADO_PAGO_WEBHOOK_SECRET) : '';
$headers = function_exists('getallheaders') ? getallheaders() : [];

$xSignature = $_SERVER['HTTP_X_SIGNATURE'] ?? ($headers['x-signature'] ?? ($headers['X-Signature'] ?? ''));
$xRequestId = $_SERVER['HTTP_X_REQUEST_ID'] ?? ($headers['x-request-id'] ?? ($headers['X-Request-Id'] ?? ''));

if ($webhookSecret !== '') {
    if (empty($xSignature)) {
        apiResponderJson(["erro" => "Assinatura do webhook ausente."], 401);
    }

    $parts = explode(',', (string)$xSignature);
    $ts = null;
    $v1 = null;
    foreach ($parts as $part) {
        $kv = explode('=', trim($part), 2);
        if (count($kv) === 2) {
            if ($kv[0] === 'ts') $ts = $kv[1];
            if ($kv[0] === 'v1') $v1 = $kv[1];
        }
    }

    if (!$ts || !$v1) {
        apiResponderJson(["erro" => "Formato de assinatura inválido."], 401);
    }

    $manifest = "id:{$paymentId};request-id:{$xRequestId};ts:{$ts};";
    $computedHash = hash_hmac('sha256', $manifest, $webhookSecret);
    if (!hash_equals($computedHash, $v1)) {
        apiResponderJson(["erro" => "Assinatura do webhook inválida."], 401);
    }
}

$mpAccessToken = obterMercadoPagoAccessToken();
if (!$mpAccessToken) {
    apiResponderJson(["erro" => "MERCADO_PAGO_ACCESS_TOKEN não configurado."]);
}

// Consulta os dados completos do pagamento na API do Mercado Pago
$mpRes = mpRequisicao('GET', '/v1/payments/' . urlencode((string)$paymentId), $mpAccessToken, null, [], 10);
if (!$mpRes['ok'] || !is_array($mpRes['data'])) {
    apiResponderJson(["erro" => "Não foi possível validar o pagamento com o Mercado Pago."]);
}

$paymentInfo = $mpRes['data'];
$status = strtolower((string)($paymentInfo['status'] ?? ''));
$externalRef = trim((string)($paymentInfo['external_reference'] ?? ''));

if ($status === 'approved' && $externalRef !== '') {
    $pdo = apiExigirPdo();

    // 1. Transição atômica de status
    $transicaoOcorreu = false;
    try {
        $up = $pdo->prepare("
            UPDATE pedidos 
            SET status = 'pago', pago_em = NOW(), mp_payment_id = :mp_id 
            WHERE txid = :txid AND status <> 'pago'
        ");
        $up->execute([
            ':txid' => $externalRef,
            ':mp_id' => (string)$paymentId
        ]);
        $transicaoOcorreu = ($up->rowCount() === 1);
    } catch (Exception $e) {
        error_log("Erro na transição atômica do webhook MP: " . $e->getMessage());
    }

    if (!$transicaoOcorreu) {
        $transicaoOcorreu = autoRecuperarPedidoMercadoPago($pdo, $externalRef, $paymentId, $paymentInfo);
    }

    // 2. Dispara efeitos colaterais SOMENTE se esta execução realizou a mudança para 'pago'
    if ($transicaoOcorreu) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM pedidos WHERE txid = :txid LIMIT 1");
            $stmt->execute([':txid' => $externalRef]);
            $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($pedido) {
                finalizarPedidoAprovado($pdo, $pedido);
            }
        } catch (Exception $e) {
            error_log("Erro ao processar pós-pagamento no webhook MP: " . $e->getMessage());
        }
    }
}

apiResponderJson(["status" => "processed"]);
