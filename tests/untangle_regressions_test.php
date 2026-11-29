<?php
/**
 * untangle_regressions_test.php
 * Testes de regressão de alta precisão para os bugs corrigidos nas Fases 1-5:
 * - Bug #1: entrega de presente para `destinatario` via finalizarPedidoAprovado() / criar_cartao.php
 * - Bug #2: Modo 2 (subir/descer) de cargo_reordenar.php com $alterados e sem warnings
 * - Consistência cupom/checkout: prepararCheckoutLoja($pdo, ..., false) usado por validar_cupom.php
 */

declare(strict_types=1);

define('TEST_NO_DELIVERY_STUBS', true);
require_once __DIR__ . '/test_bootstrap.php';

// Espião de transporte para capturar exatamente o payload enviado por enviarEntregaVip()
$capturedDeliveries = [];
function executarPostEntrega(string $url, string $token, array $payload): array {
    global $capturedDeliveries;
    $capturedDeliveries[] = ['url' => $url, 'token' => $token, 'payload' => $payload];
    return ['success' => true, 'http_code' => 200, 'response' => 'ok', 'error' => null];
}

require_once __DIR__ . '/../api/loja/delivery_helper.php';

echo "==> Executando testes de regressão (Bug #1, Bug #2, Cupom/Checkout)...\n";

// -------------------------------------------------------------------------
// 1. Bug #1: Entrega de presente (destinatario) em finalizarPedidoAprovado() e criar_cartao.php
// -------------------------------------------------------------------------
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE servidores (id INTEGER PRIMARY KEY, servername TEXT, nome TEXT, enabled INTEGER)");
$pdo->exec("CREATE TABLE vips (id INTEGER PRIMARY KEY, nome TEXT, packageId TEXT, preco REAL, servidor_id INTEGER, servidor TEXT, ativo INTEGER)");
$pdo->exec("CREATE TABLE cupons (id INTEGER PRIMARY KEY, codigo TEXT, porcentagem_desconto REAL, servidor_id INTEGER, ativo INTEGER, expira_em TEXT, usos_total INTEGER)");
$pdo->exec("CREATE TABLE pedidos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    txid TEXT UNIQUE,
    nick TEXT,
    destinatario TEXT,
    servidor TEXT,
    tipo_produto TEXT,
    quantidade INTEGER,
    vip_id INTEGER,
    chave_id INTEGER,
    vip_nome TEXT,
    cupom_codigo TEXT,
    valor REAL,
    status TEXT,
    cupom_computado INTEGER DEFAULT 0,
    entregue INTEGER DEFAULT 0
)");

$pdo->exec("INSERT INTO servidores VALUES (1, 'Survival', 'survival', 1), (2, 'Pixel', 'pixel', 1)");
$pdo->exec("INSERT INTO vips VALUES (10, 'VIP Ouro', 'vip_ouro', 50.00, 1, 'Survival', 1)");
$pdo->exec("INSERT INTO cupons VALUES (1, 'PROMO10', 10, 1, 1, '2099-12-31 23:59:59', 0), (2, 'SO_PIXEL', 15, 2, 1, '2099-12-31 23:59:59', 0), (3, 'GLOBAL5', 5, NULL, 1, '2099-12-31 23:59:59', 0)");

