<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();

if ($id > 0 && isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmt = $pdo->prepare("DELETE FROM wiki_artigos WHERE id = :id");
        $stmt->execute([':id' => $id]);
        registrarLogAdmin($pdo, 'deletar', 'wiki', "Deletou artigo da wiki (#{$id})", $id);
        if ($isAjax) {
            adminResponderJson(["success" => true]);
        }
    } catch (Exception $e) {
        error_log("Erro ao deletar artigo wiki: " . $e->getMessage());
        adminResponderErro("Erro ao deletar artigo", 500, $isAjax ? null : '/admin/wiki/');
    }
}

if ($isAjax) {
    adminResponderErro("ID inválido.", 400);
}
header("Location: /admin/wiki/");
exit;
