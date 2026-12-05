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
    adminResponderErro('ID do modpack inválido.', 400);
}

try {
    $stmtAtual = $pdo->prepare('SELECT * FROM modpacks WHERE id = :id LIMIT 1');
    $stmtAtual->execute([':id' => $id]);
    $atual = $stmtAtual->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('admin/api/modpacks/editar.php erro ao buscar modpack: ' . $e->getMessage());
    adminResponderErro('Erro ao buscar modpack no banco de dados.', 500);
}

if (!$atual) {
    adminResponderErro('Modpack não encontrado.', 404);
}

$nome = array_key_exists('nome', $input) ? trim((string)$input['nome']) : (string)$atual['nome'];
if ($nome === '') {
    adminResponderErro('O nome do modpack é obrigatório.', 400);
}
if (mb_strlen($nome, 'UTF-8') > 120) {
    adminResponderErro('O nome do modpack pode ter no máximo 120 caracteres.', 400);
}

if (array_key_exists('slug', $input)) {
    $slugInformado = trim((string)$input['slug']);
    $slug = modpackNormalizarSlug($slugInformado !== '' ? $slugInformado : $nome);
} else {
    $slug = (string)$atual['slug'];
}
if ($slug === '') {
    adminResponderErro('Informe um slug válido (com letras ou números).', 400);
}

try {
    $stmtDup = $pdo->prepare('SELECT id FROM modpacks WHERE slug = :slug AND id <> :id LIMIT 1');
    $stmtDup->execute([':slug' => $slug, ':id' => $id]);
    if ($stmtDup->fetchColumn()) {
        adminResponderErro("Já existe outro modpack cadastrado com o slug '{$slug}'.", 409);
    }
} catch (PDOException $e) {
    error_log('admin/api/modpacks/editar.php erro ao validar slug: ' . $e->getMessage());
    adminResponderErro('Erro ao validar slug no banco de dados.', 500);
}

$descricao = array_key_exists('descricao', $input)
    ? (trim((string)$input['descricao']) !== '' ? trim((string)$input['descricao']) : null)
    : ($atual['descricao'] !== null ? (string)$atual['descricao'] : null);

$ativo = array_key_exists('ativo', $input)
    ? modpackAdminParseBool($input['ativo'])
    : (int)$atual['ativo'];

$removerFoto = modpackAdminParseBool($input['remover_foto'] ?? 0) === 1;
$fotoAnterior = $atual['foto'] ?? null;
$novaFoto = $fotoAnterior;
$novaFotoEnviada = null;

if (isset($_FILES['foto']) && is_array($_FILES['foto']) && (int)($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $upload = modpackAdminProcessarCapa($_FILES['foto']);
    if (!$upload['ok']) {
        adminResponderErro((string)$upload['erro'], (int)($upload['status'] ?? 400));
    }
    $novaFoto = (string)$upload['url'];
    $novaFotoEnviada = $novaFoto;
} elseif ($removerFoto) {
    $novaFoto = null;
}

$removerBanner = modpackAdminParseBool($input['remover_banner'] ?? 0) === 1;
$bannerAnterior = $atual['banner'] ?? null;
$novoBanner = $bannerAnterior;
$novoBannerEnviado = null;

if (isset($_FILES['banner']) && is_array($_FILES['banner']) && (int)($_FILES['banner']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $uploadBanner = modpackAdminProcessarBanner($_FILES['banner']);
    if (!$uploadBanner['ok']) {
        if ($novaFotoEnviada !== null) {
            modpackRemoverArquivoSeguro($novaFotoEnviada);
        }
        adminResponderErro((string)$uploadBanner['erro'], (int)($uploadBanner['status'] ?? 400));
    }
    $novoBanner = (string)$uploadBanner['url'];
    $novoBannerEnviado = $novoBanner;
} elseif ($removerBanner) {
    $novoBanner = null;
}

$versaoHash = trim((string)($input['_versao_hash'] ?? ''));

try {
    $pdo->beginTransaction();

    $concorrencia = verificarConcorrenciaEdicao($pdo, 'modpacks', $id, $versaoHash, []);
    if (!$concorrencia['ok']) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($novaFotoEnviada !== null) {
            modpackRemoverArquivoSeguro($novaFotoEnviada);
        }
        if ($novoBannerEnviado !== null) {
            modpackRemoverArquivoSeguro($novoBannerEnviado);
        }
        adminResponderErro((string)$concorrencia['erro'], (int)$concorrencia['status']);
    }

    $stmtUp = $pdo->prepare(
        'UPDATE modpacks
         SET nome = :nome, slug = :slug, descricao = :descricao, foto = :foto, banner = :banner, ativo = :ativo
         WHERE id = :id'
    );
    $stmtUp->execute([
        ':nome' => $nome,
        ':slug' => $slug,
        ':descricao' => $descricao,
        ':foto' => $novaFoto,
        ':banner' => $novoBanner,
        ':ativo' => $ativo,
        ':id' => $id,
    ]);

    $pdo->commit();

    if ($fotoAnterior !== null && $fotoAnterior !== '' && $fotoAnterior !== $novaFoto) {
        modpackRemoverArquivoSeguro($fotoAnterior);
    }
    if ($bannerAnterior !== null && $bannerAnterior !== '' && $bannerAnterior !== $novoBanner) {
        modpackRemoverArquivoSeguro($bannerAnterior);
    }

    adminInvalidarCache('modpacks');

    $busca = $pdo->prepare('SELECT * FROM modpacks WHERE id = :id LIMIT 1');
    $busca->execute([':id' => $id]);
    $row = $busca->fetch(PDO::FETCH_ASSOC);
    $modpackAtualizado = $row ? modpackAdminEnriquecerModpack($row) : null;
    $novoHash = $modpackAtualizado['_versao_hash'] ?? '';

    registrarLogAdmin($pdo, 'editar', 'modpacks', "Editou modpack '{$nome}' (#{$id})", $id);

    adminResponderJson([
        'status' => 'ok',
        'success' => true,
        'message' => 'Modpack atualizado com sucesso!',
        'mensagem' => 'Modpack atualizado com sucesso!',
        'modpack' => $modpackAtualizado,
        '_versao_hash' => $novoHash,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($novaFotoEnviada !== null) {
        modpackRemoverArquivoSeguro($novaFotoEnviada);
    }
    if ($novoBannerEnviado !== null) {
        modpackRemoverArquivoSeguro($novoBannerEnviado);
    }
    error_log('admin/api/modpacks/editar.php erro PDO: ' . $e->getMessage());
    adminResponderErro('Erro ao atualizar modpack no banco de dados.', 500);
}
