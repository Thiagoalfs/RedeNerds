<?php

require_once __DIR__ . '/../includes/image_upload_helper.php';
if (!function_exists('tipoDoIcone')) {
    require_once __DIR__ . '/../../api/bootstrap.php';
}

define('ICON_UPLOAD_DIR_PUBLICA', '/assets/servidores/icons/');

function processarIcone(?string $iconeAtual = null): array
{
    try {
        $fa = trim($_POST['icon_fa'] ?? '');
        if ($fa !== '') {
            if (strlen($fa) > 100) {
                return [$iconeAtual, 'A classe do ícone é muito longa (máx. 100 caracteres).'];
            }
            apagarIconeAntigoSeForUpload($iconeAtual, $fa);
            return [$fa, null];
        }

        if (isset($_FILES['icon_upload']) && is_array($_FILES['icon_upload']) && $_FILES['icon_upload']['error'] !== UPLOAD_ERR_NO_FILE) {
            $res = adminProcessarUploadImagem($_FILES['icon_upload'], [
                'dir' => adminUploadDirFisica(ICON_UPLOAD_DIR_PUBLICA),
                'url_prefix' => ICON_UPLOAD_DIR_PUBLICA,
                'prefix' => '',
                'max_bytes' => 5 * 1024 * 1024,
                'allowed_mimes' => ['image/jpeg', 'image/pjpeg', 'image/png', 'image/x-png', 'image/webp', 'image/gif', 'image/avif'],
                'quality' => 85,
                'keep_original' => false,
            ]);
            if (!$res['ok']) {
                return [$iconeAtual, $res['erro']];
            }
            apagarIconeAntigoSeForUpload($iconeAtual, $res['url']);
            return [$res['url'], null];
        }

        $url = trim($_POST['icon_url'] ?? '');
        if ($url !== '') {
            if (strlen($url) > 500) {
                return [$iconeAtual, 'O link do ícone é muito longo (máx. 500 caracteres).'];
            }
            if (!filter_var($url, FILTER_VALIDATE_URL) && !preg_match('#^/assets/#i', $url)) {
                return [$iconeAtual, 'Link do ícone inválido.'];
            }
            apagarIconeAntigoSeForUpload($iconeAtual, $url);
            return [$url, null];
        }

        return [$iconeAtual, null];
    } catch (\Throwable $e) {
        error_log('Erro em processarIcone: ' . $e->getMessage());
        return [$iconeAtual, 'Erro ao processar ícone: ' . $e->getMessage()];
    }
}

function apagarIconeAntigoSeForUpload(?string $iconeAtual, string $iconeNovo): void
{
    adminApagarUploadAntigo($iconeAtual, $iconeNovo, ICON_UPLOAD_DIR_PUBLICA);
}
