<?php
/**
 * modpacks_test.php
 * Testes unitários, de versionamento, upload seguro, RBAC e verificação estática
 * de segurança do módulo de Modpacks.
 */

declare(strict_types=1);

require_once __DIR__ . '/test_bootstrap.php';
require_once __DIR__ . '/../admin/includes/permissoes.php';
require_once __DIR__ . '/../admin/includes/concorrencia.php';
require_once __DIR__ . '/../admin/includes/modpacks_helper.php';

echo "==> Executando testes do módulo de Modpacks...\n";

// -------------------------------------------------------------------------
// 1. Registro do módulo, RBAC e campos de concorrência
// -------------------------------------------------------------------------
$registro = adminModulosRegistro();
assert(isset($registro['modpacks']), 'Módulo modpacks deve estar registrado em adminModulosRegistro().');
$modModpacks = $registro['modpacks'];
assert($modModpacks['label'] === 'Modpacks', 'Label do módulo modpacks deve ser Modpacks.');
assert($modModpacks['grupo'] === 'rede', 'Grupo do módulo modpacks deve ser rede.');
assert($modModpacks['tabela'] === 'modpacks', 'Tabela do módulo modpacks deve ser modpacks.');
assert($modModpacks['href'] === '/admin/modpacks/', 'Href do módulo modpacks deve ser /admin/modpacks/.');

assert(usuarioPodeAcessar('modpacks', 'fundador') === true, 'Fundador deve acessar modpacks.');
assert(usuarioPodeAcessar('modpacks', 'diretor') === true, 'Diretor deve acessar modpacks.');
assert(usuarioPodeAcessar('modpacks', 'coordenador') === true, 'Coordenador deve acessar modpacks.');
assert(usuarioPodeAcessar('modpacks', 'desenvolvedor') === false, 'Desenvolvedor não deve acessar modpacks.');
assert(usuarioPodeAcessar('modpacks', null) === false, 'Cargo null não deve acessar modpacks.');

$camposConc = camposConcorrenciaTabela('modpacks');
assert(
    $camposConc === ['id', 'nome', 'slug', 'descricao', 'foto', 'banner', 'ativo'],
    'camposConcorrenciaTabela("modpacks") deve retornar os 7 campos esperados.'
);

$rowCompleto = [
    'id' => 7,
    'nome' => 'NerdSky',
    'slug' => 'nerdsky',
    'descricao' => 'Skyblock técnico',
    'foto' => '/assets/modpacks/capas/nerdsky.webp',
    'banner' => '/assets/modpacks/banners/nerdsky_banner.webp',
    'ativo' => 1,
    'downloads_total' => 420,
    'created_at' => '2026-12-04 10:00:00',
    'updated_at' => '2026-12-04 12:00:00',
];
$rowListagem = [
    'id' => 7,
    'nome' => 'NerdSky',
    'slug' => 'nerdsky',
    'descricao' => 'Skyblock técnico',
    'foto' => '/assets/modpacks/capas/nerdsky.webp',
    'banner' => '/assets/modpacks/banners/nerdsky_banner.webp',
    'ativo' => 1,
    'total_versoes' => 3,
    'versao_atual' => '1.2.0',
];

assert(modpackBannerUrl('banner.webp') === '/assets/modpacks/banners/banner.webp', 'modpackBannerUrl deve normalizar caminho relativo.');
assert(modpackBannerUrl(null) === null, 'modpackBannerUrl(null) deve retornar null.');
assert(
    gerarHashRegistro($rowCompleto, [], 'modpacks') === gerarHashRegistro($rowListagem, [], 'modpacks'),
    'Hash de concorrência deve ser idêntico entre listagem e detalhe.'
);
echo "  [PASS] Registro do módulo, RBAC e concorrência validados.\n";

