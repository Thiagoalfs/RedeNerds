<?php
declare(strict_types=1);

require_once __DIR__ . '/../../sessao.php';
require_once __DIR__ . '/../../includes/api_helper.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/modpacks_helper.php';
require_once __DIR__ . '/_helper.php';

exigirCSRF();

$pdo = modpackAdminExigirPdo();
$input = adminLerInput();

$id = (int)($input['id'] ?? 0);
if ($id <= 0) {
    adminResponderErro('ID da versão inválido.', 400);
}

try {
    $stmtV = $pdo->prepare(
        'SELECT v.id, v.modpack_id, v.versao, v.arquivo_path, v.is_latest, m.nome AS modpack_nome
         FROM modpack_versoes v
         INNER JOIN modpacks m ON m.id = v.modpack_id
         WHERE v.id = :id
         LIMIT 1'
    );
    $stmtV->execute([':id' => $id]);
    $row = $stmtV->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('admin/api/modpacks/versao_deletar.php erro ao buscar versão: ' . $e->getMessage());
    adminResponderErro('Erro ao buscar versão no banco de dados.', 500);
}

if (!$row) {
    adminResponderErro('Versão do modpack não encontrada.', 404);
}

$modpackId = (int)$row['modpack_id'];
$eraLatest = ((int)$row['is_latest'] === 1);

try {
    $pdo->beginTransaction();

    $del = $pdo->prepare('DELETE FROM modpack_versoes WHERE id = :id');
    $del->execute([':id' => $id]);

    $novaVersaoAtualId = null;
    if ($eraLatest) {
        $novaVersaoAtualId = modpackPromoverProximaVersaoAtual($pdo, $modpackId);
    }

    $pdo->prepare('UPDATE modpacks SET updated_at = NOW() WHERE id = :modpack_id')
        ->execute([':modpack_id' => $modpackId]);

    $pdo->commit();

    if (!empty($row['arquivo_path'])) {
        modpackRemoverArquivoSeguro((string)$row['arquivo_path']);
    }

    registrarLogAdmin(
        $pdo,
        'deletar',
        'modpacks',
        "Deletou versão '{$row['versao']}' do modpack '{$row['modpack_nome']}' (#{$id})",
        $id
    );
    adminInvalidarCache('modpacks');

    $msg = "Versão '{$row['versao']}' excluída com sucesso!";
    adminResponderJson([
        'status' => 'ok',
        'success' => true,
        'message' => $msg,
        'mensagem' => $msg,
        'nova_versao_atual_id' => $novaVersaoAtualId,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('admin/api/modpacks/versao_deletar.php erro PDO: ' . $e->getMessage());
    adminResponderErro('Erro ao excluir versão no banco de dados.', 500);
}
