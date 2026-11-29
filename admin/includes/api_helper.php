<?php
/**
 * Helpers HTTP/JSON, cache e parsing compartilhados pelos endpoints admin/api/*.
 */

if (!function_exists('adminLerInput')) {
    function adminLerInput(): array
    {
        static $rawDecoded = null;
        if ($rawDecoded === null) {
            $raw = @file_get_contents('php://input');
            $decoded = (is_string($raw) && $raw !== '') ? json_decode($raw, true) : null;
            $rawDecoded = is_array($decoded) ? $decoded : [];
        }
        return $rawDecoded ? array_merge($_POST, $rawDecoded) : $_POST;
    }

    function adminIsAjax(): bool
    {
        if (
            strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false
            || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
            || (($_POST['format'] ?? $_GET['format'] ?? '') === 'json')
            || (($_GET['ajax'] ?? '') === '1')
        ) {
            return true;
        }
        $input = adminLerInput();
        return ($input['format'] ?? '') === 'json' || (!empty($input) && empty($_POST));
    }

    function adminResponderJson(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    function adminResponderErro(string $msg, int $status = 400, ?string $redirect = null): never
    {
        if ($redirect === null || adminIsAjax()) {
            $payload = ['success' => false, 'erro' => $msg];
            if ($status === 409) {
                $payload['conflito'] = true;
            }
            adminResponderJson($payload, $status);
        }
        $sep = str_contains($redirect, '?') ? '&' : '?';
        header("Location: {$redirect}{$sep}erro=" . urlencode($msg));
        exit;
    }

    function adminInvalidarCache(string ...$chaves): void
    {
        require_once __DIR__ . '/../../api/cache_helper.php';
        foreach ($chaves as $chave) {
            invalidarCache($chave);
        }
    }

    function adminParseCoresInput(array $input, string $defaultCor1 = '#ffffff', string $defaultCor2 = '#ffffff'): array
    {
        $corTipo = trim((string)($input['cor_tipo'] ?? 'colorwheel'));
        if (!in_array($corTipo, ['colorwheel', 'string'], true)) {
            $corTipo = 'colorwheel';
        }
        $corString = trim((string)($input['cor_string'] ?? ''));
        $cor1 = trim((string)($input['cor1'] ?? $defaultCor1));
        $cor2 = trim((string)($input['cor2'] ?? $defaultCor2));
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $cor1)) {
            $cor1 = $defaultCor1;
        }
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $cor2)) {
            $cor2 = $defaultCor2;
        }
        if ($corTipo === 'string' && $corString !== '' && preg_match_all('/(?:&#|#)([0-9A-Fa-f]{6})/', $corString, $m) && !empty($m[1])) {
            $cor1 = '#' . strtoupper($m[1][0]);
            $cor2 = '#' . strtoupper(end($m[1]));
        }
        return ['cor_tipo' => $corTipo, 'cor_string' => $corString, 'cor1' => $cor1, 'cor2' => $cor2];
    }

    function adminGerarPackageId(string $nome, string $prefix = ''): string
    {
        $cleanSlug = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome);
        if ($cleanSlug === false || $cleanSlug === '') {
            $cleanSlug = $nome;
        }
        $cleanSlug = strtolower(trim($cleanSlug));
        $cleanSlug = preg_replace('/[\s\-]+/', '_', $cleanSlug);
        $cleanSlug = preg_replace('/[^a-z0-9_]/', '', $cleanSlug);
        $cleanSlug = preg_replace('/_+/', '_', $cleanSlug);
        $slug = trim((string)$cleanSlug, '_');
        if ($slug === '') {
            $fallbackPrefix = $prefix !== '' ? rtrim($prefix, '_') . '_' : 'pkg_';
            return $fallbackPrefix . time();
        }
        return $slug;
    }
}
