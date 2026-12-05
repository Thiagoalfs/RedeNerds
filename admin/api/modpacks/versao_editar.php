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
    $stmtAtual = $pdo->prepare(
        'SELECT v.*, m.nome AS modpack_nome, m.slug AS modpack_slug
         FROM modpack_versoes v
         INNER JOIN modpacks m ON m.id = v.modpack_id
         WHERE v.id = :id
         LIMIT 1'
    );
    $stmtAtual->execute([':id' => $id]);
    $atual = $stmtAtual->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('admin/api/modpacks/versao_editar.php erro ao buscar versão: ' . $e->getMessage());
    adminResponderErro('Erro ao buscar versão no banco de dados.', 500);
}

if (!$atual) {
    adminResponderErro('Versão do modpack não encontrada.', 404);
}

$modpackId = (int)$atual['modpack_id'];

$versao = array_key_exists('versao', $input) ? trim((string)$input['versao']) : (string)$atual['versao'];
if ($versao === '' || !modpackValidarVersao($versao)) {
    adminResponderErro('Informe uma versão válida (ex: 1.0.0, 1.2.0-beta; apenas letras, números, ".", "_", "+" ou "-").', 400);
}

try {
    $stmtDup = $pdo->prepare(
        'SELECT id FROM modpack_versoes WHERE modpack_id = :modpack_id AND versao = :versao AND id <> :id LIMIT 1'
    );
    $stmtDup->execute([':modpack_id' => $modpackId, ':versao' => $versao, ':id' => $id]);
    if ($stmtDup->fetchColumn()) {
        adminResponderErro("Já existe outra versão '{$versao}' cadastrada neste modpack.", 409);
    }
} catch (PDOException $e) {
    error_log('admin/api/modpacks/versao_editar.php erro ao validar duplicidade: ' . $e->getMessage());
    adminResponderErro('Erro ao validar versão no banco de dados.', 500);
}

$changelog = array_key_exists('changelog', $input)
    ? (trim((string)$input['changelog']) !== '' ? trim((string)$input['changelog']) : null)
    : ($atual['changelog'] !== null ? (string)$atual['changelog'] : null);

$arquivoUrl = $atual['arquivo_url'] !== null ? (string)$atual['arquivo_url'] : null;
if ((string)$atual['tipo_origem'] === 'url' && array_key_exists('arquivo_url', $input)) {
    $urlInformada = trim((string)$input['arquivo_url']);
    if (!modpackAdminValidarUrlHttp($urlInformada)) {
        adminResponderErro('Informe uma URL externa válida iniciando com http:// ou https:// (máx. 500 caracteres).', 400);
    }
    $arquivoUrl = $urlInformada;
}

$nomeArquivo = (string)$atual['nome_arquivo'];
if (array_key_exists('nome_arquivo', $input)) {
    $nomeInformado = trim((string)$input['nome_arquivo']);
    if ($nomeInformado !== '') {
        $nomeArquivo = mb_substr($nomeInformado, 0, 255, 'UTF-8');
    }
}

$ativo = array_key_exists('ativo', $input)
    ? modpackAdminParseBool($input['ativo'])
    : (int)$atual['ativo'];

$eraLatest = ((int)$atual['is_latest'] === 1);
$novoIsLatest = ($ativo === 0 && $eraLatest) ? 0 : ($eraLatest ? 1 : 0);

try {
    $pdo->beginTransaction();

    $stmtUp = $pdo->prepare(
        'UPDATE modpack_versoes
         SET versao = :versao, changelog = :changelog, arquivo_url = :arquivo_url,
             nome_arquivo = :nome_arquivo, ativo = :ativo, is_latest = :is_latest
         WHERE id = :id'
    );
    $stmtUp->execute([
        ':versao' => $versao,
        ':changelog' => $changelog,
        ':arquivo_url' => $arquivoUrl,
        ':nome_arquivo' => $nomeArquivo,
        ':ativo' => $ativo,
        ':is_latest' => $novoIsLatest,
        ':id' => $id,
    ]);

    if ($ativo === 0 && $eraLatest) {
        modpackPromoverProximaVersaoAtual($pdo, $modpackId);
    } elseif ($ativo === 1) {
        $stmtHasLatest = $pdo->prepare(
            'SELECT COUNT(*) FROM modpack_versoes WHERE modpack_id = :modpack_id AND ativo = 1 AND is_latest = 1'
        );
        $stmtHasLatest->execute([':modpack_id' => $modpackId]);
        if ((int)$stmtHasLatest->fetchColumn() === 0) {
            modpackPromoverProximaVersaoAtual($pdo, $modpackId);
        }
    }

    $pdo->prepare('UPDATE modpacks SET updated_at = NOW() WHERE id = :modpack_id')
        ->execute([':modpack_id' => $modpackId]);

    $pdo->commit();

    registrarLogAdmin(
        $pdo,
        'editar',
        'modpacks',
        "Editou versão '{$versao}' do modpack '{$atual['modpack_nome']}' (#{$id})",
        $id
    );
    adminInvalidarCache('modpacks');

    $busca = $pdo->prepare('SELECT * FROM modpack_versoes WHERE id = :id LIMIT 1');
    $busca->execute([':id' => $id]);
    $versaoAtualizada = $busca->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($versaoAtualizada) {
        $versaoAtualizada['id'] = (int)$versaoAtualizada['id'];
        $versaoAtualizada['modpack_id'] = (int)$versaoAtualizada['modpack_id'];
        $versaoAtualizada['is_latest'] = (int)$versaoAtualizada['is_latest'];
        $versaoAtualizada['ativo'] = (int)$versaoAtualizada['ativo'];
        $versaoAtualizada['downloads'] = (int)$versaoAtualizada['downloads'];
        $versaoAtualizada['tamanho_bytes'] = $versaoAtualizada['tamanho_bytes'] !== null ? (int)$versaoAtualizada['tamanho_bytes'] : null;
        $versaoAtualizada['tamanho_formatado'] = modpackFormatarTamanho($versaoAtualizada['tamanho_bytes']);
        $versaoAtualizada['urls'] = modpackUrlsPublicas((string)$atual['modpack_slug'], (string)$versaoAtualizada['versao']);
    }

    adminResponderJson([
        'status' => 'ok',
        'success' => true,
        'message' => 'Versão atualizada com sucesso!',
        'mensagem' => 'Versão atualizada com sucesso!',
        'versao' => $versaoAtualizada,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('admin/api/modpacks/versao_editar.php erro PDO: ' . $e->getMessage());
    adminResponderErro('Erro ao atualizar versão no banco de dados.', 500);
}
