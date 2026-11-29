<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../includes/email_integration.php";

exigirCSRF();

$equipeId = isset($_POST['equipe_id']) ? (int)$_POST['equipe_id'] : 0;
$email = trim((string)($_POST['email'] ?? ''));
$emailRecuperacao = trim((string)($_POST['email_recuperacao'] ?? ''));
$senha = (string)($_POST['senha'] ?? '');

if ($equipeId <= 0) {
    adminResponderErro("Selecione um membro da equipe.", 400);
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    adminResponderErro("Informe um e-mail corporativo válido.", 400);
}
if ($emailRecuperacao !== '' && !filter_var($emailRecuperacao, FILTER_VALIDATE_EMAIL)) {
    adminResponderErro("E-mail de recuperação inválido.", 400);
}
if (($erroSenha = validarSenhaForte($senha)) !== null) {
    adminResponderErro($erroSenha, 400);
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    adminResponderErro("Conexão com o banco de dados indisponível.", 500);
}

try {
    $stmt = $pdo->prepare("SELECT id, nick, cargo FROM equipe WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $equipeId]);
    $membro = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$membro) {
        adminResponderErro("Membro da equipe não encontrado.", 404);
    }

    $alvoNivel = normalizarCargoAdmin($membro['cargo']);
    if ($alvoNivel === null) {
        adminResponderErro("Apenas Fundadores, Diretores, Coordenadores e Desenvolvedores podem ter conta.", 400);
    }

    $atorNivel = $_SESSION['cargo_nivel'] ?? null;
    if (!podeCriarUsuarioParaCargo($atorNivel, $alvoNivel)) {
        adminResponderErro("Seu cargo não tem permissão para criar conta para {$membro['cargo']}.", 403);
    }

    $chk = $pdo->prepare("SELECT id FROM usuarios WHERE equipe_id = :eid OR LOWER(usuario) COLLATE utf8mb4_unicode_ci = LOWER(:nick) COLLATE utf8mb4_unicode_ci LIMIT 1");
    $chk->execute([':eid' => $equipeId, ':nick' => $membro['nick']]);
    if ($chk->fetch()) {
        adminResponderErro("Este membro já possui uma conta cadastrada.", 409);
    }

    $chkEmail = $pdo->prepare("SELECT id FROM usuarios WHERE LOWER(email) = LOWER(:email) LIMIT 1");
    $chkEmail->execute([':email' => $email]);
    if ($chkEmail->fetch()) {
        adminResponderErro("Este e-mail já está em uso por outra conta.", 409);
    }

    $vincularExistente = !empty($_POST['vincular_existente']);
    $erroDa = null;
    if (!chamarDirectAdminEmailPop($vincularExistente ? 'modify' : 'create', $email, $senha, $erroDa)) {
        adminResponderErro($erroDa ?: "Erro ao configurar conta de e-mail no servidor.", 502);
    }

    $hash = password_hash($senha, PASSWORD_DEFAULT);
    $ins = $pdo->prepare("
        INSERT INTO usuarios (equipe_id, usuario, email, email_recuperacao, senha, admin)
        VALUES (:equipe_id, :usuario, :email, :email_recuperacao, :senha, 1)
    ");
    $ins->execute([
        ':equipe_id' => (int)$membro['id'],
        ':usuario' => $membro['nick'],
        ':email' => mb_strtolower($email, 'UTF-8'),
        ':email_recuperacao' => $emailRecuperacao !== '' ? mb_strtolower($emailRecuperacao, 'UTF-8') : null,
        ':senha' => $hash,
    ]);
    $novoUsuarioId = (int)$pdo->lastInsertId();
    registrarLogAdmin($pdo, 'criar', 'usuarios', "Criou usuário admin '{$membro['nick']}' (" . mb_strtolower($email, 'UTF-8') . ")", $novoUsuarioId ?: null);

    adminResponderJson([
        "success" => true,
        "mensagem" => "Conta criada para '{$membro['nick']}' com sucesso!",
    ]);
} catch (PDOException $e) {
    error_log("Erro ao criar usuário admin: " . $e->getMessage());
    adminResponderErro("Erro ao salvar usuário no banco de dados.", 500);
}
