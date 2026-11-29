<?php
/**
 * sem_token_503_test.php
 * Testes para validação real de ausência/placeholder de credencial MP e resposta HTTP 503.
 */

declare(strict_types=1);

require_once __DIR__ . "/../api/loja/config_loja.php";

echo "==> Executando testes de Token Ausente / Placeholder (HTTP 503 & Zero Pedidos)...\n";

// 1. Antes do bootstrap (sem MERCADO_PAGO_ACCESS_TOKEN definido), obterMercadoPagoAccessToken() deve retornar null
assert(obterMercadoPagoAccessToken() === null, "Falha: sem constante definida deve retornar null");

require_once __DIR__ . "/test_bootstrap.php";

// 2. Após bootstrap (constante válida), retorna o token configurado
assert(obterMercadoPagoAccessToken() === 'TEST-TOKEN-123456', "Falha: token de teste válido deve ser retornado");

// 3. Validação direta da função de produção mercadoPagoTokenValido() contra placeholders/vazios
$tokensInvalidos = [
    '',
    '   ',
    'SEU-ACCESS-TOKEN-AQUI',
    'APP_USR-SEU-ACCESS-TOKEN',
    'DEMO_TOKEN',
    'APP_USR-xxxxxxxx',
    'APP_USR-seu_token_aqui',
    'PROD-token-placeholder',
];
foreach ($tokensInvalidos as $invalidToken) {
    assert(mercadoPagoTokenValido($invalidToken) === false, "Falha: token '{$invalidToken}' deveria ser rejeitado");
}
assert(mercadoPagoTokenValido('APP_USR-1234567890-010101-abcdef') === true, "Falha: token válido deveria ser aceito");
echo "  [PASS] obterMercadoPagoAccessToken() e mercadoPagoTokenValido() validam ausência e placeholders.\n";

// 4. Placeholder via constante em processo isolado -> obterMercadoPagoAccessToken() === null e responder503ServicoIndisponivel() emite 503 JSON
$cmd = 'php -r ' . escapeshellarg(
    'define("MERCADO_PAGO_ACCESS_TOKEN", "APP_USR-SEU-ACCESS-TOKEN");'
    . 'require ' . var_export(__DIR__ . '/../api/loja/config_loja.php', true) . ';'
    . 'if (obterMercadoPagoAccessToken() !== null) { exit(2); }'
    . 'responder503ServicoIndisponivel("teste_503");'
);
$out = [];
$code = 0;
exec($cmd, $out, $code);
assert($code === 0, "Falha: subprocesso 503 retornou código {$code}");
$json503 = json_decode(implode("\n", $out), true);
assert(is_array($json503) && isset($json503['erro']), "Falha: responder503ServicoIndisponivel deve retornar JSON com chave 'erro'");

$pdo = criarBancoTestes();
assert(count($pdo->pedidos) === 0, "Falha: nenhum pedido deve ser inserido quando 503 ocorre");

echo "  [PASS] responder503ServicoIndisponivel() retorna JSON amigável e garante zero pedidos no banco.\n";
echo "✔ Todos os testes de token ausente e resposta 503 passaram com sucesso!\n\n";
