<?php
$paginaAtiva = 'chaves';
$tituloPagina = 'Pacotes';
require_once __DIR__ . "/../includes/admin_header.php";
require_once __DIR__ . "/../includes/servidores_admin.php";

$filtroServidor = trim($_GET['servidor'] ?? '');
$filtroCategoria = trim((string)($_GET['categoria'] ?? ''));

$servidoresData = carregarServidoresAdmin($pdo);
$servidores = $servidoresData['lista'];
$servidoresMap = $servidoresData['mapa'];

$categoriasPacotes = [];
$categoriasMap = [];
try {
    $stmtCats = $pdo->query("SELECT id, nome, slug, icone, ordem FROM categorias_pacotes ORDER BY ordem ASC, nome ASC");
    $categoriasPacotes = $stmtCats->fetchAll(PDO::FETCH_ASSOC);
    foreach ($categoriasPacotes as $cat) {
        $categoriasMap[(int)$cat['id']] = $cat;
    }
} catch (PDOException $e) {
    $categoriasPacotes = [];
    $categoriasMap = [];
}

$where = [];
$params = [];

if ($filtroServidor !== '') {
    if (is_numeric($filtroServidor)) {
        $where[] = "(c.servidor_id = :servidor_id OR c.servidor = :servidor_nome)";
        $params[':servidor_id'] = (int)$filtroServidor;
        $srvObj = $servidoresMap[$filtroServidor] ?? null;
        $params[':servidor_nome'] = $srvObj ? $srvObj['servername'] : $filtroServidor;
    } else {
        $where[] = "c.servidor = :servidor_nome";
        $params[':servidor_nome'] = $filtroServidor;
    }
}

if ($filtroCategoria !== '') {
    if ($filtroCategoria === 'sem_categoria') {
        $where[] = "c.categoria_id IS NULL";
    } elseif (ctype_digit($filtroCategoria) && (int)$filtroCategoria > 0) {
        $where[] = "c.categoria_id = :categoria_id";
        $params[':categoria_id'] = (int)$filtroCategoria;
    }
}

$whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

$chaves = [];
try {
    $stmt = $pdo->prepare("SELECT c.* FROM chaves c $whereSql ORDER BY c.id DESC");
    $stmt->execute($params);
    $chavesRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($chavesRaw as $c) {
        $c['_versao_hash'] = gerarHashRegistro($c);
        $srvObj = null;
        if (!empty($c['servidor_id']) && isset($servidoresMap[$c['servidor_id']])) {
            $srvObj = $servidoresMap[$c['servidor_id']];
        } elseif (!empty($c['servidor'])) {
            $srvObj = $servidoresMap[$c['servidor']] ?? null;
            if (!$srvObj) {
                foreach ($servidores as $s) {
                    if (strcasecmp($s['servername'], $c['servidor']) === 0 || (!empty($s['nome']) && strcasecmp($s['nome'], $c['servidor']) === 0)) {
                        $srvObj = $s;
                        break;
                    }
                }
            }
        }

        $c['servidor_nome_oficial'] = $srvObj['servername'] ?? ($c['servidor'] ?? 'Servidor');
        $c['servidor_cor'] = $srvObj['themecolor'] ?? '#F59E0B';
        $c['servidor_icone'] = $srvObj['icon'] ?? null;
        $c['servidor_enabled'] = isset($srvObj['enabled']) ? (int)$srvObj['enabled'] : 1;

        $chaves[] = $c;
    }

    usort($chaves, function($a, $b) {
        $cmpSrv = strcasecmp($a['servidor_nome_oficial'], $b['servidor_nome_oficial']);
        if ($cmpSrv !== 0) return $cmpSrv;
        return ((float)($a['preco'] ?? 0)) <=> ((float)($b['preco'] ?? 0));
    });

    $chavesAtivas = [];
    $chavesInativas = [];
    foreach ($chaves as $c) {
        $srvEnabled = (int)($c['servidor_enabled'] ?? 1);
        $itemAtivo = !empty($c['ativo']);

        if ($itemAtivo && $srvEnabled === 1) {
            $chavesAtivas[] = $c;
        } else {
            if ($srvEnabled === 0 && $itemAtivo) {
                $c['motivo_inativo'] = 'servidor_oculto';
            } elseif ($srvEnabled === 0 && !$itemAtivo) {
                $c['motivo_inativo'] = 'ambos_inativos';
            } else {
                $c['motivo_inativo'] = 'item_inativo';
            }
            $chavesInativas[] = $c;
        }
    }
} catch (PDOException $e) {
    error_log("Erro ao buscar lista de Chaves: " . $e->getMessage());
    $chaves = [];
    $chavesAtivas = [];
    $chavesInativas = [];
}
?>

<style>
.scratch-swatch-box {
    width: 32px;
    height: 32px;
    padding: 2px;
    border-radius: 6px;
    cursor: pointer;
    border: 2px solid transparent;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f1f5f9;
    transition: all 0.15s ease;
}
.scratch-swatch-box:hover {
    border-color: #cbd5e1;
}
.scratch-swatch-box.active {
    border-color: #8c52ff;
    box-shadow: 0 0 0 2px rgba(140, 82, 255, 0.35);
}
.scratch-swatch {
    width: 100%;
    height: 100%;
    border-radius: 4px;
    display: block;
    border: 1px solid rgba(0,0,0,0.15);
}
.scratch-swap-btn {
    background: #334155;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 6px;
    width: 28px;
    height: 28px;
    min-width: 28px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #ffffff;
    font-size: 0.78rem;
    padding: 0;
    transition: transform 0.15s ease, background-color 0.15s ease;
}
.scratch-swap-btn:hover {
    background: #475569;
    color: #ffffff;
    transform: scale(1.08);
}
.scratch-swap-btn i {
    color: #ffffff !important;
    line-height: 1;
}
.scratch-popover {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    z-index: 1070;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    padding: 12px;
    width: 230px;
}
.scratch-preset-btn {
    width: 20px;
    height: 20px;
    border-radius: 4px;
    border: 1px solid rgba(0,0,0,0.2);
    cursor: pointer;
    padding: 0;
    transition: transform 0.1s ease;
}
.scratch-preset-btn:hover {
    transform: scale(1.2);
}
.tag-minimal-switch {
    display: inline-flex;
    background: #0f172a;
    padding: 4px;
    border-radius: 8px;
    border: 1px solid #1e293b;
    gap: 4px;
    height: 46px;
    box-sizing: border-box;
    align-items: stretch;
}
.tag-switch-btn {
    border: none;
    background: transparent;
    color: #94a3b8;
    padding: 6px 16px;
    font-size: 0.82rem;
    font-weight: 600;
    border-radius: 6px;
    cursor: pointer;
    transition: all 0.15s ease;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    white-space: nowrap;
}
.tag-switch-btn:hover {
    color: #f8fafc;
    background: rgba(255, 255, 255, 0.05);
}
.tag-switch-btn.active {
    background: #2563eb;
    color: #ffffff;
    box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
}
</style>

