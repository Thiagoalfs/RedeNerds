<?php
/**
 * checar_status.php
 * Verifica o status de pagamento do pedido (usado no polling pelo modal).
 * - PIX e Cartão Nacional: janela de 15 minutos.
 * - Checkout Pro Internacional: janela de 2 horas.
 * - Itera por todos os pagamentos da busca no Mercado Pago e realiza transição atômica se algum estiver 'approved'.
 */

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', '0');
error_reporting(E_ALL);

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/config_loja.php";
aplicarCorsLoja();

require_once __DIR__ . "/../rate_limiter.php";
exigirRateLimit('loja_checar_status', 30, 60);

require_once __DIR__ . "/../bootstrap.php";
require_once __DIR__ . "/../auth_api.php";
require_once __DIR__ . "/delivery_helper.php";
verificarAcessoApi();

$txid = trim((string)($_GET['txid'] ?? ''));

if ($txid === '') {
    apiResponderJson(["erro" => "Identificador de transação (txid) não informado."], 400);
}

$pedido = null;

// 1. Busca o pedido no banco de dados local
try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $stmt = $pdo->prepare("
            SELECT *, TIMESTAMPDIFF(SECOND, criado_em, NOW()) as segundos_desde_criacao 
            FROM pedidos 
            WHERE txid = :txid 
            LIMIT 1
        ");
        $stmt->execute([':txid' => $txid]);
        $pedido = $stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log("Erro ao buscar status do pedido: " . $e->getMessage());
}

// Se não encontrou o pedido localmente, tenta auto-recuperar consultando a API do Mercado Pago
if (!$pedido) {
    $mpAccessToken = obterMercadoPagoAccessToken();
    if ($mpAccessToken && isset($pdo) && $pdo instanceof PDO) {
        $results = mpBuscarPagamentoPorRef($mpAccessToken, $txid);

        foreach ($results as $paymentInfo) {
            if (strtolower((string)($paymentInfo['status'] ?? '')) === 'approved') {
                $approvedPaymentId = $paymentInfo['id'] ?? null;
                $inseriuNovo = autoRecuperarPedidoMercadoPago($pdo, $txid, $approvedPaymentId, $paymentInfo);

                try {
                    $stmtFetch = $pdo->prepare("SELECT *, 0 as segundos_desde_criacao FROM pedidos WHERE txid = :txid LIMIT 1");
                    $stmtFetch->execute([':txid' => $txid]);
                    $pedido = $stmtFetch->fetch(PDO::FETCH_ASSOC);

                    if ($pedido) {
                        if ($inseriuNovo) {
                            finalizarPedidoAprovado($pdo, $pedido);
                        }

                        apiResponderJson([
                            "success" => true,
                            "txid" => $txid,
                            "status" => "pago",
                            "aprovado" => true,
                            "pago_em" => date('c'),
                            "nick" => $pedido['nick'],
                            "destinatario" => $pedido['destinatario'] ?? null,
                            "servidor" => $pedido['servidor'],
                            "vip_nome" => $pedido['vip_nome']
                        ]);
                    }
                } catch (Exception $eFetch) {
                    error_log("Erro ao buscar pedido recuperado: " . $eFetch->getMessage());
                }
                break;
            }
        }
    }

    if (!$pedido) {
        apiResponderJson([
            "success" => true,
            "txid" => $txid,
            "status" => "pendente",
            "aprovado" => false
        ]);
    }
}

$statusAtual = strtolower((string)($pedido['status'] ?? 'pendente'));
$metodo = strtolower((string)($pedido['metodo_pagamento'] ?? 'pix'));
$limiteSegundos = ($metodo === 'checkout_pro') ? LOJA_EXPIRACAO_CHECKOUT_PRO_SEG : LOJA_EXPIRACAO_PADRAO_SEG;

// 2. Se já estiver marcado como 'pago' no banco
if ($statusAtual === 'pago') {
    apiResponderJson([
        "success" => true,
        "txid" => $txid,
        "status" => "pago",
        "aprovado" => true,
        "pago_em" => $pedido['pago_em'] ?? date('c'),
        "nick" => $pedido['nick'],
        "destinatario" => $pedido['destinatario'] ?? null,
        "servidor" => $pedido['servidor'],
        "vip_nome" => $pedido['vip_nome']
    ]);
}

