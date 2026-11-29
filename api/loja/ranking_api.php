<?php
/**
 * ranking_api.php
 * Endpoint público (protegido por Same-Origin/API Key) que retorna o Top 5 maiores doadores.
 */

ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');

require_once __DIR__ . '/config_loja.php';
aplicarCorsLoja();

require_once __DIR__ . '/../rate_limiter.php';
exigirRateLimit('loja_ranking_api', 60, 60);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../auth_api.php';
verificarAcessoApi();
require_once __DIR__ . '/ranking_helper.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    apiResponderJson(['success' => true, 'ranking' => []]);
}

try {
    $ranking = calcularRankingDoadores($pdo, 5);
    apiResponderJson(['success' => true, 'ranking' => $ranking]);
} catch (Throwable $e) {
    error_log('Erro em ranking_api.php: ' . $e->getMessage());
    apiResponderJson(['success' => false, 'ranking' => [], 'erro' => 'Erro ao carregar ranking.'], 500);
}
