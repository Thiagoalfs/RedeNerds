<?php
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['usuario_id'])) {
    foreach ([__DIR__ . "/../../config.php", __DIR__ . "/../config.php"] as $cp) {
        if (file_exists($cp)) {
            require_once $cp;
            break;
        }
    }
    require_once __DIR__ . "/includes/logger.php";
    if (isset($pdo) && $pdo instanceof PDO) {
        registrarLogAdmin($pdo, 'logout', 'auth', 'Logout do painel administrativo', (int)$_SESSION['usuario_id']);
    }
}

// Limpa todas as variáveis da sessão
$_SESSION = [];

// Destrói o cookie da sessão se existir
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

require_once __DIR__ . "/includes/email_integration.php";
limparCookiesSnappyMail();

// Destrói completamente a sessão
session_destroy();

// Redireciona para o login
header("Location: index.php");
exit;
