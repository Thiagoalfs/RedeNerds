<?php
/**
 * Shared image upload utilities for admin modules (directory lookup, MIME detection, WebP conversion, cleanup).
 */

function adminUploadDirFisica(string $publicDir): string
{
    $rel = '/' . trim($publicDir, '/') . '/';
    $adminRoot = realpath(__DIR__ . '/../../');
    $candidatos = [
        ($adminRoot ?: dirname(__DIR__, 2)) . $rel,
        (realpath(__DIR__ . '/../../../') ?: dirname(__DIR__, 3)) . '/public_html' . $rel,
        ($_SERVER['DOCUMENT_ROOT'] ?? '') . $rel,
    ];

    foreach ($candidatos as $dir) {
        if ($dir !== $rel && is_dir($dir)) {
            return rtrim($dir, '/\\') . '/';
        }
    }

    $fallback = ($adminRoot ?: dirname(__DIR__, 2)) . $rel;
    if (!is_dir($fallback)) {
        @mkdir($fallback, 0755, true);
    }
    return rtrim($fallback, '/\\') . '/';
}

function adminObterMimeImagem(string $caminho, ?string $fallbackMime = null): string
{
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = @finfo_file($finfo, $caminho);
            if (!empty($mime)) {
                return strtolower($mime);
            }
        }
    }

    if (function_exists('mime_content_type')) {
        $mime = @mime_content_type($caminho);
        if (!empty($mime)) {
            return strtolower($mime);
        }
    }

    if (function_exists('getimagesize')) {
        $info = @getimagesize($caminho);
        if (!empty($info['mime'])) {
            return strtolower($info['mime']);
        }
    }

    return $fallbackMime ? strtolower($fallbackMime) : 'application/octet-stream';
}

function adminConverterParaWebp(string $caminhoOrigem, string $caminhoDestino, string $mime, int $qualidade = 88): bool
{
    @ini_set('memory_limit', '256M');
    $imagem = null;

    try {
        switch ($mime) {
            case 'image/jpeg':
            case 'image/pjpeg':
                if (function_exists('imagecreatefromjpeg')) $imagem = @imagecreatefromjpeg($caminhoOrigem);
                break;
            case 'image/png':
            case 'image/x-png':
                if (function_exists('imagecreatefrompng')) $imagem = @imagecreatefrompng($caminhoOrigem);
                break;
            case 'image/webp':
                if (function_exists('imagecreatefromwebp')) $imagem = @imagecreatefromwebp($caminhoOrigem);
                break;
            case 'image/gif':
                if (function_exists('imagecreatefromgif')) $imagem = @imagecreatefromgif($caminhoOrigem);
                break;
            case 'image/avif':
                if (function_exists('imagecreatefromavif')) $imagem = @imagecreatefromavif($caminhoOrigem);
                break;
        }

        if (!$imagem && function_exists('imagecreatefromstring')) {
            $conteudo = @file_get_contents($caminhoOrigem);
            if ($conteudo !== false) {
                $imagem = @imagecreatefromstring($conteudo);
            }
        }

        if (!$imagem) {
            return false;
        }

        if (function_exists('imageistruecolor') && !imageistruecolor($imagem) && function_exists('imagepalettetotruecolor')) {
            @imagepalettetotruecolor($imagem);
        }
        if (function_exists('imagealphablending')) @imagealphablending($imagem, true);
        if (function_exists('imagesavealpha')) @imagesavealpha($imagem, true);

        return (bool)@imagewebp($imagem, $caminhoDestino, $qualidade);
    } catch (\Throwable $e) {
        error_log("Erro em adminConverterParaWebp: " . $e->getMessage());
        return false;
    }
}

