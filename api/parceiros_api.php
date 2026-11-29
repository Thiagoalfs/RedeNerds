<?php
/**
 * parceiros_api.php
 *
 * Endpoint público que retorna a lista de parceiros e criadores de conteúdo ativos
 * em ordem alfabética para renderização na landing page (index.html).
 */

ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');

require_once __DIR__ . "/rate_limiter.php";
exigirRateLimit('api_parceiros', 60, 60);

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/auth_api.php";
verificarAcessoApi();

require_once __DIR__ . "/cache_helper.php";
verificarEtagCache('parceiros');

$linhas = [];

try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $stmt = $pdo->query(
            "SELECT id, nome, foto, youtube, tiktok, instagram, twitch, kick
             FROM parceiros
             WHERE ativo = 1
             ORDER BY nome ASC"
        );
        $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log("Erro em parceiros_api: " . $e->getMessage());
    $linhas = [];
}

$validarLink = static function (?string $url): ?string {
    $url = trim((string)$url);
    if ($url === '') return null;
    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . ltrim($url, '/');
    }
    return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
};

$redesMeta = [
    'youtube'   => ['icone' => 'fa-brands fa-youtube',   'classe' => 'yt',        'label' => 'YouTube'],
    'tiktok'    => ['icone' => 'fa-brands fa-tiktok',    'classe' => 'tiktok',    'label' => 'TikTok'],
    'instagram' => ['icone' => 'fa-brands fa-instagram', 'classe' => 'instagram', 'label' => 'Instagram'],
    'twitch'    => ['icone' => 'fa-brands fa-twitch',    'classe' => 'twitch',    'label' => 'Twitch'],
    'kick'      => ['icone' => 'fa-brands fa-kick',      'classe' => 'kick',      'label' => 'Kick'],
];

$parceiros = array_map(function ($p) use ($validarLink, $redesMeta) {
    $redes = [];
    $urls = [];
    foreach ($redesMeta as $campo => $meta) {
        $url = $validarLink($p[$campo] ?? null);
        $urls[$campo] = $url;
        if ($url) {
            $redes[] = [
                'tipo'   => $campo,
                'url'    => $url,
                'icone'  => $meta['icone'],
                'classe' => $meta['classe'],
                'label'  => $meta['label'],
            ];
        }
    }

    return [
        'id'        => (int)$p['id'],
        'nome'      => $p['nome'],
        'foto'      => !empty($p['foto']) ? $p['foto'] : '/assets/images/logo.webp',
        'youtube'   => $urls['youtube'],
        'tiktok'    => $urls['tiktok'],
        'instagram' => $urls['instagram'],
        'twitch'    => $urls['twitch'],
        'kick'      => $urls['kick'],
        'redes'     => $redes,
    ];
}, $linhas);

apiResponderJson([
    'success'   => true,
    'parceiros' => $parceiros,
], 200, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);