<?php
/**
 * servidores_api.php
 *
 * Endpoint público (sem sessão/login) que devolve os servidores marcados
 * como "enabled" no banco, para a landing page montar os cards dinamicamente.
 */

ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');

require_once __DIR__ . "/rate_limiter.php";
exigirRateLimit('api_servidores', 60, 60);

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/auth_api.php";
verificarAcessoApi();

require_once __DIR__ . "/cache_helper.php";
verificarEtagCache('servidores');

$linhas = [];

try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $stmt = $pdo->query(
            "SELECT id, nome, servername, title, icon, bg_image, descricao, features, modpackurl, ip, themecolor
             FROM servidores
             WHERE enabled = 1
             ORDER BY id ASC"
        );
        $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    $linhas = [];
}

$servidores = array_map(function ($s) {
    $features = json_decode($s['features'] ?? '[]', true);
    if (!is_array($features)) {
        $features = [];
    }

    return [
        'id'         => (int)$s['id'],
        'nome'       => $s['nome'],
        'servername' => $s['servername'],
        'title'      => $s['title'],
        'icon'       => $s['icon'],
        'icon_type'  => tipoDoIcone($s['icon']),
        'bg_image'   => $s['bg_image'] ?? null,
        'descricao'  => $s['descricao'],
        'features'   => $features,
        'modpackurl' => $s['modpackurl'],
        'ip'         => $s['ip'],
        'themecolor' => $s['themecolor'],
    ];
}, $linhas);

apiResponderJson([
    'success'    => true,
    'servidores' => $servidores,
], 200, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
