<?php

require_once __DIR__ . '/../includes/image_upload_helper.php';

define('CAPA_UPLOAD_DIR_PUBLICA', '/assets/novidades/');

function processarCapa(?string $capaAtual = null): array
{
    if (isset($_FILES['capa_upload']) && is_array($_FILES['capa_upload']) && $_FILES['capa_upload']['error'] !== UPLOAD_ERR_NO_FILE) {
        $res = adminProcessarUploadImagem($_FILES['capa_upload'], [
            'dir' => adminUploadDirFisica(CAPA_UPLOAD_DIR_PUBLICA),
            'url_prefix' => CAPA_UPLOAD_DIR_PUBLICA,
            'prefix' => '',
            'max_bytes' => 5 * 1024 * 1024,
            'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            'quality' => 80,
            'keep_original' => false,
        ]);
        if (!$res['ok']) {
            return [$capaAtual, $res['erro']];
        }
        apagarCapaAntigaSeForUpload($capaAtual, $res['url']);
        return [$res['url'], null];
    }

    $urlDigitada = trim($_POST['capa_url'] ?? '');
    if ($urlDigitada !== '') {
        if (strlen($urlDigitada) > 500) {
            return [$capaAtual, 'O link da imagem é muito longo (máx. 500 caracteres).'];
        }
        if (!filter_var($urlDigitada, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $urlDigitada)) {
            return [$capaAtual, 'Link da imagem inválido. Use uma URL começando com http:// ou https://.'];
        }
        apagarCapaAntigaSeForUpload($capaAtual, $urlDigitada);
        return [$urlDigitada, null];
    }

    return [$capaAtual, null];
}

function apagarCapaAntigaSeForUpload(?string $capaAtual, string $capaNova): void
{
    adminApagarUploadAntigo($capaAtual, $capaNova, CAPA_UPLOAD_DIR_PUBLICA);
}
