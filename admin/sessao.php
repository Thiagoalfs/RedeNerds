<?php
// Garante buffer de saída ativo para redirecionamentos seguros
if (ob_get_level() === 0) {
    ob_start();
}

require_once __DIR__ . "/../api/bootstrap.php";
require_once __DIR__ . "/includes/permissoes.php";
require_once __DIR__ . "/includes/api_helper.php";
require_once __DIR__ . "/includes/logger.php";
require_once __DIR__ . "/includes/concorrencia.php";

adminIniciarSessao();

$isApiOrAjax = adminIsAjax() || str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/');

// Rate limit preventivo para endpoints de API interna do painel.
// Antes da checagem de login (requisições não autenticadas também contam) e com
// buckets separados: leitura (GET) tem cota própria para não bloquear escritas.
if (stripos($_SERVER['REQUEST_URI'] ?? '', '/admin/api/') !== false) {
    require_once __DIR__ . "/../api/rate_limiter.php";
    $ehGet = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET');
    exigirRateLimit($ehGet ? 'admin_api_read' : 'admin_api_action', $ehGet ? 120 : 60, 60);
}

$encerrarSessaoNaoAutorizada = function() use ($isApiOrAjax): void {
    if ($isApiOrAjax) {
        adminResponderJson(["erro" => "Sessão expirada. Faça login novamente no painel."], 401);
    }
    header("Location: /admin/index.php");
    exit;
};

// Se não estiver logado ou não for admin
if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['admin']) || $_SESSION['admin'] != 1) {
    $encerrarSessaoNaoAutorizada();
}

// Revalida vínculo com a equipe e cargo atualizado no banco a cada requisição
if (isset($pdo) && $pdo instanceof PDO) {
    $stmtSessao = $pdo->prepare("
        SELECT u.id, u.email, u.admin, e.id AS equipe_id, e.nick, e.cargo
        FROM usuarios u
        INNER JOIN equipe e ON (u.equipe_id = e.id OR (u.equipe_id IS NULL AND LOWER(e.nick) COLLATE utf8mb4_unicode_ci = LOWER(u.usuario) COLLATE utf8mb4_unicode_ci))
        WHERE u.id = :id
        LIMIT 1
    ");
    $stmtSessao->execute([':id' => (int)$_SESSION['usuario_id']]);
    $dadosSessao = $stmtSessao->fetch(PDO::FETCH_ASSOC);
    $cargoNivel = $dadosSessao ? normalizarCargoAdmin($dadosSessao['cargo']) : null;

    if (!$dadosSessao || (int)$dadosSessao['admin'] !== 1 || $cargoNivel === null) {
        $_SESSION = [];
        session_destroy();
        $encerrarSessaoNaoAutorizada();
    }

    $_SESSION['usuario_nome'] = $dadosSessao['nick'];
    $_SESSION['usuario_email'] = $dadosSessao['email'] ?? null;
    $_SESSION['equipe_id'] = (int)$dadosSessao['equipe_id'];
    $_SESSION['cargo'] = $dadosSessao['cargo'];
    $_SESSION['cargo_nivel'] = $cargoNivel;
}

// Resolve o módulo atual (página UI via $paginaAtiva ou endpoint API via registro de módulos)
$moduloAtual = isset($paginaAtiva) && is_string($paginaAtiva) && $paginaAtiva !== '' ? $paginaAtiva : null;
if ($moduloAtual === null) {
    $scriptPath = $_SERVER['SCRIPT_NAME'] ?? ($_SERVER['PHP_SELF'] ?? '');
    if (preg_match('#/admin/(?:api/)?([^/]+)/#', $scriptPath, $m) && isset(adminModulosRegistro()[$m[1]])) {
        $moduloAtual = $m[1];
    }
}

$cargoNivelSessao = $_SESSION['cargo_nivel'] ?? null;
if ($moduloAtual === null || !usuarioPodeAcessar($moduloAtual, $cargoNivelSessao)) {
    if ($isApiOrAjax) {
        adminResponderJson(["success" => false, "erro" => "Acesso negado para o seu cargo."], 403);
    }
    $destino = paginaInicialAdmin($cargoNivelSessao);
    $uriAtual = $_SERVER['REQUEST_URI'] ?? '';
    if ($destino !== '' && stripos($uriAtual, $destino) === false) {
        header("Location: " . $destino);
        exit;
    }
    http_response_code(403);
    echo "Acesso negado para o seu cargo.";
    exit;
}

$csrfToken = $_SESSION['csrf_token'];

if (!function_exists('validarCsrfToken')) {
    function validarCsrfToken(?string $tokenRecebido): bool {
        $tokenSessao = $_SESSION['csrf_token'] ?? '';
        return !empty($tokenRecebido) && !empty($tokenSessao) && hash_equals($tokenSessao, $tokenRecebido);
    }
}

if (!function_exists('obterCsrfTokenRequisicao')) {
    function obterCsrfTokenRequisicao(): string {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if ($token === '') {
            $input = adminLerInput();
            if (!empty($input['csrf_token'])) {
                $token = (string)$input['csrf_token'];
            }
        }
        return (string)$token;
    }
}

if (!function_exists('exigirCSRF')) {
    function exigirCSRF(): bool {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            adminResponderJson(["erro" => "Método não permitido. Requisição deve ser POST."], 405);
        }
        if (!validarCsrfToken(obterCsrfTokenRequisicao())) {
            adminResponderJson(["erro" => "Token CSRF inválido ou expirado."], 403);
        }
        return true;
    }
}

if (!function_exists('pluralizar')) {
    function pluralizar(int $quantidade, string $singular, string $plural): string {
        return $quantidade . ' ' . ($quantidade === 1 ? $singular : $plural);
    }
}

if (!function_exists('obterAutorLogadoEquipe')) {
    function obterAutorLogadoEquipe(?PDO $pdo): string {
        $equipeId = (int)($_SESSION['equipe_id'] ?? 0);
        if ($pdo instanceof PDO && $equipeId > 0) {
            $st = $pdo->prepare("SELECT nick FROM equipe WHERE id = :id LIMIT 1");
            $st->execute([':id' => $equipeId]);
            $nick = trim((string)$st->fetchColumn());
            if ($nick !== '') {
                return $nick;
            }
        }
        return trim((string)($_SESSION['usuario_nome'] ?? ''));
    }
}
