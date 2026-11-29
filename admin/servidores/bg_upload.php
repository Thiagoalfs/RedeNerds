<?php

require_once __DIR__ . '/../includes/image_upload_helper.php';

define('BG_UPLOAD_DIR_PUBLICA', '/assets/servidores/');

function processarBgServidor(?string $bgAtual = null): array
{
    try {
        if (isset($_POST['remover_bg']) && $_POST['remover_bg'] === '1') {
            apagarBgAntigoSeForUpload($bgAtual, '');
            return [null, null];
        }

        if (isset($_FILES['bg_upload']) && is_array($_FILES['bg_upload']) && $_FILES['bg_upload']['error'] !== UPLOAD_ERR_NO_FILE) {
            $res = adminProcessarUploadImagem($_FILES['bg_upload'], [
                'dir' => adminUploadDirFisica(BG_UPLOAD_DIR_PUBLICA),
                'url_prefix' => BG_UPLOAD_DIR_PUBLICA,
                'prefix' => '',
                'max_bytes' => 15 * 1024 * 1024,
                'allowed_mimes' => ['image/jpeg', 'image/pjpeg', 'image/png', 'image/x-png', 'image/webp', 'image/gif', 'image/avif'],
                'quality' => 88,
                'keep_original' => false,
            ]);
            if (!$res['ok']) {
                return [$bgAtual, $res['erro']];
            }
            apagarBgAntigoSeForUpload($bgAtual, $res['url']);
            return [$res['url'], null];
        }

        $url = trim($_POST['bg_url'] ?? '');
        if ($url !== '') {
            if (strlen($url) > 500) {
                return [$bgAtual, 'O link da imagem de fundo é muito longo (máx. 500 caracteres).'];
            }
            if (!filter_var($url, FILTER_VALIDATE_URL) && !preg_match('#^/assets/#i', $url)) {
                return [$bgAtual, 'Link da imagem de fundo inválido.'];
            }
            apagarBgAntigoSeForUpload($bgAtual, $url);
            return [$url, null];
        }

        return [$bgAtual, null];
    } catch (\Throwable $e) {
        error_log('Erro em processarBgServidor: ' . $e->getMessage());
        return [$bgAtual, 'Erro ao processar imagem de fundo: ' . $e->getMessage()];
    }
}

function apagarBgAntigoSeForUpload(?string $bgAtual, string $bgNovo): void
{
    adminApagarUploadAntigo($bgAtual, $bgNovo, BG_UPLOAD_DIR_PUBLICA);
}
