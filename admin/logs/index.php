<?php
$paginaAtiva = 'logs';
$tituloPagina = 'Logs de Auditoria';
require_once __DIR__ . "/../includes/admin_header.php";

$q = trim((string)($_GET['q'] ?? ''));
$filtroModulo = trim((string)($_GET['modulo'] ?? ''));
$filtroAcao = trim((string)($_GET['acao'] ?? ''));
$dataInicio = trim((string)($_GET['data_inicio'] ?? ''));
$dataFim = trim((string)($_GET['data_fim'] ?? ''));
$pagina = max(1, (int)($_GET['page'] ?? 1));
$porPagina = 15;

$modulos = array_map(static fn(array $m): string => $m['label'], adminModulosRegistro());

$acoes = [
    'login' => ['label' => 'Login', 'cls' => 'bg-success-subtle text-success border border-success-subtle'],
    'login_falha' => ['label' => 'Login Falho', 'cls' => 'bg-danger-subtle text-danger border border-danger-subtle'],
    'logout' => ['label' => 'Logout', 'cls' => 'bg-secondary-subtle text-secondary border border-secondary-subtle'],
    'criar' => ['label' => 'Criação', 'cls' => 'bg-primary-subtle text-primary border border-primary-subtle'],
    'editar' => ['label' => 'Edição', 'cls' => 'bg-warning-subtle text-warning border border-warning-subtle'],
    'deletar' => ['label' => 'Deleção', 'cls' => 'bg-danger-subtle text-danger border border-danger-subtle'],
    'toggle' => ['label' => 'Status', 'cls' => 'bg-info-subtle text-info border border-info-subtle'],
    'reordenar' => ['label' => 'Ordem', 'cls' => 'bg-info-subtle text-info border border-info-subtle'],
    'reset_senha' => ['label' => 'Reset Senha', 'cls' => 'bg-warning-subtle text-warning border border-warning-subtle'],
    'exportar' => ['label' => 'Exportação', 'cls' => 'bg-secondary-subtle text-secondary border border-secondary-subtle'],
    'upload' => ['label' => 'Upload', 'cls' => 'bg-primary-subtle text-primary border border-primary-subtle'],
];

$logs = [];
$total = 0;
$totalPaginas = 1;
$erroTabela = null;

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $where = [];
        $params = [];

        if ($q !== '') {
            $where[] = "(usuario_nome LIKE :q1 OR descricao LIKE :q2 OR ip LIKE :q3)";
            $like = '%' . $q . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }
        if ($filtroModulo !== '' && isset($modulos[$filtroModulo])) {
            $where[] = "modulo = :modulo";
            $params[':modulo'] = $filtroModulo;
        }
        if ($filtroAcao !== '' && isset($acoes[$filtroAcao])) {
            $where[] = "acao = :acao";
            $params[':acao'] = $filtroAcao;
        }
        if ($dataInicio !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicio)) {
            $where[] = "criado_em >= :data_inicio";
            $params[':data_inicio'] = $dataInicio . ' 00:00:00';
        }
        if ($dataFim !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFim)) {
            $where[] = "criado_em <= :data_fim";
            $params[':data_fim'] = $dataFim . ' 23:59:59';
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM admin_logs {$whereSql}");
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetchColumn();
        $totalPaginas = max(1, (int)ceil($total / $porPagina));
        if ($pagina > $totalPaginas) {
            $pagina = $totalPaginas;
        }
        $offset = ($pagina - 1) * $porPagina;

        $stmt = $pdo->prepare("
            SELECT id, usuario_id, usuario_nome, cargo, acao, modulo, alvo_id, descricao, detalhes, ip, criado_em
            FROM admin_logs
            {$whereSql}
            ORDER BY id DESC
            LIMIT {$porPagina} OFFSET {$offset}
        ");
        $stmt->execute($params);
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Erro ao carregar admin_logs: " . $e->getMessage());
        $erroTabela = "Tabela de logs ainda não disponível. Execute a migração migrations/2026_11_admin_logs.sql no banco.";
    }
}
?>

<?php
adminPageHeader(
    'Logs de Auditoria',
    'Histórico permanente de logins e alterações no painel administrativo (somente leitura).'
);
?>

<?php if ($erroTabela): ?>
<div class="alert alert-warning mb-4">
    <i class="fa-solid fa-triangle-exclamation me-2"></i><?php echo htmlspecialchars($erroTabela); ?>
</div>
<?php endif; ?>

