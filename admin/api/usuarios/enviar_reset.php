<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../includes/email_integration.php";

exigirCSRF();

$alvoId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
if ($alvoId <= 0) {
    adminResponderErro("ID de usuário inválido.", 400);
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    adminResponderErro("Conexão com o banco de dados indisponível.", 500);
}

try {
    $stmt = $pdo->prepare("
        SELECT u.id, u.usuario, u.email, u.email_recuperacao, e.nick, e.cargo
        FROM usuarios u
        LEFT JOIN equipe e ON (u.equipe_id = e.id OR (u.equipe_id IS NULL AND LOWER(e.nick) COLLATE utf8mb4_unicode_ci = LOWER(u.usuario) COLLATE utf8mb4_unicode_ci))
        WHERE u.id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $alvoId]);
    $alvo = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$alvo) {
        adminResponderErro("Usuário não encontrado.", 404);
    }

    $atorId = (int)($_SESSION['usuario_id'] ?? 0);
    $atorNivel = $_SESSION['cargo_nivel'] ?? null;
    $alvoNivel = normalizarCargoAdmin($alvo['cargo'] ?? null);

    if (!podeEditarUsuario($atorNivel, $atorId, $alvoNivel, $alvoId)) {
        adminResponderErro("Seu cargo não tem permissão para enviar redefinição para este usuário.", 403);
    }

    $res = enviarResetSenhaUsuario($pdo, $alvo);
    if (!$res['ok']) {
        adminResponderErro((string)$res['erro'], $res['destino'] === null ? 400 : 500);
    }
    registrarLogAdmin($pdo, 'reset_senha', 'usuarios', "Enviou e-mail de redefinição de senha para '{$alvo['usuario']}' ({$res['destino']})", $alvoId);

    adminResponderJson([
        "success" => true,
        "mensagem" => "E-mail de redefinição de senha enviado para {$res['destino']}!",
    ]);
} catch (PDOException $e) {
    error_log("Erro ao gerar reset de senha: " . $e->getMessage());
    adminResponderErro("Erro ao gerar token de redefinição.", 500);
}
