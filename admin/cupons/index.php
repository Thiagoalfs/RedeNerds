<?php
$paginaAtiva = 'cupons';
$tituloPagina = 'Cupons';
require_once __DIR__ . "/../includes/admin_header.php";
require_once __DIR__ . "/../includes/servidores_admin.php";

$servidoresData = carregarServidoresAdmin($pdo);
$servidores = $servidoresData['lista'];
$servidoresMap = $servidoresData['mapa'];

$cupons = [];
$cuponsAtivos = [];
$cuponsInativos = [];

function statusDoCupom(array $cupom, array $servidoresMap): array {
    $now = time();
    $expiraEm = strtotime($cupom['expira_em']);
    $isExpirado = ($expiraEm && $expiraEm < $now);
    $sId = (int)($cupom['servidor_id'] ?? 0);
    $srvObj = ($sId > 0 && isset($servidoresMap[$sId])) ? $servidoresMap[$sId] : null;
    $srvEnabled = $srvObj ? (int)($srvObj['enabled'] ?? 1) : 1;

    if ($isExpirado) {
        return [
            'label' => 'Expirado',
            'badge' => 'badge-status expirado',
            'ativo_real' => false,
            'motivo' => 'expirado'
        ];
    }

    if (!$cupom['ativo'] && $sId > 0 && $srvEnabled === 0) {
        return [
            'label' => 'Inativo',
            'badge' => 'badge-status inativo',
            'ativo_real' => false,
            'motivo' => 'ambos_inativos',
            'extra_label' => 'Servidor Oculto'
        ];
    }

    if (!$cupom['ativo']) {
        return [
            'label' => 'Inativo',
            'badge' => 'badge-status inativo',
            'ativo_real' => false,
            'motivo' => 'inativo'
        ];
    }

    if ($sId > 0 && $srvEnabled === 0) {
        return [
            'label' => 'Servidor Oculto',
            'badge' => 'badge-status pendente',
            'ativo_real' => false,
            'motivo' => 'servidor_oculto'
        ];
    }

    return [
        'label' => 'Ativo',
        'badge' => 'badge-status ativo',
        'ativo_real' => true,
        'motivo' => 'ativo'
    ];
}

try {
    $stmt = $pdo->query("SELECT * FROM cupons ORDER BY criado_em DESC");
    $cupons = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($cupons as $c) {
        $c['_versao_hash'] = gerarHashRegistro($c);
        $st = statusDoCupom($c, $servidoresMap);
        $c['_status_info'] = $st;

        if ($st['ativo_real']) {
            $cuponsAtivos[] = $c;
        } else {
            $cuponsInativos[] = $c;
        }
    }
} catch (PDOException $e) {
    error_log("Erro ao buscar lista de cupons: " . $e->getMessage());
    $cupons = [];
    $cuponsAtivos = [];
    $cuponsInativos = [];
}

