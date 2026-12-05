<?php
$paginaAtiva = 'modpacks';
$tituloPagina = 'Modpacks';
require_once __DIR__ . "/../includes/admin_header.php";
require_once __DIR__ . "/../includes/modpacks_helper.php";
require_once __DIR__ . "/../includes/paginacao.php";
require_once __DIR__ . "/../includes/concorrencia.php";

$modpacksCssVer = file_exists(__DIR__ . '/modpacks.css') ? (string)filemtime(__DIR__ . '/modpacks.css') : '1';
$modpacksJsVer = file_exists(__DIR__ . '/modpacks.js') ? (string)filemtime(__DIR__ . '/modpacks.js') : '1';
$phpUploadMax = (string)(ini_get('upload_max_filesize') ?: '10M');

$temParamId = isset($_GET['id']) && trim((string)$_GET['id']) !== '';
$modpackId = $temParamId ? max(0, (int)$_GET['id']) : 0;
$ehVisaoDetalhe = $temParamId;

$erroMigration = false;
$erroBancoMsg = '';

// Estado da Visão 1 (Lista de Modpacks)
$busca = trim((string)($_GET['q'] ?? ''));
$statusFiltro = (string)($_GET['status'] ?? 'todos');
if (!in_array($statusFiltro, ['todos', 'ativo', 'inativo'], true)) {
    $statusFiltro = 'todos';
}
$porPaginaModpacks = 9;
$paginaModpacks = max(1, (int)($_GET['page'] ?? ($_GET['pagina'] ?? 1)));
$totalModpacks = 0;
$totalPaginasModpacks = 1;
$modpacksLista = [];

// Estado da Visão 2 (Detalhe & Versões)
$modpackAtual = null;
$versaoAtualRow = null;
$perPageVersoes = 10;
$paginaVersoes = max(1, (int)($_GET['page'] ?? ($_GET['pagina'] ?? 1)));
$totalVersoes = 0;
$totalPaginasVersoes = 1;
$versoesLista = [];