<?php
function renderLinhaChave(array $c, array $servidoresMap, array $categoriasMap = [], bool $isAtivosTable = true): void
{
    $srvNome = $c['servidor_nome_oficial'] ?: ($servidoresMap[$c['servidor_id']]['servername'] ?? ($c['servidor'] ?: 'Servidor'));
    $srvCor = $c['servidor_cor'] ?: ($servidoresMap[$c['servidor_id'] ?? $c['servidor']]['themecolor'] ?? '#F59E0B');
    $isAtivo = !empty($c['ativo']);
    $catId = !empty($c['categoria_id']) ? (int)$c['categoria_id'] : 0;
    $catObj = ($catId > 0 && isset($categoriasMap[$catId])) ? $categoriasMap[$catId] : null;

    $srvBadgeHtml = str_replace(
        'class="badge',
        'class="badge js-chave-servidor',
        adminServerBadge([
            'servername' => $srvNome,
            'themecolor' => $srvCor,
            'icon' => !empty($c['servidor_icone']) ? $c['servidor_icone'] : 'fa-solid fa-server',
        ])
    );
    ?>
    <tr id="chave-row-<?php echo (int)$c['id']; ?>"
        data-id="<?php echo (int)$c['id']; ?>"
        data-versao-hash="<?php echo adminEsc($c['_versao_hash']); ?>"
        data-servidor-id="<?php echo (int)$c['servidor_id']; ?>"
        data-categoria-id="<?php echo $catId > 0 ? $catId : ''; ?>"
        data-nome="<?php echo adminEsc($c['nome']); ?>"
        data-package-id="<?php echo adminEsc($c['packageId']); ?>"
        data-preco="<?php echo adminEsc(number_format((float)$c['preco'], 2, '.', '')); ?>"
        data-destaque="<?php echo !empty($c['destaque']) ? '1' : '0'; ?>"
        data-ativo="<?php echo $isAtivo ? '1' : '0'; ?>"
        data-permite-multiplo="<?php echo (!isset($c['permite_multiplo']) || !empty($c['permite_multiplo'])) ? '1' : '0'; ?>"
        data-cor1="<?php echo adminEsc($c['cor1'] ?? '#FFD700'); ?>"
        data-cor2="<?php echo adminEsc($c['cor2'] ?? '#FFA500'); ?>"
        data-cor-tipo="<?php echo adminEsc($c['cor_tipo'] ?? 'colorwheel'); ?>"
        data-cor-string="<?php echo adminEsc($c['cor_string'] ?? ''); ?>"
        data-imagem="<?php echo adminEsc($c['imagem'] ?? ''); ?>"
        data-vantagens="<?php echo adminEsc($c['vantagens'] ?? '[]'); ?>">
        <td><?php echo $srvBadgeHtml; ?></td>
        <td>
            <div class="d-flex align-items-center gap-2">
                <div class="js-chave-preview-container">
                    <?php if (!empty($c['imagem'])): ?>
                        <img src="<?php echo adminEsc($c['imagem']); ?>" alt="" style="width: 28px; height: 28px; object-fit: contain; border-radius: 4px;">
                    <?php else: ?>
                        <div class="d-inline-flex align-items-center justify-content-center bg-warning-subtle text-warning rounded" style="width: 28px; height: 28px;">
                            <i class="fa-solid fa-key" style="font-size: 0.85rem;"></i>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="d-flex flex-column">
                    <div class="d-flex align-items-center gap-1 flex-wrap">
                        <strong class="text-dark js-chave-nome"><?php echo adminEsc($c['nome']); ?></strong>
                        <span class="js-chave-destaque-badge">
                            <?php if (!empty($c['destaque'])): ?>
                                <span class="badge bg-warning text-dark ms-1" style="font-size: 0.65rem;" title="Destaque na loja">
                                    <i class="fa-solid fa-star me-1"></i>Destaque
                                </span>
                            <?php endif; ?>
                        </span>
                        <?php if ($catObj): ?>
                            <span class="badge bg-light text-secondary border js-chave-categoria-badge" style="font-size: 0.68rem;">
                                <?php echo adminEsc($catObj['nome']); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </td>
        <td>
            <span class="badge bg-light text-dark border font-monospace js-chave-package" style="font-size: 0.78rem;">
                <?php echo adminEsc($c['packageId'] ?? ''); ?>
            </span>
        </td>
        <td>
            <strong class="text-success fw-bold font-monospace js-chave-preco">
                R$ <?php echo number_format((float)$c['preco'], 2, ',', '.'); ?>
            </strong>
        </td>
        <td>
            <?php
            if ($isAtivosTable) {
                echo adminStatusBadge('ativo', 'Ativo');
            } elseif (($c['motivo_inativo'] ?? '') === 'servidor_oculto') {
                echo adminStatusBadge('pendente', 'Servidor Oculto', 'fa-solid fa-triangle-exclamation', 'O pacote está ativo, mas o servidor está desativado no painel');
            } elseif (($c['motivo_inativo'] ?? '') === 'ambos_inativos') {
                echo adminStatusBadge('inativo', 'Inativo');
                echo adminStatusBadge('pendente', 'Servidor Oculto', 'fa-solid fa-triangle-exclamation', 'Servidor também está desativado', 'ms-1');
            } else {
                echo adminStatusBadge('inativo', 'Inativo');
            }
            ?>
        </td>
        <td class="text-end text-nowrap">
            <?php
            echo adminActionButtons([
                [
                    'type' => 'edit',
                    'class' => 'btn-abrir-editar-chave',
                    'title' => 'Editar Pacote',
                    'attrs' => [
                        'data-categoria-id' => $catId > 0 ? $catId : '',
                    ],
                ],
                [
                    'type' => 'toggle',
                    'active' => $isAtivo,
                    'url' => '/admin/api/chaves/toggle.php',
                    'id' => (int)$c['id'],
                    'title_active' => 'Desativar da loja',
                    'title_inactive' => 'Ativar na loja',
                ],
                [
                    'type' => 'delete',
                    'url' => '/admin/api/chaves/deletar.php',
                    'id' => (int)$c['id'],
                    'name' => $c['nome'],
                    'confirm' => 'Tem certeza que deseja excluir o pacote ' . $c['nome'] . ' do servidor ' . $srvNome . '?',
                    'title' => 'Deletar Pacote',
                ],
            ]);
            ?>
        </td>
    </tr>
    <?php
}

$subtitleHtml = '<span data-item-counter>' . adminEsc(pluralizar(count($chaves), 'pacote', 'pacotes')) . '</span> ' . (count($chaves) === 1 ? 'cadastrado' : 'cadastrados')
    . '<span class="mx-1">•</span>'
    . '<span class="text-success fw-medium" data-item-counter-ativos-summary>' . adminEsc(pluralizar(count($chavesAtivas), 'ativo', 'ativos')) . '</span>'
    . '<span class="mx-1">•</span>'
    . '<span class="text-muted fw-medium" data-item-counter-inativos-summary>' . adminEsc(pluralizar(count($chavesInativas), 'inativo', 'inativos')) . '</span>';

adminPageHeader('Pacotes da Loja', $subtitleHtml, [
    [
        'label' => 'Ver Loja',
        'icon' => 'fa-solid fa-arrow-up-right-from-square',
        'variant' => 'outline-secondary',
        'href' => '/loja/',
        'attrs' => ['target' => '_blank'],
    ],
    [
        'label' => 'Gerenciar Categorias',
        'icon' => 'fa-solid fa-tags',
        'variant' => 'outline-secondary',
        'attrs' => [
            'data-bs-toggle' => 'modal',
            'data-bs-target' => '#modalGerenciarCategorias',
        ],
    ],
    [
        'label' => 'Novo Pacote',
        'icon' => 'fa-solid fa-plus',
        'variant' => 'primary',
        'attrs' => [
            'data-bs-toggle' => 'modal',
            'data-bs-target' => '#modalCriarChave',
        ],
    ],
]);

adminFlashAlerts();

// FILTROS
$filtroServidorOptions = [
    '' => 'Filtrar por Servidor: Todos os Servidores',
];
$filtroServidorSelected = '';
foreach ($servidores as $s) {
    $optVal = (string)(int)$s['id'];
    $filtroServidorOptions[$optVal] = $s['servername'];
    if ((string)$filtroServidor === $optVal || $filtroServidor === $s['servername'] || $filtroServidor === $s['nome']) {
        $filtroServidorSelected = $optVal;
    }
}

$filtroCategoriaOptions = [
    '' => 'Filtrar por Categoria: Todas',
    'sem_categoria' => 'Sem categoria (Outros)',
];
foreach ($categoriasPacotes as $cat) {
    $filtroCategoriaOptions[(string)(int)$cat['id']] = $cat['nome'];
}

adminFilterBar([
    'action' => 'index.php',
    'selects' => [
        [
            'name' => 'servidor',
            'value' => $filtroServidorSelected,
            'options' => $filtroServidorOptions,
            'col' => 'col-12 col-md-5',
            'onchange_submit' => true,
            'aria_label' => 'Filtrar por Servidor',
        ],
        [
            'name' => 'categoria',
            'value' => $filtroCategoria,
            'options' => $filtroCategoriaOptions,
            'col' => 'col-12 col-md-5',
            'onchange_submit' => true,
            'aria_label' => 'Filtrar por Categoria',
        ],
    ],
    'has_filters' => ($filtroServidor !== '' || $filtroCategoria !== ''),
    'clear_url' => 'index.php',
    'actions_col' => 'col-12 col-md-2 d-flex gap-2',
]);

$colunasChavesBase = [
    ['label' => 'Servidor', 'style' => 'width: 160px;'],
    'Pacote',
    ['label' => 'Package ID', 'style' => 'width: 160px;'],
    ['label' => 'Preço Unitário', 'style' => 'width: 140px;'],
    ['label' => 'Status', 'style' => 'width: 110px;'],
    ['label' => 'Ações', 'class' => 'text-end', 'style' => 'width: 150px;'],
];

// TABELA 1: PACOTES ATIVOS
adminTableCardStart([
    'card_class' => 'admin-card mb-4',
    'header_title' => 'Pacotes Ativos',
    'header_right_html' => '<span class="text-muted small fw-medium" data-item-counter-ativos>' . adminEsc(pluralizar(count($chavesAtivas), 'pacote', 'pacotes')) . '</span>',
    'table_id' => 'tabela-chaves-ativas',
    'tbody_id' => 'lista-chaves-ativas',
    'columns' => $colunasChavesBase,
]);

if (empty($chavesAtivas)) {
    adminEmptyRow(
        6,
        'Nenhum pacote ativo',
        'Cadastre um novo pacote de chaves ou caixas misteriosas para a loja.',
        'fa-solid fa-key',
        'linha-sem-chaves-ativas',
        adminButton([
            'label' => 'Cadastrar Pacote',
            'icon' => 'fa-solid fa-plus',
            'variant' => 'primary',
            'class' => 'mt-2',
            'attrs' => [
                'data-bs-toggle' => 'modal',
                'data-bs-target' => '#modalCriarChave',
            ],
        ])
    );
} else {
    foreach ($chavesAtivas as $c) {
        renderLinhaChave($c, $servidoresMap, $categoriasMap, true);
    }
}

adminTableCardEnd();

// TABELA 2: PACOTES INATIVOS OU COM SERVIDOR DESATIVADO
$colunasChavesInativos = $colunasChavesBase;
$colunasChavesInativos[4]['style'] = 'width: 180px;';

adminTableCardStart([
    'card_class' => 'admin-card',
    'header_title' => 'Pacotes Inativos / Servidor Desativado',
    'header_right_html' => '<span class="text-muted small fw-medium" data-item-counter-inativos>' . adminEsc(pluralizar(count($chavesInativas), 'pacote', 'pacotes')) . '</span>',
    'table_id' => 'tabela-chaves-inativas',
    'tbody_id' => 'lista-chaves-inativas',
    'columns' => $colunasChavesInativos,
]);

if (empty($chavesInativas)) {
    adminEmptyRow(
        6,
        'Nenhum pacote inativo',
        'Todos os pacotes de chaves cadastrados estão ativos na loja.',
        'fa-regular fa-folder-open',
        'linha-sem-chaves-inativas'
    );
} else {
    foreach ($chavesInativas as $c) {
        renderLinhaChave($c, $servidoresMap, $categoriasMap, false);
    }
}

adminTableCardEnd();
?>