// Simula pedido aprovado no cartão com presente
$pdo->prepare("
    INSERT INTO pedidos (txid, nick, destinatario, servidor, tipo_produto, quantidade, vip_id, vip_nome, cupom_codigo, valor, status, cupom_computado, entregue)
    VALUES ('VIP-CARD-GIFT01', 'Comprador', 'Presenteado', 'Survival', 'vip', 1, 10, 'VIP Ouro', 'PROMO10', 45.00, 'pago', 0, 0)
")->execute();

$capturedDeliveries = [];
finalizarPedidoAprovado($pdo, [
    'id'                => 1,
    'txid'              => 'VIP-CARD-GIFT01',
    'nick'              => 'Comprador',
    'destinatario'      => 'Presenteado',
    'servidor'          => 'Survival',
    'tipo_produto'      => 'vip',
    'quantidade'        => 1,
    'vip_id'            => 10,
    'vip_nome'          => 'VIP Ouro',
    'valor'             => 45.00,
    'metodo_pagamento'  => 'cartao',
    'cupom_codigo'      => 'PROMO10',
    'desconto_aplicado' => 5.00,
]);

assert(count($capturedDeliveries) === 1, 'Deve enviar exatamente 1 entrega');
assert($capturedDeliveries[0]['payload']['player'] === 'Presenteado', 'Presente deve ser entregue para destinatario, não para o comprador');
assert($capturedDeliveries[0]['payload']['packageId'] === 'vip_ouro', 'packageId deve ser resolvido da tabela vips');
assert($capturedDeliveries[0]['payload']['server'] === 'survival', 'server slug deve ser resolvido da tabela servidores');
assert((int)$pdo->query("SELECT entregue FROM pedidos WHERE txid = 'VIP-CARD-GIFT01'")->fetchColumn() === 1, 'Pedido deve ser marcado entregue=1');
assert((int)$pdo->query("SELECT usos_total FROM cupons WHERE codigo = 'PROMO10'")->fetchColumn() === 1, 'Cupom deve ser computado exatamente 1 vez');

// Compra normal sem destinatario entrega para o próprio comprador
$capturedDeliveries = [];
enviarEntregaVip([
    'txid' => 'VIP-CARD-SELF01',
    'nick' => 'Comprador',
    'destinatario' => null,
    'servidor' => 'Survival',
    'tipo_produto' => 'vip',
    'vip_id' => 10,
    'vip_nome' => 'VIP Ouro',
], $pdo);
assert(count($capturedDeliveries) === 1 && $capturedDeliveries[0]['payload']['player'] === 'Comprador', 'Sem destinatario deve entregar ao comprador');

// Garante via AST/tokens PHP que criar_cartao.php passa 'destinatario' na chamada de finalizarPedidoAprovado()
$tokens = token_get_all((string)file_get_contents(__DIR__ . '/../api/loja/criar_cartao.php'));
$foundCall = false;
$hasDestinatarioKey = false;
for ($i = 0, $n = count($tokens); $i < $n; $i++) {
    if (is_array($tokens[$i]) && $tokens[$i][0] === T_STRING && $tokens[$i][1] === 'finalizarPedidoAprovado') {
        $foundCall = true;
        $depth = 0;
        for ($j = $i + 1; $j < $n; $j++) {
            $t = $tokens[$j];
            if ($t === '(' || $t === '[') $depth++;
            elseif ($t === ')' || $t === ']') {
                $depth--;
                if ($depth === 0) break;
            } elseif (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING && trim($t[1], "'\"") === 'destinatario') {
                $hasDestinatarioKey = true;
                break;
            }
        }
        break;
    }
}
assert($foundCall && $hasDestinatarioKey, "criar_cartao.php deve incluir 'destinatario' no payload passado a finalizarPedidoAprovado()");
echo "  [PASS] Bug #1: entrega para destinatario e payload de criar_cartao.php validados.\n";

// -------------------------------------------------------------------------
// 2. Bug #2: cargo_reordenar.php Modo 2 (subir/descer) sem undefined variable
// -------------------------------------------------------------------------
$dbFile = tempnam(sys_get_temp_dir(), 'rn_cargos_');
try {
    $initDb = new PDO('sqlite:' . $dbFile);
    $initDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $initDb->exec("CREATE TABLE equipe (id INTEGER PRIMARY KEY, nick TEXT, cargo TEXT)");
    $initDb->exec("CREATE TABLE usuarios (id INTEGER PRIMARY KEY, usuario TEXT, email TEXT, admin INTEGER, equipe_id INTEGER)");
    $initDb->exec("CREATE TABLE equipe_cargos (id INTEGER PRIMARY KEY, nome TEXT, cor TEXT, ordem INTEGER)");
    $initDb->exec("CREATE TABLE admin_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, usuario_id INTEGER, usuario_nome TEXT, cargo TEXT, acao TEXT, modulo TEXT, alvo_id INTEGER, descricao TEXT, detalhes TEXT, ip TEXT, criado_em TEXT DEFAULT CURRENT_TIMESTAMP)");
    $initDb->exec("INSERT INTO equipe VALUES (1, 'Thiago', 'Fundador')");
    $initDb->exec("INSERT INTO usuarios VALUES (1, 'Thiago', 't@redenerds.com.br', 1, 1)");
    $initDb->exec("INSERT INTO equipe_cargos VALUES (1, 'Fundador', '#ff0000', 1), (2, 'Diretor', '#00ff00', 2)");
    unset($initDb);

    $script = <<<'PHP'
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
define('API_SECRET_KEY', 'test_secret');
$pdo = new PDO('sqlite:' . $argv[1]);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->sqliteCreateCollation('utf8mb4_unicode_ci', static fn(string $a, string $b): int => strcmp(mb_strtolower($a, 'UTF-8'), mb_strtolower($b, 'UTF-8')));
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['SCRIPT_NAME'] = '/admin/api/equipe/cargo_reordenar.php';
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['usuario_id'] = 1;
$_SESSION['admin'] = 1;
$_SESSION['csrf_token'] = 'csrf_ok';
$_POST = ['id' => 2, 'acao' => 'subir', 'csrf_token' => 'csrf_ok'];
$paginaAtiva = 'equipe';
require $argv[2];
PHP;

    $cmd = 'php -r ' . escapeshellarg($script) . ' -- ' . escapeshellarg($dbFile) . ' ' . escapeshellarg(__DIR__ . '/../admin/api/equipe/cargo_reordenar.php');
    $out = [];
    $ret = 0;
    exec($cmd, $out, $ret);
    assert($ret === 0, "cargo_reordenar.php falhou (exit={$ret}): " . implode("\n", $out));

    $resp = json_decode(implode("\n", $out), true);
    assert(is_array($resp) && ($resp['success'] ?? false) === true, "cargo_reordenar.php deve retornar JSON success=true");

    $checkDb = new PDO('sqlite:' . $dbFile);
    $ordem2 = (int)$checkDb->query("SELECT ordem FROM equipe_cargos WHERE id = 2")->fetchColumn();
    $ordem1 = (int)$checkDb->query("SELECT ordem FROM equipe_cargos WHERE id = 1")->fetchColumn();
    assert($ordem2 === 1 && $ordem1 === 2, "Modo 2 'subir' deve inverter as ordens dos cargos");

    $logDesc = (string)$checkDb->query("SELECT descricao FROM admin_logs ORDER BY id DESC LIMIT 1")->fetchColumn();
    assert(strpos($logDesc, 'Reordenou 2 cargo(s)') !== false, "Log deve registrar \$alterados = 2 sem warning: obtido '{$logDesc}'");
} finally {
    @unlink($dbFile);
}
echo "  [PASS] Bug #2: cargo_reordenar.php Modo 2 reordena e grava log com \$alterados=2 sem warnings.\n";

// -------------------------------------------------------------------------
// 3. Consistência cupom/checkout: validar_cupom (exigirCliente=false) vs checkout
// -------------------------------------------------------------------------
$resCupomSrvErr = prepararCheckoutLoja($pdo, [
    'tipo_produto' => 'vip',
    'vip_id'       => 10,
    'cupom'        => 'SO_PIXEL',
], false);
assert($resCupomSrvErr['ok'] === false && $resCupomSrvErr['status'] === 400, 'validar_cupom (sem servidor no payload) deve inferir servidor do VIP e rejeitar cupom de outro servidor');

$resCupomSrvOk = prepararCheckoutLoja($pdo, [
    'tipo_produto' => 'vip',
    'vip_id'       => 10,
    'cupom'        => 'PROMO10',
], false);
assert($resCupomSrvOk['ok'] === true && $resCupomSrvOk['valor'] === 45.0, 'validar_cupom deve aceitar cupom do próprio servidor do VIP');

$resCupomGlobal = prepararCheckoutLoja($pdo, [
    'tipo_produto' => 'vip',
    'vip_id'       => 10,
    'cupom'        => 'GLOBAL5',
], false);
assert($resCupomGlobal['ok'] === true && $resCupomGlobal['valor'] === 47.5, 'validar_cupom deve aceitar cupom global (servidor_id NULL)');
echo "  [PASS] Consistência cupom/checkout validada (restrição por servidor com exigirCliente=false).\n";

echo "✔ Todos os testes de regressão passaram com sucesso!\n";
