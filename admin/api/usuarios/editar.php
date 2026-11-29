<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../includes/email_integration.php";

exigirCSRF();

$alvoId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$email = trim((string)($_POST['email'] ?? ''));
$emailRecuperacao = trim((string)($_POST['email_recuperacao'] ?? ''));
$novaSenha = (string)($_POST['nova_senha'] ?? '');

if ($alvoId <= 0) {
    adminResponderErro("ID de usuário inválido.", 400);
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    adminResponderErro("Informe um e-mail corporativo válido.", 400);
}
if ($emailRecuperacao !== '' && !filter_var($emailRecuperacao, FILTER_VALIDATE_EMAIL)) {
    adminResponderErro("E-mail de recuperação inválido.", 400);
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    adminResponderErro("Conexão com o banco de dados indisponível.", 500);
}

try {
    $stmt = $pdo->prepare("
        SELECT u.id, u.usuario, u.email_recuperacao, e.cargo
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
        adminResponderErro("Seu cargo não tem permissão para editar este usuário.", 403);
    }

    // Quando outro admin edita sem preencher o e-mail de recuperação mascarado, preserva o atual no banco
    if ($alvoId !== $atorId && $emailRecuperacao === '') {
        $emailRecuperacao = (string)($alvo['email_recuperacao'] ?? '');
    }

    $emailNorm = mb_strtolower($email, 'UTF-8');
    $chk = $pdo->prepare("SELECT id FROM usuarios WHERE LOWER(email) = LOWER(:email) AND id <> :id LIMIT 1");
    $chk->execute([':email' => $emailNorm, ':id' => $alvoId]);
    if ($chk->fetch()) {
        adminResponderErro("Este e-mail já está em uso por outra conta.", 409);
    }

    $versaoHash = trim((string)($_POST['_versao_hash'] ?? ''));
    $ignorarUsuarios = ['ultimo_login', 'reset_token', 'reset_expira', 'nick', 'cargo', 'cargo_cor', 'cargo_ordem'];

    $pdo->beginTransaction();
    exigirConcorrenciaEdicao($pdo, 'usuarios', $alvoId, $versaoHash, $ignorarUsuarios, true);

    if ($novaSenha !== '') {
        $erroDa = null;
        if (!chamarDirectAdminEmailPop('modify', $emailNorm, $novaSenha, $erroDa)) {
            $pdo->rollBack();
            adminResponderErro($erroDa ?: "Não foi possível atualizar a senha do e-mail.", 502);
        }
    }

    $emailRecNorm = $emailRecuperacao !== '' ? mb_strtolower($emailRecuperacao, 'UTF-8') : null;
    if ($novaSenha !== '') {
        $upd = $pdo->prepare("UPDATE usuarios SET email = :email, email_recuperacao = :email_recuperacao, senha = :senha WHERE id = :id LIMIT 1");
        $upd->execute([
            ':email' => $emailNorm,
            ':email_recuperacao' => $emailRecNorm,
            ':senha' => password_hash($novaSenha, PASSWORD_DEFAULT),
            ':id' => $alvoId,
        ]);
    } else {
        $upd = $pdo->prepare("UPDATE usuarios SET email = :email, email_recuperacao = :email_recuperacao WHERE id = :id LIMIT 1");
        $upd->execute([
            ':email' => $emailNorm,
            ':email_recuperacao' => $emailRecNorm,
            ':id' => $alvoId,
        ]);
    }
    $pdo->commit();

    if ($alvoId === $atorId) {
        $_SESSION['usuario_email'] = $emailNorm;
    }

    registrarLogAdmin($pdo, 'editar', 'usuarios', "Editou usuário admin '{$alvo['usuario']}'", $alvoId, [
        'email' => $emailNorm,
        'alterou_senha' => ($novaSenha !== ''),
    ]);

    adminResponderJson([
        "success" => true,
        "mensagem" => "Configurações de '{$alvo['usuario']}' atualizadas com sucesso!",
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Erro ao editar usuário admin: " . $e->getMessage());
    adminResponderErro("Erro ao atualizar usuário no banco de dados.", 500);
}