// -------------------------------------------------------------------------
// 2. Helpers: slug, versão, URLs públicas, foto e formatação de tamanho
// -------------------------------------------------------------------------
assert(modpackNormalizarSlug('NerdSky Extreme') === 'nerdsky-extreme', 'Slug simples deve normalizar corretamente.');
assert(modpackNormalizarSlug('Modpack São João & Ação!') === 'modpack-sao-joao-acao', 'Slug deve remover acentos e caracteres especiais.');
assert(modpackNormalizarSlug('---Teste___123---') === 'teste-123', 'Slug deve colapsar separadores e remover hífens das pontas.');
assert(modpackNormalizarSlug('   ') === '', 'Slug vazio deve retornar string vazia.');
assert(modpackNormalizarSlug('!@#$%') === '', 'Slug sem alfanuméricos deve retornar string vazia.');
$slugLongo = modpackNormalizarSlug(str_repeat('abc-', 40));
assert(strlen($slugLongo) <= 100 && !str_ends_with($slugLongo, '-'), 'Slug longo deve ser limitado a 100 chars sem hífen final.');

foreach (['1.0.0', '1.2.0-beta+build.1', 'v2_0', '2026.12.04'] as $vOk) {
    assert(modpackValidarVersao($vOk) === true, "Versão '{$vOk}' deveria ser válida.");
}
foreach (['', '.', '..', '1.0..2', '../1.0', '1.0/2', '1.0 2', 'versão'] as $vBad) {
    assert(modpackValidarVersao($vBad) === false, "Versão '{$vBad}' deveria ser inválida.");
}

assert(modpackCompararVersoes('1.0.1', '1.0.0') === 1, '1.0.1 > 1.0.0');
assert(modpackCompararVersoes('1.0.0', '1.0.1') === -1, '1.0.0 < 1.0.1');
assert(modpackCompararVersoes('1.1', '1.0.1') === 1, '1.1 > 1.0.1');
assert(modpackCompararVersoes('1.0.9', '1.1') === -1, '1.0.9 < 1.1');
assert(modpackCompararVersoes('1.1', '1.1.0') === 0, '1.1 == 1.1.0');
assert(modpackCompararVersoes('1.10.0', '1.2.0') === 1, '1.10.0 > 1.2.0');
assert(modpackCompararVersoes('2.0', '1.9.9') === 1, '2.0 > 1.9.9');
assert(modpackCompararVersoes('1.0.0-beta.2', '1.0.0-beta.1') === 1, '1.0.0-beta.2 > 1.0.0-beta.1');
assert(modpackCompararVersoes('1.0.0-beta', '1.0.0') === -1, '1.0.0-beta < 1.0.0');
assert(modpackCompararVersoes('v1.2.0', '1.1.9') === 1, 'v1.2.0 > 1.1.9');

$urlsSemVersao = modpackUrlsPublicas('nerdsky-extreme');
assert($urlsSemVersao['api_detail'] === '/api/modpacks/nerdsky-extreme', 'api_detail incorreto.');
assert($urlsSemVersao['download_latest'] === '/api/modpacks/nerdsky-extreme/download', 'download_latest incorreto.');
assert($urlsSemVersao['download_version'] === null && $urlsSemVersao['download_version_abs'] === null, 'Sem versão deve retornar download_version null.');
assert(str_ends_with((string)$urlsSemVersao['api_detail_abs'], '/api/modpacks/nerdsky-extreme'), 'api_detail_abs incorreto.');
assert(str_ends_with((string)$urlsSemVersao['download_latest_abs'], '/api/modpacks/nerdsky-extreme/download'), 'download_latest_abs incorreto.');

$urlsComVersao = modpackUrlsPublicas('nerdsky-extreme', '1.2.0-beta');
assert($urlsComVersao['download_version'] === '/api/modpacks/nerdsky-extreme/download/1.2.0-beta', 'download_version incorreto.');
assert(str_ends_with((string)$urlsComVersao['download_version_abs'], '/api/modpacks/nerdsky-extreme/download/1.2.0-beta'), 'download_version_abs incorreto.');

