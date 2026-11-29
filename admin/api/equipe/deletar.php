<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/equipe/';

if ($id <= 0) {
    adminResponderErro("ID inválido.", 400, $isAjax ? null : $redirect);
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmt = $pdo->prepare("SELECT nick, cargo FROM equipe WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $membro = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($membro) {
            if (!coordenadorPodeGerenciarCargo($_SESSION['cargo_nivel'] ?? null, $membro['cargo'])) {
                adminResponderErro("Seu cargo não pode remover membros da Diretoria ou Fundadores.", 403, $isAjax ? null : $redirect);
            }
            $del = $pdo->prepare("DELETE FROM equipe WHERE id = :id");
            $del->execute([':id' => $id]);
            registrarLogAdmin($pdo, 'deletar', 'equipe', "Removeu membro '{$membro['nick']}' (#{$id}) da equipe", $id);
            adminInvalidarCache('equipe');

            if ($isAjax) {
                adminResponderJson(["success" => true]);
            }
            header("Location: {$redirect}?msg=" . urlencode("Membro '{$membro['nick']}' removido com sucesso!"));
            exit;
        }
        adminResponderErro("Membro não encontrado.", 404, $isAjax ? null : $redirect);
    } catch (Exception $e) {
        error_log("Erro ao remover membro da equipe: " . $e->getMessage());
        adminResponderErro("Erro ao remover membro da equipe.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
