<?php
/**
 * Helpers compartilhados do módulo de Modpacks (slug, URLs públicas, upload seguro, versionamento).
 */

declare(strict_types=1);

if (!function_exists('modpackProjectRoot')) {
    function modpackProjectRoot(): string
    {
        $root = realpath(__DIR__ . '/../../');
        return $root !== false ? rtrim($root, '/\\') : rtrim(dirname(__DIR__, 2), '/\\');
    }
}

if (!function_exists('modpackNormalizarSlug')) {
    function modpackNormalizarSlug(string $texto): string
    {
        $texto = trim($texto);
        if ($texto === '') {
            return '';
        }

        // Mapeamento explícito para acentos comuns (independente de locale do sistema)
        static $mapaAcentos = [
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A',
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
            'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'Ç' => 'C', 'ç' => 'c', 'Ñ' => 'N', 'ñ' => 'n',
            'Ý' => 'Y', 'ý' => 'y', 'ÿ' => 'y',
        ];
        $semAcento = strtr($texto, $mapaAcentos);

        if (function_exists('iconv')) {
            $conv = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $semAcento);
            if ($conv !== false && $conv !== '') {
                $semAcento = $conv;
            }
        }

        $slug = strtolower($semAcento);
        $slug = (string)preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');

        if (strlen($slug) > 100) {
            $slug = rtrim(substr($slug, 0, 100), '-');
        }

        return $slug;
    }
}

if (!function_exists('modpackValidarVersao')) {
    function modpackValidarVersao(string $versao): bool
    {
        if ($versao === '' || $versao === '.' || str_contains($versao, '..')) {
            return false;
        }
        return preg_match('/^[A-Za-z0-9._+-]{1,50}$/', $versao) === 1;
    }
}

if (!function_exists('modpackBaseUrl')) {
    function modpackBaseUrl(): string
    {
        $forwardedProto = trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        if ($forwardedProto !== '') {
            $protoPart = strtolower(trim(explode(',', $forwardedProto)[0]));
            $scheme = $protoPart === 'https' ? 'https' : 'http';
        } elseif (
            (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443
            || (isset($_SERVER['HTTP_CF_VISITOR']) && str_contains((string)$_SERVER['HTTP_CF_VISITOR'], '"https"'))
        ) {
            $scheme = 'https';
        } else {
            $scheme = 'http';
        }

        $hostRaw = trim((string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? ''));
        if ($hostRaw !== '') {
            $host = trim(explode(',', $hostRaw)[0]);
            $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?? '';
            $host = rtrim($host, '/');
            if ($host !== '') {
                return $scheme . '://' . $host;
            }
        }

        if (defined('SITE_URL') && !empty(SITE_URL)) {
            return rtrim((string)SITE_URL, '/');
        }

        return 'https://redenerds.com.br';
    }
}

if (!function_exists('modpackUrlsPublicas')) {
    function modpackUrlsPublicas(string $slug, ?string $versao = null): array
    {
        $base = modpackBaseUrl();
        $slugEnc = rawurlencode($slug);
        $apiDetail = '/api/modpacks/' . $slugEnc;
        $downloadLatest = '/api/modpacks/' . $slugEnc . '/download';

        $temVersao = $versao !== null && trim($versao) !== '';
        $versaoEnc = $temVersao ? rawurlencode($versao) : null;
        $downloadVersion = $versaoEnc !== null ? ($downloadLatest . '/' . $versaoEnc) : null;

        return [
            'download_latest' => $downloadLatest,
            'download_latest_abs' => $base . $downloadLatest,
            'api_detail' => $apiDetail,
            'api_detail_abs' => $base . $apiDetail,
            'download_version' => $downloadVersion,
            'download_version_abs' => $downloadVersion !== null ? ($base . $downloadVersion) : null,
        ];
    }
}

if (!function_exists('modpackMidiaUrl')) {
    function modpackMidiaUrl(?string $caminho, string $subpastaDefault = 'capas'): ?string
    {
        if ($caminho === null) {
            return null;
        }
        $caminho = trim(str_replace('\\', '/', $caminho));
        if ($caminho === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $caminho) === 1) {
            return $caminho;
        }

        $limpo = ltrim($caminho, '/');
        if ($limpo === '') {
            return null;
        }
        if (str_starts_with($limpo, 'assets/')) {
            return '/' . $limpo;
        }
        if (str_starts_with($limpo, 'modpacks/')) {
            return '/assets/' . $limpo;
        }
        if (str_starts_with($limpo, 'capas/') || str_starts_with($limpo, 'banners/')) {
            return '/assets/modpacks/' . $limpo;
        }
        if (!str_contains($limpo, '/')) {
            return '/assets/modpacks/' . trim($subpastaDefault, '/') . '/' . $limpo;
        }
        return '/' . $limpo;
    }
}

