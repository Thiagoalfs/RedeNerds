<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../includes/email_integration.php";

exigirCSRF();

$atorNivel = $_SESSION['cargo_nivel'] ?? null;
if (!in_array($atorNivel, ['fundador', 'desenvolvedor', 'diretor'], true)) {
    adminResponderErro("Seu cargo não tem permissão para gerenciar e-mails órfãos.", 403);
}

$acao = trim((string)($_POST['acao'] ?? ''));
$email = mb_strtolower(trim((string)($_POST['email'] ?? '')), 'UTF-8');

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    adminResponderErro("E-mail inválido.", 400);
}

// Impede alterar ou apagar por este endpoint um e-mail que já pertence a um usuário cadastrado.
if (isset($pdo) && $pdo instanceof PDO) {
    $chk = $pdo->prepare("SELECT id FROM usuarios WHERE LOWER(email) = LOWER(:email) LIMIT 1");
    $chk->execute([':email' => $email]);
    if ($chk->fetch()) {
        adminResponderErro("Este e-mail já está vinculado a um usuário.", 409);
    }
}

$erroDa = null;
if ($acao === 'editar_senha') {
    $novaSenha = (string)($_POST['nova_senha'] ?? '');
    if ($novaSenha === '') {
        adminResponderErro("Informe a nova senha.", 400);
    }
    if (!chamarDirectAdminEmailPop('modify', $email, $novaSenha, $erroDa)) {
        adminResponderErro($erroDa ?: "Não foi possível atualizar a senha do e-mail.", 502);
    }
    if (isset($pdo) && $pdo instanceof PDO) {
        registrarLogAdmin($pdo, 'editar', 'usuarios', "Alterou senha do e-mail órfão '{$email}'");
    }
    adminResponderJson(["success" => true, "mensagem" => "Senha do e-mail '{$email}' atualizada com sucesso!"]);
}

if ($acao === 'deletar') {
    if (!chamarDirectAdminEmailPop('delete', $email, '', $erroDa)) {
        adminResponderErro($erroDa ?: "Não foi possível deletar o e-mail.", 502);
    }
    if (isset($pdo) && $pdo instanceof PDO) {
        registrarLogAdmin($pdo, 'deletar', 'usuarios', "Removeu e-mail órfão '{$email}'");
    }
    adminResponderJson(["success" => true, "mensagem" => "E-mail '{$email}' removido com sucesso!"]);
}

adminResponderErro("Ação inválida.", 400);
