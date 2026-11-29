<?php
require_once __DIR__ . "/../../sessao.php";

$redirect = '/admin/wiki/categorias.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    adminResponderErro("Método não permitido.", 405, $redirect);
}
exigirCSRF();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    adminResponderErro("ID de categoria inválido.", 400, $redirect);
}

try {
    $stmtFind = $pdo->prepare("SELECT servidor_id, nome FROM wiki_categorias WHERE id = :id LIMIT 1");
    $stmtFind->execute([':id' => $id]);
    $catAtual = $stmtFind->fetch(PDO::FETCH_ASSOC);
    if (!$catAtual) {
        adminResponderErro("Categoria não encontrada.", 404, $redirect);
    }

    $servidorId = (int)$catAtual['servidor_id'];

    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM wiki_artigos WHERE categoria_id = :id");
    $stmtCount->execute([':id' => $id]);
    $totalArtigos = (int)$stmtCount->fetchColumn();

    if ($totalArtigos > 0) {
        adminResponderErro(
            "Não é possível excluir esta categoria porque existem {$totalArtigos} artigo(s) vinculados a ela. Mova ou exclua os artigos primeiro.",
            400,
            "{$redirect}?servidor_id={$servidorId}"
        );
    }

    $stmtDelete = $pdo->prepare("DELETE FROM wiki_categorias WHERE id = :id");
    $stmtDelete->execute([':id' => $id]);
    registrarLogAdmin($pdo, 'deletar', 'wiki_categorias', "Deletou categoria da wiki '{$catAtual['nome']}' (#{$id})", $id);

    if (adminIsAjax()) {
        adminResponderJson(["success" => true, "mensagem" => "Categoria excluída com sucesso."]);
    }
    header("Location: {$redirect}?servidor_id={$servidorId}&sucesso=deletado");
    exit;
} catch (Exception $e) {
    error_log("Erro ao excluir categoria da wiki: " . $e->getMessage());
    adminResponderErro("Erro ao excluir categoria no banco de dados.", 500, $redirect);
}
