<?php
/**
 * modpacks_download.php
 *
 * Endpoint público (sem sessão/login/API key) para download de modpacks.
 * Suporta download direto da versão mais recente (padrão) ou de uma versão específica,
 * tanto por arquivo local quanto por redirecionamento 302 para URL externa.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/bootstrap.php';
apiTratarPreflight();

/**
 * Emite erro JSON padronizado com Content-Type adequado.
 */
function modpackDownloadErroJson(string $mensagem, int $status): never
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
    }
    apiResponderJson([
        'status' => 'error',
        'erro' => $mensagem,
    ], $status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

$metodo = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($metodo, ['GET', 'HEAD'], true)) {
    modpackDownloadErroJson('Método não permitido. Utilize GET ou HEAD.', 405);
}

require_once __DIR__ . '/rate_limiter.php';
exigirRateLimit('modpacks_download', 60, 60);

require_once dirname(__DIR__) . '/admin/includes/modpacks_helper.php';

$slug = trim((string)($_GET['slug'] ?? ''));
$versao = trim((string)($_GET['versao'] ?? ''));
$versionId = isset($_GET['version_id']) ? (int)$_GET['version_id'] : 0;

if ($slug === '') {
    modpackDownloadErroJson('Slug do modpack não informado.', 400);
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    modpackDownloadErroJson('Serviço de download temporariamente indisponível.', 503);
}

try {
    $stmtModpack = $pdo->prepare('SELECT * FROM modpacks WHERE slug = :slug AND ativo = 1 LIMIT 1');
    $stmtModpack->execute([':slug' => $slug]);
    $modpack = $stmtModpack->fetch(PDO::FETCH_ASSOC);

    if (!$modpack) {
        modpackDownloadErroJson('Modpack não encontrado.', 404);
    }

    $modpackId = (int)$modpack['id'];
    $versaoRow = null;

    if ($versionId > 0) {
        $stmtV = $pdo->prepare(
            'SELECT * FROM modpack_versoes WHERE id = :id AND modpack_id = :modpack_id AND ativo = 1 LIMIT 1'
        );
        $stmtV->execute([':id' => $versionId, ':modpack_id' => $modpackId]);
        $versaoRow = $stmtV->fetch(PDO::FETCH_ASSOC) ?: null;
    } elseif ($versao !== '') {
        if (!modpackValidarVersao($versao)) {
            modpackDownloadErroJson('Versão do modpack inválida.', 400);
        }
        $stmtV = $pdo->prepare(
            'SELECT * FROM modpack_versoes WHERE modpack_id = :modpack_id AND versao = :versao AND ativo = 1 LIMIT 1'
        );
        $stmtV->execute([':modpack_id' => $modpackId, ':versao' => $versao]);
        $versaoRow = $stmtV->fetch(PDO::FETCH_ASSOC) ?: null;
    } else {
        $versaoRow = modpackBuscarVersaoAtual($pdo, $modpackId, true);
    }

    if (!$versaoRow) {
        modpackDownloadErroJson('Versão do modpack não encontrada ou indisponível.', 404);
    }

    $tipoOrigem = (string)($versaoRow['tipo_origem'] ?? 'upload');
    $urlDestino = '';
    $absPath = '';

    if ($tipoOrigem === 'url') {
        $urlDestino = trim((string)($versaoRow['arquivo_url'] ?? ''));
        if (
            $urlDestino === ''
            || preg_match('#^https?://#i', $urlDestino) !== 1
            || filter_var($urlDestino, FILTER_VALIDATE_URL) === false
        ) {
            modpackDownloadErroJson('URL externa do modpack inválida ou indisponível.', 404);
        }
    } else {
        $root = modpackProjectRoot();
        $baseDir = realpath($root . '/assets/modpacks');
        $relPath = ltrim(str_replace('\\', '/', trim((string)($versaoRow['arquivo_path'] ?? ''))), '/');
        $resolved = ($relPath !== '' && !str_contains($relPath, "\0")) ? realpath($root . '/' . $relPath) : false;

        if (
            $baseDir === false
            || $resolved === false
            || !is_file($resolved)
            || !is_readable($resolved)
            || !str_starts_with($resolved, rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
        ) {
            modpackDownloadErroJson('Arquivo do modpack não encontrado no servidor.', 404);
        }
        $absPath = $resolved;
    }

    if ($metodo === 'GET') {
        try {
            $pdo->prepare('UPDATE modpack_versoes SET downloads = downloads + 1 WHERE id = :id')
                ->execute([':id' => (int)$versaoRow['id']]);
            $pdo->prepare('UPDATE modpacks SET downloads_total = downloads_total + 1 WHERE id = :id')
                ->execute([':id' => $modpackId]);
        } catch (Throwable $e) {
            error_log('modpacks_download.php falha ao incrementar contador: ' . $e->getMessage());
        }
    }

    $sanitizarHeader = static fn(string $valor): string => str_replace(["\r", "\n", "\0"], '', $valor);
    header('X-Modpack-Slug: ' . $sanitizarHeader((string)$modpack['slug']));
    header('X-Modpack-Version: ' . $sanitizarHeader((string)$versaoRow['versao']));
    if (!empty($versaoRow['sha256'])) {
        header('X-Modpack-Sha256: ' . $sanitizarHeader((string)$versaoRow['sha256']));
    }
    header('Cache-Control: no-store, max-age=0');
    header('Pragma: no-cache');

    if ($tipoOrigem === 'url') {
        http_response_code(302);
        header('Location: ' . $sanitizarHeader($urlDestino));
        exit;
    }

    @ini_set('zlib.output_compression', 'Off');
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $nomeBruto = trim((string)($versaoRow['nome_arquivo'] ?: basename($absPath)));
    $nomeSeguro = (string)preg_replace('/[^A-Za-z0-9._-]/', '_', basename($nomeBruto));
    if ($nomeSeguro === '' || $nomeSeguro === '.' || $nomeSeguro === '..') {
        $nomeSeguro = $modpack['slug'] . '-v' . $versaoRow['versao'] . '.zip';
    }

    $fileSize = @filesize($absPath);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $nomeSeguro . '"');
    if ($fileSize !== false) {
        header('Content-Length: ' . (string)$fileSize);
    }
    header('X-Content-Type-Options: nosniff');

    if ($metodo === 'GET') {
        @set_time_limit(0);
        readfile($absPath);
    }
    exit;
} catch (Throwable $e) {
    error_log('modpacks_download.php erro: ' . $e->getMessage());
    modpackDownloadErroJson('Serviço de download temporariamente indisponível.', 503);
}