$tratarErroPdo = static function (PDOException $e) use (&$erroMigration, &$erroBancoMsg): void {
    error_log('Erro no módulo admin/modpacks: ' . $e->getMessage());
    $sqlState = (string)$e->getCode();
    $msg = $e->getMessage();
    if ($sqlState === '42S02' || stripos($msg, 'Base table or view not found') !== false || stripos($msg, "doesn't exist") !== false) {
        $erroMigration = true;
    } else {
        $erroBancoMsg = 'Ocorreu um erro ao consultar os dados dos modpacks no banco de dados.';
    }
};

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        if ($ehVisaoDetalhe) {
            if ($modpackId > 0) {
                $stmtMp = $pdo->prepare('SELECT * FROM modpacks WHERE id = :id LIMIT 1');
                $stmtMp->execute([':id' => $modpackId]);
                $rowMp = $stmtMp->fetch(PDO::FETCH_ASSOC);
                if (is_array($rowMp)) {
                    $modpackAtual = $rowMp;
                    $versaoAtualRow = modpackBuscarVersaoAtual($pdo, $modpackId, true);

                    $stmtUltima = $pdo->prepare(
                        'SELECT versao FROM modpack_versoes WHERE modpack_id = :modpack_id ORDER BY created_at DESC, id DESC LIMIT 1'
                    );
                    $stmtUltima->execute([':modpack_id' => $modpackId]);
                    $ultimaVersaoAdicionada = (string)($stmtUltima->fetchColumn() ?: '');

                    $stmtCountV = $pdo->prepare('SELECT COUNT(*) FROM modpack_versoes WHERE modpack_id = :modpack_id');
                    $stmtCountV->execute([':modpack_id' => $modpackId]);
                    $totalVersoes = (int)$stmtCountV->fetchColumn();

                    $totalPaginasVersoes = max(1, (int)ceil($totalVersoes / $perPageVersoes));
                    $paginaVersoes = min($paginaVersoes, $totalPaginasVersoes);
                    $offsetVersoes = ($paginaVersoes - 1) * $perPageVersoes;

                    $stmtVersoes = $pdo->prepare('
                        SELECT *
                        FROM modpack_versoes
                        WHERE modpack_id = :modpack_id
                        ORDER BY is_latest DESC, created_at DESC, id DESC
                        LIMIT :limit OFFSET :offset
                    ');
                    $stmtVersoes->bindValue(':modpack_id', $modpackId, PDO::PARAM_INT);
                    $stmtVersoes->bindValue(':limit', $perPageVersoes, PDO::PARAM_INT);
                    $stmtVersoes->bindValue(':offset', $offsetVersoes, PDO::PARAM_INT);
                    $stmtVersoes->execute();
                    $versoesLista = $stmtVersoes->fetchAll(PDO::FETCH_ASSOC);
                }
            }
        } else {
            $condicoes = [];
            $params = [];

            if ($busca !== '') {
                $condicoes[] = '(m.nome LIKE :q_nome OR m.slug LIKE :q_slug)';
                $likeVal = '%' . $busca . '%';
                $params[':q_nome'] = $likeVal;
                $params[':q_slug'] = $likeVal;
            }
            if ($statusFiltro === 'ativo') {
                $condicoes[] = 'm.ativo = 1';
            } elseif ($statusFiltro === 'inativo') {
                $condicoes[] = 'm.ativo = 0';
            }

            $whereSql = $condicoes ? ('WHERE ' . implode(' AND ', $condicoes)) : '';

            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM modpacks m {$whereSql}");
            $stmtCount->execute($params);
            $totalModpacks = (int)$stmtCount->fetchColumn();

            $totalPaginasModpacks = max(1, (int)ceil($totalModpacks / $porPaginaModpacks));
            $paginaModpacks = min($paginaModpacks, $totalPaginasModpacks);
            $offsetModpacks = ($paginaModpacks - 1) * $porPaginaModpacks;

            $stmtList = $pdo->prepare("
                SELECT
                    m.id, m.nome, m.slug, m.descricao, m.foto, m.banner, m.ativo,
                    m.downloads_total, m.criado_por, m.created_at, m.updated_at,
                    (SELECT COUNT(*) FROM modpack_versoes mv WHERE mv.modpack_id = m.id) AS total_versoes,
                    (SELECT mv2.versao
                     FROM modpack_versoes mv2
                     WHERE mv2.modpack_id = m.id AND mv2.ativo = 1
                     ORDER BY mv2.is_latest DESC, mv2.created_at DESC, mv2.id DESC
                     LIMIT 1) AS versao_atual
                FROM modpacks m
                {$whereSql}
                ORDER BY m.updated_at DESC, m.id DESC
                LIMIT :limit OFFSET :offset
            ");
            foreach ($params as $k => $v) {
                $stmtList->bindValue($k, $v);
            }
            $stmtList->bindValue(':limit', $porPaginaModpacks, PDO::PARAM_INT);
            $stmtList->bindValue(':offset', $offsetModpacks, PDO::PARAM_INT);
            $stmtList->execute();
            $modpacksLista = $stmtList->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        $tratarErroPdo($e);
    }
}

$apiListaUrlAbs = modpackBaseUrl() . '/api/modpacks';
$uploadMaxFilesize = (string)(ini_get('upload_max_filesize') ?: 'desconhecido');
$postMaxSize = (string)(ini_get('post_max_size') ?: 'desconhecido');
?>

<link rel="stylesheet" href="/admin/modpacks/modpacks.css?v=<?php echo htmlspecialchars($modpacksCssVer, ENT_QUOTES, 'UTF-8'); ?>">

<?php if ($erroMigration): ?>
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1">Modpacks</h4>
            <p class="text-muted small mb-0">Gerenciamento e distribuição versionada de modpacks</p>
        </div>
    </div>
    <div class="admin-card">
        <div class="admin-empty-state">
            <div class="empty-icon"><i class="fa-solid fa-database"></i></div>
            <h5 class="empty-title">Banco de dados ainda não migrado</h5>
            <p class="empty-desc">
                As tabelas do módulo de Modpacks ainda não foram criadas no banco de dados.
                Execute a migration <code>migrations/2026_12_04_modpacks.sql</code> para ativar o módulo.
            </p>
            <a href="/admin/modpacks/" class="btn btn-outline-primary btn-sm mt-2">
                <i class="fa-solid fa-rotate-right me-1"></i> Verificar Novamente
            </a>
        </div>
    </div>

<?php elseif ($erroBancoMsg !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-1"></i>
        <?php echo htmlspecialchars($erroBancoMsg, ENT_QUOTES, 'UTF-8'); ?>
    </div>

<?php elseif ($ehVisaoDetalhe): ?>
    <?php if (!$modpackAtual): ?>
        <div class="mb-3">
            <a href="/admin/modpacks/" class="btn btn-outline-secondary btn-sm">
                <i class="fa-solid fa-arrow-left me-1"></i> Voltar para Modpacks
            </a>
        </div>
        <div class="admin-card">
            <div class="admin-empty-state">
                <div class="empty-icon"><i class="fa-solid fa-cubes"></i></div>
                <h5 class="empty-title">Modpack não encontrado</h5>
                <p class="empty-desc">O modpack solicitado não existe ou foi removido.</p>
                <a href="/admin/modpacks/" class="btn btn-primary btn-sm mt-2">
                    <i class="fa-solid fa-arrow-left me-1"></i> Voltar para a Lista
                </a>
            </div>
        </div>
    <?php else:
        $mpId = (int)$modpackAtual['id'];
        $mpNome = (string)$modpackAtual['nome'];
        $mpSlug = (string)$modpackAtual['slug'];
        $mpDesc = (string)($modpackAtual['descricao'] ?? '');
        $mpAtivo = !empty($modpackAtual['ativo']);
        $mpDownloadsTotal = (int)($modpackAtual['downloads_total'] ?? 0);
        $mpFotoUrl = modpackFotoUrl($modpackAtual['foto'] ?? null);
        $mpBannerUrl = modpackBannerUrl($modpackAtual['banner'] ?? null);
        $mpHash = gerarHashRegistro($modpackAtual, [], 'modpacks');
        $versaoAtualStr = $versaoAtualRow ? (string)$versaoAtualRow['versao'] : null;
        $urls = modpackUrlsPublicas($mpSlug, $versaoAtualStr);
    ?>
        <!-- BARRA SUPERIOR VISÃO 2 -->
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <a href="/admin/modpacks/" class="btn btn-outline-secondary btn-sm">
                <i class="fa-solid fa-arrow-left me-1"></i> Voltar para Modpacks
            </a>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <button type="button"
                        class="btn btn-sm <?php echo $mpAtivo ? 'btn-outline-secondary' : 'btn-outline-success'; ?> js-btn-toggle-modpack"
                        data-id="<?php echo $mpId; ?>"
                        data-estado-atual="<?php echo $mpAtivo ? '1' : '0'; ?>">
                    <i class="fa-solid <?php echo $mpAtivo ? 'fa-eye-slash' : 'fa-eye'; ?> me-1"></i>
                    <?php echo $mpAtivo ? 'Desativar Modpack' : 'Ativar Modpack'; ?>
                </button>
                <button type="button"
                        class="btn btn-sm btn-outline-danger js-btn-excluir-modpack"
                        data-id="<?php echo $mpId; ?>"
                        data-nome="<?php echo htmlspecialchars($mpNome, ENT_QUOTES, 'UTF-8'); ?>"
                        data-redirect-after="1">
                    <i class="fa-solid fa-trash me-1"></i> Excluir
                </button>
            </div>
        </div>

        <!-- CARD DE CABEÇALHO DO MODPACK -->
        <div class="admin-card mb-4"
             id="modpack-header-card"
             data-modpack-id="<?php echo $mpId; ?>"
             data-versao-hash="<?php echo htmlspecialchars($mpHash, ENT_QUOTES, 'UTF-8'); ?>"
             data-nome="<?php echo htmlspecialchars($mpNome, ENT_QUOTES, 'UTF-8'); ?>"
             data-slug="<?php echo htmlspecialchars($mpSlug, ENT_QUOTES, 'UTF-8'); ?>"
             data-descricao="<?php echo htmlspecialchars($mpDesc, ENT_QUOTES, 'UTF-8'); ?>"
             data-foto-url="<?php echo htmlspecialchars((string)($mpFotoUrl ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
             data-banner-url="<?php echo htmlspecialchars((string)($mpBannerUrl ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
             data-ativo="<?php echo $mpAtivo ? '1' : '0'; ?>">
            <?php if ($mpBannerUrl): ?>
                <div class="modpack-detail-banner">
                    <img src="<?php echo htmlspecialchars($mpBannerUrl, ENT_QUOTES, 'UTF-8'); ?>"
                         alt="Banner de <?php echo htmlspecialchars($mpNome, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            <?php endif; ?>
            <div class="p-3 p-md-4">
                <div class="d-flex flex-column flex-md-row gap-3 gap-md-4 align-items-start">
                    <div class="modpack-detail-avatar">
                        <?php if ($mpFotoUrl): ?>
                            <img src="<?php echo htmlspecialchars($mpFotoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($mpNome, ENT_QUOTES, 'UTF-8'); ?>">
                        <?php else: ?>
                            <div class="modpack-card-placeholder">
                                <i class="fa-solid fa-cubes"></i>
                                <span>Sem foto</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="flex-grow-1 min-w-0 w-100">
                        <div class="d-flex align-items-start justify-content-between flex-wrap gap-2 mb-2">
                            <div class="min-w-0">
                                <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                                    <h4 class="fw-bold mb-0"><?php echo htmlspecialchars($mpNome, ENT_QUOTES, 'UTF-8'); ?></h4>
                                    <code class="modpack-card-slug"><?php echo htmlspecialchars($mpSlug, ENT_QUOTES, 'UTF-8'); ?></code>
                                </div>
                                <div class="d-flex align-items-center flex-wrap gap-2 mt-1">
                                    <?php if ($versaoAtualStr !== null): ?>
                                        <span class="text-muted small">
                                            <i class="fa-solid fa-tag me-1"></i>
                                            Atual: v<?php echo htmlspecialchars($versaoAtualStr, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">
                                            <i class="fa-regular fa-circle-dot me-1"></i>
                                            Sem versão ativa
                                        </span>
                                    <?php endif; ?>

                                    <span class="badge-status <?php echo $mpAtivo ? 'ativo' : 'inativo'; ?>">
                                        <i class="fa-solid <?php echo $mpAtivo ? 'fa-circle-check' : 'fa-circle-minus'; ?>"></i>
                                        <?php echo $mpAtivo ? 'Ativo' : 'Inativo'; ?>
                                    </span>

                                    <span class="text-muted small">
                                        <i class="fa-solid fa-download me-1"></i>
                                        <?php echo number_format($mpDownloadsTotal, 0, ',', '.'); ?> <?php echo $mpDownloadsTotal === 1 ? 'download' : 'downloads'; ?>
                                    </span>

                                    <span class="text-muted small">
                                        <i class="fa-solid fa-layer-group me-1"></i>
                                        <?php echo pluralizar($totalVersoes, 'versão', 'versões'); ?>
                                    </span>
                                </div>
                            </div>

                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <button type="button" class="btn btn-primary btn-sm js-btn-editar-modpack">
                                    <i class="fa-solid fa-pen-to-square me-1"></i> Editar Modpack
                                </button>
                                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#modalNovaVersao">
                                    <i class="fa-solid fa-plus me-1"></i> Nova Versão
                                </button>
                            </div>
                        </div>

                        <?php if ($mpDesc !== ''): ?>
                            <p class="text-muted small mb-3" style="white-space: pre-line;"><?php echo htmlspecialchars($mpDesc, ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php endif; ?>

                        <!-- PAINEL DE LINKS PÚBLICOS -->
                        <div class="modpack-public-links">
                            <div class="row g-3">
                                <div class="col-12 col-xl-6">
                                    <label for="public-link-download" class="form-label fw-semibold small mb-1">
                                        <i class="fa-solid fa-cloud-arrow-down text-success me-1"></i>
                                        Link Público de Download (Versão mais recente por padrão)
                                    </label>
                                    <div class="input-group input-group-sm">
                                        <input type="text"
                                               id="public-link-download"
                                               class="form-control"
                                               readonly
                                               value="<?php echo htmlspecialchars($urls['download_latest_abs'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="button"
                                                class="btn btn-primary"
                                                data-copy-url="<?php echo htmlspecialchars($urls['download_latest_abs'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-copy-label="Link público de download copiado!"
                                                title="Copiar link de download mais recente">
                                            <i class="fa-regular fa-copy me-1"></i>Copiar
                                        </button>
                                        <a href="<?php echo htmlspecialchars($urls['download_latest'], ENT_QUOTES, 'UTF-8'); ?>"
                                           target="_blank"
                                           rel="noopener noreferrer"
                                           class="btn btn-outline-secondary"
                                           title="Testar Download da versão mais recente"
                                           aria-label="Testar Download da versão mais recente">
                                            <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                        </a>
                                    </div>
                                </div>

                                <div class="col-12 col-xl-6">
                                    <label for="public-link-api" class="form-label fw-semibold small mb-1">
                                        <i class="fa-solid fa-code text-primary me-1"></i>
                                        API Pública JSON (Foto, Versão e Histórico)
                                    </label>
                                    <div class="input-group input-group-sm">
                                        <input type="text"
                                               id="public-link-api"
                                               class="form-control"
                                               readonly
                                               value="<?php echo htmlspecialchars($urls['api_detail_abs'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="button"
                                                class="btn btn-primary"
                                                data-copy-url="<?php echo htmlspecialchars($urls['api_detail_abs'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-copy-label="URL da API pública copiada!"
                                                title="Copiar URL da API pública JSON">
                                            <i class="fa-regular fa-copy me-1"></i>Copiar
                                        </button>
                                        <a href="<?php echo htmlspecialchars($urls['api_detail'], ENT_QUOTES, 'UTF-8'); ?>"
                                           target="_blank"
                                           rel="noopener noreferrer"
                                           class="btn btn-outline-secondary"
                                           title="Abrir JSON da API pública em nova aba"
                                           aria-label="Abrir JSON da API pública em nova aba">
                                            <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABELA DE VERSÕES COM PAGINAÇÃO -->
        <div class="admin-card">
            <div class="admin-card-header">
                <h6 class="admin-card-title mb-0">
                    <i class="fa-solid fa-code-branch text-primary"></i>
                    Versões Publicadas
                </h6>
                <span class="text-muted small fw-medium">
                    <?php echo pluralizar($totalVersoes, 'versão', 'versões'); ?>
                </span>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-admin table-sticky-mobile align-middle mb-0" id="tabela-modpack-versoes">
                        <thead>
                            <tr>
                                <th style="width: 140px;">Versão</th>
                                <th>Arquivo</th>
                                <th style="width: 110px;">Tamanho</th>
                                <th>Changelog</th>
                                <th style="width: 110px;">Downloads</th>
                                <th style="width: 165px;">Enviado em</th>
                                <th class="text-end" style="width: 195px;">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($versoesLista)): ?>
                                <tr class="empty-row">
                                    <td colspan="7" class="text-center py-4">
                                        <div class="admin-empty-state py-3">
                                            <div class="empty-icon"><i class="fa-solid fa-box-open"></i></div>
                                            <h6 class="empty-title">Nenhuma versão enviada ainda</h6>
                                            <p class="empty-desc">Envie a primeira versão deste modpack para disponibilizar o link público de download.</p>
                                            <button type="button" class="btn btn-success btn-sm mt-2" data-bs-toggle="modal" data-bs-target="#modalNovaVersao">
                                                <i class="fa-solid fa-plus me-1"></i> Enviar Primeira Versão
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($versoesLista as $v):
                                    $vId = (int)$v['id'];
                                    $vNumero = (string)$v['versao'];
                                    $vChangelog = trim((string)($v['changelog'] ?? ''));
                                    $vOrigem = (string)($v['tipo_origem'] ?? 'upload');
                                    $vArquivoUrl = (string)($v['arquivo_url'] ?? '');
                                    $vNomeArquivo = (string)($v['nome_arquivo'] ?? '');
                                    $vTamanho = isset($v['tamanho_bytes']) && $v['tamanho_bytes'] !== null ? (int)$v['tamanho_bytes'] : null;
                                    $vSha256 = trim((string)($v['sha256'] ?? ''));
                                    $vIsLatest = !empty($v['is_latest']);
                                    $vAtivo = !empty($v['ativo']);
                                    $vDownloads = (int)($v['downloads'] ?? 0);
                                    $vAutor = trim((string)($v['criado_por'] ?? ''));
                                    $vDataFmt = !empty($v['created_at']) ? date('d/m/Y H:i', strtotime((string)$v['created_at'])) : '—';
                                    $vUrls = modpackUrlsPublicas($mpSlug, $vNumero);
                                    $vDownloadUrl = (string)($vUrls['download_version'] ?? '#');
                                    $changelogLongo = mb_strlen($vChangelog, 'UTF-8') > 110 || substr_count($vChangelog, "\n") >= 2;
                                ?>
                                <tr id="versao-row-<?php echo $vId; ?>"
                                    data-versao-id="<?php echo $vId; ?>"
                                    data-modpack-id="<?php echo $mpId; ?>"
                                    data-versao="<?php echo htmlspecialchars($vNumero, ENT_QUOTES, 'UTF-8'); ?>"
                                    data-changelog="<?php echo htmlspecialchars($vChangelog, ENT_QUOTES, 'UTF-8'); ?>"
                                    data-tipo-origem="<?php echo htmlspecialchars($vOrigem, ENT_QUOTES, 'UTF-8'); ?>"
                                    data-arquivo-url="<?php echo htmlspecialchars($vArquivoUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                    data-nome-arquivo="<?php echo htmlspecialchars($vNomeArquivo, ENT_QUOTES, 'UTF-8'); ?>"
                                    data-ativo="<?php echo $vAtivo ? '1' : '0'; ?>">
                                    <td>
                                        <div class="d-flex flex-column align-items-start gap-1">
                                            <span class="modpack-version-badge">v<?php echo htmlspecialchars($vNumero, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php if (!$vAtivo): ?>
                                                <span class="modpack-pill-inactive">Inativa</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="fw-semibold text-truncate" style="max-width: 280px;" title="<?php echo htmlspecialchars($vNomeArquivo, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($vNomeArquivo !== '' ? $vNomeArquivo : 'Arquivo', ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="small text-muted fw-medium">
                                            <?php echo $vTamanho !== null ? htmlspecialchars(modpackFormatarTamanho($vTamanho), ENT_QUOTES, 'UTF-8') : '—'; ?>
                                        </span>
                                    </td>

                                    <td class="js-changelog-cell">
                                        <?php if ($vChangelog === ''): ?>
                                            <span class="text-muted small fst-italic">Sem notas de alteração</span>
                                        <?php else: ?>
                                            <div class="modpack-changelog-text <?php echo $changelogLongo ? 'is-clamped' : ''; ?>"
                                                 title="<?php echo htmlspecialchars($vChangelog, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($vChangelog, ENT_QUOTES, 'UTF-8'); ?></div>
                                            <?php if ($changelogLongo): ?>
                                                <button type="button"
                                                        class="btn btn-link btn-sm p-0 text-decoration-none js-toggle-changelog"
                                                        style="font-size: 0.75rem;"
                                                        aria-expanded="false">
                                                    Ver completo
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <span class="fw-semibold"><?php echo number_format($vDownloads, 0, ',', '.'); ?></span>
                                    </td>

                                    <td>
                                        <div class="small"><?php echo htmlspecialchars($vDataFmt, ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php if ($vAutor !== ''): ?>
                                            <small class="text-muted">por <?php echo htmlspecialchars($vAutor, ENT_QUOTES, 'UTF-8'); ?></small>
                                        <?php endif; ?>
                                    </td>

                                    <td class="text-end text-nowrap">
                                        <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                            <a href="<?php echo htmlspecialchars($vDownloadUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                               class="btn btn-sm btn-outline-success"
                                               target="_blank"
                                               rel="noopener noreferrer"
                                               title="Baixar versão v<?php echo htmlspecialchars($vNumero, ENT_QUOTES, 'UTF-8'); ?>"
                                               aria-label="Baixar versão <?php echo htmlspecialchars($vNumero, ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fa-solid fa-download"></i>
                                            </a>

                                            <?php if (!$vIsLatest): ?>
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary js-btn-definir-atual"
                                                        title="Definir como versão atual (padrão)"
                                                        aria-label="Definir versão <?php echo htmlspecialchars($vNumero, ENT_QUOTES, 'UTF-8'); ?> como atual">
                                                    <i class="fa-solid fa-star"></i>
                                                </button>
                                            <?php endif; ?>

                                            <button type="button"
                                                    class="btn btn-sm btn-primary js-btn-editar-versao"
                                                    title="Editar versão"
                                                    aria-label="Editar versão <?php echo htmlspecialchars($vNumero, ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>

                                            <button type="button"
                                                    class="btn btn-sm btn-danger js-btn-excluir-versao"
                                                    title="Excluir versão"
                                                    aria-label="Excluir versão <?php echo htmlspecialchars($vNumero, ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php renderPaginacaoAdmin($paginaVersoes, $totalPaginasVersoes, ['id' => $mpId]); ?>
    <?php endif; ?>

<?php else: ?>
    <!-- VISÃO 1: PAINEL PRINCIPAL (GRID DE CARDS DE MODPACKS) -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1">Modpacks</h4>
            <p class="text-muted small mb-0">
                <span data-item-counter><?php echo pluralizar($totalModpacks, 'modpack', 'modpacks'); ?></span>
                <?php echo $totalModpacks === 1 ? 'encontrado' : 'encontrados'; ?>
                <span class="mx-1">•</span>
                <span>Distribuição e controle de versões via API pública</span>
            </p>
        </div>

        <div class="d-flex align-items-center flex-wrap gap-2">
            <div class="btn-group btn-group-sm" role="group" aria-label="API Pública de Modpacks">
                <button type="button"
                        class="btn btn-outline-primary"
                        data-copy-url="<?php echo htmlspecialchars($apiListaUrlAbs, ENT_QUOTES, 'UTF-8'); ?>"
                        data-copy-label="URL da API Pública (Lista) copiada!"
                        title="Copiar URL absoluta de /api/modpacks">
                    <i class="fa-regular fa-copy me-1"></i> API Pública (Lista)
                </button>
                <a href="/api/modpacks"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn btn-outline-primary"
                   title="Abrir /api/modpacks em nova aba"
                   aria-label="Abrir API Pública em nova aba">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                </a>
            </div>

            <button type="button" class="btn btn-success btn-sm js-btn-novo-modpack">
                <i class="fa-solid fa-plus me-1"></i> Novo Modpack
            </button>
        </div>
    </div>

    <!-- BARRA DE FILTRO / BUSCA -->
    <div class="admin-card mb-3">
        <div class="p-3">
            <form method="GET" action="/admin/modpacks/" class="row g-2 align-items-center">
                <div class="col-12 col-md-7">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <input type="text"
                               name="q"
                               class="form-control form-control-sm"
                               placeholder="Buscar modpack por nome ou slug..."
                               value="<?php echo htmlspecialchars($busca, ENT_QUOTES, 'UTF-8'); ?>"
                               aria-label="Buscar modpack por nome ou slug">
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <select name="status" class="form-select form-select-sm" aria-label="Filtrar por status">
                        <option value="todos" <?php echo $statusFiltro === 'todos' ? 'selected' : ''; ?>>Todos os status</option>
                        <option value="ativo" <?php echo $statusFiltro === 'ativo' ? 'selected' : ''; ?>>Somente Ativos</option>
                        <option value="inativo" <?php echo $statusFiltro === 'inativo' ? 'selected' : ''; ?>>Somente Inativos</option>
                    </select>
                </div>
                <div class="col-12 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100">Filtrar</button>
                    <?php if ($busca !== '' || $statusFiltro !== 'todos'): ?>
                        <a href="/admin/modpacks/" class="btn btn-outline-secondary btn-sm" title="Limpar filtros" aria-label="Limpar filtros">
                            <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- GRID DE CARDS -->
    <?php if (empty($modpacksLista)): ?>
        <div class="admin-card">
            <div class="admin-empty-state">
                <div class="empty-icon"><i class="fa-solid fa-cubes"></i></div>
                <h5 class="empty-title">
                    <?php echo ($busca !== '' || $statusFiltro !== 'todos') ? 'Nenhum modpack encontrado' : 'Nenhum modpack cadastrado'; ?>
                </h5>
                <p class="empty-desc">
                    <?php if ($busca !== '' || $statusFiltro !== 'todos'): ?>
                        Nenhum modpack corresponde aos filtros aplicados. Tente limpar a busca ou criar um novo modpack.
                    <?php else: ?>
                        Cadastre seu primeiro modpack para gerenciar versões, fotos de capa e links públicos de download.
                    <?php endif; ?>
                </p>
                <div class="d-flex flex-wrap justify-content-center gap-2 mt-2">
                    <?php if ($busca !== '' || $statusFiltro !== 'todos'): ?>
                        <a href="/admin/modpacks/" class="btn btn-outline-secondary btn-sm">Limpar filtros</a>
                    <?php endif; ?>
                    <button type="button" class="btn btn-success btn-sm js-btn-novo-modpack">
                        <i class="fa-solid fa-plus me-1"></i> Novo Modpack
                    </button>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($modpacksLista as $m):
                $mId = (int)$m['id'];
                $mNome = (string)$m['nome'];
                $mSlug = (string)$m['slug'];
                $mDesc = (string)($m['descricao'] ?? '');
                $mAtivo = !empty($m['ativo']);
                $mDownloads = (int)($m['downloads_total'] ?? 0);
                $mTotalVersoes = (int)($m['total_versoes'] ?? 0);
                $mVersaoAtual = isset($m['versao_atual']) && $m['versao_atual'] !== null && $m['versao_atual'] !== ''
                    ? (string)$m['versao_atual']
                    : null;
                $mUpdatedFmt = !empty($m['updated_at']) ? date('d/m/Y H:i', strtotime((string)$m['updated_at'])) : '—';
                $mFotoUrl = modpackFotoUrl($m['foto'] ?? null);
                $mBannerUrl = modpackBannerUrl($m['banner'] ?? null);
                $mHash = gerarHashRegistro($m, [], 'modpacks');
                $mUrls = modpackUrlsPublicas($mSlug, $mVersaoAtual);
                $detalheUrl = '/admin/modpacks/?id=' . $mId;
            ?>
            <div class="col-12 col-md-6 col-xl-4">
                <article class="modpack-card"
                         data-modpack-id="<?php echo $mId; ?>"
                         data-versao-hash="<?php echo htmlspecialchars($mHash, ENT_QUOTES, 'UTF-8'); ?>"
                         data-nome="<?php echo htmlspecialchars($mNome, ENT_QUOTES, 'UTF-8'); ?>"
                         data-slug="<?php echo htmlspecialchars($mSlug, ENT_QUOTES, 'UTF-8'); ?>"
                         data-descricao="<?php echo htmlspecialchars($mDesc, ENT_QUOTES, 'UTF-8'); ?>"
                         data-foto-url="<?php echo htmlspecialchars((string)($mFotoUrl ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                         data-banner-url="<?php echo htmlspecialchars((string)($mBannerUrl ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                         data-ativo="<?php echo $mAtivo ? '1' : '0'; ?>">
                    <a href="<?php echo htmlspecialchars($detalheUrl, ENT_QUOTES, 'UTF-8'); ?>" class="modpack-card-link">
                        <div class="modpack-card-media">
                            <?php if ($mFotoUrl): ?>
                                <img src="<?php echo htmlspecialchars($mFotoUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                     alt="<?php echo htmlspecialchars($mNome, ENT_QUOTES, 'UTF-8'); ?>"
                                     loading="lazy">
                            <?php else: ?>
                                <div class="modpack-card-placeholder">
                                    <i class="fa-solid fa-cubes"></i>
                                    <span>Sem foto</span>
                                </div>
                            <?php endif; ?>

                            <div class="modpack-card-badges">
                                <?php if ($mVersaoAtual !== null): ?>
                                    <span class="modpack-overlay-badge version">
                                        v<?php echo htmlspecialchars($mVersaoAtual, ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="modpack-overlay-badge version-empty">Sem versões</span>
                                <?php endif; ?>

                                <span class="modpack-overlay-badge <?php echo $mAtivo ? 'status-ativo' : 'status-inativo'; ?>">
                                    <?php echo $mAtivo ? 'Ativo' : 'Inativo'; ?>
                                </span>
                            </div>
                        </div>

                        <div class="modpack-card-body">
                            <h5 class="modpack-card-title text-truncate" title="<?php echo htmlspecialchars($mNome, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($mNome, ENT_QUOTES, 'UTF-8'); ?>
                            </h5>
                            <div>
                                <code class="modpack-card-slug"><?php echo htmlspecialchars($mSlug, ENT_QUOTES, 'UTF-8'); ?></code>
                            </div>
                            <?php if ($mDesc !== ''): ?>
                                <p class="modpack-card-desc"><?php echo htmlspecialchars($mDesc, ENT_QUOTES, 'UTF-8'); ?></p>
                            <?php endif; ?>

                            <div class="modpack-card-meta">
                                <span class="modpack-card-meta-item" title="Total de versões">
                                    <i class="fa-solid fa-code-branch"></i>
                                    <?php echo pluralizar($mTotalVersoes, 'versão', 'versões'); ?>
                                </span>
                                <span class="modpack-card-meta-item" title="Total de downloads">
                                    <i class="fa-solid fa-download"></i>
                                    <?php echo number_format($mDownloads, 0, ',', '.'); ?>
                                </span>
                                <span class="modpack-card-meta-item ms-auto" title="Última atualização">
                                    <i class="fa-regular fa-clock"></i>
                                    <?php echo htmlspecialchars($mUpdatedFmt, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                        </div>
                    </a>

                    <div class="modpack-card-footer">
                        <a href="<?php echo htmlspecialchars($detalheUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-primary">
                            <i class="fa-solid fa-code-branch me-1"></i>Versões
                        </a>

                        <div class="modpack-card-actions">
                            <button type="button"
                                    class="btn btn-sm btn-outline-success"
                                    data-copy-url="<?php echo htmlspecialchars($mUrls['download_latest_abs'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-copy-label="Link de download (mais recente) copiado!"
                                    title="Copiar link de download (sempre baixa a versão mais recente)">
                                <i class="fa-solid fa-download me-1"></i>Download
                            </button>
                            <button type="button"
                                    class="btn btn-sm btn-outline-primary"
                                    data-copy-url="<?php echo htmlspecialchars($mUrls['api_detail_abs'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-copy-label="URL da API do modpack copiada!"
                                    title="Copiar URL da API pública JSON">
                                <i class="fa-solid fa-code me-1"></i>API
                            </button>
                            <button type="button"
                                    class="btn btn-sm btn-outline-secondary js-btn-editar-modpack"
                                    title="Editar modpack"
                                    aria-label="Editar modpack <?php echo htmlspecialchars($mNome, ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </button>
                            <button type="button"
                                    class="btn btn-sm btn-outline-danger js-btn-excluir-modpack"
                                    title="Excluir modpack"
                                    aria-label="Excluir modpack <?php echo htmlspecialchars($mNome, ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </article>
            </div>
            <?php endforeach; ?>
        </div>

        <?php
        renderPaginacaoAdmin($paginaModpacks, $totalPaginasModpacks, [
            'q' => $busca,
            'status' => $statusFiltro !== 'todos' ? $statusFiltro : '',
        ]);
        ?>
    <?php endif; ?>
<?php endif; ?>

<?php if (!$erroMigration && $erroBancoMsg === ''): ?>
<!-- MODAL: CRIAR / EDITAR MODPACK -->
<div class="modal fade" id="modalModpack" tabindex="-1" aria-labelledby="modalModpackLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow">
            <form id="formModpack" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="id" id="modpack-id" value="">
                <input type="hidden" name="_versao_hash" id="modpack-versao-hash" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modalModpackLabel">Novo Modpack</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body p-3 p-md-4">
                    <div id="modpack-form-erro" class="alert alert-danger d-none small mb-3" role="alert"></div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="modpack-nome" class="form-label fw-bold">Nome do Modpack <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control form-control-sm"
                                   id="modpack-nome"
                                   name="nome"
                                   maxlength="120"
                                   placeholder="Ex: NerdSky Extreme"
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label for="modpack-slug" class="form-label fw-bold">Slug (URL pública) <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control form-control-sm font-monospace"
                                   id="modpack-slug"
                                   name="slug"
                                   maxlength="100"
                                   placeholder="ex: nerdsky-extreme"
                                   required>
                            <div class="form-text">Usado em <code>/api/modpacks/&lt;slug&gt;/download</code></div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="modpack-descricao" class="form-label fw-bold">Descrição</label>
                        <textarea class="form-control form-control-sm"
                                  id="modpack-descricao"
                                  name="descricao"
                                  rows="3"
                                  placeholder="Resumo do modpack, versão do Minecraft, mods principais..."></textarea>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12">
                            <div class="border rounded p-3 overflow-hidden">
                                <div class="fw-bold small mb-1">Foto de Perfil (1:1)</div>
                                <div class="text-muted small mb-2">Recomendado: imagem quadrada 1:1 (JPG, PNG, WEBP ou GIF)</div>
                                <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                                    <div id="modpack-foto-preview" class="modpack-foto-preview-box">
                                        <i class="fa-regular fa-image text-muted fs-4 mb-1"></i>
                                        <span class="text-muted small">Sem foto</span>
                                    </div>
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <input type="file"
                                               class="d-none"
                                               id="modpack-foto"
                                               name="foto"
                                               accept="image/*">
                                        <label for="modpack-foto" class="btn btn-sm btn-primary mb-2">
                                            <i class="fa-solid fa-upload me-1"></i> Escolher Foto
                                        </label>
                                        <div id="modpack-foto-nome" class="text-muted small text-truncate">Nenhuma imagem selecionada</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="border rounded p-3 overflow-hidden">
                                <div class="fw-bold small mb-1">Banner do Modpack (16:9)</div>
                                <div class="text-muted small mb-2">Recomendado: imagem widescreen 16:9 (JPG, PNG, WEBP ou GIF)</div>
                                <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                                    <div id="modpack-banner-preview" class="modpack-banner-preview-box">
                                        <i class="fa-regular fa-image text-muted fs-4 mb-1"></i>
                                        <span class="text-muted small">Sem banner</span>
                                    </div>
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <input type="file"
                                               class="d-none"
                                               id="modpack-banner"
                                               name="banner"
                                               accept="image/*">
                                        <label for="modpack-banner" class="btn btn-sm btn-primary mb-2">
                                            <i class="fa-solid fa-upload me-1"></i> Escolher Banner
                                        </label>
                                        <div id="modpack-banner-nome" class="text-muted small text-truncate">Nenhuma imagem selecionada</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="modpack-primeira-versao-wrap" class="border rounded p-3 mb-3">
                        <div class="fw-bold small mb-3">
                            Primeira Versão do Modpack <span class="text-danger">*</span>
                        </div>

                        <div class="mb-3">
                            <label for="modpack-versao" class="form-label fw-bold">Versão inicial <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control form-control-sm font-monospace"
                                   id="modpack-versao"
                                   name="versao"
                                   maxlength="50"
                                   placeholder="Ex: 1.0.0"
                                   required>
                            <div class="form-text">Letras, números, <code>.</code>, <code>_</code>, <code>+</code> ou <code>-</code>.</div>
                        </div>

                        <div class="mb-3">
                            <label for="modpack-versao-arquivo" class="form-label fw-bold mb-1">Arquivo do Modpack <span class="text-danger">*</span></label>
                            <div class="text-muted small mb-2">
                                Formatos aceitos: <code>.zip</code>, <code>.mrpack</code>, <code>.rar</code>, <code>.7z</code>, <code>.tar</code>, <code>.gz</code>, <code>.tgz</code>.
                            </div>
                            <input type="file"
                                   class="form-control form-control-sm"
                                   id="modpack-versao-arquivo"
                                   name="arquivo"
                                   accept=".zip,.mrpack,.rar,.7z,.tar,.gz,.tgz"
                                   required>
                            <div id="modpack-versao-arquivo-info" class="form-text mt-1">Nenhum arquivo selecionado</div>
                        </div>

                        <div>
                            <label for="modpack-versao-changelog" class="form-label fw-bold">Changelog inicial (opcional)</label>
                            <textarea class="form-control form-control-sm"
                                      id="modpack-versao-changelog"
                                      name="changelog"
                                      rows="2"
                                      placeholder="Lançamento inicial do modpack..."></textarea>
                        </div>

                        <div id="modpack-upload-progress-wrap" class="modpack-upload-progress-wrap mt-3 d-none">
                            <div class="d-flex justify-content-between align-items-center small mb-1">
                                <span id="modpack-upload-progress-label" class="fw-semibold">Enviando modpack...</span>
                                <span id="modpack-upload-progress-bytes" class="text-muted font-monospace"></span>
                            </div>
                            <div class="progress" style="height: 18px;">
                                <div id="modpack-upload-progress-bar"
                                     class="progress-bar progress-bar-striped progress-bar-animated"
                                     role="progressbar"
                                     style="width: 0%;"
                                     aria-valuenow="0"
                                     aria-valuemin="0"
                                     aria-valuemax="100">0%</div>
                            </div>
                        </div>
                    </div>

                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="modpack-ativo" name="ativo" value="1" checked>
                        <label class="form-check-label fw-semibold" for="modpack-ativo">
                            Modpack ativo e disponível na API pública
                        </label>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" id="btn-cancelar-modpack" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success btn-sm" id="btn-submit-modpack">
                        <i class="fa-solid fa-check me-1"></i> Criar Modpack
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($ehVisaoDetalhe && $modpackAtual): ?>
<!-- MODAL: NOVA VERSÃO -->
<div class="modal fade" id="modalNovaVersao" tabindex="-1" aria-labelledby="modalNovaVersaoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow">
            <form id="formNovaVersao" enctype="multipart/form-data" data-ultima-versao="<?php echo htmlspecialchars($ultimaVersaoAdicionada ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="modpack_id" value="<?php echo (int)$modpackAtual['id']; ?>">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modalNovaVersaoLabel">Subir Nova Versão</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body p-3 p-md-4">
                    <div id="versao-upload-erro" class="alert alert-danger d-none small mb-3" role="alert"></div>

                    <div class="mb-3">
                        <label for="versao-numero" class="form-label fw-bold">Versão <span class="text-danger">*</span></label>
                        <input type="text"
                               class="form-control form-control-sm font-monospace"
                               id="versao-numero"
                               name="versao"
                               maxlength="50"
                               placeholder="Ex: 1.0.0"
                               required>
                        <div class="form-text">
                            Letras, números, <code>.</code>, <code>_</code>, <code>+</code> e <code>-</code>.
                            <?php if (!empty($ultimaVersaoAdicionada)): ?>
                                Deve ser superior à versão atual (<code>v<?php echo htmlspecialchars($ultimaVersaoAdicionada, ENT_QUOTES, 'UTF-8'); ?></code>).
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="versao-arquivo" class="form-label fw-bold mb-1">
                            Arquivo do Modpack <span class="text-danger">*</span>
                        </label>
                        <div class="text-muted small mb-2">
                            Formatos aceitos: <code>.zip</code>, <code>.mrpack</code>, <code>.rar</code>, <code>.7z</code>, <code>.tar</code>, <code>.gz</code>, <code>.tgz</code>.
                        </div>
                        <input type="file"
                               class="form-control form-control-sm"
                               id="versao-arquivo"
                               name="arquivo"
                               accept=".zip,.mrpack,.rar,.7z,.tar,.gz,.tgz"
                               required>
                        <div id="versao-arquivo-info" class="form-text mt-1">Nenhum arquivo selecionado</div>
                    </div>

                    <div class="mb-3">
                        <label for="versao-changelog" class="form-label fw-bold">Changelog / Notas da Versão</label>
                        <textarea class="form-control form-control-sm"
                                  id="versao-changelog"
                                  name="changelog"
                                  rows="3"
                                  placeholder="Liste os mods adicionados, atualizados ou correções desta versão..."></textarea>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="versao-ativo" name="ativo" value="1" checked>
                        <label class="form-check-label fw-semibold small" for="versao-ativo">
                            Versão ativa (disponível para download público)
                        </label>
                    </div>

                    <!-- BARRA DE PROGRESSO DO UPLOAD -->
                    <div id="versao-upload-progress-wrap" class="modpack-progress-wrap d-none">
                        <div class="d-flex justify-content-between align-items-center small mb-1">
                            <span id="versao-upload-progress-label" class="fw-semibold">Enviando arquivo...</span>
                            <span id="versao-upload-progress-bytes" class="text-muted font-monospace"></span>
                        </div>
                        <div class="progress">
                            <div id="versao-upload-progress-bar"
                                 class="progress-bar progress-bar-striped progress-bar-animated"
                                 role="progressbar"
                                 style="width: 0%;"
                                 aria-valuenow="0"
                                 aria-valuemin="0"
                                 aria-valuemax="100">0%</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" id="btn-cancelar-nova-versao" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success btn-sm" id="btn-submit-nova-versao">
                        <i class="fa-solid fa-cloud-arrow-up me-1"></i> Enviar Versão
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDITAR VERSÃO -->
<div class="modal fade" id="modalEditarVersao" tabindex="-1" aria-labelledby="modalEditarVersaoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow">
            <form id="formEditarVersao">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken ?? ($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="id" id="edit-versao-id" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modalEditarVersaoLabel">Editar Versão</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body p-3 p-md-4">
                    <div id="edit-versao-erro" class="alert alert-danger d-none small mb-3" role="alert"></div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <label for="edit-versao-numero" class="form-label fw-bold">Versão <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control form-control-sm font-monospace"
                                   id="edit-versao-numero"
                                   name="versao"
                                   maxlength="50"
                                   required>
                        </div>

                        <div class="col-md-7">
                            <label for="edit-versao-nome-arquivo" class="form-label fw-bold">Nome do Arquivo</label>
                            <input type="text"
                                   class="form-control form-control-sm"
                                   id="edit-versao-nome-arquivo"
                                   name="nome_arquivo"
                                   maxlength="255">
                        </div>
                    </div>

                    <div class="mb-3 d-none" id="edit-versao-url-wrap">
                        <label for="edit-versao-url" class="form-label fw-bold">URL Externa do Arquivo <span class="text-danger">*</span></label>
                        <input type="url"
                               class="form-control form-control-sm font-monospace"
                               id="edit-versao-url"
                               name="arquivo_url"
                               maxlength="500">
                    </div>

                    <div class="mb-3">
                        <label for="edit-versao-changelog" class="form-label fw-bold">Changelog</label>
                        <textarea class="form-control form-control-sm"
                                  id="edit-versao-changelog"
                                  name="changelog"
                                  rows="4"></textarea>
                    </div>

                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="edit-versao-ativo" name="ativo" value="1">
                        <label class="form-check-label fw-semibold" for="edit-versao-ativo">
                            Versão ativa (disponível para download público)
                        </label>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btn-submit-editar-versao">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Salvar Alterações
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="/admin/modpacks/modpacks.js?v=<?php echo htmlspecialchars($modpacksJsVer, ENT_QUOTES, 'UTF-8'); ?>"></script>

<?php require_once __DIR__ . "/../includes/admin_footer.php"; ?>
