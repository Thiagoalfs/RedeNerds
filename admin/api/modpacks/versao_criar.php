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

$modpackId = (int)($input['modpack_id'] ?? 0);
if ($modpackId <= 0) {
    adminResponderErro('ID do modpack inválido.', 400);
}

try {
    $stmtModpack = $pdo->prepare('SELECT id, nome, slug FROM modpacks WHERE id = :id LIMIT 1');
    $stmtModpack->execute([':id' => $modpackId]);
    $modpack = $stmtModpack->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('admin/api/modpacks/versao_criar.php erro ao buscar modpack: ' . $e->getMessage());
    adminResponderErro('Erro ao buscar modpack no banco de dados.', 500);
}

if (!$modpack) {
    adminResponderErro('Modpack não encontrado.', 404);
}

$versao = trim((string)($input['versao'] ?? ''));
if ($versao === '' || !modpackValidarVersao($versao)) {
    adminResponderErro('Informe uma versão válida (ex: 1.0.0, 1.2.0-beta; apenas letras, números, ".", "_", "+" ou "-").', 400);
}

try {
    $stmtDup = $pdo->prepare('SELECT id FROM modpack_versoes WHERE modpack_id = :modpack_id AND versao = :versao LIMIT 1');
    $stmtDup->execute([':modpack_id' => $modpackId, ':versao' => $versao]);
    if ($stmtDup->fetchColumn()) {
        adminResponderErro("A versão '{$versao}' já existe para este modpack.", 409);
    }

    $stmtUltima = $pdo->prepare(
        'SELECT versao FROM modpack_versoes WHERE modpack_id = :modpack_id ORDER BY created_at DESC, id DESC LIMIT 1'
    );
    $stmtUltima->execute([':modpack_id' => $modpackId]);
    $ultimaVersao = $stmtUltima->fetchColumn();
    if (is_string($ultimaVersao) && $ultimaVersao !== '') {
        $cmp = modpackCompararVersoes($versao, $ultimaVersao);
        if ($cmp < 0) {
            adminResponderErro("A versão '{$versao}' não pode ser menor que a versão mais recente adicionada ('{$ultimaVersao}').", 400);
        }
        if ($cmp === 0) {
            adminResponderErro("A versão '{$versao}' é equivalente à versão mais recente adicionada ('{$ultimaVersao}'). Informe uma versão superior.", 409);
        }
    }
} catch (PDOException $e) {
    error_log('admin/api/modpacks/versao_criar.php erro ao validar duplicidade: ' . $e->getMessage());
    adminResponderErro('Erro ao validar versão no banco de dados.', 500);
}

$changelogRaw = trim((string)($input['changelog'] ?? ''));
$changelog = $changelogRaw !== '' ? $changelogRaw : null;

$tipoOrigem = strtolower(trim((string)($input['tipo_origem'] ?? 'upload')));
if (!in_array($tipoOrigem, ['upload', 'url'], true)) {
    adminResponderErro("Tipo de origem inválido. Use 'upload' ou 'url'.", 400);
}

$isLatestInput = array_key_exists('is_latest', $input) ? modpackAdminParseBool($input['is_latest']) : 1;
$ativo = array_key_exists('ativo', $input) ? modpackAdminParseBool($input['ativo']) : 1;

$arquivoPath = null;
$arquivoUrl = null;
$nomeArquivo = '';
$tamanhoBytes = null;
$sha256 = null;

if ($tipoOrigem === 'upload') {
    $arquivo = $_FILES['arquivo'] ?? null;
    if (!is_array($arquivo)) {
        adminResponderErro('Nenhum arquivo de modpack foi enviado.', 400);
    }
    $up = modpackProcessarUploadArquivo($arquivo, (string)$modpack['slug'], $versao);
    if (!$up['ok']) {
        adminResponderErro((string)$up['erro'], (int)($up['status'] ?? 400));
    }
    $arquivoPath = (string)$up['arquivo_path'];
    $nomeArquivo = (string)$up['nome_arquivo'];
    $tamanhoBytes = (int)$up['tamanho_bytes'];
    $sha256 = (string)$up['sha256'];
} else {
    $arquivoUrl = trim((string)($input['arquivo_url'] ?? ''));
    if (!modpackAdminValidarUrlHttp($arquivoUrl)) {
        adminResponderErro('Informe uma URL externa válida iniciando com http:// ou https:// (máx. 500 caracteres).', 400);
    }

    $nomeInformado = trim((string)($input['nome_arquivo'] ?? ''));
    if ($nomeInformado !== '') {
        $nomeArquivo = $nomeInformado;
    } else {
        $urlPath = (string)(parse_url($arquivoUrl, PHP_URL_PATH) ?? '');
        $baseUrlPath = trim((string)basename($urlPath));
        if ($baseUrlPath !== '' && $baseUrlPath !== '.' && $baseUrlPath !== '..' && $baseUrlPath !== '/') {
            $nomeArquivo = $baseUrlPath;
        } else {
            $nomeArquivo = $modpack['slug'] . '-v' . $versao . '.zip';
        }
    }
    $nomeArquivo = mb_substr($nomeArquivo, 0, 255, 'UTF-8');

    if (isset($input['tamanho_bytes']) && $input['tamanho_bytes'] !== '' && is_numeric($input['tamanho_bytes'])) {
        $tam = (int)$input['tamanho_bytes'];
        if ($tam >= 0) {
            $tamanhoBytes = $tam;
        }
    }

    $shaInformado = strtolower(trim((string)($input['sha256'] ?? '')));
    if ($shaInformado !== '' && preg_match('/^[a-f0-9]{64}$/', $shaInformado) === 1) {
        $sha256 = $shaInformado;
    }
}