if (!function_exists('modpackMidiaUrlAbsoluta')) {
    function modpackMidiaUrlAbsoluta(?string $caminho, string $subpastaDefault = 'capas'): ?string
    {
        $rel = modpackMidiaUrl($caminho, $subpastaDefault);
        if ($rel === null) {
            return null;
        }
        if (preg_match('#^https?://#i', $rel) === 1) {
            return $rel;
        }
        return modpackBaseUrl() . $rel;
    }
}

if (!function_exists('modpackFotoUrl')) {
    function modpackFotoUrl(?string $foto): ?string
    {
        return modpackMidiaUrl($foto, 'capas');
    }
}

if (!function_exists('modpackFotoUrlAbsoluta')) {
    function modpackFotoUrlAbsoluta(?string $foto): ?string
    {
        return modpackMidiaUrlAbsoluta($foto, 'capas');
    }
}

if (!function_exists('modpackBannerUrl')) {
    function modpackBannerUrl(?string $banner): ?string
    {
        return modpackMidiaUrl($banner, 'banners');
    }
}

if (!function_exists('modpackBannerUrlAbsoluta')) {
    function modpackBannerUrlAbsoluta(?string $banner): ?string
    {
        return modpackMidiaUrlAbsoluta($banner, 'banners');
    }
}

if (!function_exists('modpackGarantirDiretorios')) {
    function modpackGarantirDiretorios(): void
    {
        $root = modpackProjectRoot();
        $capasDir = $root . '/assets/modpacks/capas';
        $bannersDir = $root . '/assets/modpacks/banners';
        $arquivosDir = $root . '/assets/modpacks/arquivos';

        if (!is_dir($capasDir)) {
            @mkdir($capasDir, 0755, true);
        }
        if (!is_dir($bannersDir)) {
            @mkdir($bannersDir, 0755, true);
        }
        if (!is_dir($arquivosDir)) {
            @mkdir($arquivosDir, 0755, true);
        }

        $htaccessPath = $arquivosDir . '/.htaccess';
        if (!is_file($htaccessPath)) {
            $conteudo = "# Proteção de segurança para uploads de arquivos de modpacks\n"
                . "Options -Indexes\n"
                . "RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar\n\n"
                . "<IfModule php_module>\n"
                . "    php_flag engine off\n"
                . "</IfModule>\n\n"
                . "<FilesMatch \"\\.(php|phtml|php3|php4|php5|php7|php8|phar)$\">\n"
                . "    Require all denied\n"
                . "</FilesMatch>\n";
            @file_put_contents($htaccessPath, $conteudo);
        }
    }
}

