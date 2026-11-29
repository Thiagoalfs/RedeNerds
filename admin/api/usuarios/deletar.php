<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$alvoId = isset($input['id']) ? (int)$input['id'] : 0;
if ($alvoId <= 0) {
    adminResponderErro("ID de usuário inválido.", 400);
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    adminResponderErro("Conexão com o banco de dados indisponível.", 500);
}

try {
    $stmt = $pdo->prepare("
        SELECT u.id, u.usuario, e.cargo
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

    if (!podeDeletarUsuario($atorNivel, $atorId, $alvoNivel, $alvoId)) {
        $msg = ($atorId === $alvoId)
            ? "Você não pode excluir a própria conta."
            : "Seu cargo não tem permissão para excluir esta conta.";
        adminResponderErro($msg, 403);
    }

    $del = $pdo->prepare("DELETE FROM usuarios WHERE id = :id LIMIT 1");
    $del->execute([':id' => $alvoId]);
    registrarLogAdmin($pdo, 'deletar', 'usuarios', "Removeu usuário admin '{$alvo['usuario']}'", $alvoId);

    adminResponderJson([
        "success" => true,
        "mensagem" => "Usuário '{$alvo['usuario']}' removido com sucesso!",
    ]);
} catch (PDOException $e) {
    error_log("Erro ao remover usuário admin: " . $e->getMessage());
    adminResponderErro("Erro ao remover usuário.", 500);
}
