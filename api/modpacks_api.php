<?php
/**
 * modpacks_api.php
 *
 * Endpoint público (sem sessão/login/API key) para listagem e detalhes de modpacks ativos
 * e suas versões publicadas, usado pelo site e por launchers.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, If-None-Match');

require_once __DIR__ . '/bootstrap.php';
apiTratarPreflight();

$metodo = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($metodo !== 'GET') {
    apiResponderJson([
        'status' => 'error',
        'erro' => 'Método não permitido. Utilize GET.',
    ], 405, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

require_once __DIR__ . '/rate_limiter.php';
exigirRateLimit('modpacks_api', 120, 60);

require_once __DIR__ . '/cache_helper.php';
require_once dirname(__DIR__) . '/admin/includes/modpacks_helper.php';

$slugParam = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';
$pageParam = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPageParam = isset($_GET['per_page']) ? min(50, max(1, (int)$_GET['per_page'])) : 10;

$fingerprint = http_build_query([
    'slug' => $slugParam,
    'page' => $pageParam,
    'per_page' => $perPageParam,
]);
verificarEtagCache('modpacks', $fingerprint);

if (!isset($pdo) || !($pdo instanceof PDO)) {
    apiResponderJson([
        'status' => 'error',
        'erro' => 'Serviço de modpacks temporariamente indisponível.',
        'total' => 0,
        'modpacks' => [],
    ], 503, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * Formata uma versão de modpack para resposta pública JSON.
 */
function modpackApiFormatarVersao(array $v, string $slug): array
{
    $urls = modpackUrlsPublicas($slug, (string)$v['versao']);
    $tamanhoBytes = $v['tamanho_bytes'] !== null ? (int)$v['tamanho_bytes'] : null;

    return [
        'id' => (int)$v['id'],
        'versao' => (string)$v['versao'],
        'changelog' => $v['changelog'] !== null ? (string)$v['changelog'] : null,
        'tipo_origem' => (string)$v['tipo_origem'],
        'nome_arquivo' => (string)$v['nome_arquivo'],
        'tamanho_bytes' => $tamanhoBytes,
        'tamanho_formatado' => modpackFormatarTamanho($tamanhoBytes),
        'sha256' => $v['sha256'] !== null ? (string)$v['sha256'] : null,
        'is_latest' => ((int)($v['is_latest'] ?? 0) === 1),
        'downloads' => (int)$v['downloads'],
        'download_url' => $urls['download_version_abs'],
        'created_at' => (string)$v['created_at'],
    ];
}

/**
 * Formata um modpack para resposta pública JSON.
 */
function modpackApiFormatarModpack(array $m, ?array $versaoAtualRow, int $totalVersoes): array
{
    $slug = (string)$m['slug'];
    $urls = modpackUrlsPublicas($slug);

    return [
        'id' => (int)$m['id'],
        'nome' => (string)$m['nome'],
        'slug' => $slug,
        'descricao' => $m['descricao'] !== null ? (string)$m['descricao'] : null,
        'foto' => modpackFotoUrl($m['foto'] ?? null),
        'foto_url' => modpackFotoUrlAbsoluta($m['foto'] ?? null),
        'banner' => modpackBannerUrl($m['banner'] ?? null),
        'banner_url' => modpackBannerUrlAbsoluta($m['banner'] ?? null),
        'downloads_total' => (int)$m['downloads_total'],
        'total_versoes' => $totalVersoes,
        'versao_atual' => $versaoAtualRow ? modpackApiFormatarVersao($versaoAtualRow, $slug) : null,
        'download_url' => $urls['download_latest_abs'],
        'api_url' => $urls['api_detail_abs'],
        'created_at' => (string)$m['created_at'],
        'updated_at' => (string)$m['updated_at'],
    ];
}

