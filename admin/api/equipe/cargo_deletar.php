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
if ($id <= 0) {
    adminResponderErro("ID do cargo inválido.", 400, $redirect);
}
if (!isset($pdo) || !$pdo instanceof PDO) {
    adminResponderErro("Erro de conexão com o banco de dados.", 500, $redirect);
}

try {
    $stmtCargo = $pdo->prepare("SELECT id, nome FROM equipe_cargos WHERE id = :id LIMIT 1");
    $stmtCargo->execute([':id' => $id]);
    $cargo = $stmtCargo->fetch(PDO::FETCH_ASSOC);

    if (!$cargo) {
        adminResponderErro("Cargo não encontrado.", 404, $redirect);
    }

    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM equipe WHERE cargo = :nome");
    $stmtCount->execute([':nome' => $cargo['nome']]);
    $membrosCount = (int)$stmtCount->fetchColumn();

    if ($membrosCount > 0) {
        $msg = "Não é possível excluir o cargo '{$cargo['nome']}' pois existem {$membrosCount} membro(s) vinculados a ele. Altere ou remova os membros primeiro.";
        adminResponderErro($msg, 400, $redirect);
    }

    $stmtDel = $pdo->prepare("DELETE FROM equipe_cargos WHERE id = :id");
    $stmtDel->execute([':id' => $id]);
    registrarLogAdmin($pdo, 'deletar', 'equipe', "Deletou cargo '{$cargo['nome']}' (#{$id})", $id);
    adminInvalidarCache('equipe');

    if ($isAjax) {
        adminResponderJson(["success" => true, "id" => $id]);
    }

    header("Location: {$redirect}?sucesso=deletado");
    exit;
} catch (Exception $e) {
    error_log("Erro ao excluir cargo: " . $e->getMessage());
    adminResponderErro("Erro no banco de dados ao excluir cargo.", 500, $redirect);
}