assert(modpackFotoUrl(null) === null && modpackFotoUrl('') === null && modpackFotoUrl('   ') === null, 'Foto vazia/null deve retornar null.');
assert(modpackFotoUrl('https://cdn.redenerds.com.br/capa.webp') === 'https://cdn.redenerds.com.br/capa.webp', 'Foto URL externa deve ser preservada.');
assert(modpackFotoUrl('/assets/modpacks/capas/a.webp') === '/assets/modpacks/capas/a.webp', 'Foto com prefixo /assets deve ser preservada.');
assert(modpackFotoUrl('assets/modpacks/capas/a.webp') === '/assets/modpacks/capas/a.webp', 'Foto com prefixo assets/ deve ganhar barra inicial.');
assert(modpackFotoUrl('modpacks/capas/a.webp') === '/assets/modpacks/capas/a.webp', 'Foto com prefixo modpacks/ deve resolver para /assets/.');
assert(modpackFotoUrl('capas/a.webp') === '/assets/modpacks/capas/a.webp', 'Foto com prefixo capas/ deve resolver para /assets/modpacks/.');
assert(modpackFotoUrl('a.webp') === '/assets/modpacks/capas/a.webp', 'Nome de arquivo isolado deve resolver para /assets/modpacks/capas/.');

assert(modpackFormatarTamanho(null) === '—' && modpackFormatarTamanho(-5) === '—', 'Tamanho nulo/negativo deve formatar como travessão.');
assert(modpackFormatarTamanho(512) === '512 B', 'Formatação em bytes incorreta.');
assert(modpackFormatarTamanho(1536) === '1,5 KB', 'Formatação em KB incorreta.');
assert(modpackFormatarTamanho(1048576) === '1,00 MB', 'Formatação em MB incorreta.');
assert(modpackFormatarTamanho(1073741824) === '1,00 GB', 'Formatação em GB incorreta.');
echo "  [PASS] Helpers de slug, versão, URLs públicas, foto e tamanho validados.\n";

// -------------------------------------------------------------------------
// 3 & 4. Upload seguro de modpack e proteção contra path traversal
// -------------------------------------------------------------------------
$root = modpackProjectRoot();
$tmpDir = sys_get_temp_dir() . '/rn_modpack_test_' . bin2hex(random_bytes(5));
mkdir($tmpDir, 0755, true);
$testSlug = 'test-modpack-' . bin2hex(random_bytes(4));
$uploadedRelPath = null;