<?php
$opcoesModulos = ['' => 'Todos'];
foreach ($modulos as $k => $nomeMod) {
    $opcoesModulos[(string)$k] = (string)$nomeMod;
}
$opcoesAcoes = ['' => 'Todas'];
foreach ($acoes as $k => $meta) {
    $opcoesAcoes[(string)$k] = (string)$meta['label'];
}
adminFilterBar([
    'action' => '/admin/logs/',
    'search' => [
        'name' => 'q',
        'value' => $q,
        'placeholder' => 'Buscar conta, ação ou IP...',
        'aria_label' => 'Buscar (conta, ação ou IP)',
    ],
    'selects' => [
        [
            'name' => 'modulo',
            'label' => 'Módulo',
            'value' => $filtroModulo,
            'options' => $opcoesModulos,
            'aria_label' => 'Módulo',
        ],
        [
            'name' => 'acao',
            'label' => 'Ação',
            'value' => $filtroAcao,
            'options' => $opcoesAcoes,
            'aria_label' => 'Ação',
        ],
    ],
    'dates' => [
        ['name' => 'data_inicio', 'label' => 'De', 'value' => $dataInicio],
        ['name' => 'data_fim', 'label' => 'Até', 'value' => $dataFim],
    ],
    'has_filters' => ($q !== '' || $filtroModulo !== '' || $filtroAcao !== '' || $dataInicio !== '' || $dataFim !== ''),
    'clear_url' => '/admin/logs/',
]);
?>

<?php
adminTableCardStart([
    'table_class' => 'table table-admin table-hover align-middle mb-0',
    'columns' => [
        ['label' => 'Data / Hora', 'style' => 'width: 155px;'],
        ['label' => 'Conta', 'style' => 'width: 170px;'],
        ['label' => 'Ação', 'style' => 'width: 115px;'],
        ['label' => 'Módulo', 'style' => 'width: 120px;'],
        'O que fez',
        ['label' => 'IP', 'style' => 'width: 145px;'],
    ],
]);
?>
                <?php if (empty($logs)): ?>
                    <?php adminEmptyRow(6, 'Nenhum registro encontrado.'); ?>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <?php
                        $acaoInfo = $acoes[$log['acao']] ?? ['label' => $log['acao'], 'cls' => 'bg-secondary-subtle text-secondary border border-secondary-subtle'];
                        $modLabel = $modulos[$log['modulo']] ?? $log['modulo'];
                        $dataFmt = !empty($log['criado_em']) ? date('d/m/Y H:i:s', strtotime($log['criado_em'])) : '-';
                        ?>
                        <tr>
                            <td class="small text-muted text-nowrap" style="font-family: var(--font-mono, monospace);">
                                <?php echo htmlspecialchars($dataFmt); ?>
                            </td>
                            <td>
                                <div class="fw-semibold small"><?php echo htmlspecialchars($log['usuario_nome']); ?></div>
                                <?php if (!empty($log['cargo'])): ?>
                                    <div class="text-muted" style="font-size: 0.72rem;"><?php echo htmlspecialchars($log['cargo']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?php echo $acaoInfo['cls']; ?>">
                                    <?php echo htmlspecialchars($acaoInfo['label']); ?>
                                </span>
                            </td>
                            <td class="small text-muted"><?php echo htmlspecialchars($modLabel); ?></td>
                            <td>
                                <div class="small"><?php echo htmlspecialchars($log['descricao']); ?></div>
                                <?php if (!empty($log['detalhes'])): ?>
                                    <details class="mt-1">
                                        <summary class="text-muted small" style="cursor: pointer; font-size: 0.74rem;">Detalhes</summary>
                                        <pre class="mb-0 mt-1 p-2 rounded small" style="background: var(--admin-bg); border: 1px solid var(--border-color); color: var(--text-main); font-size: 0.74rem; white-space: pre-wrap;"><?php echo htmlspecialchars($log['detalhes']); ?></pre>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td>
                                <code class="small"><?php echo htmlspecialchars($log['ip']); ?></code>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
<?php
adminTableCardEnd([
    'page' => $pagina,
    'total_pages' => $totalPaginas,
    'params' => [
        'q' => $q,
        'modulo' => $filtroModulo,
        'acao' => $filtroAcao,
        'data_inicio' => $dataInicio,
        'data_fim' => $dataFim,
    ],
]);
?>

<?php require_once __DIR__ . "/../includes/admin_footer.php"; ?>
