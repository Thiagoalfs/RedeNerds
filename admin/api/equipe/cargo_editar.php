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

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$nome = trim((string)($_POST['nome'] ?? ''));
$cor = trim((string)($_POST['cor'] ?? '#27acff'));
$ordem = isset($_POST['ordem']) ? (int)$_POST['ordem'] : 0;

if ($id <= 0 || $nome === '') {
    adminResponderErro("Identificador e nome do cargo são obrigatórios.", 400, $redirect);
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
    $stmtCargo = $pdo->prepare("SELECT id, nome, cor, ordem FROM equipe_cargos WHERE id = :id LIMIT 1");
    $stmtCargo->execute([':id' => $id]);
    $cargoAtual = $stmtCargo->fetch(PDO::FETCH_ASSOC);

    if (!$cargoAtual) {
        adminResponderErro("Cargo não encontrado.", 404, $redirect);
    }

    $nomeAntigo = $cargoAtual['nome'];

    $stmtCheck = $pdo->prepare("SELECT id FROM equipe_cargos WHERE LOWER(nome) = LOWER(:nome) AND id != :id LIMIT 1");
    $stmtCheck->execute([':nome' => $nome, ':id' => $id]);
    if ($stmtCheck->fetch()) {
        adminResponderErro("Já existe outro cargo com este nome.", 409, $redirect);
    }

    $versaoHash = trim((string)($_POST['_versao_hash'] ?? ''));
    $pdo->beginTransaction();
    exigirConcorrenciaEdicao($pdo, 'equipe_cargos', $id, $versaoHash, [], $isAjax, $redirect);

    $stmtUpd = $pdo->prepare("UPDATE equipe_cargos SET nome = :nome, cor = :cor, ordem = :ordem WHERE id = :id");
    $stmtUpd->execute([':nome' => $nome, ':cor' => $cor, ':ordem' => $ordem, ':id' => $id]);

    if ($nomeAntigo !== $nome) {
        $stmtSync = $pdo->prepare("UPDATE equipe SET cargo = :novo_nome WHERE cargo = :antigo_nome");
        $stmtSync->execute([':novo_nome' => $nome, ':antigo_nome' => $nomeAntigo]);
    }

    $pdo->commit();
    registrarLogAdmin($pdo, 'editar', 'equipe', "Editou cargo '{$nome}' (#{$id})", $id);
    adminInvalidarCache('equipe');

    if ($isAjax) {
        adminResponderJson([
            "success" => true,
            "cargo" => ["id" => $id, "nome" => $nome, "cor" => $cor, "ordem" => $ordem]
        ]);
    }

    header("Location: {$redirect}?sucesso=editado");
    exit;
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Erro ao editar cargo: " . $e->getMessage());
    adminResponderErro("Erro no banco de dados ao editar cargo.", 500, $redirect);
}
