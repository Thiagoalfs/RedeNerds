<?php
/**
 * Gerenciador de upload e URL de fotos para criadores de conteúdo e parceiros.
 */

require_once __DIR__ . '/../includes/image_upload_helper.php';

define('PARCEIRO_UPLOAD_DIR_PUBLICA', '/assets/parceiros/');

function slugificarNomeParceiro(string $nome): string
{
    $slug = mb_strtolower(trim($nome), 'UTF-8');
    $slug = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slug) ?: $slug;
    $slug = trim((string)preg_replace('/[^a-z0-9]+/i', '_', $slug), '_');
    return $slug !== '' ? $slug : 'parceiro';
}

function processarFotoParceiro(?string $fotoAtual = null, string $nomeParceiro = ''): array
{
    try {
        if (isset($_FILES['foto_upload']) && is_array($_FILES['foto_upload']) && $_FILES['foto_upload']['error'] !== UPLOAD_ERR_NO_FILE) {
            $res = adminProcessarUploadImagem($_FILES['foto_upload'], [
                'dir' => adminUploadDirFisica(PARCEIRO_UPLOAD_DIR_PUBLICA),
                'url_prefix' => PARCEIRO_UPLOAD_DIR_PUBLICA,
                'prefix' => slugificarNomeParceiro($nomeParceiro) . '_',
                'max_bytes' => 5 * 1024 * 1024,
                'allowed_mimes' => ['image/jpeg', 'image/pjpeg', 'image/png', 'image/x-png', 'image/webp', 'image/gif', 'image/avif'],
                'quality' => 90,
                'keep_original' => false,
            ]);
            if (!$res['ok']) {
                return [$fotoAtual, $res['erro']];
            }
            apagarFotoParceiroAntigaSeForUpload($fotoAtual, $res['url']);
            return [$res['url'], null];
        }

        $url = trim($_POST['foto_url'] ?? ($_POST['foto'] ?? ''));
        if ($url !== '') {
            if (strlen($url) > 500) {
                return [$fotoAtual, 'O link da foto é muito longo (máx. 500 caracteres).'];
            }
            if (!filter_var($url, FILTER_VALIDATE_URL) && !preg_match('#^/assets/#i', $url)) {
                return [$fotoAtual, 'Link da foto inválido. Use uma URL começando com http://, https:// ou /assets/.'];
            }
            apagarFotoParceiroAntigaSeForUpload($fotoAtual, $url);
            return [$url, null];
        }

        if (isset($_POST['remover_foto']) && $_POST['remover_foto'] === '1') {
            apagarFotoParceiroAntigaSeForUpload($fotoAtual, '');
            return [null, null];
        }

        return [$fotoAtual, null];
    } catch (\Throwable $e) {
        error_log('Erro em processarFotoParceiro: ' . $e->getMessage());
        return [$fotoAtual, 'Erro ao processar foto: ' . $e->getMessage()];
    }
}

function apagarFotoParceiroAntigaSeForUpload(?string $fotoAtual, string $fotoNova): void
{
    adminApagarUploadAntigo($fotoAtual, $fotoNova, PARCEIRO_UPLOAD_DIR_PUBLICA);
}
