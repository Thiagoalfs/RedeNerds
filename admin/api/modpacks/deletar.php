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
$id = isset($input['id']) ? (int)$input['id'] : 0;

if ($id <= 0) {
    adminResponderErro('ID do modpack inválido.', 400);
}

try {
    $stmtModpack = $pdo->prepare('SELECT id, nome, slug, foto, banner FROM modpacks WHERE id = :id LIMIT 1');
    $stmtModpack->execute([':id' => $id]);
    $modpack = $stmtModpack->fetch(PDO::FETCH_ASSOC);

    if (!$modpack) {
        adminResponderErro('Modpack não encontrado.', 404);
    }

    $stmtArquivos = $pdo->prepare('SELECT arquivo_path FROM modpack_versoes WHERE modpack_id = :id AND arquivo_path IS NOT NULL');
    $stmtArquivos->execute([':id' => $id]);
    $arquivosVersoes = $stmtArquivos->fetchAll(PDO::FETCH_COLUMN) ?: [];

    $del = $pdo->prepare('DELETE FROM modpacks WHERE id = :id');
    $del->execute([':id' => $id]);

    modpackRemoverArquivoSeguro($modpack['foto'] ?? null);
    modpackRemoverArquivoSeguro($modpack['banner'] ?? null);
    foreach ($arquivosVersoes as $arquivoPath) {
        modpackRemoverArquivoSeguro((string)$arquivoPath);
    }

    // Remove diretório de arquivos do modpack caso tenha ficado vazio
    $slugDir = modpackProjectRoot() . '/assets/modpacks/arquivos/' . modpackNormalizarSlug((string)$modpack['slug']);
    if (is_dir($slugDir)) {
        @rmdir($slugDir);
    }

    registrarLogAdmin($pdo, 'deletar', 'modpacks', "Deletou modpack '{$modpack['nome']}' (#{$id})", $id);
    adminInvalidarCache('modpacks');

    $msg = "Modpack '{$modpack['nome']}' excluído com sucesso!";
    adminResponderJson([
        'status' => 'ok',
        'success' => true,
        'message' => $msg,
        'mensagem' => $msg,
    ]);
} catch (PDOException $e) {
    error_log('admin/api/modpacks/deletar.php erro PDO: ' . $e->getMessage());
    adminResponderErro('Erro ao excluir modpack no banco de dados.', 500);
}
