<?php
require_once __DIR__ . "/../../sessao.php";

$redirect = '/admin/wiki/categorias.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    adminResponderErro("Método não permitido.", 405, $redirect);
}
exigirCSRF();

$id = (int)($_POST['id'] ?? 0);
$nome = trim((string)($_POST['nome'] ?? ''));
$icone = trim((string)($_POST['icone'] ?? 'fa-solid fa-folder')) ?: 'fa-solid fa-folder';
$ordem = (int)($_POST['ordem'] ?? 0);

if ($id <= 0 || $nome === '') {
    adminResponderErro("Dados inválidos para edição.", 400, $redirect);
}

try {
    $versaoHash = trim((string)($_POST['_versao_hash'] ?? ''));
    $pdo->beginTransaction();
    $catAtual = exigirConcorrenciaEdicao($pdo, 'wiki_categorias', $id, $versaoHash, [], adminIsAjax(), $redirect);

    $servidorId = (int)$catAtual['servidor_id'];

    $stmtUpdate = $pdo->prepare("
        UPDATE wiki_categorias
        SET nome = :nome, icone = :icone, ordem = :ordem
        WHERE id = :id
    ");
    $stmtUpdate->execute([
        ':nome'  => $nome,
        ':icone' => $icone,
        ':ordem' => $ordem,
        ':id'    => $id
    ]);
    $pdo->commit();
    registrarLogAdmin($pdo, 'editar', 'wiki_categorias', "Editou categoria da wiki '{$nome}' (#{$id})", $id);

    if (adminIsAjax()) {
        adminResponderJson(["success" => true, "mensagem" => "Categoria atualizada com sucesso."]);
    }
    header("Location: {$redirect}?servidor_id={$servidorId}&sucesso=editado");
    exit;
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Erro ao atualizar categoria da wiki: " . $e->getMessage());
    adminResponderErro("Erro ao atualizar categoria no banco de dados.", 500, $redirect);
}
