<?php
/**
 * validar_cupom.php
 * Endpoint para validação e cálculo em tempo real de cupons de desconto.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/config_loja.php";
aplicarCorsLoja();

require_once __DIR__ . "/../rate_limiter.php";
exigirRateLimit('loja_validar_cupom', 15, 60);

require_once __DIR__ . "/../bootstrap.php";
apiTratarPreflight();

require_once __DIR__ . "/../auth_api.php";
verificarAcessoApi();

$data = array_merge($_GET, apiLerInputJson());
$cupomCodigo = strtoupper(trim((string)($data['cupom'] ?? '')));

if ($cupomCodigo === '') {
    apiResponderJson(["erro" => "Informe o código do cupom."], 400);
}

$pdo = apiExigirPdo();

try {
    $checkout = prepararCheckoutLoja($pdo, $data, false);
    if (!$checkout['ok']) {
        apiResponderJson(["erro" => $checkout['erro']], $checkout['status']);
    }

    apiResponderJson([
        "success"              => true,
        "cupom"                => $checkout['cupom_codigo'],
        "porcentagem"          => $checkout['cupom_porcentagem'],
        "desconto"             => $checkout['desconto_aplicado'],
        "porcentagem_desconto" => $checkout['cupom_porcentagem'],
        "valor_desconto"       => $checkout['desconto_aplicado'],
        "preco_unitario"       => $checkout['preco_unitario'],
        "quantidade"           => $checkout['quantidade'],
        "preco_original"       => $checkout['valor_original'],
        "preco_final"          => $checkout['valor'],
        "mensagem"             => "Cupom '{$checkout['cupom_codigo']}' aplicado com sucesso! ({$checkout['cupom_porcentagem']}% de desconto)"
    ]);
} catch (Exception $e) {
    error_log("Erro ao validar cupom: " . $e->getMessage());
    apiResponderJson(["erro" => "Erro ao validar cupom no servidor."], 500);
}
