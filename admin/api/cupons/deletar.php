<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/cupons/';

if ($id <= 0) {
    adminResponderErro("ID inválido.", 400, $isAjax ? null : $redirect);
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmt = $pdo->prepare("SELECT codigo FROM cupons WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $cupom = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($cupom) {
            $del = $pdo->prepare("DELETE FROM cupons WHERE id = :id");
            $del->execute([':id' => $id]);
            registrarLogAdmin($pdo, 'deletar', 'cupons', "Deletou cupom '{$cupom['codigo']}' (#{$id})", $id);

            if ($isAjax) {
                adminResponderJson(["success" => true]);
            }
            header("Location: {$redirect}?msg=" . urlencode("Cupom '{$cupom['codigo']}' deletado com sucesso!"));
            exit;
        }
        adminResponderErro("Cupom não encontrado.", 404, $isAjax ? null : $redirect);
    } catch (Exception $e) {
        error_log("Erro ao deletar cupom: " . $e->getMessage());
        adminResponderErro("Erro ao deletar cupom.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