try {
    if ($slugParam !== '') {
        $stmtModpack = $pdo->prepare('SELECT * FROM modpacks WHERE slug = :slug AND ativo = 1 LIMIT 1');
        $stmtModpack->execute([':slug' => $slugParam]);
        $modpackRow = $stmtModpack->fetch(PDO::FETCH_ASSOC);

        if (!$modpackRow) {
            apiResponderJson([
                'status' => 'error',
                'erro' => 'Modpack não encontrado.',
            ], 404, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $modpackId = (int)$modpackRow['id'];
        $stmtTotal = $pdo->prepare('SELECT COUNT(*) FROM modpack_versoes WHERE modpack_id = :modpack_id AND ativo = 1');
        $stmtTotal->execute([':modpack_id' => $modpackId]);
        $totalVersoes = (int)$stmtTotal->fetchColumn();

        $totalPages = $totalVersoes > 0 ? (int)ceil($totalVersoes / $perPageParam) : 0;
        $offset = ($pageParam - 1) * $perPageParam;

        $stmtVersoes = $pdo->prepare(
            'SELECT * FROM modpack_versoes
             WHERE modpack_id = :modpack_id AND ativo = 1
             ORDER BY is_latest DESC, created_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmtVersoes->bindValue(':modpack_id', $modpackId, PDO::PARAM_INT);
        $stmtVersoes->bindValue(':limit', $perPageParam, PDO::PARAM_INT);
        $stmtVersoes->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmtVersoes->execute();
        $versoesRows = $stmtVersoes->fetchAll(PDO::FETCH_ASSOC);

        $versaoAtualRow = modpackBuscarVersaoAtual($pdo, $modpackId, true);
        $versoesFormatadas = array_map(
            static fn(array $v): array => modpackApiFormatarVersao($v, (string)$modpackRow['slug']),
            $versoesRows
        );

        apiResponderJson([
            'status' => 'ok',
            'modpack' => modpackApiFormatarModpack($modpackRow, $versaoAtualRow, $totalVersoes),
            'versoes' => $versoesFormatadas,
            'paginacao' => [
                'page' => $pageParam,
                'per_page' => $perPageParam,
                'total' => $totalVersoes,
                'total_pages' => $totalPages,
            ],
        ], 200, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // Listagem geral de modpacks ativos
    $stmtLista = $pdo->query(
        'SELECT m.*,
                (SELECT COUNT(*) FROM modpack_versoes mv WHERE mv.modpack_id = m.id AND mv.ativo = 1) AS total_versoes
         FROM modpacks m
         WHERE m.ativo = 1
         ORDER BY m.updated_at DESC, m.id DESC'
    );
    $linhas = $stmtLista ? $stmtLista->fetchAll(PDO::FETCH_ASSOC) : [];

    $versoesAtuaisPorModpack = [];
    if (!empty($linhas)) {
        $ids = array_map(static fn(array $row): int => (int)$row['id'], $linhas);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmtVersoesAtuais = $pdo->prepare(
            "SELECT * FROM modpack_versoes
             WHERE modpack_id IN ({$placeholders}) AND ativo = 1
             ORDER BY modpack_id ASC, is_latest DESC, created_at DESC, id DESC"
        );
        $stmtVersoesAtuais->execute($ids);
        while ($v = $stmtVersoesAtuais->fetch(PDO::FETCH_ASSOC)) {
            $mid = (int)$v['modpack_id'];
            if (!isset($versoesAtuaisPorModpack[$mid])) {
                $versoesAtuaisPorModpack[$mid] = $v;
            }
        }
    }

    $modpacks = array_map(
        static function (array $m) use ($versoesAtuaisPorModpack): array {
            $mid = (int)$m['id'];
            $versaoAtual = $versoesAtuaisPorModpack[$mid] ?? null;
            $totalVersoes = (int)($m['total_versoes'] ?? 0);
            return modpackApiFormatarModpack($m, $versaoAtual, $totalVersoes);
        },
        $linhas
    );

    apiResponderJson([
        'status' => 'ok',
        'total' => count($modpacks),
        'modpacks' => $modpacks,
    ], 200, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('modpacks_api.php erro: ' . $e->getMessage());
    apiResponderJson([
        'status' => 'error',
        'erro' => 'Módulo de modpacks temporariamente indisponível.',
        'total' => 0,
        'modpacks' => [],
    ], 503, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
