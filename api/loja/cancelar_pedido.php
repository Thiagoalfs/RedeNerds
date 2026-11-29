<?php
/**
 * cancelar_pedido.php
 * Invalida e marca um pedido como 'cancelado' ou 'expirado' no banco de dados.
 */

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', '0');
error_reporting(E_ALL);

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/config_loja.php";
aplicarCorsLoja();

require_once __DIR__ . "/../rate_limiter.php";
exigirRateLimit('loja_cancelar_pedido', 10, 60);

require_once __DIR__ . "/../bootstrap.php";
apiTratarPreflight();

require_once __DIR__ . "/../auth_api.php";
verificarAcessoApi();

$data = apiLerInputJson();
$txid = trim((string)($data['txid'] ?? ($_GET['txid'] ?? '')));
$statusAlvo = strtolower(trim((string)($data['status'] ?? ($_GET['status'] ?? 'cancelado'))));

if (!in_array($statusAlvo, ['cancelado', 'expirado'], true)) {
    $statusAlvo = 'cancelado';
}

if ($txid === '') {
    apiResponderJson(["erro" => "txid não informado."], 400);
}

$atualizado = false;

try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $stmtBusca = $pdo->prepare("SELECT id, status, mp_payment_id FROM pedidos WHERE txid = :txid LIMIT 1");
        $stmtBusca->execute([':txid' => $txid]);
        $ped = $stmtBusca->fetch(PDO::FETCH_ASSOC);

        if ($ped && strtolower((string)$ped['status']) === 'pendente') {
            $stmt = $pdo->prepare("
                UPDATE pedidos 
                SET status = :novoStatus
                WHERE txid = :txid AND status = 'pendente'
            ");
            $stmt->execute([
                ':novoStatus' => $statusAlvo,
                ':txid' => $txid
            ]);
            $atualizado = ($stmt->rowCount() > 0);

            if (!empty($ped['mp_payment_id'])) {
                cancelarPagamentoMercadoPago($ped['mp_payment_id']);
            }
        }
    }
} catch (Exception $e) {
    error_log("Erro ao cancelar pedido {$txid}: " . $e->getMessage());
}

apiResponderJson([
    "success" => true,
    "txid" => $txid,
    "status" => $statusAlvo,
    "atualizado" => $atualizado,
    "mensagem" => $atualizado ? "Pedido cancelado com sucesso." : "Pedido não localizado ou já finalizado."
]);
