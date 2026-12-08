<?php
/**
 * audit_fixes_test.php
 * Testes comportamentais reais das correções de auditoria e helpers compartilhados.
 */

declare(strict_types=1);

require_once __DIR__ . "/test_bootstrap.php";
require_once __DIR__ . "/../api/loja/delivery_helper.php";

echo "==> Executando testes das correções de auditoria...\n";

// 1. Teste de retentarEntregasPendentes
$pdo = criarBancoTestes();
TestSpy::reset();

$pdo->prepare("
    INSERT INTO pedidos (txid, nick, servidor, vip_id, vip_nome, valor, status, entregue)
    VALUES (:txid, :nick, :servidor, :vip_id, :vip_nome, :valor, :status, :entregue)
")->execute([
    ':txid'     => 'NERD-RETRY-01',
    ':nick'     => 'PlayerRetry',
    ':servidor' => 'Survival',
    ':vip_id'   => 1,
    ':vip_nome' => 'VIP Ouro',
    ':valor'    => 30.00,
    ':status'   => 'pago',
    ':entregue' => 0
]);

$resultados = retentarEntregasPendentes($pdo, 10);
assert(($resultados['NERD-RETRY-01'] ?? false) === true, "Falha: pedido pago não entregue deveria ser retentado com sucesso");
echo "  [PASS] retentarEntregasPendentes retenta pedidos pagos com entregue = 0.\n";

// 3. Helpers de loja / Mercado Pago: timezone, formatarDescricaoCheckout, isServidorGlobal, mpExtrairErro
assert(date_default_timezone_get() === 'America/Sao_Paulo', "Falha: timezone deve ser America/Sao_Paulo");
assert(formatarDescricaoCheckout('vip', 'VIP Ouro', 'Survival', 'Steve', 3) === 'Rede Nerd - VIP Ouro (Survival) - Jogador: Steve', "Falha: formato VIP na descrição");
assert(formatarDescricaoCheckout('chave', 'Chave Mítica', 'Rankup', 'Alex', 3) === 'Rede Nerd - 3x Chave Mítica (Rankup) - Jogador: Alex', "Falha: formato Chave na descrição");

foreach (['todos', 'Global', 'REDE', 'Todos os Servidores'] as $srvGlobal) {
    assert(isServidorGlobal($srvGlobal) === true, "Falha: '{$srvGlobal}' deve ser servidor global");
}
assert(isServidorGlobal('Survival') === false, "Falha: 'Survival' não é servidor global");

assert(mpExtrairErro(['message' => 'Invalid card', 'cause' => [['description' => 'bad cvv']]], 'Fallback') === 'Invalid card (bad cvv)', "Falha: mpExtrairErro com cause");
assert(mpExtrairErro(['error' => 'unauthorized'], 'Fallback') === 'unauthorized', "Falha: mpExtrairErro com error");
assert(mpExtrairErro(null, 'Fallback') === 'Fallback', "Falha: mpExtrairErro com null deve usar fallback");
echo "  [PASS] Helpers de checkout, servidor global e mpExtrairErro() validados.\n";

// 5. Integração de prepararCheckoutLoja() (VIP, Chave, Cupom válido/expirado/servidor/NULL)
$pdoLoja = new PDO('sqlite::memory:');
$pdoLoja->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdoLoja->exec("CREATE TABLE servidores (id INTEGER PRIMARY KEY, servername TEXT, nome TEXT, enabled INTEGER)");
$pdoLoja->exec("CREATE TABLE vips (id INTEGER PRIMARY KEY, nome TEXT, preco REAL, servidor_id INTEGER, ativo INTEGER)");
$pdoLoja->exec("CREATE TABLE chaves (id INTEGER PRIMARY KEY, nome TEXT, preco REAL, servidor_id INTEGER, ativo INTEGER, permite_multiplo INTEGER NOT NULL DEFAULT 1)");
$pdoLoja->exec("CREATE TABLE cupons (id INTEGER PRIMARY KEY, codigo TEXT, porcentagem_desconto REAL, servidor_id INTEGER, ativo INTEGER, expira_em TEXT)");
$pdoLoja->exec("INSERT INTO servidores VALUES (1, 'AeroCity', 'aerocity', 1), (2, 'Pixel', 'pixel', 1)");
$pdoLoja->exec("INSERT INTO vips VALUES (10, 'VIP Ouro', 50.00, 1, 1)");
$pdoLoja->exec("INSERT INTO chaves (id, nome, preco, servidor_id, ativo, permite_multiplo) VALUES (20, 'Chave Mitica', 10.00, 1, 1, 1)");
$pdoLoja->exec("INSERT INTO cupons VALUES (1, 'AERO10', 10, 1, 1, '2099-12-31 23:59:59'), (2, 'EXPIRADO', 20, NULL, 1, '2020-01-01 00:00:00'), (3, 'SO_PIXEL', 15, 2, 1, '2099-12-31 23:59:59'), (4, 'GLOBAL5', 5, NULL, 1, '2099-12-31 23:59:59')");

$okVip = prepararCheckoutLoja($pdoLoja, ['nick' => 'Steve_123', 'servidor' => 'AeroCity', 'tipo_produto' => 'vip', 'vip_id' => 10, 'quantidade' => 5, 'cupom' => 'aero10']);
assert($okVip['ok'] === true && $okVip['quantidade'] === 1 && $okVip['valor_original'] === 50.0 && $okVip['desconto_aplicado'] === 5.0 && $okVip['valor'] === 45.0, "Falha: cálculo de VIP + cupom");

$okGlobal = prepararCheckoutLoja($pdoLoja, ['nick' => 'Steve_123', 'servidor' => 'AeroCity', 'tipo_produto' => 'vip', 'vip_id' => 10, 'cupom' => 'GLOBAL5']);
assert($okGlobal['ok'] === true && $okGlobal['valor'] === 47.5, "Falha: cupom com servidor_id NULL deve funcionar em qualquer servidor");

$okChave = prepararCheckoutLoja($pdoLoja, ['nick' => 'Alex_99', 'servidor' => 'aerocity', 'tipo_produto' => 'chave', 'chave_id' => 20, 'quantidade' => 3]);
assert($okChave['ok'] === true && $okChave['quantidade'] === 3 && $okChave['valor'] === 30.0, "Falha: cálculo de Chave x3");

$errExp = prepararCheckoutLoja($pdoLoja, ['nick' => 'Steve_123', 'servidor' => 'AeroCity', 'tipo_produto' => 'vip', 'vip_id' => 10, 'cupom' => 'EXPIRADO']);
assert($errExp['ok'] === false && $errExp['status'] === 400, "Falha: cupom expirado deve retornar 400");

$errSrv = prepararCheckoutLoja($pdoLoja, ['nick' => 'Steve_123', 'servidor' => 'AeroCity', 'tipo_produto' => 'vip', 'vip_id' => 10, 'cupom' => 'SO_PIXEL']);
assert($errSrv['ok'] === false && $errSrv['status'] === 400, "Falha: cupom de outro servidor deve retornar 400");
echo "  [PASS] prepararCheckoutLoja() (VIP, Chave, Cupons global/servidor/expirado) validado.\n";

echo "✔ Todos os testes de correções de auditoria passaram com sucesso!\n";
