<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/servidores/';

if ($id > 0 && isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmt = $pdo->prepare("SELECT servername FROM servidores WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $srv = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($srv) {
            $del = $pdo->prepare("DELETE FROM servidores WHERE id = :id");
            $del->execute([':id' => $id]);
            registrarLogAdmin($pdo, 'deletar', 'servidores', "Deletou servidor '{$srv['servername']}' (#{$id})", $id);
            adminInvalidarCache('servidores');

            if ($isAjax) {
                adminResponderJson(["success" => true]);
            }
            header("Location: {$redirect}?msg=" . urlencode("Servidor '{$srv['servername']}' deletado com sucesso."));
            exit;
        }
        adminResponderErro("Servidor não encontrado.", 404, $isAjax ? null : $redirect);
    } catch (Exception $e) {
        error_log("Erro ao deletar servidor: " . $e->getMessage());
        adminResponderErro("Erro ao deletar servidor.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
