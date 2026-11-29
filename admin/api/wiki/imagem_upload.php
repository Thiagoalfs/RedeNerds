<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../includes/image_upload_helper.php";

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    adminResponderErro("Método não permitido.", 405);
}
exigirCSRF();

$fileField = null;
foreach (['imagem', 'file', 'image'] as $campo) {
    if (isset($_FILES[$campo]) && ($_FILES[$campo]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $fileField = $_FILES[$campo];
        break;
    }
}
if (!$fileField) {
    adminResponderErro("Nenhum arquivo de imagem enviado.", 400);
}

$nomeOriginal = pathinfo((string)($fileField['name'] ?? ''), PATHINFO_FILENAME);
$slugOriginal = substr(trim((string)preg_replace('/[^a-zA-Z0-9_-]/', '-', strtolower($nomeOriginal)), '-'), 0, 40) ?: 'wiki_img';
$mimeCheck = !empty($fileField['tmp_name']) ? adminObterMimeImagem($fileField['tmp_name'], $fileField['type'] ?? null) : '';

$res = adminProcessarUploadImagem($fileField, [
    'dir' => adminUploadDirFisica('/assets/images/wiki/'),
    'url_prefix' => '/assets/images/wiki/',
    'prefix' => $slugOriginal . '_',
    'max_bytes' => 8 * 1024 * 1024,
    'keep_original' => ($mimeCheck === 'image/gif'),
]);

if (!$res['ok']) {
    adminResponderErro($res['erro'], $res['status']);
}

if (isset($pdo) && $pdo instanceof PDO) {
    registrarLogAdmin($pdo, 'upload', 'wiki', "Enviou imagem da wiki '{$nomeOriginal}'", null, ['url' => $res['url']]);
}

adminResponderJson([
    "success"  => true,
    "url"      => $res['url'],
    "filename" => $nomeOriginal,
    "mensagem" => "Imagem enviada com sucesso!"
]);
