<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();

if ($id > 0 && isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmt = $pdo->prepare("SELECT nome FROM chaves WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $chave = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($chave) {
            $del = $pdo->prepare("DELETE FROM chaves WHERE id = :id");
            $del->execute([':id' => $id]);
            registrarLogAdmin($pdo, 'deletar', 'chaves', "Deletou chave '{$chave['nome']}' (#{$id})", $id);
            adminInvalidarCache('chaves');

            if ($isAjax) {
                adminResponderJson(["success" => true, "mensagem" => "Pacote '{$chave['nome']}' excluído com sucesso!"]);
            }
            header("Location: /admin/chaves/?msg=" . urlencode("Pacote '{$chave['nome']}' excluído com sucesso!"));
            exit;
        }
        if ($isAjax) {
            adminResponderErro("Chave não encontrada.", 404);
        }
    } catch (Exception $e) {
        error_log("Erro ao deletar chave: " . $e->getMessage());
        adminResponderErro("Erro ao deletar pacote.", 500, $isAjax ? null : '/admin/chaves/');
    }
}

header("Location: /admin/chaves/");
exit;
