<?php
/**
 * chaves_loja_test.php
 * Testes comportamentais reais para pacotes de chaves, clamping, preço zero-trust e payload Discord.
 */

declare(strict_types=1);

define('TEST_NO_DELIVERY_STUBS', true);
require_once __DIR__ . '/test_bootstrap.php';
require_once __DIR__ . '/../api/loja/discord_loja_helper.php';

echo "--- TESTES: SISTEMA DE PACOTES DE CHAVES E ZERO-TRUST ---\n";

$pdoLoja = new PDO('sqlite::memory:');
$pdoLoja->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdoLoja->exec("CREATE TABLE servidores (id INTEGER PRIMARY KEY, servername TEXT, nome TEXT, themecolor TEXT, enabled INTEGER)");
$pdoLoja->exec("CREATE TABLE vips (id INTEGER PRIMARY KEY, nome TEXT, preco REAL, servidor_id INTEGER, ativo INTEGER)");
$pdoLoja->exec("CREATE TABLE chaves (id INTEGER PRIMARY KEY, nome TEXT, preco REAL, servidor_id INTEGER, ativo INTEGER, permite_multiplo INTEGER NOT NULL DEFAULT 1)");
$pdoLoja->exec("CREATE TABLE cupons (id INTEGER PRIMARY KEY, codigo TEXT, porcentagem_desconto REAL, servidor_id INTEGER, ativo INTEGER, expira_em TEXT)");

$pdoLoja->exec("INSERT INTO servidores VALUES (1, 'Rankup', 'rankup', '#F59E0B', 1)");
$pdoLoja->exec("INSERT INTO vips VALUES (10, 'VIP Ouro', 50.00, 1, 1)");
$pdoLoja->exec("INSERT INTO chaves (id, nome, preco, servidor_id, ativo, permite_multiplo) VALUES (20, 'Chave Mística', 5.00, 1, 1, 1), (21, 'Chave Lendária', 12.50, 1, 1, 1), (22, 'Caixa Única', 25.00, 1, 1, 0)");
$pdoLoja->exec("INSERT INTO cupons VALUES (1, 'CHAVE10', 10, 1, 1, '2099-12-31 23:59:59'), (2, 'CHAVE25', 25, 1, 1, '2099-12-31 23:59:59'), (3, 'FREE100', 100, 1, 1, '2099-12-31 23:59:59')");

// 1. Clamping e sanitização de quantidade via prepararCheckoutLoja()
echo "1. Testando clamping e sanitização de quantidade... ";
foreach ([5, -10, '99'] as $rawQty) {
    $resVip = prepararCheckoutLoja($pdoLoja, [
        'nick' => 'SteveGamer', 'servidor' => 'Rankup', 'tipo_produto' => 'vip', 'vip_id' => 10, 'quantidade' => $rawQty
    ]);
    assert($resVip['ok'] === true && $resVip['quantidade'] === 1, 'VIP deve forçar quantidade=1');
}

$casosChave = [
    [1, 1],
    [5, 5],
    [100, 100],
    [0, 1],
    [-5, 1],
    [999, 100],
    ['hack', 1],
];
foreach ($casosChave as [$inputQty, $esperado]) {
    $resChave = prepararCheckoutLoja($pdoLoja, [
        'nick' => 'SteveGamer', 'servidor' => 'Rankup', 'tipo_produto' => 'chave', 'chave_id' => 20, 'quantidade' => $inputQty
    ]);
    assert($resChave['ok'] === true && $resChave['quantidade'] === $esperado, "Chave qtd={$inputQty} deveria resultar em {$esperado}");
}
echo "OK!\n";

// 2. Cálculo server-side de preço (ignora valor do cliente) e piso R$ 0,01
echo "2. Testando cálculo de valor no servidor com cupom... ";
$r1 = prepararCheckoutLoja($pdoLoja, [
    'nick' => 'SteveGamer', 'servidor' => 'Rankup', 'tipo_produto' => 'chave', 'chave_id' => 20, 'quantidade' => 3, 'valor' => 0.01
]);
assert($r1['ok'] === true && $r1['valor'] === 15.0, '5.00 x 3 = 15.00 (ignora valor enviado pelo cliente)');

$r2 = prepararCheckoutLoja($pdoLoja, [
    'nick' => 'SteveGamer', 'servidor' => 'Rankup', 'tipo_produto' => 'chave', 'chave_id' => 20, 'quantidade' => 4, 'cupom' => 'chave10'
]);
assert($r2['ok'] === true && $r2['desconto_aplicado'] === 2.0 && $r2['valor'] === 18.0, '20.00 - 10% = 18.00');

$r3 = prepararCheckoutLoja($pdoLoja, [
    'nick' => 'SteveGamer', 'servidor' => 'Rankup', 'tipo_produto' => 'chave', 'chave_id' => 21, 'quantidade' => 5, 'cupom' => 'CHAVE25'
]);
assert($r3['ok'] === true && $r3['valor_original'] === 62.5 && $r3['desconto_aplicado'] === 15.63 && $r3['valor'] === 46.87, '62.50 - 25% = 46.87');

$rFloor = prepararCheckoutLoja($pdoLoja, [
    'nick' => 'SteveGamer', 'servidor' => 'Rankup', 'tipo_produto' => 'chave', 'chave_id' => 20, 'quantidade' => 1, 'cupom' => 'FREE100'
]);
assert($rFloor['ok'] === true && $rFloor['valor'] === 0.01, 'Desconto 100% deve respeitar piso mínimo de 0.01');
echo "OK!\n";

