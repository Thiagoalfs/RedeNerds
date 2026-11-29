<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../noticias/webhook_helper.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/noticias/';

if ($id <= 0) {
    adminResponderErro("ID inválido.", 400, $isAjax ? null : $redirect);
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $stmt = $pdo->prepare("SELECT titulo, category, categoria_envio, discord_msg_id FROM novidades WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $noticia = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($noticia) {
            $del = $pdo->prepare("DELETE FROM novidades WHERE id = :id");
            $del->execute([':id' => $id]);
            registrarLogAdmin($pdo, 'deletar', 'noticias', "Deletou notícia '{$noticia['titulo']}' (#{$id})", $id);
            adminInvalidarCache('novidades');

            if (!empty($noticia['discord_msg_id'])) {
                deletarWebhookDiscord($noticia['categoria_envio'], $noticia['discord_msg_id'], (string)($noticia['category'] ?? ''), $pdo);
            }

            if ($isAjax) {
                adminResponderJson(["success" => true]);
            }
            header("Location: {$redirect}?msg=" . urlencode("Novidade '{$noticia['titulo']}' excluída com sucesso!"));
            exit;
        }
        adminResponderErro("Novidade não encontrada.", 404, $isAjax ? null : $redirect);
    } catch (Exception $e) {
        error_log("Erro ao deletar novidade: " . $e->getMessage());
        adminResponderErro("Erro ao deletar novidade.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
