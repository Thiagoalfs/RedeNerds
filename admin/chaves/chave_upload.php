<?php
/**
 * Gerenciador de upload e URL de imagem para pacotes de chaves.
 */

require_once __DIR__ . '/../includes/image_upload_helper.php';

define('CHAVE_UPLOAD_DIR_PUBLICA', '/assets/chaves/');

function processarImagemChave(?string $imagemAtual = null): array
{
    try {
        if (isset($_FILES['imagem_upload']) && is_array($_FILES['imagem_upload']) && $_FILES['imagem_upload']['error'] !== UPLOAD_ERR_NO_FILE) {
            $res = adminProcessarUploadImagem($_FILES['imagem_upload'], [
                'dir' => adminUploadDirFisica(CHAVE_UPLOAD_DIR_PUBLICA),
                'url_prefix' => CHAVE_UPLOAD_DIR_PUBLICA,
                'prefix' => '',
                'max_bytes' => 5 * 1024 * 1024,
                'allowed_mimes' => ['image/jpeg', 'image/pjpeg', 'image/png', 'image/x-png', 'image/webp', 'image/gif', 'image/avif'],
                'quality' => 90,
                'keep_original' => false,
            ]);
            if (!$res['ok']) {
                return [$imagemAtual, $res['erro']];
            }
            apagarImagemChaveAntigaSeForUpload($imagemAtual, $res['url']);
            return [$res['url'], null];
        }

        $url = trim($_POST['imagem_url'] ?? ($_POST['imagem'] ?? ''));
        if ($url !== '') {
            if (strlen($url) > 500) {
                return [$imagemAtual, 'O link da imagem é muito longo (máx. 500 caracteres).'];
            }
            if (!filter_var($url, FILTER_VALIDATE_URL) && !preg_match('#^/assets/#i', $url)) {
                return [$imagemAtual, 'Link da imagem inválido. Use uma URL começando com http://, https:// ou /assets/.'];
            }
            apagarImagemChaveAntigaSeForUpload($imagemAtual, $url);
            return [$url, null];
        }

        if (isset($_POST['remover_imagem']) && $_POST['remover_imagem'] === '1') {
            apagarImagemChaveAntigaSeForUpload($imagemAtual, '');
            return [null, null];
        }

        return [$imagemAtual, null];
    } catch (\Throwable $e) {
        error_log('Erro em processarImagemChave: ' . $e->getMessage());
        return [$imagemAtual, 'Erro ao processar imagem: ' . $e->getMessage()];
    }
}

function apagarImagemChaveAntigaSeForUpload(?string $imagemAtual, string $imagemNova): void
{
    adminApagarUploadAntigo($imagemAtual, $imagemNova, CHAVE_UPLOAD_DIR_PUBLICA);
}