// 2b. Respeito à flag permite_multiplo no checkout Zero-Trust
echo "2b. Testando permite_multiplo=1 vs permite_multiplo=0... ";
$rMultiploOk = prepararCheckoutLoja($pdoLoja, [
    'nick' => 'SteveGamer', 'servidor' => 'Rankup', 'tipo_produto' => 'chave', 'chave_id' => 20, 'quantidade' => 5
]);
assert(
    $rMultiploOk['ok'] === true
    && $rMultiploOk['quantidade'] === 5
    && $rMultiploOk['valor_original'] === 25.0
    && $rMultiploOk['valor'] === 25.0,
    'Chave com permite_multiplo=1 deve aceitar quantidade=5 e calcular preco * 5'
);

$rMultiploBloqueado = prepararCheckoutLoja($pdoLoja, [
    'nick' => 'SteveGamer', 'servidor' => 'Rankup', 'tipo_produto' => 'chave', 'chave_id' => 22, 'quantidade' => 5
]);
assert(
    $rMultiploBloqueado['ok'] === true
    && $rMultiploBloqueado['quantidade'] === 1
    && $rMultiploBloqueado['valor_original'] === 25.0
    && $rMultiploBloqueado['valor'] === 25.0,
    'Chave com permite_multiplo=0 deve forcar quantidade=1 e calcular preco * 1 mesmo enviando quantidade=5'
);
echo "OK!\n";

// 3. Payload Discord real via montarPayloadCompraDiscord() + enviarNotificacaoCompraDiscord()
echo "3. Testando payload Discord real para chaves e VIPs... ";
$pedidoChave = [
    'nick' => 'SteveGamer',
    'servidor' => 'Rankup',
    'vip_nome' => 'Chave Mística',
    'tipo_produto' => 'chave',
    'quantidade' => 5,
    'valor' => 22.50,
    'txid' => 'NERD-TEST1234',
    'metodo_pagamento' => 'pix',
    'cupom_codigo' => 'CHAVE10',
    'desconto_aplicado' => 2.50,
];

$payload = montarPayloadCompraDiscord($pdoLoja, $pedidoChave);
$embed = $payload['embeds'][0] ?? [];
assert(strpos($embed['title'] ?? '', 'Chaves') !== false, 'Título Discord de chaves deve conter Chaves');
assert(($embed['color'] ?? 0) === hexdec('F59E0B'), 'Cor do embed deve vir da tabela servidores');

$campoProduto = array_values(array_filter($embed['fields'] ?? [], fn($f) => $f['name'] === '🗝️ Pacote de Chaves'))[0] ?? null;
assert($campoProduto !== null, 'Deve conter campo Pacote de Chaves');
assert($campoProduto['value'] === '**5x Chave Mística**', 'Deve exibir multiplicador real (5x Chave Mística)');

$campoCupom = array_values(array_filter($embed['fields'] ?? [], fn($f) => $f['name'] === '🏷️ Cupom Aplicado'))[0] ?? null;
assert($campoCupom !== null && strpos($campoCupom['value'], 'CHAVE10') !== false, 'Deve incluir cupom aplicado');

$payloadVip = montarPayloadCompraDiscord($pdoLoja, [
    'nick' => 'Alex', 'servidor' => 'Rankup', 'vip_nome' => 'VIP Ouro', 'tipo_produto' => 'vip', 'quantidade' => 1, 'valor' => 50.00, 'txid' => 'NERD-VIP-1'
]);
assert(strpos($payloadVip['embeds'][0]['title'] ?? '', 'Compra Aprovada') !== false, 'Título Discord de VIP deve indicar Compra Aprovada');
$fieldsVip = array_column($payloadVip['embeds'][0]['fields'] ?? [], 'value', 'name');
assert(($fieldsVip['🎁 Presente'] ?? '') === 'Não', 'Compra normal deve marcar Presente = Não');
assert(($fieldsVip['🎯 Destinatário'] ?? '') === '**`Alex`**', 'Compra normal deve apontar Destinatário para o próprio comprador');

$payloadPresente = montarPayloadCompraDiscord($pdoLoja, [
    'nick' => 'Alex', 'destinatario' => 'Presenteado', 'servidor' => 'Rankup', 'vip_nome' => 'VIP Ouro', 'tipo_produto' => 'vip', 'quantidade' => 1, 'valor' => 50.00, 'txid' => 'NERD-VIP-2'
]);
$fieldsPresente = array_column($payloadPresente['embeds'][0]['fields'] ?? [], 'value', 'name');
assert(($fieldsPresente['🎁 Presente'] ?? '') === 'Sim', 'Compra com destinatario deve marcar Presente = Sim');
assert(($fieldsPresente['🎯 Destinatário'] ?? '') === '**`Presenteado`**', 'Compra como presente deve exibir quem vai receber');
assert(enviarNotificacaoCompraDiscord($pdoLoja, $pedidoChave) === false, 'Sem DISCORD_WEBHOOKS configurado deve retornar false sem falhar');
echo "OK!\n";

echo "\n✨ Todos os testes do sistema de chaves passaram com sucesso!\n";
