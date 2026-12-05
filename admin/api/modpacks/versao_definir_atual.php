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
        'SELECT v.id, v.modpack_id, v.versao, m.nome AS modpack_nome
         FROM modpack_versoes v
         INNER JOIN modpacks m ON m.id = v.modpack_id
         WHERE v.id = :id
         LIMIT 1'
    );
    $stmtV->execute([':id' => $id]);
    $row = $stmtV->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('admin/api/modpacks/versao_definir_atual.php erro ao buscar versão: ' . $e->getMessage());
    adminResponderErro('Erro ao buscar versão no banco de dados.', 500);
}

if (!$row) {
    adminResponderErro('Versão do modpack não encontrada.', 404);
}

$modpackId = (int)$row['modpack_id'];

try {
    $pdo->beginTransaction();

    $pdo->prepare('UPDATE modpack_versoes SET is_latest = 0 WHERE modpack_id = :modpack_id')
        ->execute([':modpack_id' => $modpackId]);

    $pdo->prepare('UPDATE modpack_versoes SET is_latest = 1, ativo = 1 WHERE id = :id')
        ->execute([':id' => $id]);

    $pdo->prepare('UPDATE modpacks SET updated_at = NOW() WHERE id = :modpack_id')
        ->execute([':modpack_id' => $modpackId]);

    $pdo->commit();

    registrarLogAdmin(
        $pdo,
        'editar',
        'modpacks',
        "Definiu versão '{$row['versao']}' como atual do modpack '{$row['modpack_nome']}' (#{$id})",
        $id
    );
    adminInvalidarCache('modpacks');

    $msg = "Versão '{$row['versao']}' definida como atual!";
    adminResponderJson([
        'status' => 'ok',
        'success' => true,
        'message' => $msg,
        'mensagem' => $msg,
        'id' => $id,
        'modpack_id' => $modpackId,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('admin/api/modpacks/versao_definir_atual.php erro PDO: ' . $e->getMessage());
    adminResponderErro('Erro ao definir versão atual no banco de dados.', 500);
}
