<?php
/**
 * delivery_routing_test.php
 * Testes de regressão para roteamento de entrega (single-server vs multi-server) e marcação de entregue.
 */

declare(strict_types=1);

define('TEST_NO_DELIVERY_STUBS', true);
define('DELIVERY_SERVERS', [
    'aerocity' => ['url' => 'https://aero.test/deliver', 'token' => 'tok-aero'],
    'pixel'    => ['url' => 'https://pixel.test/deliver', 'token' => 'tok-pixel'],
]);

require_once __DIR__ . '/test_bootstrap.php';

class DeliveryRoutingSpy {
    public static array $calls = [];
    public static array $failUrls = [];

    public static function reset(): void {
        self::$calls = [];
        self::$failUrls = [];
    }
}

function executarPostEntrega(string $url, string $token, array $payload): array {
    DeliveryRoutingSpy::$calls[] = [
        'url'     => $url,
        'token'   => $token,
        'payload' => $payload,
    ];

    if (in_array($url, DeliveryRoutingSpy::$failUrls, true)) {
        return [
            'success'   => false,
            'http_code' => 500,
            'response'  => 'Internal Server Error',
            'error'     => null,
        ];
    }

    return [
        'success'   => true,
        'http_code' => 200,
        'response'  => '{"ok":true}',
        'error'     => null,
    ];
}

require_once __DIR__ . '/../api/loja/delivery_helper.php';

echo "==> Executando testes de roteamento de entrega VIP...\n";

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE servidores (id INTEGER PRIMARY KEY, servername TEXT, nome TEXT, enabled INTEGER)");
$pdo->exec("CREATE TABLE vips (id INTEGER PRIMARY KEY, nome TEXT, packageId TEXT, preco REAL, servidor_id INTEGER, ativo INTEGER)");
$pdo->exec("CREATE TABLE pedidos (id INTEGER PRIMARY KEY, txid TEXT, nick TEXT, destinatario TEXT, servidor TEXT, servidor_id INTEGER, tipo_produto TEXT, quantidade INTEGER, chave_id INTEGER, vip_id INTEGER, vip_nome TEXT, status TEXT, entregue INTEGER DEFAULT 0)");

$pdo->exec("INSERT INTO servidores VALUES (1, 'AeroCity', 'aerocity', 1), (2, 'Pixel', 'pixel', 1)");
$pdo->exec("INSERT INTO vips VALUES (10, 'VIP Aero', 'pkg_vip_aero', 30.00, 1, 1), (11, 'VIP Global', 'pkg_vip_global', 90.00, NULL, 1)");
$pdo->exec("
    INSERT INTO pedidos (id, txid, nick, destinatario, servidor, servidor_id, tipo_produto, quantidade, chave_id, vip_id, vip_nome, status, entregue) VALUES
    (1, 'TX-SINGLE-01', 'Steve', NULL, 'AeroCity', NULL, 'vip', 1, NULL, 10, 'VIP Aero', 'pago', 0),
    (2, 'TX-MULTI-01', 'Alex', NULL, 'AeroCity', 1, 'vip', 1, NULL, 11, 'VIP Global', 'pago', 0)
");

// Teste 1: VIP de servidor único (vips.servidor_id = 1), mesmo com pedidos.servidor_id = NULL
DeliveryRoutingSpy::reset();
$resSingle = enviarEntregaVip('TX-SINGLE-01', $pdo);
assert($resSingle['success'] === true, "Falha: VIP single-server deve retornar success = true");
assert(count(DeliveryRoutingSpy::$calls) === 1, "Falha: VIP single-server deve postar para apenas 1 servidor");
assert(DeliveryRoutingSpy::$calls[0]['url'] === 'https://aero.test/deliver', "Falha: VIP single-server deve postar apenas para aerocity");
assert(DeliveryRoutingSpy::$calls[0]['payload']['server'] === 'aerocity', "Falha: payload server deve ser aerocity");
$entregueSingle = (int)$pdo->query("SELECT entregue FROM pedidos WHERE txid = 'TX-SINGLE-01'")->fetchColumn();
assert($entregueSingle === 1, "Falha: pedido single-server entregue deve ficar com entregue = 1");
echo "  [PASS] VIP single-server (com pedidos.servidor_id = NULL) entrega apenas para aerocity e marca entregue = 1.\n";

// Teste 2a: VIP multiservidor (vips.servidor_id = NULL) com falha parcial (HTTP 500 em pixel)
DeliveryRoutingSpy::reset();
DeliveryRoutingSpy::$failUrls = ['https://pixel.test/deliver'];
$resMultiFail = enviarEntregaVip('TX-MULTI-01', $pdo);
assert($resMultiFail['success'] === false, "Falha: VIP multiservidor com erro parcial deve retornar success = false");
assert(count(DeliveryRoutingSpy::$calls) === 2, "Falha: VIP multiservidor deve tentar entrega nos 2 servidores");
$entregueMultiFail = (int)$pdo->query("SELECT entregue FROM pedidos WHERE txid = 'TX-MULTI-01'")->fetchColumn();
assert($entregueMultiFail === 0, "Falha: pedido multiservidor com falha parcial não deve marcar entregue = 1");
echo "  [PASS] VIP multiservidor com falha HTTP 500 parcial mantém entregue = 0 e retorna success = false.\n";

// Teste 2b: VIP multiservidor quando ambos os servidores respondem 200
DeliveryRoutingSpy::reset();
$resMultiOk = enviarEntregaVip('TX-MULTI-01', $pdo);
assert($resMultiOk['success'] === true, "Falha: VIP multiservidor com todos 200 deve retornar success = true");
assert(count(DeliveryRoutingSpy::$calls) === 2, "Falha: VIP multiservidor deve postar para os 2 servidores");
$entregueMultiOk = (int)$pdo->query("SELECT entregue FROM pedidos WHERE txid = 'TX-MULTI-01'")->fetchColumn();
assert($entregueMultiOk === 1, "Falha: pedido multiservidor com sucesso total deve marcar entregue = 1");
echo "  [PASS] VIP multiservidor com sucesso em todos os servidores marca entregue = 1.\n";

echo "✔ Todos os testes de roteamento de entrega passaram com sucesso!\n";
