<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../parceiros/parceiro_upload.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/parceiros/';

if ($id <= 0) {
    adminResponderErro("ID inválido.", 400, $isAjax ? null : $redirect);
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmt = $pdo->prepare("SELECT nome, foto FROM parceiros WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $parceiro = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($parceiro) {
            $del = $pdo->prepare("DELETE FROM parceiros WHERE id = :id");
            $del->execute([':id' => $id]);
            registrarLogAdmin($pdo, 'deletar', 'parceiros', "Deletou parceiro '{$parceiro['nome']}' (#{$id})", $id);
            adminInvalidarCache('parceiros');

            if (!empty($parceiro['foto'])) {
                apagarFotoParceiroAntigaSeForUpload($parceiro['foto'], '');
            }

            if ($isAjax) {
                adminResponderJson(["success" => true]);
            }
            header("Location: {$redirect}?msg=" . urlencode("Parceiro '{$parceiro['nome']}' excluído com sucesso!"));
            exit;
        }
        adminResponderErro("Parceiro não encontrado.", 404, $isAjax ? null : $redirect);
    } catch (Exception $e) {
        error_log("Erro ao deletar parceiro: " . $e->getMessage());
        adminResponderErro("Erro interno no banco de dados.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
