<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../includes/email_integration.php";

exigirCSRF();

$usuarioId = (int)($_SESSION['usuario_id'] ?? 0);
$senhaAtual = (string)($_POST['senha_atual'] ?? '');
$novaSenha = (string)($_POST['nova_senha'] ?? '');
$confirmar = (string)($_POST['confirmar_senha'] ?? '');

if ($usuarioId <= 0 || $senhaAtual === '') {
    adminResponderErro("Informe sua senha atual.", 400);
}
if (($erroSenha = validarSenhaForte($novaSenha)) !== null) {
    adminResponderErro($erroSenha, 400);
}
if ($novaSenha !== $confirmar) {
    adminResponderErro("A confirmação da nova senha não confere.", 400);
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    adminResponderErro("Conexão com o banco de dados indisponível.", 500);
}

try {
    $stmt = $pdo->prepare("SELECT email, senha FROM usuarios WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $usuarioId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify($senhaAtual, $user['senha'])) {
        adminResponderErro("Senha atual incorreta.", 403);
    }

    if (!empty($user['email'])) {
        $erroDa = null;
        if (!chamarDirectAdminEmailPop('modify', (string)$user['email'], $novaSenha, $erroDa)) {
            adminResponderErro($erroDa ?: "Erro ao atualizar senha do e-mail no servidor.", 502);
        }
    }

    $upd = $pdo->prepare("
        UPDATE usuarios
        SET senha = :senha, reset_token_hash = NULL, reset_expira_em = NULL
        WHERE id = :id
        LIMIT 1
    ");
    $upd->execute([
        ':senha' => password_hash($novaSenha, PASSWORD_DEFAULT),
        ':id' => $usuarioId,
    ]);
    registrarLogAdmin($pdo, 'editar', 'conta', 'Alterou a própria senha', (int)$usuarioId);

    adminResponderJson([
        "success" => true,
        "mensagem" => "Sua senha foi alterada com sucesso!",
    ]);
} catch (PDOException $e) {
    error_log("Erro ao alterar própria senha: " . $e->getMessage());
    adminResponderErro("Erro ao atualizar senha no banco de dados.", 500);
}
