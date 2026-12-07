<?php
require_once __DIR__ . "/../../sessao.php";

$redirect = '/admin/chaves/';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    adminResponderJson(["success" => false, "erro" => "Método não permitido. Requisição deve ser POST."], 405);
}
exigirCSRF();

$input = adminLerInput();
$isAjax = adminIsAjax() || (($_POST['ajax'] ?? ($input['ajax'] ?? '')) === '1');

$id = (int)($input['id'] ?? 0);
if ($id <= 0) {
    adminResponderErro("ID de categoria inválido.", 400, $isAjax ? null : $redirect);
}

try {
    $pdo->beginTransaction();

    $stmtFind = $pdo->prepare("SELECT id, nome FROM categorias_pacotes WHERE id = :id LIMIT 1 FOR UPDATE");
    $stmtFind->execute([':id' => $id]);
    $catAtual = $stmtFind->fetch(PDO::FETCH_ASSOC);

    if (!$catAtual) {
        $pdo->rollBack();
        adminResponderErro("Categoria não encontrada.", 404, $isAjax ? null : $redirect);
    }

    $stmtUnlink = $pdo->prepare("UPDATE chaves SET categoria_id = NULL WHERE categoria_id = :id");
    $stmtUnlink->execute([':id' => $id]);

    $stmtDelete = $pdo->prepare("DELETE FROM categorias_pacotes WHERE id = :id");
    $stmtDelete->execute([':id' => $id]);

    $pdo->commit();

    registrarLogAdmin($pdo, 'deletar', 'chaves', "Deletou categoria de pacotes '{$catAtual['nome']}' (#{$id})", $id);
    adminInvalidarCache('chaves');

    if ($isAjax) {
        adminResponderJson([
            "success" => true,
            "mensagem" => "Categoria '{$catAtual['nome']}' excluída com sucesso!",
        ]);
    }

    header("Location: {$redirect}?msg=" . urlencode("Categoria '{$catAtual['nome']}' excluída com sucesso!"));
    exit;
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Erro ao excluir categoria de pacotes: " . $e->getMessage());
    adminResponderErro("Erro ao excluir categoria no banco de dados.", 500, $isAjax ? null : $redirect);
}
