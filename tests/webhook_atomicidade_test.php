<?php
/**
 * webhook_atomicidade_test.php
 * Testes unitários para a transição atômica no webhook e checar_status contra concorrência/duplicações.
 */

declare(strict_types=1);

require_once __DIR__ . "/test_bootstrap.php";
require_once __DIR__ . "/../api/loja/delivery_helper.php";

$pdo = criarBancoTestes();
TestSpy::reset();

echo "==> Executando testes de Transição Atômica (Webhook & Checar Status)...\n";

$txid = 'NERD-TEST-WEBHOOK-01';
$pdo->prepare("
    INSERT INTO pedidos (txid, nick, servidor, vip_id, vip_nome, cupom_codigo, valor, status, cupom_computado)
    VALUES (:txid, :nick, :servidor, :vip_id, :vip_nome, :cupom_codigo, :valor, :status, :cupom_computado)
")->execute([
    ':txid'            => $txid,
    ':nick'            => 'Alex',
    ':servidor'        => 'Survival',
    ':vip_id'          => 1,
    ':vip_nome'        => 'VIP Ouro',
    ':cupom_codigo'    => 'PROMO10',
    ':valor'           => 45.00,
    ':status'          => 'pendente',
    ':cupom_computado' => 0
]);

// Simulação de 2 workers concorrentes executando a query atômica do webhook
function simularWorkerWebhook(PDO $pdo, string $txid, string $mpPaymentId): bool {
    $up = $pdo->prepare("
        UPDATE pedidos 
        SET status = 'pago', pago_em = NOW(), mp_payment_id = :mp_id 
        WHERE txid = :txid AND status <> 'pago'
    ");
    $up->execute([
        ':txid' => $txid,
        ':mp_id' => $mpPaymentId
    ]);
    $transicaoOcorreu = ($up->rowCount() === 1);

    if ($transicaoOcorreu) {
        $stmt = $pdo->prepare("SELECT * FROM pedidos WHERE txid = :txid LIMIT 1");
        $stmt->execute([':txid' => $txid]);
        $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($pedido) {
            finalizarPedidoAprovado($pdo, $pedido);
        }
        return true;
    }

    return false;
}

// Worker 1 processa
$res1 = simularWorkerWebhook($pdo, $txid, 'MP-99887766');
assert($res1 === true, "Falha: Worker 1 deveria ter realizado a transição atômica");
assert(count(TestSpy::$entregasVip) === 1, "Falha: deve haver exatamente 1 entrega de VIP");
assert(count(TestSpy::$discordNotificacoes) === 1, "Falha: deve haver exatamente 1 notificação no Discord");
assert($pdo->pedidos[$txid]['mp_payment_id'] === 'MP-99887766', "Falha: mp_payment_id deve ser gravado");
echo "  [PASS] Worker 1 realizou a transição, gravou mp_payment_id e disparou entrega e notificação.\n";

// Worker 2 tenta processar a mesma notificação duplicada/concorrente
$res2 = simularWorkerWebhook($pdo, $txid, 'MP-99887766');
assert($res2 === false, "Falha: Worker 2 não deve realizar a transição (rowCount === 0)");
assert(count(TestSpy::$entregasVip) === 1, "Falha: Worker 2 não pode disparar entrega duplicada");
assert(count(TestSpy::$discordNotificacoes) === 1, "Falha: Worker 2 não pode disparar notificação duplicada");
echo "  [PASS] Worker 2 ignorou a transição duplicada sem gerar efeitos colaterais.\n";

// Simula corrida no checkout de cartão quando o webhook já marcou o pedido como 'pago'
$upCartao = $pdo->prepare("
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
$upCartao->execute([
    ':mp_id' => 'MP-99887766',
    ':valor_total' => 45.00,
    ':status_detail' => 'accredited',
    ':card_six' => '123456',
    ':card_four' => '7890',
    ':pago_em' => date('Y-m-d H:i:s'),
    ':txid' => $txid,
]);
assert($upCartao->rowCount() === 0, "Falha: UPDATE atômico do cartão deve retornar rowCount() === 0 quando webhook já aprovou");
if ($upCartao->rowCount() === 1) {
    finalizarPedidoAprovado($pdo, $pdo->pedidos[$txid]);
}
assert(count(TestSpy::$entregasVip) === 1, "Falha: checkout de cartão não pode disparar segunda entrega após webhook");
echo "  [PASS] Checkout de cartão com pedido já pago retorna rowCount === 0 e não reentrega.\n";

echo "✔ Todos os testes de transição atômica passaram com sucesso!\n\n";