if (!function_exists('modpackProcessarUploadArquivo')) {
    function modpackProcessarUploadArquivo(array $file, string $slug, string $versao, int $maxBytes = 268435456): array
    {
        $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'erro' => 'Nenhum arquivo de modpack foi enviado.', 'status' => 400];
        }
        if ($err !== UPLOAD_ERR_OK) {
            $erros = [
                UPLOAD_ERR_INI_SIZE   => 'O arquivo excede o limite permitido pelo servidor (upload_max_filesize).',
                UPLOAD_ERR_FORM_SIZE  => 'O arquivo excede o limite do formulário.',
                UPLOAD_ERR_PARTIAL    => 'O upload do arquivo foi interrompido parcialmente.',
                UPLOAD_ERR_NO_TMP_DIR => 'Pasta temporária ausente no servidor.',
                UPLOAD_ERR_CANT_WRITE => 'Falha ao gravar o arquivo em disco.',
                UPLOAD_ERR_EXTENSION  => 'Upload interrompido por extensão do PHP.',
            ];
            return ['ok' => false, 'erro' => $erros[$err] ?? "Erro no envio do arquivo (código: {$err}).", 'status' => 400];
        }

        $slugLimpo = modpackNormalizarSlug($slug);
        if ($slugLimpo === '') {
            return ['ok' => false, 'erro' => 'Slug do modpack inválido.', 'status' => 400];
        }
        if (!modpackValidarVersao($versao)) {
            return ['ok' => false, 'erro' => 'Versão do modpack inválida.', 'status' => 400];
        }

        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            return ['ok' => false, 'erro' => 'Arquivo temporário de upload inválido.', 'status' => 400];
        }

        $tamanhoReal = @filesize($tmp);
        $tamanho = $tamanhoReal !== false ? (int)$tamanhoReal : (int)($file['size'] ?? 0);
        if ($tamanho <= 0) {
            return ['ok' => false, 'erro' => 'O arquivo enviado está vazio.', 'status' => 400];
        }
        if ($tamanho > $maxBytes) {
            $mb = round($maxBytes / (1024 * 1024), 1);
            return ['ok' => false, 'erro' => "O arquivo excede o tamanho máximo permitido de {$mb} MB.", 'status' => 400];
        }

        $origName = (string)($file['name'] ?? '');
        $ext = strtolower((string)pathinfo($origName, PATHINFO_EXTENSION));
        $extPermitidas = ['zip', 'mrpack', 'rar', '7z', 'tar', 'gz', 'tgz'];
        if (!in_array($ext, $extPermitidas, true)) {
            return [
                'ok' => false,
                'erro' => 'Formato de arquivo não permitido. Envie .zip, .mrpack, .rar, .7z, .tar, .gz ou .tgz.',
                'status' => 400,
            ];
        }

        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = @finfo_file($finfo, $tmp);
                if (is_string($detected) && $detected !== '') {
                    $mime = strtolower(trim($detected));
                }
            }
        }
        if ($mime === '' && function_exists('mime_content_type')) {
            $detected = @mime_content_type($tmp);
            if (is_string($detected) && $detected !== '') {
                $mime = strtolower(trim($detected));
            }
        }

        $mimesPorExt = [
            'zip'    => ['application/zip', 'application/x-zip-compressed', 'application/x-zip', 'application/java-archive'],
            'mrpack' => ['application/zip', 'application/x-zip-compressed', 'application/x-zip', 'application/java-archive'],
            'rar'    => ['application/x-rar', 'application/x-rar-compressed', 'application/vnd.rar'],
            '7z'     => ['application/x-7z-compressed'],
            'tar'    => ['application/x-tar', 'application/tar', 'application/octet-stream'],
            'gz'     => ['application/gzip', 'application/x-gzip', 'application/x-compressed-tar', 'application/x-gtar'],
            'tgz'    => ['application/gzip', 'application/x-gzip', 'application/x-compressed-tar', 'application/x-gtar'],
        ];

        $mimesAceitos = $mimesPorExt[$ext] ?? [];
        if ($mime === '' || !in_array($mime, $mimesAceitos, true)) {
            return [
                'ok' => false,
                'erro' => "Conteúdo do arquivo incompatível com a extensão .{$ext} (MIME detectado: " . ($mime !== '' ? $mime : 'desconhecido') . ').',
                'status' => 400,
            ];
        }

        // Validação adicional de magic bytes para .tar quando finfo retorna octet-stream
        if ($ext === 'tar' && $mime === 'application/octet-stream') {
            $fh = @fopen($tmp, 'rb');
            $cabecalho = $fh ? @fread($fh, 512) : false;
            if ($fh) {
                @fclose($fh);
            }
            if (!is_string($cabecalho) || strlen($cabecalho) < 263 || substr($cabecalho, 257, 5) !== 'ustar') {
                return ['ok' => false, 'erro' => 'Arquivo .tar inválido ou corrompido.', 'status' => 400];
            }
        }

        modpackGarantirDiretorios();

        $root = modpackProjectRoot();
        $relDir = 'assets/modpacks/arquivos/' . $slugLimpo;
        $absDir = $root . '/' . $relDir;
        if (!is_dir($absDir) && !@mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            error_log("modpackProcessarUploadArquivo: falha ao criar diretório '{$absDir}'");
            return ['ok' => false, 'erro' => 'Diretório de arquivos sem permissão de criação no servidor.', 'status' => 500];
        }
        if (!is_writable($absDir)) {
            error_log("modpackProcessarUploadArquivo: diretório sem permissão de escrita '{$absDir}'");
            return ['ok' => false, 'erro' => 'Diretório de arquivos sem permissão de escrita no servidor.', 'status' => 500];
        }

        $versaoSafe = (string)preg_replace('/[^A-Za-z0-9._-]/', '-', $versao);
        $uniq = bin2hex(random_bytes(4));
        $nomeArquivo = "{$slugLimpo}-v{$versaoSafe}-{$uniq}.{$ext}";
        $dest = $absDir . '/' . $nomeArquivo;

        $salvou = @move_uploaded_file($tmp, $dest) || (!is_uploaded_file($tmp) && @copy($tmp, $dest));
        if (!$salvou || !is_file($dest)) {
            return ['ok' => false, 'erro' => 'Não foi possível salvar o arquivo do modpack no servidor.', 'status' => 500];
        }

        $tamanhoFinal = (int)(@filesize($dest) ?: $tamanho);
        $sha256 = @hash_file('sha256', $dest);
        if (!is_string($sha256) || strlen($sha256) !== 64) {
            @unlink($dest);
            return ['ok' => false, 'erro' => 'Falha ao calcular checksum SHA-256 do arquivo.', 'status' => 500];
        }

        return [
            'ok' => true,
            'arquivo_path' => $relDir . '/' . $nomeArquivo,
            'nome_arquivo' => $nomeArquivo,
            'tamanho_bytes' => $tamanhoFinal,
            'sha256' => $sha256,
        ];
    }
}

