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

$nome = trim((string)($input['nome'] ?? ''));
$slugInformado = trim((string)($input['slug'] ?? ''));
$descricaoRaw = trim((string)($input['descricao'] ?? ''));
$descricao = $descricaoRaw !== '' ? $descricaoRaw : null;
$ativo = array_key_exists('ativo', $input) ? modpackAdminParseBool($input['ativo']) : 1;

if ($nome === '') {
    adminResponderErro('O nome do modpack é obrigatório.', 400);
}
if (mb_strlen($nome, 'UTF-8') > 120) {
    adminResponderErro('O nome do modpack pode ter no máximo 120 caracteres.', 400);
}

$slug = modpackNormalizarSlug($slugInformado !== '' ? $slugInformado : $nome);
if ($slug === '') {
    adminResponderErro('Informe um nome ou slug válido (com letras ou números).', 400);
}

try {
    $stmtCheck = $pdo->prepare('SELECT id FROM modpacks WHERE slug = :slug LIMIT 1');
    $stmtCheck->execute([':slug' => $slug]);
    if ($stmtCheck->fetchColumn()) {
        adminResponderErro("Já existe um modpack cadastrado com o slug '{$slug}'.", 409);
    }
} catch (PDOException $e) {
    error_log('admin/api/modpacks/criar.php erro ao validar slug: ' . $e->getMessage());
    adminResponderErro('Erro ao validar slug no banco de dados.', 500);
}

$fotoSalvar = null;
$bannerSalvar = null;
$versao = trim((string)($input['versao'] ?? ''));
if ($versao === '' || !modpackValidarVersao($versao)) {
    adminResponderErro('Informe a versão inicial válida do modpack (ex: 1.0.0; apenas letras, números, ".", "_", "+" ou "-").', 400);
}

$changelogRaw = trim((string)($input['changelog'] ?? ''));
$changelog = $changelogRaw !== '' ? $changelogRaw : null;

$tipoOrigem = strtolower(trim((string)($input['tipo_origem'] ?? 'upload')));
if (!in_array($tipoOrigem, ['upload', 'url'], true)) {
    adminResponderErro("Tipo de origem inválido para a versão inicial. Use 'upload' ou 'url'.", 400);
}

$arquivoPath = null;
$arquivoUrl = null;
$nomeArquivo = '';
$tamanhoBytes = null;
$sha256 = null;