function renderLinhaCupom(array $c, array $servidoresMap): string {
    $st = $c['_status_info'] ?? statusDoCupom($c, $servidoresMap);
    $sId = (int)($c['servidor_id'] ?? 0);
    $srv = ($sId > 0 && isset($servidoresMap[$sId])) ? $servidoresMap[$sId] : null;

    $expiraFormatada = date('d/m/Y H:i', strtotime($c['expira_em']));
    $expiraInput = date('Y-m-d\TH:i', strtotime($c['expira_em']));
    $criadoFormatada = date('d/m/Y H:i', strtotime($c['criado_em']));
    $isAtivo = !empty($c['ativo']) ? 1 : 0;

    $html = '<tr id="cupom-row-' . (int)$c['id'] . '" '
          . 'data-id="' . (int)$c['id'] . '" '
          . 'data-versao-hash="' . htmlspecialchars($c['_versao_hash'] ?? gerarHashRegistro($c, ['_status_info']), ENT_QUOTES, 'UTF-8') . '" '
          . 'data-codigo="' . htmlspecialchars($c['codigo'], ENT_QUOTES, 'UTF-8') . '" '
          . 'data-porcentagem="' . (float)$c['porcentagem_desconto'] . '" '
          . 'data-servidor-id="' . $sId . '" '
          . 'data-expira-em="' . $expiraInput . '" '
          . 'data-ativo="' . $isAtivo . '" '
          . 'data-usos="' . (int)$c['usos_total'] . '" '
          . 'data-criado-em="' . $criadoFormatada . '">';

    $html .= '<td>';
    $html .= '<span class="badge bg-light text-dark border font-monospace fs-6 px-2 py-1 js-cupom-codigo">';
    $html .= '<i class="fa-solid fa-tag text-primary me-1"></i>' . htmlspecialchars($c['codigo'], ENT_QUOTES, 'UTF-8');
    $html .= '</span></td>';

    $html .= '<td><strong class="text-success fw-bold js-cupom-desconto">' . number_format((float)$c['porcentagem_desconto'], 1, ',', '.') . '% OFF</strong></td>';

    $html .= '<td class="js-cupom-servidor">' . adminServerBadge($srv) . '</td>';

    $html .= '<td class="js-cupom-validade"><i class="fa-regular fa-clock text-muted me-1"></i>' . $expiraFormatada . '</td>';

    $statusVariant = trim(str_replace('badge-status', '', $st['badge']));
    $statusIcon = ($st['motivo'] === 'servidor_oculto') ? 'fa-solid fa-triangle-exclamation' : null;

    $html .= '<td class="js-cupom-status">';
    $html .= adminStatusBadge($statusVariant, $st['label'], $statusIcon);
    if (!empty($st['extra_label'])) {
        $html .= adminStatusBadge('pendente', $st['extra_label'], 'fa-solid fa-triangle-exclamation', 'Servidor vinculado também está desativado', 'ms-1');
    }
    $html .= '</td>';

    $html .= '<td><span class="badge bg-light text-dark border font-monospace js-cupom-usos">' . pluralizar((int)$c['usos_total'], 'compra', 'compras') . '</span></td>';
    $html .= '<td class="text-muted small">' . $criadoFormatada . '</td>';

    $html .= '<td class="text-end text-nowrap">';
    $html .= adminActionButtons([
        [
            'type' => 'edit',
            'class' => 'btn-abrir-editar-cupom',
            'title' => 'Editar Cupom',
        ],
        [
            'type' => 'toggle',
            'active' => (bool)$isAtivo,
            'url' => '/admin/api/cupons/toggle.php',
            'id' => (int)$c['id'],
            'title_active' => 'Desativar cupom',
            'title_inactive' => 'Ativar cupom',
        ],
        [
            'type' => 'delete',
            'url' => '/admin/api/cupons/deletar.php',
            'id' => (int)$c['id'],
            'name' => $c['codigo'],
            'confirm' => 'Deletar o cupom ' . $c['codigo'] . '? Essa ação não pode ser desfeita.',
            'title' => 'Deletar',
        ],
    ]);
    $html .= '</td>';
    $html .= '</tr>';

    return $html;
}
?>

<?php
$subtitleHtml = '<span data-item-counter>' . adminEsc(pluralizar(count($cupons), 'cupom', 'cupons')) . '</span> ' . (count($cupons) === 1 ? 'cadastrado' : 'cadastrados')
    . '<span class="mx-1">•</span>'
    . '<span class="text-success fw-medium" data-item-counter-ativos-summary>' . adminEsc(pluralizar(count($cuponsAtivos), 'ativo', 'ativos')) . '</span>'
    . '<span class="mx-1">•</span>'
    . '<span class="text-muted fw-medium" data-item-counter-inativos-summary>' . adminEsc(pluralizar(count($cuponsInativos), 'inativo', 'inativos')) . '</span>';

adminPageHeader('Cupons de Desconto', $subtitleHtml, [
    [
        'label' => 'Novo cupom',
        'icon' => 'fa-solid fa-plus',
        'variant' => 'primary',
        'attrs' => [
            'data-bs-toggle' => 'modal',
            'data-bs-target' => '#modalCriarCupom',
        ],
    ],
]);