// 3. Se estiver marcado como 'cancelado', 'expirado' ou 'recusado'
if (in_array($statusAtual, ['cancelado', 'expirado', 'recusado'], true)) {
    apiResponderJson([
        "success" => true,
        "txid" => $txid,
        "status" => $statusAtual,
        "aprovado" => false,
        "expirado" => ($statusAtual === 'expirado'),
        "mensagem" => ($statusAtual === 'expirado' ? "Tempo limite esgotado para este pagamento." : "Cobrança cancelada ou recusada.")
    ]);
}

// 4. Verificação de expiração por tempo decorrido
$segundosDecorridos = isset($pedido['segundos_desde_criacao']) ? (int)$pedido['segundos_desde_criacao'] : 0;
if ($segundosDecorridos >= $limiteSegundos) {
    try {
        if (isset($pdo) && $pdo instanceof PDO) {
            $upStmt = $pdo->prepare("UPDATE pedidos SET status = 'expirado' WHERE txid = :txid AND status = 'pendente'");
            $upStmt->execute([':txid' => $txid]);
            if ($upStmt->rowCount() > 0 && !empty($pedido['mp_payment_id'])) {
                cancelarPagamentoMercadoPago($pedido['mp_payment_id']);
            }
        }
    } catch (Exception $e) {}

    apiResponderJson([
        "success" => true,
        "txid" => $txid,
        "status" => "expirado",
        "aprovado" => false,
        "expirado" => true,
        "mensagem" => "Tempo limite esgotado para este pagamento."
    ]);
}

// 5. Consulta ao Mercado Pago para pedidos pendentes
$mpAccessToken = obterMercadoPagoAccessToken();

if ($mpAccessToken) {
    $results = mpBuscarPagamentoPorRef($mpAccessToken, $txid);

    if (!empty($results)) {
        $encontrouAprovado = false;
        $approvedPaymentId = null;
        $ultimoStatus = '';

        foreach ($results as $paymentInfo) {
            $st = strtolower((string)($paymentInfo['status'] ?? ''));
            if ($st === 'approved') {
                $encontrouAprovado = true;
                $approvedPaymentId = $paymentInfo['id'] ?? null;
                break;
            }
            if ($ultimoStatus === '') {
                $ultimoStatus = $st;
            }
        }

        if ($encontrouAprovado) {
            $transicaoOcorreu = false;
            try {
                if (isset($pdo) && $pdo instanceof PDO) {
                    $upStmt = $pdo->prepare("
                        UPDATE pedidos 
                        SET status = 'pago', pago_em = NOW(), mp_payment_id = COALESCE(:mp_id, mp_payment_id) 
                        WHERE txid = :txid AND status <> 'pago'
                    ");
                    $upStmt->execute([
                        ':txid' => $txid,
                        ':mp_id' => $approvedPaymentId ? (string)$approvedPaymentId : null
                    ]);
                    $transicaoOcorreu = ($upStmt->rowCount() === 1);
                }
            } catch (Exception $e) {
                error_log("Erro ao atualizar status pago no checar_status: " . $e->getMessage());
            }

            if ($transicaoOcorreu && isset($pdo) && $pdo instanceof PDO) {
                finalizarPedidoAprovado($pdo, $pedido);
            }

            apiResponderJson([
                "success" => true,
                "txid" => $txid,
                "status" => "pago",
                "aprovado" => true,
                "pago_em" => date('c'),
                "nick" => $pedido['nick'],
                "destinatario" => $pedido['destinatario'] ?? null,
                "servidor" => $pedido['servidor'],
                "vip_nome" => $pedido['vip_nome']
            ]);
        } elseif ($metodo !== 'checkout_pro' && in_array($ultimoStatus, ['cancelled', 'rejected'], true)) {
            try {
                if (isset($pdo) && $pdo instanceof PDO) {
                    $upStmt = $pdo->prepare("UPDATE pedidos SET status = 'cancelado' WHERE txid = :txid AND status = 'pendente'");
                    $upStmt->execute([':txid' => $txid]);
                }
            } catch (Exception $e) {}

            apiResponderJson([
                "success" => true,
                "txid" => $txid,
                "status" => "cancelado",
                "aprovado" => false,
                "expirado" => true,
                "mensagem" => "Cobrança cancelada pelo gateway de pagamento."
            ]);
        }
    }
}

// Continua pendente normalmente enquanto o timer estiver correndo
apiResponderJson([
    "success" => true,
    "txid" => $txid,
    "status" => "pendente",
    "aprovado" => false,
    "segundos_restantes" => max(0, $limiteSegundos - $segundosDecorridos)
]);