if ($tipoOrigem === 'upload') {
    $arquivo = $_FILES['arquivo'] ?? null;
    if (!is_array($arquivo) || (int)($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        adminResponderErro('Envie o arquivo da primeira versão do modpack.', 400);
    }
} else {
    $arquivoUrl = trim((string)($input['arquivo_url'] ?? ''));
    if (!modpackAdminValidarUrlHttp($arquivoUrl)) {
        adminResponderErro('Informe uma URL externa válida para a versão inicial começando com http:// ou https:// (máx. 500 caracteres).', 400);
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
            $nomeArquivo = $slug . '-v' . $versao . '.zip';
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

if (isset($_FILES['foto']) && is_array($_FILES['foto']) && (int)($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $upload = modpackAdminProcessarCapa($_FILES['foto']);
    if (!$upload['ok']) {
        adminResponderErro((string)$upload['erro'], (int)($upload['status'] ?? 400));
    }
    $fotoSalvar = (string)$upload['url'];
}

if (isset($_FILES['banner']) && is_array($_FILES['banner']) && (int)($_FILES['banner']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $uploadBanner = modpackAdminProcessarBanner($_FILES['banner']);
    if (!$uploadBanner['ok']) {
        if ($fotoSalvar !== null) {
            modpackRemoverArquivoSeguro($fotoSalvar);
        }
        adminResponderErro((string)$uploadBanner['erro'], (int)($uploadBanner['status'] ?? 400));
    }
    $bannerSalvar = (string)$uploadBanner['url'];
}

if ($tipoOrigem === 'upload') {
    $upArquivo = modpackProcessarUploadArquivo($_FILES['arquivo'], $slug, $versao);
    if (!$upArquivo['ok']) {
        if ($fotoSalvar !== null) {
            modpackRemoverArquivoSeguro($fotoSalvar);
        }
        if ($bannerSalvar !== null) {
            modpackRemoverArquivoSeguro($bannerSalvar);
        }
        adminResponderErro((string)$upArquivo['erro'], (int)($upArquivo['status'] ?? 400));
    }
    $arquivoPath = (string)$upArquivo['arquivo_path'];
    $nomeArquivo = (string)$upArquivo['nome_arquivo'];
    $tamanhoBytes = (int)$upArquivo['tamanho_bytes'];
    $sha256 = (string)$upArquivo['sha256'];
}

try {
    $pdo->beginTransaction();

    $autor = obterAutorLogadoEquipe($pdo);
    $autorSalvar = $autor !== '' ? $autor : null;

    $stmt = $pdo->prepare(
        'INSERT INTO modpacks (nome, slug, descricao, foto, banner, ativo, criado_por)
         VALUES (:nome, :slug, :descricao, :foto, :banner, :ativo, :criado_por)'
    );
    $stmt->execute([
        ':nome' => $nome,
        ':slug' => $slug,
        ':descricao' => $descricao,
        ':foto' => $fotoSalvar,
        ':banner' => $bannerSalvar,
        ':ativo' => $ativo,
        ':criado_por' => $autorSalvar,
    ]);

    $novoId = (int)$pdo->lastInsertId();

    $stmtVersao = $pdo->prepare(
        'INSERT INTO modpack_versoes
            (modpack_id, versao, changelog, tipo_origem, arquivo_path, arquivo_url, nome_arquivo, tamanho_bytes, sha256, is_latest, ativo, criado_por)
         VALUES
            (:modpack_id, :versao, :changelog, :tipo_origem, :arquivo_path, :arquivo_url, :nome_arquivo, :tamanho_bytes, :sha256, 1, 1, :criado_por)'
    );
    $stmtVersao->execute([
        ':modpack_id' => $novoId,
        ':versao' => $versao,
        ':changelog' => $changelog,
        ':tipo_origem' => $tipoOrigem,
        ':arquivo_path' => $arquivoPath,
        ':arquivo_url' => $arquivoUrl,
        ':nome_arquivo' => $nomeArquivo,
        ':tamanho_bytes' => $tamanhoBytes,
        ':sha256' => $sha256,
        ':criado_por' => $autorSalvar,
    ]);

    $novaVersaoId = (int)$pdo->lastInsertId();
    $pdo->commit();

    registrarLogAdmin($pdo, 'criar', 'modpacks', "Criou modpack '{$nome}' (#{$novoId}) com versão inicial '{$versao}'", $novoId);
    adminInvalidarCache('modpacks');

    $busca = $pdo->prepare('SELECT * FROM modpacks WHERE id = :id LIMIT 1');
    $busca->execute([':id' => $novoId]);
    $row = $busca->fetch(PDO::FETCH_ASSOC);
    $modpack = $row ? modpackAdminEnriquecerModpack($row) : null;

    $buscaVersao = $pdo->prepare('SELECT * FROM modpack_versoes WHERE id = :id LIMIT 1');
    $buscaVersao->execute([':id' => $novaVersaoId]);
    $versaoRow = $buscaVersao->fetch(PDO::FETCH_ASSOC);

    adminResponderJson([
        'status' => 'ok',
        'success' => true,
        'message' => 'Modpack e versão inicial criados com sucesso!',
        'mensagem' => 'Modpack e versão inicial criados com sucesso!',
        'id' => $novoId,
        'versao_id' => $novaVersaoId,
        'modpack' => $modpack,
        'versao' => $versaoRow ? modpackAdminEnriquecerVersao($versaoRow, $slug) : null,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($fotoSalvar !== null) {
        modpackRemoverArquivoSeguro($fotoSalvar);
    }
    if ($bannerSalvar !== null) {
        modpackRemoverArquivoSeguro($bannerSalvar);
    }
    if ($arquivoPath !== null) {
        modpackRemoverArquivoSeguro($arquivoPath);
    }
    error_log('admin/api/modpacks/criar.php erro PDO: ' . $e->getMessage());
    adminResponderErro('Erro ao salvar modpack no banco de dados.', 500);
}
