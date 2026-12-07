<?php
/**
 * Gerenciador de upload de imagem dos kits de pacotes VIP.
 */

require_once __DIR__ . '/../includes/image_upload_helper.php';

define('VIP_KIT_UPLOAD_DIR_PUBLICA', '/assets/vips/kits/');

/**
 * Processa o upload (ou remoção) da imagem dos kits de um pacote VIP.
 * Retorna [?string $caminhoPublico, ?string $erro].
 */
function processarImagemKitVip(?string $imagemAtual = null): array
{
    try {
        if (isset($_FILES['kit_imagem_upload']) && is_array($_FILES['kit_imagem_upload']) && $_FILES['kit_imagem_upload']['error'] !== UPLOAD_ERR_NO_FILE) {
            $res = adminProcessarUploadImagem($_FILES['kit_imagem_upload'], [
                'dir' => adminUploadDirFisica(VIP_KIT_UPLOAD_DIR_PUBLICA),
                'url_prefix' => VIP_KIT_UPLOAD_DIR_PUBLICA,
                'prefix' => 'kit_',
                'max_bytes' => 10 * 1024 * 1024,
                'allowed_mimes' => ['image/jpeg', 'image/pjpeg', 'image/png', 'image/x-png', 'image/webp', 'image/gif', 'image/avif'],
                'quality' => 90,
                'keep_original' => false,
            ]);
            if (!$res['ok']) {
                return [$imagemAtual, $res['erro']];
            }
            apagarImagemKitVipAntigaSeForUpload($imagemAtual, $res['url']);
            return [$res['url'], null];
        }

        if (isset($_POST['remover_imagem_kit']) && $_POST['remover_imagem_kit'] === '1') {
            apagarImagemKitVipAntigaSeForUpload($imagemAtual, '');
            return [null, null];
        }

        $url = trim((string)($_POST['imagem_kit_url'] ?? ''));
        if ($url !== '') {
            if (strlen($url) > 500) {
                return [$imagemAtual, 'O link da imagem dos kits é muito longo (máx. 500 caracteres).'];
            }
            if (!filter_var($url, FILTER_VALIDATE_URL) && !preg_match('#^/assets/#i', $url)) {
                return [$imagemAtual, 'Link da imagem dos kits inválido. Use http://, https:// ou /assets/.'];
            }
            apagarImagemKitVipAntigaSeForUpload($imagemAtual, $url);
            return [$url, null];
        }

        return [$imagemAtual, null];
    } catch (\Throwable $e) {
        error_log('Erro em processarImagemKitVip: ' . $e->getMessage());
        return [$imagemAtual, 'Erro ao processar imagem dos kits: ' . $e->getMessage()];
    }
}

function apagarImagemKitVipAntigaSeForUpload(?string $imagemAtual, string $imagemNova): void
{
    adminApagarUploadAntigo($imagemAtual, $imagemNova, VIP_KIT_UPLOAD_DIR_PUBLICA);
}