adminFlashAlerts();

$colunasCuponsBase = [
    ['label' => 'Código do Cupom', 'style' => 'width: 170px;'],
    ['label' => 'Desconto', 'style' => 'width: 130px;'],
    ['label' => 'Servidor', 'style' => 'width: 180px;'],
    ['label' => 'Validade', 'style' => 'width: 180px;'],
    ['label' => 'Status', 'style' => 'width: 110px;'],
    ['label' => 'Usos', 'style' => 'width: 90px;'],
    ['label' => 'Criado em', 'style' => 'width: 140px;'],
    ['label' => 'Ações', 'class' => 'text-end', 'style' => 'width: 140px;'],
];

// TABELA 1: CUPONS ATIVOS
adminTableCardStart([
    'card_class' => 'admin-card mb-4',
    'header_title' => 'Cupons Ativos',
    'header_right_html' => '<span class="text-muted small fw-medium" data-item-counter-ativos>' . adminEsc(pluralizar(count($cuponsAtivos), 'cupom', 'cupons')) . '</span>',
    'table_id' => 'tabela-cupons-ativos',
    'tbody_id' => 'lista-cupons-ativos',
    'columns' => $colunasCuponsBase,
]);

if (empty($cuponsAtivos)) {
    adminEmptyRow(
        8,
        'Nenhum cupom ativo',
        'Crie um cupom para oferecer descontos aos jogadores.',
        'fa-solid fa-ticket',
        'linha-sem-cupons-ativos',
        adminButton([
            'label' => 'Criar Cupom',
            'icon' => 'fa-solid fa-plus',
            'variant' => 'primary',
            'class' => 'mt-2',
            'attrs' => [
                'data-bs-toggle' => 'modal',
                'data-bs-target' => '#modalCriarCupom',
            ],
        ])
    );
} else {
    foreach ($cuponsAtivos as $c) {
        echo renderLinhaCupom($c, $servidoresMap);
    }
}

adminTableCardEnd();

// TABELA 2: CUPONS INATIVOS
$colunasCuponsInativos = $colunasCuponsBase;
$colunasCuponsInativos[4]['style'] = 'width: 160px;';

adminTableCardStart([
    'card_class' => 'admin-card',
    'header_title' => 'Cupons Inativos ou Expirados',
    'header_right_html' => '<span class="text-muted small fw-medium" data-item-counter-inativos>' . adminEsc(pluralizar(count($cuponsInativos), 'cupom', 'cupons')) . '</span>',
    'table_id' => 'tabela-cupons-inativos',
    'tbody_id' => 'lista-cupons-inativos',
    'columns' => $colunasCuponsInativos,
]);

if (empty($cuponsInativos)) {
    adminEmptyRow(
        8,
        'Nenhum cupom inativo',
        'Todos os cupons cadastrados estão válidos e ativos.',
        'fa-regular fa-folder-open',
        'linha-sem-cupons-inativos'
    );
} else {
    foreach ($cuponsInativos as $c) {
        echo renderLinhaCupom($c, $servidoresMap);
    }
}

adminTableCardEnd();
?>

