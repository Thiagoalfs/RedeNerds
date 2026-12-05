<?php
/**
 * Helpers internos compartilhados pelos endpoints admin/api/modpacks/*.
 */

declare(strict_types=1);

if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

if (!function_exists('modpackAdminExigirPdo')) {
    function modpackAdminExigirPdo(): PDO
    {
        global $pdo;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            adminResponderErro('Conexão com o banco de dados indisponível.', 500);
        }
        return $pdo;
    }
}

if (!function_exists('modpackAdminParseBool')) {
    function modpackAdminParseBool(mixed $valor): int
    {
        if (is_bool($valor)) {
            return $valor ? 1 : 0;
        }
        if (is_int($valor) || is_float($valor)) {
            return ((int)$valor) !== 0 ? 1 : 0;
        }
        $str = strtolower(trim((string)$valor));
        return in_array($str, ['1', 'true', 'on', 'yes', 'sim'], true) ? 1 : 0;
    }
}

if (!function_exists('modpackAdminValidarUrlHttp')) {
    function modpackAdminValidarUrlHttp(string $url): bool
    {
        if ($url === '' || mb_strlen($url, 'UTF-8') > 500) {
            return false;
        }
        if (preg_match('#^https?://#i', $url) !== 1) {
            return false;
        }
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}

if (!function_exists('modpackAdminProcessarImagem')) {
    function modpackAdminProcessarImagem(array $file, string $subpasta, string $prefixo, int $maxBytes = 5242880): array
    {
        require_once __DIR__ . '/../../includes/image_upload_helper.php';
        modpackGarantirDiretorios();

        $subpastaLimpa = trim($subpasta, '/\\');

        return adminProcessarUploadImagem($file, [
            'dir' => modpackProjectRoot() . '/assets/modpacks/' . $subpastaLimpa . '/',
            'url_prefix' => '/assets/modpacks/' . $subpastaLimpa . '/',
            'prefix' => $prefixo,
            'max_bytes' => $maxBytes,
            'allowed_mimes' => ['image/jpeg', 'image/pjpeg', 'image/png', 'image/x-png', 'image/webp', 'image/gif', 'image/avif'],
            'quality' => 85,
            'keep_original' => false,
        ]);
    }
}

if (!function_exists('modpackAdminProcessarCapa')) {
    function modpackAdminProcessarCapa(array $file): array
    {
        return modpackAdminProcessarImagem($file, 'capas', 'modpack_');
    }
}

if (!function_exists('modpackAdminProcessarBanner')) {
    function modpackAdminProcessarBanner(array $file): array
    {
        return modpackAdminProcessarImagem($file, 'banners', 'modpack_banner_');
    }
}

if (!function_exists('modpackAdminEnriquecerModpack')) {
    function modpackAdminEnriquecerModpack(array $row): array
    {
        $row['id'] = (int)$row['id'];
        $row['ativo'] = (int)$row['ativo'];
        $row['downloads_total'] = (int)$row['downloads_total'];
        $row['foto_url'] = modpackFotoUrlAbsoluta($row['foto'] ?? null);
        $row['banner_url'] = modpackBannerUrlAbsoluta($row['banner'] ?? null);
        $row['urls'] = modpackUrlsPublicas((string)$row['slug']);
        $row['_versao_hash'] = gerarHashRegistro($row, [], 'modpacks');
        return $row;
    }
}

if (!function_exists('modpackAdminEnriquecerVersao')) {
    function modpackAdminEnriquecerVersao(array $row, string $slug): array
    {
        $row['id'] = (int)$row['id'];
        $row['modpack_id'] = (int)$row['modpack_id'];
        $row['is_latest'] = (int)$row['is_latest'];
        $row['ativo'] = (int)$row['ativo'];
        $row['downloads'] = (int)$row['downloads'];
        $row['tamanho_bytes'] = $row['tamanho_bytes'] !== null ? (int)$row['tamanho_bytes'] : null;
        $row['tamanho_formatado'] = modpackFormatarTamanho($row['tamanho_bytes']);
        $row['urls'] = modpackUrlsPublicas($slug, (string)$row['versao']);
        return $row;
    }
}
