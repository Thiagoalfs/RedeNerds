<?php
require_once __DIR__ . "/../../sessao.php";

if (!in_array($_SESSION['cargo_nivel'] ?? null, ['fundador', 'desenvolvedor', 'diretor'], true)) {
    adminResponderErro("Apenas Fundadores, Desenvolvedores e Diretoria podem gerenciar cargos.", 403);
}

$redirect = '/admin/equipe/manage.php';
$isAjax = adminIsAjax();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    adminResponderErro("Método não permitido.", 405, $redirect);
}
exigirCSRF();

$nome = trim((string)($_POST['nome'] ?? ''));
$cor = trim((string)($_POST['cor'] ?? '#27acff'));
$ordem = isset($_POST['ordem']) ? (int)$_POST['ordem'] : 0;

if ($nome === '') {
    adminResponderErro("O nome do cargo é obrigatório.", 400, $redirect);
}
if (mb_strlen($nome) > 100) {
    adminResponderErro("O nome do cargo pode ter no máximo 100 caracteres.", 400, $redirect);
}
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $cor)) {
    $cor = '#27acff';
}
if (!isset($pdo) || !$pdo instanceof PDO) {
    adminResponderErro("Erro de conexão com o banco de dados.", 500, $redirect);
}

try {
    $stmtCheck = $pdo->prepare("SELECT id FROM equipe_cargos WHERE LOWER(nome) = LOWER(:nome) LIMIT 1");
    $stmtCheck->execute([':nome' => $nome]);
    if ($stmtCheck->fetch()) {
        adminResponderErro("Já existe um cargo com este nome.", 409, $redirect);
    }

    if ($ordem <= 0) {
        $maxOrdem = (int)$pdo->query("SELECT MAX(ordem) FROM equipe_cargos")->fetchColumn();
        $ordem = $maxOrdem + 1;
    }

    $stmt = $pdo->prepare("INSERT INTO equipe_cargos (nome, cor, ordem) VALUES (:nome, :cor, :ordem)");
    $stmt->execute([':nome' => $nome, ':cor' => $cor, ':ordem' => $ordem]);
    $newId = (int)$pdo->lastInsertId();
    registrarLogAdmin($pdo, 'criar', 'equipe', "Criou cargo '{$nome}'", $newId ?: null);
    adminInvalidarCache('equipe');

    if ($isAjax) {
        adminResponderJson([
            "success" => true,
            "cargo" => ["id" => $newId, "nome" => $nome, "cor" => $cor, "ordem" => $ordem]
        ]);
    }

    header("Location: {$redirect}?sucesso=criado");
    exit;
} catch (Exception $e) {
    error_log("Erro ao criar cargo: " . $e->getMessage());
    adminResponderErro("Erro no banco de dados ao criar cargo.", 500, $redirect);
}