<!-- MODAL: CRIAR CUPOM -->
<div class="modal fade admin-modal-minimal" id="modalCriarCupom" tabindex="-1" aria-labelledby="modalCriarCupomLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="formCriarCupom">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modalCriarCupomLabel">Criar Cupom de Desconto</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-2">
                        <label for="criar-codigo" class="form-label fw-bold">Código do Cupom <span class="text-danger">*</span></label>
                        <input type="text" class="form-control font-monospace text-uppercase" id="criar-codigo" name="codigo" placeholder="Ex: PROMO10, NERD2026" required maxlength="50">
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-12 col-sm-6">
                            <label for="criar-porcentagem" class="form-label fw-bold">Desconto (%) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" step="0.1" min="0.1" max="100" class="form-control font-monospace" id="criar-porcentagem" name="porcentagem" value="10" required>
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="criar-servidor-id" class="form-label fw-bold">Servidor Aplicável</label>
                            <select class="form-select" id="criar-servidor-id" name="servidor_id">
                                <option value="0">Todos os Servidores</option>
                                <?php foreach ($servidores as $srv): ?>
                                    <option value="<?php echo (int)$srv['id']; ?>">
                                        <?php echo htmlspecialchars($srv['nome'] ?? $srv['servername'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label for="criar-expira-em" class="form-label fw-bold">Data e Hora de Expiração <span class="text-danger">*</span></label>
                        <input type="datetime-local" class="form-control" id="criar-expira-em" name="expira_em" value="<?php echo date('Y-m-d\TH:i', strtotime('+30 days')); ?>" required>
                    </div>

                    <div class="pt-2 border-top">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="criar-ativo" name="ativo" value="1" checked>
                            <label class="form-check-label fw-bold" for="criar-ativo">Cupom Ativo (Pronto para uso)</label>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btn-submit-criar-cupom">
                        <i class="fa-solid fa-check me-1"></i> Criar Cupom
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: EDITAR CUPOM -->
<div class="modal fade admin-modal-minimal" id="modalEditarCupom" tabindex="-1" aria-labelledby="modalEditarCupomLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="formEditarCupom">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="id" id="edit-id" value="">
                <input type="hidden" name="_versao_hash" id="edit-versao-hash" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modalEditarCupomLabel">
                        Editar Cupom: <span id="modalEditarCupomCodigoHeader" class="text-primary font-monospace"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-2">
                        <label for="edit-codigo" class="form-label fw-bold">Código do Cupom <span class="text-danger">*</span></label>
                        <input type="text" class="form-control font-monospace text-uppercase" id="edit-codigo" name="codigo" required maxlength="50">
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-12 col-sm-6">
                            <label for="edit-porcentagem" class="form-label fw-bold">Desconto (%) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" step="0.1" min="0.1" max="100" class="form-control font-monospace" id="edit-porcentagem" name="porcentagem" required>
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="edit-servidor-id" class="form-label fw-bold">Servidor Aplicável</label>
                            <select class="form-select" id="edit-servidor-id" name="servidor_id">
                                <option value="0">Todos os Servidores</option>
                                <?php foreach ($servidores as $srv): ?>
                                    <option value="<?php echo (int)$srv['id']; ?>">
                                        <?php echo htmlspecialchars($srv['nome'] ?? $srv['servername'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label for="edit-expira-em" class="form-label fw-bold">Data e Hora de Expiração <span class="text-danger">*</span></label>
                        <input type="datetime-local" class="form-control" id="edit-expira-em" name="expira_em" required>
                    </div>

                    <div class="pt-2 border-top">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="edit-ativo" name="ativo" value="1">
                            <label class="form-check-label fw-bold" for="edit-ativo">Cupom Ativo</label>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btn-submit-editar-cupom">
                        <i class="fa-solid fa-check me-1"></i> Salvar Alterações
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const servidoresMap = <?php echo json_encode($servidoresMap, JSON_UNESCAPED_UNICODE); ?>;

    const modalCriarEl = document.getElementById('modalCriarCupom');
    const modalEditarEl = document.getElementById('modalEditarCupom');
    const bsModalCriar = modalCriarEl ? bootstrap.Modal.getOrCreateInstance(modalCriarEl) : null;
    const bsModalEditar = modalEditarEl ? bootstrap.Modal.getOrCreateInstance(modalEditarEl) : null;

    function atualizarContadoresCupons() {
        AdminUtils.atualizarContadores({
            activeSelector: '#lista-cupons-ativos tr[data-id]',
            inactiveSelector: '#lista-cupons-inativos tr[data-id]',
            singular: 'cupom',
            plural: 'cupons',
        });
    }

    function abrirModalEditarCupom(row) {
        if (!row || !modalEditarEl) return;
        const d = row.dataset;

        document.getElementById('edit-id').value = d.id || '';
        document.getElementById('edit-versao-hash').value = d.versaoHash || '';
        document.getElementById('edit-codigo').value = d.codigo || '';
        document.getElementById('modalEditarCupomCodigoHeader').textContent = d.codigo || '';
        document.getElementById('edit-porcentagem').value = d.porcentagem || '';
        document.getElementById('edit-servidor-id').value = d.servidorId || '0';
        document.getElementById('edit-expira-em').value = d.expiraEm || '';
        document.getElementById('edit-ativo').checked = (d.ativo === '1' || d.ativo === 1);

        if (bsModalEditar) bsModalEditar.show();
    }

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-abrir-editar-cupom');
        if (!btn) return;
        const row = btn.closest('tr');
        if (row) abrirModalEditarCupom(row);
    });

    function criarElementoLinhaCupom(c) {
        const tr = document.createElement('tr');
        tr.id = `cupom-row-${c.id}`;
        tr.dataset.id = c.id;
        tr.dataset.versaoHash = c._versao_hash || '';
        tr.dataset.codigo = c.codigo || '';
        tr.dataset.porcentagem = c.porcentagem_desconto || '0';
        tr.dataset.servidorId = c.servidor_id || '0';
        tr.dataset.expiraEm = (c.expira_em || '').replace(' ', 'T').substring(0, 16);
        tr.dataset.ativo = c.ativo ? '1' : '0';
        tr.dataset.usos = c.usos_total || '0';
        tr.dataset.criadoEm = formatarDataBR(c.criado_em);

        const sId = parseInt(c.servidor_id) || 0;
        const srv = (sId > 0 && servidoresMap[sId]) ? servidoresMap[sId] : null;
        const corSrv = (srv && srv.themecolor) ? srv.themecolor : '#6366f1';
        const srvBadge = srv 
            ? `<span class="badge" style="background-color: ${escapeHtml(corSrv)}; color: #fff; text-shadow: 0 1px 2px rgba(0,0,0,0.3);"><i class="fa-solid fa-server me-1"></i>${escapeHtml(srv.servername)}</span>`
            : `<span class="badge bg-secondary-subtle text-body border"><i class="fa-solid fa-globe me-1 text-primary"></i> Todos os Servidores</span>`;

        const isAtivo = Boolean(Number(c.ativo));
        const statusBadge = isAtivo 
            ? `<span class="badge-status ativo">Ativo</span>`
            : `<span class="badge-status inativo">Inativo</span>`;

        const descFormatada = Number(c.porcentagem_desconto || 0).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
        const validadeFormatada = formatarDataBR(c.expira_em);

        tr.innerHTML = `
            <td>
                <span class="badge bg-light text-dark border font-monospace fs-6 px-2 py-1 js-cupom-codigo">
                    <i class="fa-solid fa-tag text-primary me-1"></i>${escapeHtml(c.codigo)}
                </span>
            </td>
            <td><strong class="text-success fw-bold js-cupom-desconto">${descFormatada}% OFF</strong></td>
            <td class="js-cupom-servidor">${srvBadge}</td>
            <td class="js-cupom-validade"><i class="fa-regular fa-clock text-muted me-1"></i>${validadeFormatada}</td>
            <td class="js-cupom-status">${statusBadge}</td>
            <td><span class="badge bg-light text-dark border font-monospace js-cupom-usos">${c.usos_total || 0} compras</span></td>
            <td class="text-muted small">${tr.dataset.criadoEm}</td>
            <td class="text-end text-nowrap">
                ${adminRenderActionDropdown([
                    {
                        type: 'edit',
                        class: 'btn-abrir-editar-cupom',
                        title: 'Editar Cupom',
                    },
                    {
                        type: 'toggle',
                        active: isAtivo,
                        url: '/admin/api/cupons/toggle.php',
                        id: c.id,
                        title_active: 'Desativar cupom',
                        title_inactive: 'Ativar cupom',
                    },
                    {
                        type: 'delete',
                        url: '/admin/api/cupons/deletar.php',
                        id: c.id,
                        name: c.codigo || '',
                        confirm: `Deletar o cupom ${c.codigo || ''}? Essa ação não pode ser desfeita.`,
                        title: 'Deletar',
                    },
                ])}
            </td>
        `;
        return tr;
    }

    // SUBMIT: CRIAR CUPOM
    const formCriar = document.getElementById('formCriarCupom');
    if (formCriar) {
        formCriar.addEventListener('submit', async function(e) {
            e.preventDefault();
            const btnSubmit = document.getElementById('btn-submit-criar-cupom');
            const originalHtml = btnSubmit ? btnSubmit.innerHTML : '';
            if (btnSubmit) {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Criando...';
            }

            try {
                const formData = new FormData(formCriar);
                const res = await AdminApi.post('/admin/api/cupons/criar.php', formData);

                if (bsModalCriar) bsModalCriar.hide();
                formCriar.reset();

                if (res.cupom) {
                    const isAtivo = Boolean(Number(res.cupom.ativo));
                    const tbody = isAtivo ? document.getElementById('lista-cupons-ativos') : document.getElementById('lista-cupons-inativos');
                    const emptyRow = isAtivo ? document.getElementById('linha-sem-cupons-ativos') : document.getElementById('linha-sem-cupons-inativos');
                    if (emptyRow) emptyRow.remove();

                    const novaLinha = criarElementoLinhaCupom(res.cupom);
                    if (tbody) tbody.prepend(novaLinha);
                    novaLinha.classList.add('table-row-highlight');
                    setTimeout(() => novaLinha.classList.remove('table-row-highlight'), 1000);
                }

                atualizarContadoresCupons();
                AdminToast.success(res.mensagem || 'Cupom criado com sucesso!');
            } catch (err) {
                AdminToast.error(err.message || 'Erro ao criar cupom.');
            } finally {
                if (btnSubmit) {
                    btnSubmit.disabled = false;
                    btnSubmit.innerHTML = originalHtml;
                }
            }
        });
    }

    // SUBMIT: EDITAR CUPOM
    const formEditar = document.getElementById('formEditarCupom');
    if (formEditar) {
        formEditar.addEventListener('submit', async function(e) {
            e.preventDefault();
            const btnSubmit = document.getElementById('btn-submit-editar-cupom');
            const originalHtml = btnSubmit ? btnSubmit.innerHTML : '';
            if (btnSubmit) {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Salvando...';
            }

            try {
                const formData = new FormData(formEditar);
                const res = await AdminApi.post('/admin/api/cupons/editar.php', formData);

                if (bsModalEditar) bsModalEditar.hide();

                if (res.cupom) {
                    const c = res.cupom;
                    let tr = document.getElementById(`cupom-row-${c.id}`);
                    const isAtivo = Boolean(Number(c.ativo));
                    const destinoTbody = isAtivo ? document.getElementById('lista-cupons-ativos') : document.getElementById('lista-cupons-inativos');

                    if (tr) {
                        const novaLinha = criarElementoLinhaCupom(c);
                        tr.replaceWith(novaLinha);
                        tr = novaLinha;
                        tr.dataset.versaoHash = c._versao_hash || '';

                        // Se a linha estava na outra tabela, move para a tabela correta
                        if (tr.parentElement !== destinoTbody && destinoTbody) {
                            const emptyRow = isAtivo ? document.getElementById('linha-sem-cupons-ativos') : document.getElementById('linha-sem-cupons-inativos');
                            if (emptyRow) emptyRow.remove();
                            destinoTbody.prepend(tr);
                        }

                        tr.classList.add('table-row-highlight');
                        setTimeout(() => tr.classList.remove('table-row-highlight'), 1000);
                    }
                }

                atualizarContadoresCupons();
                AdminToast.success(res.mensagem || 'Cupom atualizado com sucesso!');
            } catch (err) {
                AdminToast.error(err.message || 'Erro ao atualizar cupom.');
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
        rowPrefix: 'cupom-row-',
        onEdit: abrirModalEditarCupom,
    });
});
</script>

<?php require_once __DIR__ . "/../includes/admin_footer.php"; ?>