if (!function_exists('modpackRemoverArquivoSeguro')) {
    function modpackRemoverArquivoSeguro(?string $relativePath): void
    {
        if ($relativePath === null) {
            return;
        }
        $clean = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($clean === '' || str_contains($clean, "\0") || !str_starts_with($clean, 'assets/modpacks/')) {
            return;
        }

        $baseName = basename($clean);
        if ($baseName === '' || $baseName === '.htaccess' || $baseName === '.gitkeep') {
            return;
        }

        $root = modpackProjectRoot();
        $baseDir = realpath($root . '/assets/modpacks');
        $target = realpath($root . '/' . $clean);

        if ($baseDir === false || $target === false || !is_file($target)) {
            return;
        }

        $basePrefix = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($target, $basePrefix)) {
            return;
        }

        @unlink($target);
    }
}

if (!function_exists('modpackBuscarVersaoAtual')) {
    function modpackBuscarVersaoAtual(PDO $pdo, int $modpackId, bool $somenteAtivas = true): ?array
    {
        if ($modpackId <= 0) {
            return null;
        }

        $sql = 'SELECT * FROM modpack_versoes WHERE modpack_id = :modpack_id';
        if ($somenteAtivas) {
            $sql .= ' AND ativo = 1';
        }
        $sql .= ' ORDER BY is_latest DESC, created_at DESC, id DESC LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':modpack_id' => $modpackId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('modpackPromoverProximaVersaoAtual')) {
    function modpackPromoverProximaVersaoAtual(PDO $pdo, int $modpackId): ?int
    {
        if ($modpackId <= 0) {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT id FROM modpack_versoes WHERE modpack_id = :modpack_id AND ativo = 1 ORDER BY is_latest DESC, created_at DESC, id DESC LIMIT 1'
        );
        $stmt->execute([':modpack_id' => $modpackId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row) || !isset($row['id'])) {
            $clear = $pdo->prepare('UPDATE modpack_versoes SET is_latest = 0 WHERE modpack_id = :modpack_id AND is_latest = 1');
            $clear->execute([':modpack_id' => $modpackId]);
            return null;
        }

        $chosenId = (int)$row['id'];
        $upd = $pdo->prepare(
            'UPDATE modpack_versoes SET is_latest = CASE WHEN id = :chosen_id THEN 1 ELSE 0 END WHERE modpack_id = :modpack_id'
        );
        $upd->execute([
            ':chosen_id' => $chosenId,
            ':modpack_id' => $modpackId,
        ]);

        return $chosenId;
    }
}

if (!function_exists('modpackFormatarTamanho')) {
    function modpackFormatarTamanho(?int $bytes): string
    {
        if ($bytes === null || $bytes < 0) {
            return '—';
        }
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        }
        if ($bytes < 1024 * 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 2, ',', '.') . ' MB';
        }
        return number_format($bytes / (1024 * 1024 * 1024), 2, ',', '.') . ' GB';
    }
}