<!-- MODAL: CRIAR PACOTE -->
<div class="modal fade admin-modal-minimal" id="modalCriarChave" tabindex="-1" aria-labelledby="modalCriarChaveLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <form id="formCriarChave" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modalCriarChaveLabel">
                        Cadastrar Novo Pacote
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label for="criar-servidor-id" class="form-label fw-bold">Servidor <span class="text-danger">*</span></label>
                            <select class="form-select" id="criar-servidor-id" name="servidor_id" required>
                                <option value="">Selecione o servidor...</option>
                                <?php foreach ($servidores as $s): ?>
                                    <option value="<?php echo (int)$s['id']; ?>" <?php echo ((string)$filtroServidor === (string)$s['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($s['servername'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label for="criar-nome" class="form-label fw-bold">Nome do Pacote <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="criar-nome" name="nome" placeholder="Ex: Chave Mítica" required>
                        </div>
                        <div class="col-md-3">
                            <label for="criar-preco" class="form-label fw-bold">Preço Unitário (R$) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted fw-bold">R$</span>
                                <input type="number" step="0.01" min="0.01" class="form-control" id="criar-preco" name="preco" value="4.90" required>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3 align-items-end">
                        <div class="col-md-5">
                            <label for="criar-categoria-id" class="form-label fw-bold">Categoria</label>
                            <select class="form-select js-categoria-select" id="criar-categoria-id" name="categoria_id" data-quick-target="criar-quick-cat-box">
                                <option value="">Sem categoria (Outros)</option>
                                <?php foreach ($categoriasPacotes as $cat): ?>
                                    <option value="<?php echo (int)$cat['id']; ?>" <?php echo ($filtroCategoria !== '' && ctype_digit($filtroCategoria) && (int)$filtroCategoria === (int)$cat['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cat['nome'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="__new__">+ Adicionar nova categoria...</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <div class="d-flex gap-1 align-items-center">
                                <button type="button" class="btn btn-outline-primary btn-sm js-quick-cat-edit d-none" data-select-target="criar-categoria-id" title="Editar nome da categoria" aria-label="Editar nome da categoria">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <button type="button" class="btn btn-outline-danger btn-sm js-quick-cat-delete d-none" data-select-target="criar-categoria-id" title="Remover categoria selecionada" aria-label="Remover categoria selecionada">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </div>
                            <div id="criar-quick-cat-box" class="quick-cat-box d-none">
                                <div class="d-flex flex-wrap flex-sm-nowrap gap-2 align-items-center">
                                    <input type="text" class="form-control form-control-sm js-quick-cat-nome" placeholder="Nome da categoria..." maxlength="80">
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-outline-secondary btn-sm js-quick-cat-cancel" title="Cancelar">Cancelar</button>
                                        <button type="button" class="btn btn-primary btn-sm js-quick-cat-save" title="Salvar categoria">
                                            <i class="fa-solid fa-check me-1"></i> Salvar
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4 align-items-stretch">
                        <div class="col-lg-5">
                            <div class="border rounded p-3 h-100">
                                <div class="fw-bold small mb-2">Imagem do Item (Topo do Card)</div>
                                <div class="d-flex align-items-center gap-3">
                                    <div class="rounded d-flex align-items-center justify-content-center overflow-hidden flex-shrink-0" style="width: 64px; height: 64px; border: 1px dashed var(--border-color, #475569); background: var(--admin-bg, transparent);">
                                        <img id="criar-preview-img" src="/assets/images/logo.webp" style="max-width: 48px; max-height: 48px; object-fit: contain; opacity: 0.35;" alt="Prévia">
                                    </div>
                                    <div class="min-w-0 flex-grow-1">
                                        <input type="file" class="d-none" id="criar-imagem-upload" name="imagem_upload" accept="image/*">
                                        <label for="criar-imagem-upload" class="btn btn-sm btn-primary mb-1">
                                            <i class="fa-solid fa-upload me-1"></i> Escolher imagem
                                        </label>
                                        <div id="criar-imagem-upload-name" class="text-muted small text-truncate">Nenhum arquivo selecionado</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SISTEMA DE COR DO TÍTULO / TAG (DEGRADÊ OU STRING MINECRAFT) -->
                        <div class="col-lg-7">
                            <div class="border rounded p-3 h-100">
                                <div class="fw-bold small mb-2">Cor do Título</div>
                                <div class="d-flex align-items-center gap-2 vip-cor-tag-container">
                                    <!-- 1. PREVIEW NA ESQUERDA -->
                                    <div class="vip-cor-preview rounded border text-center font-monospace d-flex align-items-center justify-content-center px-3"
                                         style="min-width: 120px; max-width: 170px; flex-shrink: 0;"
                                         title="Prévia em tempo real">
                                        <div id="criar-chave-tag-preview-content" class="fw-bold" style="font-size: 0.96rem; letter-spacing: 0.4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
                                    </div>

                            <!-- 2. INPUTFIELD NO MEIO -->
                            <div class="vip-cor-input flex-grow-1 position-relative" style="min-width: 0;">
                                <!-- Painel Degradê -->
                                <div id="criar-chave-panel-colorwheel" class="w-100">
                                    <div class="scratch-gradient-wrapper position-relative">
                                        <div class="d-flex align-items-center gap-2 vip-cor-gradient-bar-wrap">
                                            <div class="scratch-swatch-box" id="criar-chave-swatch-cor1-btn" onclick="McStyleEditor.abrirSeletor('criar-chave', 'cor1', event)" title="Cor inicial (clique para escolher)">
                                                <span class="scratch-swatch" id="criar-chave-preview-swatch-cor1" style="background-color: #FFD700;"></span>
                                            </div>
                                            <button type="button" class="scratch-swap-btn" onclick="McStyleEditor.trocarCores('criar-chave', event)" title="Inverter cores">
                                                <i class="fa-solid fa-arrow-right-arrow-left"></i>
                                            </button>
                                            <div class="scratch-swatch-box" id="criar-chave-swatch-cor2-btn" onclick="McStyleEditor.abrirSeletor('criar-chave', 'cor2', event)" title="Cor final (clique para escolher)">
                                                <span class="scratch-swatch" id="criar-chave-preview-swatch-cor2" style="background-color: #FFA500;"></span>
                                            </div>
                                            <div class="flex-grow-1 px-1">
                                                <div id="criar-chave-scratch-mini-gradient-bar" class="rounded border border-secondary" style="height: 18px; width: 100%; background: linear-gradient(90deg, #FFD700, #FFA500);"></div>
                                            </div>
                                            <button type="button" class="btn btn-outline-secondary btn-sm p-1 text-muted d-flex align-items-center justify-content-center" title="Resetar cores para padrão (#FFD700 / #FFA500)" onclick="McStyleEditor.resetarCores('criar-chave')" style="width: 28px; height: 28px; flex-shrink: 0;">
                                                <i class="fa-solid fa-rotate-left"></i>
                                            </button>
                                        </div>

                                        <input type="hidden" id="criar-chave-cor1" name="cor1" value="#FFD700">
                                        <input type="hidden" id="criar-chave-cor2" name="cor2" value="#FFA500">

                                        <!-- Floating Popover Picker -->
                                        <div id="criar-chave-scratch-popover" class="scratch-popover shadow-lg" style="display: none;" onclick="event.stopPropagation()">
                                            <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
                                                <span class="small fw-bold text-dark" id="criar-chave-scratch-popover-title">Selecionar Cor</span>
                                                <button type="button" class="btn-close btn-sm" onclick="McStyleEditor.fecharSeletor('criar-chave')"></button>
                                            </div>
                                            <div class="mb-2">
                                                <input type="color" id="criar-chave-scratch-native-picker" class="form-control form-control-color w-100 mb-2" style="height: 42px; cursor: pointer;" oninput="McStyleEditor.onNativeColorChange('criar-chave', this.value)">
                                                <div class="d-flex flex-wrap gap-1 mb-2">
                                                    <button type="button" class="scratch-preset-btn" style="background:#FFD700;" title="Dourado" onclick="McStyleEditor.setPresetColor('criar-chave', '#FFD700')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#FFA500;" title="Laranja" onclick="McStyleEditor.setPresetColor('criar-chave', '#FFA500')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#ffffff;" title="Branco" onclick="McStyleEditor.setPresetColor('criar-chave', '#ffffff')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#9945FF;" title="Roxo" onclick="McStyleEditor.setPresetColor('criar-chave', '#9945FF')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#14F195;" title="Verde Esmeralda" onclick="McStyleEditor.setPresetColor('criar-chave', '#14F195')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#00C0FF;" title="Azul Diamante" onclick="McStyleEditor.setPresetColor('criar-chave', '#00C0FF')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#FF3366;" title="Vermelho Ruby" onclick="McStyleEditor.setPresetColor('criar-chave', '#FF3366')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#000000;" title="Preto" onclick="McStyleEditor.setPresetColor('criar-chave', '#000000')"></button>
                                                </div>
                                            </div>
                                            <div class="pt-2 border-top">
                                                <label class="small text-muted mb-1 d-block fw-semibold" style="font-size: 0.72rem;">Código HEX:</label>
                                                <div class="input-group input-group-sm">
                                                    <span class="input-group-text font-monospace">#</span>
                                                    <input type="text" id="criar-chave-scratch-hex-input" class="form-control font-monospace" maxlength="7" placeholder="FFD700" oninput="McStyleEditor.onHexInputChange('criar-chave', this.value)">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Painel String (Minecraft) -->
                                <div id="criar-chave-panel-string" class="w-100" style="display: none;">
                                    <div class="input-group vip-cor-string-group">
                                        <span class="input-group-text font-monospace">
                                            <i class="fa-solid fa-code"></i>
                                        </span>
                                        <input type="text" class="form-control font-monospace h-100" id="criar-chave-cor_string" name="cor_string" 
                                               placeholder="#HEX&amp;lLetra&#38;#HEX&amp;l..."
                                               autocomplete="off" oninput="McStyleEditor.atualizarPreview('criar-chave')">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" title="Limpar string" onclick="McStyleEditor.limparString('criar-chave')">
                                            <i class="fa-solid fa-xmark"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- 3. SWITCH NA DIREITA -->
                            <div class="vip-cor-switch flex-shrink-0">
                                <div class="tag-minimal-switch">
                                    <button type="button" class="tag-switch-btn active" id="criar-chave-btn-mode-colorwheel" onclick="McStyleEditor.definirModo('criar-chave', 'colorwheel')">
                                        Degradê
                                    </button>
                                    <button type="button" class="tag-switch-btn" id="criar-chave-btn-mode-string" onclick="McStyleEditor.definirModo('criar-chave', 'string')">
                                        String
                                    </button>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" id="criar-chave-cor_tipo" name="cor_tipo" value="colorwheel">
                            </div>
                        </div>
                    </div>

                    <div class="mb-4 pt-3 border-top">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="form-label mb-0">Recompensas / Vantagens da Caixa</span>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-adicionar-vantagem-criar">
                                <i class="fa-solid fa-plus me-1"></i> Adicionar Item
                            </button>
                        </div>
                        <div id="container-vantagens-criar" class="d-flex flex-column gap-2">
                            <div class="input-group input-group-sm vantagem-item">
                                <span class="input-group-text bg-light text-muted"><i class="fa-solid fa-gift"></i></span>
                                <input type="text" class="form-control" name="vantagens[]" value="Abertura na Caixa Mítica do Spawn" placeholder="Ex: Espada Lendária" required>
                                <button type="button" class="btn btn-outline-danger btn-remover-vantagem"><i class="fa-solid fa-trash"></i></button>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 pt-3 border-top">
                        <div class="col-md-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="criar-destaque" name="destaque" value="1">
                                <label class="form-check-label fw-bold" for="criar-destaque">Destacar pacote na loja</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="criar-ativo" name="ativo" value="1" checked>
                                <label class="form-check-label fw-bold" for="criar-ativo">Pacote ativo para compras</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="criar-permite-multiplo" name="permite_multiplo" value="1" checked>
                                <label class="form-check-label fw-bold" for="criar-permite-multiplo">Possível comprar mais de um por vez</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btn-submit-criar-chave">
                        <i class="fa-solid fa-check me-1"></i> Cadastrar Pacote
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDITAR PACOTE -->
<div class="modal fade admin-modal-minimal" id="modalEditarChave" tabindex="-1" aria-labelledby="modalEditarChaveLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <form id="formEditarChave" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="id" id="edit-id" value="">
                <input type="hidden" name="_versao_hash" id="edit-versao-hash" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modalEditarChaveLabel">
                        Editar Pacote: <span id="modalEditarChaveNomeHeader" class="text-primary"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label for="edit-servidor-id" class="form-label fw-bold">Servidor <span class="text-danger">*</span></label>
                            <select class="form-select" id="edit-servidor-id" name="servidor_id" required>
                                <option value="">Selecione o servidor...</option>
                                <?php foreach ($servidores as $s): ?>
                                    <option value="<?php echo (int)$s['id']; ?>">
                                        <?php echo htmlspecialchars($s['servername'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label for="edit-nome" class="form-label fw-bold">Nome do Pacote <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="edit-nome" name="nome" required>
                        </div>
                        <div class="col-md-3">
                            <label for="edit-preco" class="form-label fw-bold">Preço Unitário (R$) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted fw-bold">R$</span>
                                <input type="number" step="0.01" min="0.01" class="form-control" id="edit-preco" name="preco" required>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3 align-items-end">
                        <div class="col-md-5">
                            <label for="edit-categoria-id" class="form-label fw-bold">Categoria</label>
                            <select class="form-select js-categoria-select" id="edit-categoria-id" name="categoria_id" data-quick-target="edit-quick-cat-box">
                                <option value="">Sem categoria (Outros)</option>
                                <?php foreach ($categoriasPacotes as $cat): ?>
                                    <option value="<?php echo (int)$cat['id']; ?>">
                                        <?php echo htmlspecialchars($cat['nome'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="__new__">+ Adicionar nova categoria...</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <div class="d-flex gap-1 align-items-center">
                                <button type="button" class="btn btn-outline-primary btn-sm js-quick-cat-edit d-none" data-select-target="edit-categoria-id" title="Editar nome da categoria" aria-label="Editar nome da categoria">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <button type="button" class="btn btn-outline-danger btn-sm js-quick-cat-delete d-none" data-select-target="edit-categoria-id" title="Remover categoria selecionada" aria-label="Remover categoria selecionada">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </div>
                            <div id="edit-quick-cat-box" class="quick-cat-box d-none">
                                <div class="d-flex flex-wrap flex-sm-nowrap gap-2 align-items-center">
                                    <input type="text" class="form-control form-control-sm js-quick-cat-nome" placeholder="Nome da categoria..." maxlength="80">
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-outline-secondary btn-sm js-quick-cat-cancel" title="Cancelar">Cancelar</button>
                                        <button type="button" class="btn btn-primary btn-sm js-quick-cat-save" title="Salvar categoria">
                                            <i class="fa-solid fa-check me-1"></i> Salvar
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4 align-items-stretch">
                        <div class="col-lg-5">
                            <div class="border rounded p-3 h-100">
                                <div class="fw-bold small mb-2">Imagem do Item (Topo do Card)</div>
                                <div class="d-flex align-items-center gap-3">
                                    <div class="rounded d-flex align-items-center justify-content-center overflow-hidden flex-shrink-0" style="width: 64px; height: 64px; border: 1px dashed var(--border-color, #475569); background: var(--admin-bg, transparent);">
                                        <img id="edit-preview-img" src="/assets/images/logo.webp" style="max-width: 48px; max-height: 48px; object-fit: contain;" alt="Prévia">
                                    </div>
                                    <div class="min-w-0 flex-grow-1">
                                        <input type="file" class="d-none" id="edit-imagem-upload" name="imagem_upload" accept="image/*">
                                        <label for="edit-imagem-upload" class="btn btn-sm btn-primary mb-1">
                                            <i class="fa-solid fa-upload me-1"></i> Trocar imagem
                                        </label>
                                        <div id="edit-imagem-upload-name" class="text-muted small text-truncate">Nenhum arquivo selecionado</div>
                                        <div class="form-check mt-2" id="edit-remover-imagem-box" style="display: none;">
                                            <input class="form-check-input" type="checkbox" id="edit-remover-imagem" name="remover_imagem" value="1">
                                            <label class="form-check-label small text-danger fw-semibold" for="edit-remover-imagem">
                                                Remover imagem personalizada
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SISTEMA DE COR DO TÍTULO / TAG (DEGRADÊ OU STRING MINECRAFT) -->
                        <div class="col-lg-7">
                            <div class="border rounded p-3 h-100">
                                <div class="fw-bold small mb-2">Cor do Título</div>
                                <div class="d-flex align-items-center gap-2 vip-cor-tag-container">
                                    <!-- 1. PREVIEW NA ESQUERDA -->
                                    <div class="vip-cor-preview rounded border text-center font-monospace d-flex align-items-center justify-content-center px-3"
                                         style="min-width: 120px; max-width: 170px; flex-shrink: 0;"
                                         title="Prévia em tempo real">
                                        <div id="edit-chave-tag-preview-content" class="fw-bold" style="font-size: 0.96rem; letter-spacing: 0.4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
                                    </div>

                            <!-- 2. INPUTFIELD NO MEIO -->
                            <div class="vip-cor-input flex-grow-1 position-relative" style="min-width: 0;">
                                <!-- Painel Degradê -->
                                <div id="edit-chave-panel-colorwheel" class="w-100">
                                    <div class="scratch-gradient-wrapper position-relative">
                                        <div class="d-flex align-items-center gap-2 vip-cor-gradient-bar-wrap">
                                            <div class="scratch-swatch-box" id="edit-chave-swatch-cor1-btn" onclick="McStyleEditor.abrirSeletor('edit-chave', 'cor1', event)" title="Cor inicial (clique para escolher)">
                                                <span class="scratch-swatch" id="edit-chave-preview-swatch-cor1" style="background-color: #FFD700;"></span>
                                            </div>
                                            <button type="button" class="scratch-swap-btn" onclick="McStyleEditor.trocarCores('edit-chave', event)" title="Inverter cores">
                                                <i class="fa-solid fa-arrow-right-arrow-left"></i>
                                            </button>
                                            <div class="scratch-swatch-box" id="edit-chave-swatch-cor2-btn" onclick="McStyleEditor.abrirSeletor('edit-chave', 'cor2', event)" title="Cor final (clique para escolher)">
                                                <span class="scratch-swatch" id="edit-chave-preview-swatch-cor2" style="background-color: #FFA500;"></span>
                                            </div>
                                            <div class="flex-grow-1 px-1">
                                                <div id="edit-chave-scratch-mini-gradient-bar" class="rounded border border-secondary" style="height: 18px; width: 100%; background: linear-gradient(90deg, #FFD700, #FFA500);"></div>
                                            </div>
                                            <button type="button" class="btn btn-outline-secondary btn-sm p-1 text-muted d-flex align-items-center justify-content-center" title="Resetar cores para padrão (#FFD700 / #FFA500)" onclick="McStyleEditor.resetarCores('edit-chave')" style="width: 28px; height: 28px; flex-shrink: 0;">
                                                <i class="fa-solid fa-rotate-left"></i>
                                            </button>
                                        </div>

                                        <input type="hidden" id="edit-chave-cor1" name="cor1" value="#FFD700">
                                        <input type="hidden" id="edit-chave-cor2" name="cor2" value="#FFA500">

                                        <!-- Floating Popover Picker -->
                                        <div id="edit-chave-scratch-popover" class="scratch-popover shadow-lg" style="display: none;" onclick="event.stopPropagation()">
                                            <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
                                                <span class="small fw-bold text-dark" id="edit-chave-scratch-popover-title">Selecionar Cor</span>
                                                <button type="button" class="btn-close btn-sm" onclick="McStyleEditor.fecharSeletor('edit-chave')"></button>
                                            </div>
                                            <div class="mb-2">
                                                <input type="color" id="edit-chave-scratch-native-picker" class="form-control form-control-color w-100 mb-2" style="height: 42px; cursor: pointer;" oninput="McStyleEditor.onNativeColorChange('edit-chave', this.value)">
                                                <div class="d-flex flex-wrap gap-1 mb-2">
                                                    <button type="button" class="scratch-preset-btn" style="background:#FFD700;" title="Dourado" onclick="McStyleEditor.setPresetColor('edit-chave', '#FFD700')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#FFA500;" title="Laranja" onclick="McStyleEditor.setPresetColor('edit-chave', '#FFA500')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#ffffff;" title="Branco" onclick="McStyleEditor.setPresetColor('edit-chave', '#ffffff')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#9945FF;" title="Roxo" onclick="McStyleEditor.setPresetColor('edit-chave', '#9945FF')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#14F195;" title="Verde Esmeralda" onclick="McStyleEditor.setPresetColor('edit-chave', '#14F195')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#00C0FF;" title="Azul Diamante" onclick="McStyleEditor.setPresetColor('edit-chave', '#00C0FF')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#FF3366;" title="Vermelho Ruby" onclick="McStyleEditor.setPresetColor('edit-chave', '#FF3366')"></button>
                                                    <button type="button" class="scratch-preset-btn" style="background:#000000;" title="Preto" onclick="McStyleEditor.setPresetColor('edit-chave', '#000000')"></button>
                                                </div>
                                            </div>
                                            <div class="pt-2 border-top">
                                                <label class="small text-muted mb-1 d-block fw-semibold" style="font-size: 0.72rem;">Código HEX:</label>
                                                <div class="input-group input-group-sm">
                                                    <span class="input-group-text font-monospace">#</span>
                                                    <input type="text" id="edit-chave-scratch-hex-input" class="form-control font-monospace" maxlength="7" placeholder="FFD700" oninput="McStyleEditor.onHexInputChange('edit-chave', this.value)">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Painel String (Minecraft) -->
                                <div id="edit-chave-panel-string" class="w-100" style="display: none;">
                                    <div class="input-group vip-cor-string-group">
                                        <span class="input-group-text font-monospace">
                                            <i class="fa-solid fa-code"></i>
                                        </span>
                                        <input type="text" class="form-control font-monospace h-100" id="edit-chave-cor_string" name="cor_string" 
                                               placeholder="#HEX&amp;lLetra&#38;#HEX&amp;l..."
                                               autocomplete="off" oninput="McStyleEditor.atualizarPreview('edit-chave')">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" title="Limpar string" onclick="McStyleEditor.limparString('edit-chave')">
                                            <i class="fa-solid fa-xmark"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- 3. SWITCH NA DIREITA -->
                            <div class="vip-cor-switch flex-shrink-0">
                                <div class="tag-minimal-switch">
                                    <button type="button" class="tag-switch-btn active" id="edit-chave-btn-mode-colorwheel" onclick="McStyleEditor.definirModo('edit-chave', 'colorwheel')">
                                        Degradê
                                    </button>
                                    <button type="button" class="tag-switch-btn" id="edit-chave-btn-mode-string" onclick="McStyleEditor.definirModo('edit-chave', 'string')">
                                        String
                                    </button>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" id="edit-chave-cor_tipo" name="cor_tipo" value="colorwheel">
                            </div>
                        </div>
                    </div>

                    <div class="mb-4 pt-3 border-top">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="form-label mb-0">Recompensas / Vantagens da Caixa</span>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-adicionar-vantagem-edit">
                                <i class="fa-solid fa-plus me-1"></i> Adicionar Item
                            </button>
                        </div>
                        <div id="container-vantagens-edit" class="d-flex flex-column gap-2"></div>
                    </div>

                    <div class="row g-3 pt-3 border-top">
                        <div class="col-md-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="edit-destaque" name="destaque" value="1">
                                <label class="form-check-label fw-bold" for="edit-destaque">Destacar pacote na loja</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="edit-ativo" name="ativo" value="1">
                                <label class="form-check-label fw-bold" for="edit-ativo">Pacote ativo para compras</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="editar-permite-multiplo" name="permite_multiplo" value="1">
                                <label class="form-check-label fw-bold" for="editar-permite-multiplo">Possível comprar mais de um por vez</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btn-submit-editar-chave">
                        <i class="fa-solid fa-check me-1"></i> Salvar Alterações
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: GERENCIAR CATEGORIAS -->
<div class="modal fade admin-modal-minimal" id="modalGerenciarCategorias" tabindex="-1" aria-labelledby="modalGerenciarCategoriasLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="modalGerenciarCategoriasLabel">
                    <i class="fa-solid fa-tags me-2 text-primary"></i>Gerenciar Categorias
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="border rounded p-3 mb-4 bg-body-tertiary">
                    <h6 class="fw-bold mb-3">Nova Categoria</h6>
                    <form method="POST" action="/admin/api/chaves/categoria_criar.php" class="row g-2 align-items-end">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="col-md-8">
                            <label for="nova-cat-nome" class="form-label small fw-bold mb-1">Nome <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="nova-cat-nome" name="nome" placeholder="Ex: LootBoxes" maxlength="80" required>
                        </div>
                        <div class="col-md-2">
                            <label for="nova-cat-ordem" class="form-label small fw-bold mb-1">Ordem</label>
                            <input type="number" class="form-control form-control-sm" id="nova-cat-ordem" name="ordem" value="0">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary btn-sm w-100">
                                <i class="fa-solid fa-plus me-1"></i> Criar
                            </button>
                        </div>
                    </form>
                </div>

                <h6 class="fw-bold mb-2">Categorias Cadastradas</h6>
                <div id="lista-categorias-gerenciar" class="d-flex flex-column gap-2">
                    <?php if (empty($categoriasPacotes)): ?>
                        <div id="sem-categorias-gerenciar" class="text-center text-muted py-4 border rounded">
                            <i class="fa-regular fa-folder-open mb-2 d-block fs-4"></i>
                            Nenhuma categoria cadastrada ainda.
                        </div>
                    <?php else: ?>
                        <?php foreach ($categoriasPacotes as $cat): ?>
                            <div class="border rounded p-2 d-flex align-items-center gap-2" data-cat-manage-id="<?php echo (int)$cat['id']; ?>">
                                <form method="POST" action="/admin/api/chaves/categoria_editar.php" class="d-flex flex-wrap flex-md-nowrap align-items-center gap-2 flex-grow-1 mb-0">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="id" value="<?php echo (int)$cat['id']; ?>">
                                    <input type="text" name="nome" class="form-control form-control-sm" value="<?php echo adminEsc($cat['nome']); ?>" required aria-label="Nome da categoria" placeholder="Nome">
                                    <input type="number" name="ordem" class="form-control form-control-sm flex-shrink-0" style="width: 78px;" value="<?php echo (int)($cat['ordem'] ?? 0); ?>" aria-label="Ordem" title="Ordem de exibição">
                                    <button type="submit" class="btn btn-outline-primary btn-sm flex-shrink-0" title="Salvar alterações">
                                        <i class="fa-solid fa-check"></i>
                                    </button>
                                </form>
                                <form method="POST" action="/admin/api/chaves/categoria_deletar.php" class="d-inline flex-shrink-0 mb-0" onsubmit="return confirm('Tem certeza que deseja excluir esta categoria?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="id" value="<?php echo (int)$cat['id']; ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Excluir categoria">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<script src="/admin/js/mc_style_editor.js?v=1"></script>
<script>
McStyleEditor.registerPrefixes(['criar-chave', 'edit-chave']);

document.addEventListener('DOMContentLoaded', function() {
    const servidoresMap = <?php echo json_encode($servidoresMap, JSON_UNESCAPED_UNICODE); ?>;
    const categoriasMap = <?php echo json_encode($categoriasMap, JSON_UNESCAPED_UNICODE); ?>;
    const csrfToken = <?php echo json_encode($csrfToken, JSON_UNESCAPED_UNICODE); ?>;

    const modalCriarEl = document.getElementById('modalCriarChave');
    const modalEditarEl = document.getElementById('modalEditarChave');
    const bsModalCriar = modalCriarEl ? bootstrap.Modal.getOrCreateInstance(modalCriarEl) : null;
    const bsModalEditar = modalEditarEl ? bootstrap.Modal.getOrCreateInstance(modalEditarEl) : null;

    // Inicialização do preview de criação
    McStyleEditor.atualizarMiniGradiente('criar-chave');
    McStyleEditor.atualizarPreview('criar-chave');

    // Atualiza preview em tempo real ao alterar o nome
    document.getElementById('criar-nome')?.addEventListener('input', () => McStyleEditor.atualizarPreview('criar-chave'));
    document.getElementById('edit-nome')?.addEventListener('input', () => McStyleEditor.atualizarPreview('edit-chave'));

    // Image previews
    AdminUtils.setupImagePreview('criar-imagem-upload', 'criar-preview-img', { mode: 'img', opacity: '1', emptyName: 'Nenhum arquivo selecionado' });
    AdminUtils.setupImagePreview('edit-imagem-upload', 'edit-preview-img', { mode: 'img', opacity: '1', emptyName: 'Nenhum arquivo selecionado' });

    const removerImgChk = document.getElementById('edit-remover-imagem');
    if (removerImgChk) {
        removerImgChk.addEventListener('change', function() {
            const img = document.getElementById('edit-preview-img');
            if (img) img.style.opacity = this.checked ? '0.2' : '1';
        });
    }

    // Vantagens dynamic list
    function addVantagemRow(containerId, valor = '') {
        const container = document.getElementById(containerId);
        if (!container) return;
        const div = document.createElement('div');
        div.className = 'input-group input-group-sm vantagem-item';
        div.innerHTML = `
            <span class="input-group-text bg-light text-muted"><i class="fa-solid fa-gift"></i></span>
            <input type="text" class="form-control" name="vantagens[]" value="${escapeHtml(valor)}" placeholder="Ex: Espada Lendária de Fogo" required>
            <button type="button" class="btn btn-outline-danger btn-remover-vantagem"><i class="fa-solid fa-trash"></i></button>
        `;
        container.appendChild(div);
        div.querySelector('.btn-remover-vantagem').addEventListener('click', function() {
            const items = container.querySelectorAll('.vantagem-item');
            if (items.length > 1) {
                div.remove();
            } else {
                div.querySelector('input').value = '';
            }
        });
    }

    document.querySelectorAll('.btn-remover-vantagem').forEach(btn => {
        btn.addEventListener('click', function() {
            const container = this.closest('.d-flex');
            const items = container.querySelectorAll('.vantagem-item');
            if (items.length > 1) {
                this.closest('.vantagem-item').remove();
            } else {
                this.closest('.vantagem-item').querySelector('input').value = '';
            }
        });
    });

    const btnAddCriar = document.getElementById('btn-adicionar-vantagem-criar');
    if (btnAddCriar) {
        btnAddCriar.addEventListener('click', () => addVantagemRow('container-vantagens-criar'));
    }
    const btnAddEdit = document.getElementById('btn-adicionar-vantagem-edit');
    if (btnAddEdit) {
        btnAddEdit.addEventListener('click', () => addVantagemRow('container-vantagens-edit'));
    }

    function atualizarContadoresChaves() {
        AdminUtils.atualizarContadores({
            activeSelector: '#lista-chaves-ativas tr[data-id]',
            inactiveSelector: '#lista-chaves-inativas tr[data-id]',
            singular: 'pacote',
            plural: 'pacotes',
        });
    }

    function abrirModalEditarChave(row) {
        if (!row || !modalEditarEl) return;
        const d = row.dataset;

        document.getElementById('edit-id').value = d.id || '';
        document.getElementById('edit-versao-hash').value = d.versaoHash || '';
        document.getElementById('edit-nome').value = d.nome || '';
        document.getElementById('modalEditarChaveNomeHeader').textContent = d.nome || '';
        document.getElementById('edit-servidor-id').value = d.servidorId || '';
        document.getElementById('edit-preco').value = d.preco || '';

        const editCatId = d.categoriaId || '';
        const editCatSelect = document.getElementById('edit-categoria-id');
        if (editCatSelect) {
            editCatSelect.value = editCatId;
            editCatSelect.dataset.prevValue = editCatId;
            if (typeof editCatSelect._adminSelectSync === 'function') {
                editCatSelect._adminSelectSync();
            }
            if (typeof editCatSelect._syncCategoriaControls === 'function') {
                editCatSelect._syncCategoriaControls();
            }
        }
        const editQuickBox = document.getElementById('edit-quick-cat-box');
        if (editQuickBox) editQuickBox.classList.add('d-none');
        
        // Configuração de cores e modo
        const cor1 = d.cor1 || '#FFD700';
        const cor2 = d.cor2 || '#FFA500';
        const corTipo = d.corTipo || 'colorwheel';
        const corString = d.corString || '';

        document.getElementById('edit-chave-cor1').value = cor1;
        document.getElementById('edit-chave-cor2').value = cor2;
        const sw1 = document.getElementById('edit-chave-preview-swatch-cor1');
        const sw2 = document.getElementById('edit-chave-preview-swatch-cor2');
        if (sw1) sw1.style.backgroundColor = cor1;
        if (sw2) sw2.style.backgroundColor = cor2;
        document.getElementById('edit-chave-cor_string').value = corString;

        McStyleEditor.definirModo('edit-chave', corTipo);
        McStyleEditor.atualizarMiniGradiente('edit-chave');
        McStyleEditor.atualizarPreview('edit-chave');

        document.getElementById('edit-destaque').checked = (d.destaque === '1');
        document.getElementById('edit-ativo').checked = (d.ativo === '1');
        const editPermiteMultiploChk = document.getElementById('editar-permite-multiplo');
        if (editPermiteMultiploChk) editPermiteMultiploChk.checked = (d.permiteMultiplo !== '0');

        const imgEl = document.getElementById('edit-preview-img');
        const imgNameEl = document.getElementById('edit-imagem-upload-name');
        const removerBox = document.getElementById('edit-remover-imagem-box');
        const removerChk = document.getElementById('edit-remover-imagem');
        if (imgNameEl) imgNameEl.textContent = 'Nenhum arquivo selecionado';
        if (removerChk) removerChk.checked = false;

        if (d.imagem) {
            if (imgEl) {
                imgEl.src = d.imagem;
                imgEl.style.opacity = '1';
            }
            if (removerBox) removerBox.style.display = 'block';
        } else {
            if (imgEl) {
                imgEl.src = '/assets/images/logo.webp';
                imgEl.style.opacity = '0.35';
            }
            if (removerBox) removerBox.style.display = 'none';
        }

        // Vantagens
        const containerV = document.getElementById('container-vantagens-edit');
        if (containerV) {
            containerV.innerHTML = '';
            let listaV = [];
            try {
                listaV = JSON.parse(d.vantagens || '[]');
                if (!Array.isArray(listaV)) listaV = [];
            } catch (e) {
                listaV = [];
            }
            if (listaV.length === 0) {
                listaV = ['Abertura na Caixa Mítica'];
            }
            listaV.forEach(v => addVantagemRow('container-vantagens-edit', v));
        }

        if (bsModalEditar) bsModalEditar.show();
    }

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-abrir-editar-chave');
        if (!btn) return;
        const row = btn.closest('tr');
        if (row) abrirModalEditarChave(row);
    });

    function criarElementoLinhaChave(c) {
        const tr = document.createElement('tr');
        tr.id = `chave-row-${c.id}`;
        tr.dataset.id = c.id;
        tr.dataset.versaoHash = c._versao_hash || '';
        tr.dataset.servidorId = c.servidor_id || 0;
        const catId = (c.categoria_id !== undefined && c.categoria_id !== null && String(c.categoria_id) !== '' && Number(c.categoria_id) > 0)
            ? String(parseInt(c.categoria_id, 10))
            : '';
        tr.dataset.categoriaId = catId;
        tr.dataset.nome = c.nome || '';
        tr.dataset.packageId = c.packageId || '';
        tr.dataset.preco = Number(c.preco || 0).toFixed(2);
        tr.dataset.destaque = c.destaque ? '1' : '0';
        tr.dataset.ativo = c.ativo ? '1' : '0';
        tr.dataset.permiteMultiplo = (c.permite_multiplo !== undefined && c.permite_multiplo !== null) ? (Number(c.permite_multiplo) ? '1' : '0') : '1';
        tr.dataset.cor1 = c.cor1 || '#FFD700';
        tr.dataset.cor2 = c.cor2 || '#FFA500';
        tr.dataset.corTipo = c.cor_tipo || 'colorwheel';
        tr.dataset.corString = c.cor_string || '';
        tr.dataset.imagem = c.imagem || '';
        tr.dataset.vantagens = c.vantagens || '[]';

        const sId = parseInt(c.servidor_id) || 0;
        const srv = (sId > 0 && servidoresMap[sId]) ? servidoresMap[sId] : null;
        const srvNome = srv ? (srv.servername || srv.nome) : (c.servidor || 'Servidor');
        const srvCor = srv ? (srv.themecolor || '#F59E0B') : '#F59E0B';
        const srvEnabled = srv ? (parseInt(srv.enabled) !== 0) : true;

        const isAtivo = Boolean(Number(c.ativo));
        const statusBadge = (isAtivo && srvEnabled)
            ? `<span class="badge-status ativo">Ativo</span>`
            : (!srvEnabled && isAtivo 
                ? `<span class="badge-status pendente"><i class="fa-solid fa-triangle-exclamation me-1"></i> Servidor Oculto</span>`
                : `<span class="badge-status inativo">Inativo</span>`);

        const precoFormatado = Number(c.preco || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const imgThumb = c.imagem 
            ? `<img src="${escapeHtml(c.imagem)}" alt="" style="width: 28px; height: 28px; object-fit: contain; border-radius: 4px;">`
            : `<div class="d-inline-flex align-items-center justify-content-center bg-warning-subtle text-warning rounded" style="width: 28px; height: 28px;"><i class="fa-solid fa-key" style="font-size: 0.85rem;"></i></div>`;

        const destaqueBadge = c.destaque 
            ? `<span class="badge bg-warning text-dark ms-1" style="font-size: 0.65rem;" title="Destaque na loja"><i class="fa-solid fa-star me-1"></i>Destaque</span>`
            : '';

        const catObj = catId && categoriasMap[catId] ? categoriasMap[catId] : null;
        const categoriaBadge = catObj
            ? `<span class="badge bg-light text-secondary border js-chave-categoria-badge" style="font-size: 0.68rem;">${escapeHtml(catObj.nome || '')}</span>`
            : '';

        tr.innerHTML = `
            <td>
                <span class="badge js-chave-servidor" style="background-color: ${escapeHtml(srvCor)}; color: #fff; font-weight: 600;">
                    <i class="fa-solid fa-server me-1"></i>${escapeHtml(srvNome)}
                </span>
            </td>
            <td>
                <div class="d-flex align-items-center gap-2">
                    <div class="js-chave-preview-container">${imgThumb}</div>
                    <div class="d-flex flex-column">
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <strong class="text-dark js-chave-nome">${escapeHtml(c.nome)}</strong>
                            <span class="js-chave-destaque-badge">${destaqueBadge}</span>
                            ${categoriaBadge}
                        </div>
                    </div>
                </div>
            </td>
            <td>
                <span class="badge bg-light text-dark border font-monospace js-chave-package" style="font-size: 0.78rem;">
                    ${escapeHtml(c.packageId)}
                </span>
            </td>
            <td>
                <strong class="text-success fw-bold font-monospace js-chave-preco">
                    R$ ${precoFormatado}
                </strong>
            </td>
            <td>${statusBadge}</td>
            <td class="text-end text-nowrap">
                ${adminRenderActionDropdown([
                    {
                        type: 'edit',
                        class: 'btn-abrir-editar-chave',
                        title: 'Editar Pacote',
                        attrs: { 'data-categoria-id': catId },
                    },
                    {
                        type: 'toggle',
                        active: isAtivo,
                        url: '/admin/api/chaves/toggle.php',
                        id: c.id,
                        title_active: 'Desativar da loja',
                        title_inactive: 'Ativar na loja',
                    },
                    {
                        type: 'delete',
                        url: '/admin/api/chaves/deletar.php',
                        id: c.id,
                        name: c.nome || '',
                        confirm: `Tem certeza que deseja excluir o pacote ${c.nome || ''} do servidor ${srvNome}?`,
                        title: 'Deletar Pacote',
                    },
                ])}
            </td>
        `;
        return tr;
    }

    // QUICK-CREATE CATEGORIA INLINE NOS MODAIS CRIAR/EDITAR
    function inserirCategoriaNosDropdowns(categoria, activeSelect) {
        if (!categoria || !categoria.id) return;
        const catIdStr = String(categoria.id);
        categoriasMap[catIdStr] = categoria;

        document.querySelectorAll('.js-categoria-select').forEach((sel) => {
            if (!sel.querySelector(`option[value="${CSS.escape(catIdStr)}"]`)) {
                const opt = document.createElement('option');
                opt.value = catIdStr;
                opt.textContent = categoria.nome || '';
                const newOpt = sel.querySelector('option[value="__new__"]');
                if (newOpt) {
                    sel.insertBefore(opt, newOpt);
                } else {
                    sel.appendChild(opt);
                }
            }
            if (sel === activeSelect) {
                sel.value = catIdStr;
                sel.dataset.prevValue = catIdStr;
            }
            if (typeof sel._adminSelectRebuild === 'function') {
                sel._adminSelectRebuild();
            }
        });

        const filterCatSelect = document.querySelector('select[name="categoria"].admin-filter-select');
        if (filterCatSelect && !filterCatSelect.querySelector(`option[value="${CSS.escape(catIdStr)}"]`)) {
            const fOpt = document.createElement('option');
            fOpt.value = catIdStr;
            fOpt.textContent = categoria.nome || '';
            filterCatSelect.appendChild(fOpt);
        }

        const listaGerenciar = document.getElementById('lista-categorias-gerenciar');
        if (listaGerenciar && !listaGerenciar.querySelector(`[data-cat-manage-id="${CSS.escape(catIdStr)}"]`)) {
            const emptyMsg = document.getElementById('sem-categorias-gerenciar');
            if (emptyMsg) emptyMsg.remove();
            const row = document.createElement('div');
            row.className = 'border rounded p-2 d-flex align-items-center gap-2';
            row.dataset.catManageId = catIdStr;
            row.innerHTML = `
                <form method="POST" action="/admin/api/chaves/categoria_editar.php" class="d-flex flex-wrap flex-md-nowrap align-items-center gap-2 flex-grow-1 mb-0">
                    <input type="hidden" name="csrf_token" value="${escapeHtml(csrfToken)}">
                    <input type="hidden" name="id" value="${escapeHtml(catIdStr)}">
                    <input type="text" name="nome" class="form-control form-control-sm" value="${escapeHtml(categoria.nome || '')}" required aria-label="Nome da categoria" placeholder="Nome">
                    <input type="number" name="ordem" class="form-control form-control-sm flex-shrink-0" style="width: 78px;" value="${Number(categoria.ordem || 0)}" aria-label="Ordem" title="Ordem de exibição">
                    <button type="submit" class="btn btn-outline-primary btn-sm flex-shrink-0" title="Salvar alterações">
                        <i class="fa-solid fa-check"></i>
                    </button>
                </form>
                <form method="POST" action="/admin/api/chaves/categoria_deletar.php" class="d-inline flex-shrink-0 mb-0" onsubmit="return confirm('Tem certeza que deseja excluir esta categoria?');">
                    <input type="hidden" name="csrf_token" value="${escapeHtml(csrfToken)}">
                    <input type="hidden" name="id" value="${escapeHtml(catIdStr)}">
                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Excluir categoria">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </form>
            `;
            listaGerenciar.appendChild(row);
        }
    }

    document.querySelectorAll('.js-categoria-select').forEach((selectEl) => {
        selectEl.dataset.prevValue = selectEl.value || '';
        const box = document.getElementById(selectEl.dataset.quickTarget || '');
        const btnEdit = document.querySelector(`.js-quick-cat-edit[data-select-target="${selectEl.id}"]`);
        const btnDelete = document.querySelector(`.js-quick-cat-delete[data-select-target="${selectEl.id}"]`);
        if (!box) return;

        const nomeInput = box.querySelector('.js-quick-cat-nome');
        const iconeInput = box.querySelector('.js-quick-cat-icone');
        const btnSave = box.querySelector('.js-quick-cat-save');
        const btnCancel = box.querySelector('.js-quick-cat-cancel');

        const syncActionBtns = () => {
            const val = selectEl.value || '';
            const podeAcao = val !== '' && val !== '__new__' && box.classList.contains('d-none');
            if (btnEdit) btnEdit.classList.toggle('d-none', !podeAcao);
            if (btnDelete) btnDelete.classList.toggle('d-none', !podeAcao);
        };

        selectEl._syncCategoriaControls = () => {
            box.classList.add('d-none');
            delete box.dataset.editCatId;
            syncActionBtns();
        };

        const esconderBox = (restaurarAnterior = false) => {
            box.classList.add('d-none');
            delete box.dataset.editCatId;
            if (nomeInput) nomeInput.value = '';
            if (iconeInput) iconeInput.value = 'fa-solid fa-box-open';
            if (restaurarAnterior) {
                selectEl.value = selectEl.dataset.prevValue || '';
                if (typeof selectEl._adminSelectSync === 'function') {
                    selectEl._adminSelectSync();
                }
            }
            syncActionBtns();
        };

        selectEl.addEventListener('change', () => {
            if (selectEl.value === '__new__') {
                delete box.dataset.editCatId;
                box.classList.remove('d-none');
                syncActionBtns();
                if (nomeInput) {
                    nomeInput.value = '';
                    setTimeout(() => nomeInput.focus(), 50);
                }
                if (iconeInput && !iconeInput.value.trim()) {
                    iconeInput.value = 'fa-solid fa-box-open';
                }
            } else {
                selectEl.dataset.prevValue = selectEl.value || '';
                esconderBox(false);
            }
        });

        btnEdit?.addEventListener('click', () => {
            const catId = (selectEl.value || '').trim();
            if (!catId || catId === '__new__') return;
            const catNome = selectEl.options[selectEl.selectedIndex]?.textContent?.trim() || '';
            box.dataset.editCatId = catId;
            box.classList.remove('d-none');
            syncActionBtns();
            if (nomeInput) {
                nomeInput.value = catNome;
                setTimeout(() => { nomeInput.focus(); nomeInput.select(); }, 50);
            }
        });

        btnDelete?.addEventListener('click', async () => {
            const catId = (selectEl.value || '').trim();
            if (!catId || catId === '__new__') return;
            const catNome = selectEl.options[selectEl.selectedIndex]?.textContent?.trim() || 'esta categoria';
            if (!confirm(`Tem certeza que deseja excluir a categoria "${catNome}"? Os pacotes vinculados ficarão sem categoria.`)) {
                return;
            }

            const origHtml = btnDelete.innerHTML;
            btnDelete.disabled = true;
            btnDelete.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Removendo...';

            try {
                const fd = new FormData();
                fd.append('csrf_token', csrfToken);
                fd.append('ajax', '1');
                fd.append('id', catId);

                const res = await fetch('/admin/api/chaves/categoria_deletar.php', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: fd
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) {
                    throw new Error(data.erro || 'Erro ao remover categoria.');
                }

                delete categoriasMap[catId];
                document.querySelectorAll('.js-categoria-select, select[name="categoria"]').forEach((sel) => {
                    const opt = sel.querySelector(`option[value="${CSS.escape(catId)}"]`);
                    if (opt) opt.remove();
                    if (sel.value === catId) {
                        sel.value = '';
                        if (sel.dataset.prevValue !== undefined) sel.dataset.prevValue = '';
                    }
                    if (typeof sel._adminSelectSync === 'function') {
                        sel._adminSelectSync();
                    }
                });

                document.querySelector(`#lista-categorias-gerenciar [data-cat-manage-id="${CSS.escape(catId)}"]`)?.remove();
                document.querySelectorAll(`tr[data-categoria-id="${CSS.escape(catId)}"]`).forEach((tr) => {
                    tr.dataset.categoriaId = '';
                    tr.querySelector('.js-chave-categoria-badge')?.remove();
                    const editBtn = tr.querySelector('[data-categoria-id]');
                    if (editBtn) editBtn.dataset.categoriaId = '';
                });

                selectEl.dataset.prevValue = '';
                syncActionBtns();
                AdminToast.success(data.mensagem || 'Categoria removida com sucesso!');
            } catch (err) {
                AdminToast.error(err.message || 'Erro ao remover categoria.');
            } finally {
                btnDelete.disabled = false;
                btnDelete.innerHTML = origHtml;
            }
        });

        syncActionBtns();

        btnCancel?.addEventListener('click', () => esconderBox(true));

        [nomeInput, iconeInput].forEach((inp) => {
            inp?.addEventListener('keydown', (ev) => {
                if (ev.key === 'Enter') {
                    ev.preventDefault();
                    btnSave?.click();
                }
            });
        });

        btnSave?.addEventListener('click', async () => {
            const editCatId = (box.dataset.editCatId || '').trim();
            const isEditing = editCatId !== '';
            const nome = nomeInput ? nomeInput.value.trim() : '';
            const icone = (iconeInput && iconeInput.value.trim()) ? iconeInput.value.trim() : 'fa-solid fa-box-open';
            if (!nome) {
                AdminToast.warning('Informe o nome da categoria.');
                nomeInput?.focus();
                return;
            }

            const origHtml = btnSave.innerHTML;
            btnSave.disabled = true;
            btnSave.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Salvando...';

            try {
                const fd = new FormData();
                fd.append('csrf_token', csrfToken);
                fd.append('ajax', '1');
                fd.append('nome', nome);

                if (isEditing) {
                    const catAtual = categoriasMap[editCatId] || {};
                    fd.append('id', editCatId);
                    fd.append('ordem', String(catAtual.ordem ?? 0));
                    const res = await fetch('/admin/api/chaves/categoria_editar.php', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: fd,
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data || !data.success || !data.categoria) {
                        throw new Error((data && (data.erro || data.mensagem)) || 'Erro ao editar categoria.');
                    }

                    const updated = data.categoria;
                    const idStr = String(updated.id);
                    categoriasMap[idStr] = updated;
                    document.querySelectorAll('.js-categoria-select, select[name="categoria"]').forEach((sel) => {
                        const opt = sel.querySelector(`option[value="${CSS.escape(idStr)}"]`);
                        if (opt) opt.textContent = updated.nome || '';
                        if (typeof sel._adminSelectSync === 'function') sel._adminSelectSync();
                    });
                    document.querySelectorAll(`tr[data-categoria-id="${CSS.escape(idStr)}"] .js-chave-categoria-badge`).forEach((b) => {
                        b.textContent = updated.nome || '';
                    });
                    const manageInput = document.querySelector(`#lista-categorias-gerenciar [data-cat-manage-id="${CSS.escape(idStr)}"] input[name="nome"]`);
                    if (manageInput) manageInput.value = updated.nome || '';

                    esconderBox(false);
                    AdminToast.success(data.mensagem || 'Categoria atualizada com sucesso!');
                } else {
                    fd.append('icone', icone);

                    const res = await fetch('/admin/api/chaves/categoria_criar.php', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: fd,
                    });

                    let data = null;
                    try {
                        data = await res.json();
                    } catch (_) {
                        throw new Error(`Erro na resposta do servidor (HTTP ${res.status}).`);
                    }

                    if (!res.ok || !data || !data.success || !data.categoria) {
                        throw new Error((data && (data.erro || data.mensagem)) || 'Erro ao criar categoria.');
                    }

                    inserirCategoriaNosDropdowns(data.categoria, selectEl);
                    esconderBox(false);
                    AdminToast.success(data.mensagem || 'Categoria criada com sucesso!');
                }
            } catch (err) {
                AdminToast.error(err.message || 'Erro ao salvar categoria.');
            } finally {
                btnSave.disabled = false;
                btnSave.innerHTML = origHtml;
            }
        });

        const modalEl = selectEl.closest('.modal');
        modalEl?.addEventListener('hidden.bs.modal', () => {
            if (!box.classList.contains('d-none') || selectEl.value === '__new__') {
                esconderBox(true);
            }
        });
    });

    // SUBMIT: CRIAR CHAVE
    const formCriar = document.getElementById('formCriarChave');
    if (formCriar) {
        formCriar.addEventListener('submit', async function(e) {
            e.preventDefault();
            const criarCatSel = document.getElementById('criar-categoria-id');
            if (criarCatSel && criarCatSel.value === '__new__') {
                AdminToast.warning('Salve ou cancele a nova categoria antes de cadastrar o pacote.');
                document.querySelector('#criar-quick-cat-box .js-quick-cat-nome')?.focus();
                return;
            }
            const btnSubmit = document.getElementById('btn-submit-criar-chave');
            const originalHtml = btnSubmit ? btnSubmit.innerHTML : '';
            if (btnSubmit) {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Cadastrando...';
            }

            try {
                const formData = new FormData(formCriar);
                const criarPermiteMultiploChk = document.getElementById('criar-permite-multiplo');
                formData.set('permite_multiplo', (criarPermiteMultiploChk && criarPermiteMultiploChk.checked) ? '1' : '0');
                const res = await AdminApi.post('/admin/api/chaves/criar.php', formData);

                if (bsModalCriar) bsModalCriar.hide();
                formCriar.reset();
                if (criarCatSel) {
                    criarCatSel.dataset.prevValue = criarCatSel.value || '';
                    if (typeof criarCatSel._adminSelectSync === 'function') criarCatSel._adminSelectSync();
                    if (typeof criarCatSel._syncCategoriaControls === 'function') criarCatSel._syncCategoriaControls();
                }
                document.getElementById('criar-quick-cat-box')?.classList.add('d-none');
                if (criarPermiteMultiploChk) criarPermiteMultiploChk.checked = true;
                McStyleEditor.resetarCores('criar-chave');
                McStyleEditor.definirModo('criar-chave', 'colorwheel');
                McStyleEditor.atualizarPreview('criar-chave');
                document.getElementById('criar-preview-img').src = '/assets/images/logo.webp';
                document.getElementById('criar-preview-img').style.opacity = '0.35';
                const criarImgNameEl = document.getElementById('criar-imagem-upload-name');
                if (criarImgNameEl) criarImgNameEl.textContent = 'Nenhum arquivo selecionado';

                if (res.chave) {
                    const isAtivo = Boolean(Number(res.chave.ativo));
                    const tbody = isAtivo ? document.getElementById('lista-chaves-ativas') : document.getElementById('lista-chaves-inativas');
                    const emptyRow = isAtivo ? document.getElementById('linha-sem-chaves-ativas') : document.getElementById('linha-sem-chaves-inativas');
                    if (emptyRow) emptyRow.remove();

                    const novaLinha = criarElementoLinhaChave(res.chave);
                    if (tbody) tbody.prepend(novaLinha);
                    novaLinha.classList.add('table-row-highlight');
                    setTimeout(() => novaLinha.classList.remove('table-row-highlight'), 1000);
                }

                atualizarContadoresChaves();
                AdminToast.success(res.mensagem || 'Pacote cadastrado com sucesso!');
            } catch (err) {
                AdminToast.error(err.message || 'Erro ao cadastrar pacote.');
            } finally {
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = originalHtml;
                }
            }
        });
    }

    // SUBMIT: EDITAR CHAVE
    const formEditar = document.getElementById('formEditarChave');
    if (formEditar) {
        formEditar.addEventListener('submit', async function(e) {
            e.preventDefault();
            const editCatSel = document.getElementById('edit-categoria-id');
            if (editCatSel && editCatSel.value === '__new__') {
                AdminToast.warning('Salve ou cancele a nova categoria antes de salvar o pacote.');
                document.querySelector('#edit-quick-cat-box .js-quick-cat-nome')?.focus();
                return;
            }
            const btnSubmit = document.getElementById('btn-submit-editar-chave');
            const originalHtml = btnSubmit ? btnSubmit.innerHTML : '';
            if (btnSubmit) {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Salvando...';
            }

            try {
                const formData = new FormData(formEditar);
                const editarPermiteMultiploChk = document.getElementById('editar-permite-multiplo');
                formData.set('permite_multiplo', (editarPermiteMultiploChk && editarPermiteMultiploChk.checked) ? '1' : '0');
                const res = await AdminApi.post('/admin/api/chaves/editar.php', formData);

                if (bsModalEditar) bsModalEditar.hide();

                if (res.chave) {
                    const c = res.chave;
                    let tr = document.getElementById(`chave-row-${c.id}`);
                    const isAtivo = Boolean(Number(c.ativo));
                    const destinoTbody = isAtivo ? document.getElementById('lista-chaves-ativas') : document.getElementById('lista-chaves-inativas');

                    if (tr) {
                        const novaLinha = criarElementoLinhaChave(c);
                        tr.replaceWith(novaLinha);
                        tr = novaLinha;
                        tr.dataset.versaoHash = c._versao_hash || '';

                        if (tr.parentElement !== destinoTbody && destinoTbody) {
                            const emptyRow = isAtivo ? document.getElementById('linha-sem-chaves-ativas') : document.getElementById('linha-sem-chaves-inativas');
                            if (emptyRow) emptyRow.remove();
                            destinoTbody.prepend(tr);
                        }

                        tr.classList.add('table-row-highlight');
                        setTimeout(() => tr.classList.remove('table-row-highlight'), 1000);
                    }
                }

                atualizarContadoresChaves();
                AdminToast.success(res.mensagem || 'Pacote atualizado com sucesso!');
            } catch (err) {
                AdminToast.error(err.message || 'Erro ao atualizar pacote.');
            } finally {
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = originalHtml;
                }
            }
        });
    }

    AdminUtils.initDeepLinkModal({
        createModal: bsModalCriar,
        rowPrefix: 'chave-row-',
        onEdit: abrirModalEditarChave,
    });
});
</script>

<style>
.quick-cat-box {
    background: var(--admin-bg, #f8fafc);
    border: 1px solid var(--admin-border, #e2e8f0);
    border-radius: 8px;
    padding: 0.45rem 0.55rem;
    color: var(--text-main, #0f172a);
}

.quick-cat-box .form-control {
    background: var(--admin-surface, #ffffff);
    border-color: var(--admin-border, #cbd5e1);
    color: var(--text-main, #0f172a);
    min-width: 0;
}

.quick-cat-box .form-control::placeholder {
    color: var(--text-muted, #64748b);
    opacity: 0.85;
}

[data-theme="dark"] .quick-cat-box {
    background: #0b1120;
    border-color: rgba(255, 255, 255, 0.12);
    color: var(--text-main, #f8fafc);
}

[data-theme="dark"] .quick-cat-box .form-control {
    background: #111827;
    border-color: rgba(255, 255, 255, 0.14);
    color: #f8fafc;
}

[data-theme="dark"] .quick-cat-box .btn-outline-secondary {
    color: #cbd5e1;
    border-color: rgba(255, 255, 255, 0.2);
}

[data-theme="dark"] .quick-cat-box .btn-outline-secondary:hover {
    background: rgba(255, 255, 255, 0.08);
    color: #ffffff;
}
</style>

<?php require_once __DIR__ . "/../includes/admin_footer.php"; ?>