function adminProcessarUploadImagem(array $file, array $opts): array
{
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'erro' => 'Nenhum arquivo de imagem enviado.', 'status' => 400];
    }
    if ($err !== UPLOAD_ERR_OK) {
        $erros = [
            UPLOAD_ERR_INI_SIZE   => 'A imagem excede o limite permitido pelo servidor (upload_max_filesize).',
            UPLOAD_ERR_FORM_SIZE  => 'A imagem excede o limite do formulário.',
            UPLOAD_ERR_PARTIAL    => 'O upload da imagem foi feito parcialmente.',
            UPLOAD_ERR_NO_TMP_DIR => 'Pasta temporária ausente no servidor.',
            UPLOAD_ERR_CANT_WRITE => 'Falha ao gravar imagem em disco.',
            UPLOAD_ERR_EXTENSION  => 'Upload interrompido por extensão do PHP.',
        ];
        return ['ok' => false, 'erro' => $erros[$err] ?? "Erro no envio do arquivo (código: {$err}).", 'status' => 400];
    }

    $maxBytes = (int)($opts['max_bytes'] ?? (5 * 1024 * 1024));
    if (($file['size'] ?? 0) > $maxBytes) {
        $mb = round($maxBytes / (1024 * 1024), 1);
        return ['ok' => false, 'erro' => "A imagem excede o tamanho máximo de {$mb}MB.", 'status' => 400];
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_file($tmp)) {
        return ['ok' => false, 'erro' => 'Arquivo temporário de upload inválido.', 'status' => 400];
    }

    $mimeRaw = adminObterMimeImagem($tmp, $file['type'] ?? null);
    $aliases = ['image/pjpeg' => 'image/jpeg', 'image/x-png' => 'image/png'];
    $mime = $aliases[$mimeRaw] ?? $mimeRaw;

    $allowedMimes = $opts['allowed_mimes'] ?? ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array($mime, $allowedMimes, true) && !in_array($mimeRaw, $allowedMimes, true)) {
        return ['ok' => false, 'erro' => "Formato de imagem inválido ({$mime}).", 'status' => 400];
    }

    $maxWidth = isset($opts['max_width']) ? (int)$opts['max_width'] : null;
    $maxHeight = isset($opts['max_height']) ? (int)$opts['max_height'] : null;
    if ($maxWidth !== null || $maxHeight !== null) {
        $dims = @getimagesize($tmp);
        if (!is_array($dims)) {
            return ['ok' => false, 'erro' => 'Não foi possível ler as dimensões da imagem.', 'status' => 400];
        }
        if (($maxWidth !== null && $dims[0] > $maxWidth) || ($maxHeight !== null && $dims[1] > $maxHeight)) {
            return ['ok' => false, 'erro' => 'As dimensões da imagem excedem o limite permitido.', 'status' => 400];
        }
    }

    $dir = rtrim((string)($opts['dir'] ?? ''), '/\\') . '/';
    if ($dir === '/' || (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir))) {
        error_log("adminProcessarUploadImagem: falha ao criar diretório '{$dir}'");
        return ['ok' => false, 'erro' => 'Diretório de imagens sem permissão de criação/escrita no servidor.', 'status' => 500];
    }
    if (!is_writable($dir)) {
        error_log("adminProcessarUploadImagem: diretório sem permissão de escrita '{$dir}'");
        return ['ok' => false, 'erro' => 'Diretório de imagens sem permissão de escrita no servidor.', 'status' => 500];
    }

    $urlPrefix = '/' . trim((string)($opts['url_prefix'] ?? ''), '/') . '/';
    $prefix = (string)($opts['prefix'] ?? '');
    $quality = (int)($opts['quality'] ?? 85);
    $keepOriginal = !empty($opts['keep_original']);
    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
    ];
    $ext = $extMap[$mime] ?? 'png';

    $base = $prefix . bin2hex(random_bytes(8));
    if (!$keepOriginal && function_exists('imagewebp')) {
        $filename = $base . '.webp';
        if (adminConverterParaWebp($tmp, $dir . $filename, $mime, $quality)) {
            return ['ok' => true, 'url' => $urlPrefix . $filename, 'filename' => $filename, 'mime' => 'image/webp'];
        }
    }

    $filename = $base . '.' . $ext;
    $dest = $dir . $filename;
    $salvou = @move_uploaded_file($tmp, $dest) || (!is_uploaded_file($tmp) && @copy($tmp, $dest));
    if (!$salvou) {
        return ['ok' => false, 'erro' => 'Não foi possível salvar a imagem no servidor.', 'status' => 500];
    }

    return ['ok' => true, 'url' => $urlPrefix . $filename, 'filename' => $filename, 'mime' => $mime];
}

function adminApagarUploadAntigo(?string $atual, string $nova, string $publicDir): void
{
    if ($atual && strpos($atual, $publicDir) === 0 && $atual !== $nova) {
        $antigoCaminhoFisico = adminUploadDirFisica($publicDir) . basename($atual);
        if (is_file($antigoCaminhoFisico)) {
            @unlink($antigoCaminhoFisico);
        }
    }
}
