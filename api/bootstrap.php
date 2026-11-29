<?php
/**
 * bootstrap.php
 * Carregador único do config.php e helpers HTTP/JSON para endpoints da API.
 */

declare(strict_types=1);

if (!function_exists('apiResponderJson')) {
    function apiResponderJson(array $data, int $status = 200, int $flags = JSON_UNESCAPED_UNICODE): never {
        http_response_code($status);
        echo json_encode($data, $flags);
        exit;
    }

    function apiLerInputJson(): array {
        $raw = file_get_contents('php://input');
        $decoded = (is_string($raw) && $raw !== '') ? json_decode($raw, true) : null;
        if (is_array($decoded) && !empty($decoded)) {
            return array_merge($_POST, $decoded);
        }
        return is_array($_POST) ? $_POST : [];
    }

    function apiTratarPreflight(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(200);
            exit;
        }
    }

    function apiExigirPdo(): PDO {
        global $pdo;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            apiResponderJson(['erro' => 'Conexão com o banco de dados indisponível.'], 500);
        }
        return $pdo;
    }
}

if (!function_exists('tipoDoIcone')) {
    function tipoDoIcone(?string $icone): string {
        if (!$icone) {
            return 'fa';
        }
        $iconeTrim = trim($icone);
        if ((defined('ICON_UPLOAD_DIR_PUBLICA') && str_starts_with($iconeTrim, ICON_UPLOAD_DIR_PUBLICA))
            || str_starts_with($iconeTrim, '/assets/')
            || preg_match('#^https?://#i', $iconeTrim)
            || preg_match('/\.(png|jpe?g|webp|gif|svg)(\?.*)?$/i', $iconeTrim)) {
            return 'img';
        }
        return 'fa';
    }
}

if (!defined('API_SECRET_KEY')) {
    global $pdo;
    $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $configEncontrado = false;
    foreach ([
        dirname(__DIR__) . '/config.php',
        dirname(__DIR__, 2) . '/config.php',
        $docRoot . '/../config.php',
        $docRoot . '/config.php',
    ] as $cp) {
        if ($cp !== '' && file_exists($cp)) {
            require_once $cp;
            $configEncontrado = true;
            break;
        }
    }
    if (!$configEncontrado) {
        apiResponderJson(['erro' => 'Arquivo config.php não encontrado no servidor.'], 500);
    }
}