try {
    // 3a. Cria ZIP válido
    $zipPath = $tmpDir . '/valid_pack.zip';
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        $aberto = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        assert($aberto === true, 'Falha ao criar arquivo ZIP de teste.');
        $zip->addFromString('manifest.json', '{"name":"NerdTest","version":"1.0.0"}');
        $zip->close();
    } else {
        // Fallback mínimo de estrutura ZIP caso extensão zip não esteja ativa
        file_put_contents($zipPath, "PK\x05\x06" . str_repeat("\x00", 18));
    }

    $upOk = modpackProcessarUploadArquivo([
        'name' => 'nerdtest-1.0.0.zip',
        'type' => 'application/zip',
        'tmp_name' => $zipPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($zipPath),
    ], $testSlug, '1.0.0');

    assert($upOk['ok'] === true, 'Upload de ZIP válido deveria ter sucesso: ' . ($upOk['erro'] ?? ''));
    $uploadedRelPath = (string)$upOk['arquivo_path'];
    assert(str_starts_with($uploadedRelPath, 'assets/modpacks/arquivos/' . $testSlug . '/'), 'arquivo_path deve ficar dentro de assets/modpacks/arquivos/<slug>/.');
    assert(preg_match('/^[a-f0-9]{64}$/', (string)$upOk['sha256']) === 1, 'SHA-256 inválido.');
    $uploadedAbsPath = $root . '/' . $uploadedRelPath;
    assert(is_file($uploadedAbsPath), 'Arquivo enviado deve existir em disco.');
    assert(hash_file('sha256', $uploadedAbsPath) === $upOk['sha256'], 'SHA-256 retornado deve bater com o arquivo salvo.');

    // 3b. Rejeita arquivo .php
    $phpPath = $tmpDir . '/shell.php';
    file_put_contents($phpPath, '<?php echo "evil";');
    $upPhp = modpackProcessarUploadArquivo([
        'name' => 'shell.php',
        'type' => 'application/x-php',
        'tmp_name' => $phpPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($phpPath),
    ], $testSlug, '1.0.1');
    assert($upPhp['ok'] === false && ($upPhp['status'] ?? 0) === 400, 'Arquivo .php deve ser rejeitado com status 400.');

    // 3c. Rejeita .zip com conteúdo PHP spoofado
    $spoofZipPath = $tmpDir . '/spoofed.zip';
    file_put_contents($spoofZipPath, "<?php system('id'); ?>");
    $upSpoof = modpackProcessarUploadArquivo([
        'name' => 'spoofed.zip',
        'type' => 'application/zip',
        'tmp_name' => $spoofZipPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($spoofZipPath),
    ], $testSlug, '1.0.2');
    assert($upSpoof['ok'] === false && ($upSpoof['status'] ?? 0) === 400, 'Arquivo .zip com conteúdo PHP spoofado deve ser rejeitado com status 400.');

    // 3d. Rejeita arquivo vazio
    $emptyZipPath = $tmpDir . '/empty.zip';
    file_put_contents($emptyZipPath, '');
    $upEmpty = modpackProcessarUploadArquivo([
        'name' => 'empty.zip',
        'type' => 'application/zip',
        'tmp_name' => $emptyZipPath,
        'error' => UPLOAD_ERR_OK,
        'size' => 0,
    ], $testSlug, '1.0.3');
    assert($upEmpty['ok'] === false && ($upEmpty['status'] ?? 0) === 400, 'Arquivo vazio deve ser rejeitado com status 400.');

    // 4. Proteção contra path traversal em modpackRemoverArquivoSeguro()
    $htaccessArquivos = $root . '/assets/modpacks/arquivos/.htaccess';
    $gitkeepCapas = $root . '/assets/modpacks/capas/.gitkeep';
    $configFile = $root . '/config.php';
    $readmeFile = $root . '/README.md';

    modpackRemoverArquivoSeguro('assets/modpacks/arquivos/.htaccess');
    modpackRemoverArquivoSeguro('assets/modpacks/capas/.gitkeep');
    modpackRemoverArquivoSeguro('assets/modpacks/arquivos/../../config.php');
    modpackRemoverArquivoSeguro('assets/modpacks/arquivos/../../README.md');
    modpackRemoverArquivoSeguro('../config.php');
    modpackRemoverArquivoSeguro('/etc/passwd');
    modpackRemoverArquivoSeguro($uploadedRelPath . "\0.php");

    assert(is_file($htaccessArquivos), '.htaccess de arquivos não pode ser removido.');
    assert(is_file($gitkeepCapas), '.gitkeep de capas não pode ser removido.');
    assert(is_file($configFile), 'config.php fora de assets/modpacks não pode ser removido via traversal.');
    assert(is_file($readmeFile), 'README.md fora de assets/modpacks não pode ser removido via traversal.');
    assert(is_file($uploadedAbsPath), 'Arquivo válido não deveria ter sido removido por path com NUL byte.');

    // Remoção legítima do arquivo de teste deve funcionar
    modpackRemoverArquivoSeguro($uploadedRelPath);
    assert(!is_file($uploadedAbsPath), 'modpackRemoverArquivoSeguro() deve remover arquivo legítimo dentro de assets/modpacks/.');
    $uploadedRelPath = null;
} finally {
    if ($uploadedRelPath !== null) {
        modpackRemoverArquivoSeguro($uploadedRelPath);
    }
    $slugDir = $root . '/assets/modpacks/arquivos/' . $testSlug;
    if (is_dir($slugDir)) {
        foreach (glob($slugDir . '/*') ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        @rmdir($slugDir);
    }
    foreach (glob($tmpDir . '/*') ?: [] as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    @rmdir($tmpDir);
}
echo "  [PASS] Upload de arquivo (.zip válido, rejeição de .php/spoof) e proteção contra path traversal validados.\n";

// -------------------------------------------------------------------------
// 5. Controle de versão em banco em memória (PDO SQLite)
// -------------------------------------------------------------------------
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('
    CREATE TABLE modpacks (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nome TEXT NOT NULL,
        slug TEXT NOT NULL UNIQUE,
        descricao TEXT NULL,
        foto TEXT NULL,
        ativo INTEGER NOT NULL DEFAULT 1,
        downloads_total INTEGER NOT NULL DEFAULT 0,
        criado_por TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )
');
$pdo->exec('
    CREATE TABLE modpack_versoes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        modpack_id INTEGER NOT NULL,
        versao TEXT NOT NULL,
        changelog TEXT NULL,
        tipo_origem TEXT NOT NULL DEFAULT "upload",
        arquivo_path TEXT NULL,
        arquivo_url TEXT NULL,
        nome_arquivo TEXT NOT NULL,
        tamanho_bytes INTEGER NULL,
        sha256 TEXT NULL,
        is_latest INTEGER NOT NULL DEFAULT 0,
        ativo INTEGER NOT NULL DEFAULT 1,
        downloads INTEGER NOT NULL DEFAULT 0,
        criado_por TEXT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (modpack_id, versao)
    )
');

$pdo->prepare("INSERT INTO modpacks (id, nome, slug, ativo) VALUES (1, 'NerdPack', 'nerdpack', 1)")->execute();

// Inserir v1.0.0 como latest inicial
$pdo->exec("
    INSERT INTO modpack_versoes (id, modpack_id, versao, tipo_origem, nome_arquivo, is_latest, ativo, created_at)
    VALUES (10, 1, '1.0.0', 'url', 'nerdpack-1.0.0.zip', 1, 1, '2026-12-01 10:00:00')
");
// Inserir v1.1.0 como nova latest (como faz versao_criar.php)
$pdo->exec('UPDATE modpack_versoes SET is_latest = 0 WHERE modpack_id = 1');
$pdo->exec("
    INSERT INTO modpack_versoes (id, modpack_id, versao, tipo_origem, nome_arquivo, is_latest, ativo, created_at)
    VALUES (11, 1, '1.1.0', 'url', 'nerdpack-1.1.0.zip', 1, 1, '2026-12-02 10:00:00')
");

$atual1 = modpackBuscarVersaoAtual($pdo, 1, true);
assert($atual1 !== null && $atual1['versao'] === '1.1.0', 'Após inserir v1.1.0 como latest, versão atual deve ser 1.1.0.');

// Promover v1.0.0 para is_latest = 1 (como faz versao_definir_atual.php)
$pdo->exec('UPDATE modpack_versoes SET is_latest = 0 WHERE modpack_id = 1');
$pdo->exec('UPDATE modpack_versoes SET is_latest = 1, ativo = 1 WHERE id = 10');

$atual2 = modpackBuscarVersaoAtual($pdo, 1, true);
assert($atual2 !== null && $atual2['versao'] === '1.0.0', 'Após promover v1.0.0, versão atual deve ser 1.0.0.');

// Desativar versão atual (v1.0.0) e chamar modpackPromoverProximaVersaoAtual()
$pdo->exec('UPDATE modpack_versoes SET ativo = 0, is_latest = 0 WHERE id = 10');
$promovidaId = modpackPromoverProximaVersaoAtual($pdo, 1);
assert($promovidaId === 11, 'modpackPromoverProximaVersaoAtual deve promover v1.1.0 (id 11).');
$atual3 = modpackBuscarVersaoAtual($pdo, 1, true);
assert($atual3 !== null && $atual3['versao'] === '1.1.0' && (int)$atual3['is_latest'] === 1, 'Versão atual após desativar v1.0.0 deve ser v1.1.0 com is_latest=1.');

// Inserir v1.2.0 ativa (não-latest) e excluir v1.1.0 (latest) -> deve promover v1.2.0
$pdo->exec("
    INSERT INTO modpack_versoes (id, modpack_id, versao, tipo_origem, nome_arquivo, is_latest, ativo, created_at)
    VALUES (12, 1, '1.2.0', 'url', 'nerdpack-1.2.0.zip', 0, 1, '2026-12-03 10:00:00')
");
$pdo->exec('DELETE FROM modpack_versoes WHERE id = 11');
$promovidaId2 = modpackPromoverProximaVersaoAtual($pdo, 1);
assert($promovidaId2 === 12, 'Após excluir v1.1.0, modpackPromoverProximaVersaoAtual deve promover v1.2.0 (id 12).');
$atual4 = modpackBuscarVersaoAtual($pdo, 1, true);
assert($atual4 !== null && $atual4['versao'] === '1.2.0' && (int)$atual4['is_latest'] === 1, 'Versão atual após excluir v1.1.0 deve ser v1.2.0.');

// Desativar a última versão ativa restante -> deve retornar null e limpar is_latest
$pdo->exec('UPDATE modpack_versoes SET ativo = 0 WHERE id = 12');
$promovidaId3 = modpackPromoverProximaVersaoAtual($pdo, 1);
assert($promovidaId3 === null, 'Sem versões ativas, modpackPromoverProximaVersaoAtual deve retornar null.');
assert(modpackBuscarVersaoAtual($pdo, 1, true) === null, 'Sem versões ativas, modpackBuscarVersaoAtual deve retornar null.');
assert((int)$pdo->query('SELECT is_latest FROM modpack_versoes WHERE id = 12')->fetchColumn() === 0, 'is_latest deve ser limpo quando não há versões ativas.');
echo "  [PASS] Controle de versão e promoção automática em banco em memória validados.\n";

// -------------------------------------------------------------------------
// 6. Verificação estática de segurança nos arquivos criados
// -------------------------------------------------------------------------
$endpointsAdmin = glob($root . '/admin/api/modpacks/*.php') ?: [];
$endpointsVerificados = 0;
foreach ($endpointsAdmin as $arquivo) {
    $base = basename($arquivo);
    if ($base === '_helper.php') {
        continue;
    }
    $conteudo = (string)file_get_contents($arquivo);
    assert(str_contains($conteudo, 'sessao.php'), "Endpoint {$base} deve exigir sessao.php.");
    assert(str_contains($conteudo, 'exigirCSRF()'), "Endpoint {$base} deve exigir exigirCSRF().");
    assert(str_contains($conteudo, "adminInvalidarCache('modpacks')"), "Endpoint {$base} deve invalidar o cache 'modpacks'.");
    $endpointsVerificados++;
}
assert($endpointsVerificados === 8, "Esperados 8 endpoints em admin/api/modpacks/, encontrados {$endpointsVerificados}.");

foreach (['api/modpacks_api.php', 'api/modpacks_download.php'] as $pubFile) {
    $conteudoPub = (string)file_get_contents($root . '/' . $pubFile);
    assert(!str_contains($conteudoPub, 'verificarAcessoApi('), "{$pubFile} é público e NÃO deve chamar verificarAcessoApi().");
    assert(str_contains($conteudoPub, 'exigirRateLimit('), "{$pubFile} deve aplicar exigirRateLimit().");
}

$htaccessUploads = (string)file_get_contents($root . '/assets/modpacks/arquivos/.htaccess');
assert(str_contains($htaccessUploads, 'php_flag engine off'), 'assets/modpacks/arquivos/.htaccess deve desativar engine PHP.');
assert(str_contains($htaccessUploads, 'RemoveHandler'), 'assets/modpacks/arquivos/.htaccess deve conter RemoveHandler.');
assert(str_contains($htaccessUploads, 'Require all denied'), 'assets/modpacks/arquivos/.htaccess deve negar execução de scripts PHP.');

$htaccessRaiz = (string)file_get_contents($root . '/.htaccess');
assert(
    str_contains($htaccessRaiz, 'api/modpacks_api.php') && str_contains($htaccessRaiz, '^api/modpacks'),
    '.htaccess raiz deve conter regras de rewrite para api/modpacks.'
);
assert(
    str_contains($htaccessRaiz, 'api/modpacks_download.php') && str_contains($htaccessRaiz, '^download/modpack'),
    '.htaccess raiz deve conter regras de rewrite para download/modpack.'
);
echo "  [PASS] Verificação estática de segurança (CSRF, sessão, cache, rate-limit, .htaccess) validada.\n";

echo "✔ Todos os testes do módulo de Modpacks passaram com sucesso!\n";
