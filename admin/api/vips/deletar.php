<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../vips/kit_upload.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/vips/';

if ($id <= 0) {
    adminResponderErro($isAjax ? "ID inválido." : "ID de VIP inválido.", 400, $isAjax ? null : $redirect);
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmt = $pdo->prepare("SELECT nome, imagem_kit FROM vips WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $vip = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($vip) {
            $del = $pdo->prepare("DELETE FROM vips WHERE id = :id");
            $del->execute([':id' => $id]);
            apagarImagemKitVipAntigaSeForUpload($vip['imagem_kit'] ?? null, '');
            registrarLogAdmin($pdo, 'deletar', 'vips', "Deletou VIP '{$vip['nome']}' (#{$id})", $id);
            adminInvalidarCache('vips');

            if ($isAjax) {
                adminResponderJson(["success" => true]);
            }
            header("Location: {$redirect}?msg=" . urlencode("VIP '{$vip['nome']}' deletado com sucesso."));
            exit;
        }
        adminResponderErro("VIP não encontrado.", 404, $isAjax ? null : $redirect);
    } catch (Exception $e) {
        error_log("Erro ao deletar VIP: " . $e->getMessage());
        adminResponderErro($isAjax ? "Erro ao deletar VIP." : "Erro ao deletar VIP do banco de dados.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