try {
    $pdo->beginTransaction();

    $stmtTemAtiva = $pdo->prepare('SELECT COUNT(*) FROM modpack_versoes WHERE modpack_id = :modpack_id AND ativo = 1 FOR UPDATE');
    $stmtTemAtiva->execute([':modpack_id' => $modpackId]);
    $temVersaoAtiva = ((int)$stmtTemAtiva->fetchColumn()) > 0;

    $definirLatest = ($ativo === 1 && ($isLatestInput === 1 || !$temVersaoAtiva)) ? 1 : 0;

    if ($definirLatest === 1) {
        $pdo->prepare('UPDATE modpack_versoes SET is_latest = 0 WHERE modpack_id = :modpack_id')
            ->execute([':modpack_id' => $modpackId]);
    }

    $autor = obterAutorLogadoEquipe($pdo);
    $stmtIns = $pdo->prepare(
        'INSERT INTO modpack_versoes
            (modpack_id, versao, changelog, tipo_origem, arquivo_path, arquivo_url, nome_arquivo, tamanho_bytes, sha256, is_latest, ativo, criado_por)
         VALUES
            (:modpack_id, :versao, :changelog, :tipo_origem, :arquivo_path, :arquivo_url, :nome_arquivo, :tamanho_bytes, :sha256, :is_latest, :ativo, :criado_por)'
    );
    $stmtIns->execute([
        ':modpack_id' => $modpackId,
        ':versao' => $versao,
        ':changelog' => $changelog,
        ':tipo_origem' => $tipoOrigem,
        ':arquivo_path' => $arquivoPath,
        ':arquivo_url' => $arquivoUrl,
        ':nome_arquivo' => $nomeArquivo,
        ':tamanho_bytes' => $tamanhoBytes,
        ':sha256' => $sha256,
        ':is_latest' => $definirLatest,
        ':ativo' => $ativo,
        ':criado_por' => $autor !== '' ? $autor : null,
    ]);

    $novaVersaoId = (int)$pdo->lastInsertId();

    $pdo->prepare('UPDATE modpacks SET updated_at = NOW() WHERE id = :modpack_id')
        ->execute([':modpack_id' => $modpackId]);

    $pdo->commit();

    registrarLogAdmin(
        $pdo,
        'criar',
        'modpacks',
        "Publicou versão '{$versao}' no modpack '{$modpack['nome']}' (#{$modpackId})",
        $novaVersaoId
    );
    adminInvalidarCache('modpacks');

    $busca = $pdo->prepare('SELECT * FROM modpack_versoes WHERE id = :id LIMIT 1');
    $busca->execute([':id' => $novaVersaoId]);
    $versaoRow = $busca->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($versaoRow) {
        $versaoRow['id'] = (int)$versaoRow['id'];
        $versaoRow['modpack_id'] = (int)$versaoRow['modpack_id'];
        $versaoRow['is_latest'] = (int)$versaoRow['is_latest'];
        $versaoRow['ativo'] = (int)$versaoRow['ativo'];
        $versaoRow['downloads'] = (int)$versaoRow['downloads'];
        $versaoRow['tamanho_bytes'] = $versaoRow['tamanho_bytes'] !== null ? (int)$versaoRow['tamanho_bytes'] : null;
        $versaoRow['tamanho_formatado'] = modpackFormatarTamanho($versaoRow['tamanho_bytes']);
        $versaoRow['urls'] = modpackUrlsPublicas((string)$modpack['slug'], (string)$versaoRow['versao']);
    }

    adminResponderJson([
        'status' => 'ok',
        'success' => true,
        'message' => "Versão '{$versao}' publicada com sucesso!",
        'mensagem' => "Versão '{$versao}' publicada com sucesso!",
        'id' => $novaVersaoId,
        'versao' => $versaoRow,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($arquivoPath !== null) {
        modpackRemoverArquivoSeguro($arquivoPath);
    }
    error_log('admin/api/modpacks/versao_criar.php erro PDO: ' . $e->getMessage());
    adminResponderErro('Erro ao salvar versão do modpack no banco de dados.', 500);
}