if (!function_exists('modpackParseVersaoSemantica')) {
    /**
     * Quebra uma string de versão em partes numéricas principais e identificadores de pré-lançamento.
     * Suporta 1.0, 1.0.0, 1.0.1, 1.1, v1.2.0-beta.1+build.
     */
    function modpackParseVersaoSemantica(string $versao): array
    {
        $v = trim($versao);
        if (preg_match('/^[vV](?=\d)/', $v) === 1) {
            $v = substr($v, 1);
        }

        $plusPos = strpos($v, '+');
        if ($plusPos !== false) {
            $v = substr($v, 0, $plusPos);
        }

        $dashPos = strpos($v, '-');
        if ($dashPos !== false) {
            $coreStr = substr($v, 0, $dashPos);
            $preStr = substr($v, $dashPos + 1);
        } else {
            $coreStr = $v;
            $preStr = '';
        }

        $coreRaw = preg_split('/[._]+/', $coreStr) ?: [];
        $core = [];
        foreach ($coreRaw as $seg) {
            if ($seg === '') {
                continue;
            }
            if (ctype_digit($seg)) {
                $core[] = (int)$seg;
            } elseif (preg_match('/^(\d+)([A-Za-z]+.*)$/', $seg, $m) === 1) {
                $core[] = (int)$m[1];
                $preStr = $preStr !== '' ? ($m[2] . '.' . $preStr) : $m[2];
            } else {
                $core[] = strtolower($seg);
            }
        }
        if ($core === []) {
            $core = [0];
        }

        $pre = [];
        if ($preStr !== '') {
            $preRaw = preg_split('/[._-]+/', $preStr) ?: [];
            foreach ($preRaw as $seg) {
                if ($seg === '') {
                    continue;
                }
                $pre[] = ctype_digit($seg) ? (int)$seg : strtolower($seg);
            }
        }

        return ['core' => $core, 'pre' => $pre];
    }
}

if (!function_exists('modpackCompararVersoes')) {
    /**
     * Compara duas versões semanticamente: retorna -1 se A < B, 0 se A == B, 1 se A > B.
     */
    function modpackCompararVersoes(string $versaoA, string $versaoB): int
    {
        $a = modpackParseVersaoSemantica($versaoA);
        $b = modpackParseVersaoSemantica($versaoB);

        $lenCore = max(count($a['core']), count($b['core']));
        for ($i = 0; $i < $lenCore; $i++) {
            $va = $a['core'][$i] ?? 0;
            $vb = $b['core'][$i] ?? 0;

            if ($va === $vb) {
                continue;
            }
            if (is_int($va) && is_int($vb)) {
                return $va < $vb ? -1 : 1;
            }
            if (is_int($va) && is_string($vb)) {
                return 1;
            }
            if (is_string($va) && is_int($vb)) {
                return -1;
            }
            $cmp = strcmp((string)$va, (string)$vb);
            return $cmp < 0 ? -1 : 1;
        }

        $preA = $a['pre'];
        $preB = $b['pre'];
        if ($preA === [] && $preB === []) {
            return 0;
        }
        if ($preA === []) {
            return 1;
        }
        if ($preB === []) {
            return -1;
        }

        $lenPre = max(count($preA), count($preB));
        for ($i = 0; $i < $lenPre; $i++) {
            if (!array_key_exists($i, $preA)) {
                return -1;
            }
            if (!array_key_exists($i, $preB)) {
                return 1;
            }
            $pa = $preA[$i];
            $pb = $preB[$i];
            if ($pa === $pb) {
                continue;
            }
            if (is_int($pa) && is_int($pb)) {
                return $pa < $pb ? -1 : 1;
            }
            if (is_int($pa) && is_string($pb)) {
                return -1;
            }
            if (is_string($pa) && is_int($pb)) {
                return 1;
            }
            $cmp = strcmp((string)$pa, (string)$pb);
            return $cmp < 0 ? -1 : 1;
        }

        return 0;
    }
}
