<?php
declare(strict_types=1);

/**
 * admin_components_test.php
 * Testes unitários da biblioteca de componentes reutilizáveis do Painel Admin.
 */

require_once __DIR__ . '/../admin/components/ui.php';

echo "==> Executando testes dos componentes do Painel Admin...\n";

// 1. adminEsc e adminBuildAttrs
assert(adminEsc('<script>alert("xss")</script>') === '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;');
assert(adminEsc("O'Reilly & Co") === 'O&#039;Reilly &amp; Co');

$attrs = adminBuildAttrs([
    'id' => 'btn-1',
    'disabled' => true,
    'hidden' => false,
    'data-null' => null,
    'data-label' => 'VIP "Ouro" <1>',
    'bad" onclick="alert(1)' => 'x',
]);
assert(str_contains($attrs, 'id="btn-1"'), 'Deve renderizar id');
assert(str_contains($attrs, ' disabled'), 'Boolean true deve renderizar atributo sem valor');
assert(!str_contains($attrs, 'hidden'), 'Boolean false deve ser ignorado');
assert(!str_contains($attrs, 'data-null'), 'Valor null deve ser ignorado');
assert(str_contains($attrs, 'data-label="VIP &quot;Ouro&quot; &lt;1&gt;"'), 'Valor deve ser escapado');
assert(!str_contains($attrs, ' onclick='), 'Chave maliciosa não pode injetar atributo onclick');
assert(adminBuildAttrs([]) === '', 'Array vazio deve retornar string vazia');
echo "  [PASS] adminEsc() e adminBuildAttrs() validados.\n";

// 2. adminButton
$btn = adminButton([
    'label' => 'Novo <VIP>',
    'icon' => 'fa-solid fa-plus',
    'variant' => 'success',
    'attrs' => ['data-bs-toggle' => 'modal', 'data-bs-target' => '#modalCriar'],
]);
assert(str_contains($btn, '<button type="button" class="btn btn-sm btn-success"'), 'Botão default sm e variant');
assert(str_contains($btn, 'fa-solid fa-plus me-1'), 'Ícone com label recebe me-1');
assert(str_contains($btn, 'Novo &lt;VIP&gt;'), 'Label deve ser escapado');
assert(str_contains($btn, 'data-bs-toggle="modal"'), 'Attrs extras aplicados');

$btnMe = adminButton([
    'label' => 'Voltar',
    'icon' => 'fa-solid fa-arrow-left me-2',
]);
assert(str_contains($btnMe, 'fa-solid fa-arrow-left me-2') && !str_contains($btnMe, 'me-2 me-1'), 'Não deve duplicar me- quando já existe');

$btnHomeIcon = adminButton([
    'label' => 'Início',
    'icon' => 'fa-solid fa-home-user',
]);
assert(str_contains($btnHomeIcon, 'fa-solid fa-home-user me-1'), 'Substring "me-" dentro de nome de ícone não deve suprimir me-1');

$linkBtn = adminButton([
    'label' => 'Ver Loja',
    'icon' => 'fa-solid fa-arrow-up-right-from-square',
    'variant' => 'outline-secondary',
    'size' => '',
    'href' => '/loja/?q="teste"',
    'title' => 'Abrir "Loja"',
    'attrs' => ['target' => '_blank'],
]);
assert(str_starts_with($linkBtn, '<a href="/loja/?q=&quot;teste&quot;"'), 'href deve renderizar <a> escapado');
assert(str_contains($linkBtn, 'class="btn btn-outline-secondary"'), 'size vazio não deve gerar btn-');
assert(str_contains($linkBtn, 'title="Abrir &quot;Loja&quot;"'), 'title escapado');
assert(str_contains($linkBtn, 'target="_blank"'), 'attrs aplicados em <a>');
echo "  [PASS] adminButton() validado.\n";

// 3. adminActionButtons (dropdown 3 bolinhas)
assert(adminActionButtons([]) === '', 'Array vazio deve retornar string vazia');
assert(adminActionButtons(['', '   ']) === '', 'Apenas strings vazias devem retornar string vazia');

$actionsHtml = adminActionButtons([
    [
        'type' => 'edit',
        'class' => 'btn-abrir-editar-vip',
        'title' => 'Editar "VIP"',
        'attrs' => ['data-id' => 10],
    ],
    [
        'type' => 'toggle',
        'url' => '/admin/api/vips/toggle.php',
        'id' => 10,
        'active' => true,
        'title_active' => 'Desativar da loja',
        'title_inactive' => 'Ativar na loja',
    ],
    [
        'type' => 'toggle',
        'url' => '/admin/api/vips/toggle.php',
        'id' => 11,
        'active' => false,
        'label_active' => 'Ocultar <VIP>',
        'label_inactive' => 'Ativar "VIP"',
        'title_active' => 'Desativar',
        'title_inactive' => 'Ativar',
    ],
    [
        'type' => 'delete',
        'url' => '/admin/api/vips/deletar.php',
        'id' => 10,
        'name' => 'VIP <Ouro>',
        'confirm' => 'Excluir "VIP <Ouro>"?',
        'title' => 'Deletar',
    ],
    ['label' => 'Logs <XSS>', 'variant' => 'info', 'href' => '/admin/logs/?id=10'],
    ['label' => 'Revogar', 'variant' => 'outline-danger', 'icon' => 'fa-solid fa-ban'],
    '<span class="custom-action">OK</span>',
]);
assert(str_contains($actionsHtml, '<div class="dropdown admin-row-actions">'), 'Wrapper dropdown');
assert(str_contains($actionsHtml, 'class="admin-row-actions-trigger"'), 'Trigger 3 bolinhas');
assert(str_contains($actionsHtml, 'data-bs-toggle="dropdown"'), 'Data attribute Bootstrap dropdown');
assert(str_contains($actionsHtml, 'data-bs-auto-close="true"'), 'Auto close configurado');
assert(str_contains($actionsHtml, 'fa-solid fa-ellipsis'), 'Ícone 3 bolinhas');
assert(str_contains($actionsHtml, '<ul class="dropdown-menu dropdown-menu-end admin-row-actions-menu">'), 'Menu dropdown');
assert(str_contains($actionsHtml, 'class="dropdown-item btn-abrir-editar-vip"'), 'Ação edit com dropdown-item e classe customizada');
assert(str_contains($actionsHtml, '<i class="fa-solid fa-pen-to-square"></i><span>Editar</span>'), 'Ícone e label padrão edit');
assert(str_contains($actionsHtml, 'title="Editar &quot;VIP&quot;"'), 'Title edit escapado');
assert(str_contains($actionsHtml, 'data-action="async-toggle"'), 'Ação toggle');
assert(str_contains($actionsHtml, 'data-estado-atual="1"'), 'Estado atual ativo');
assert(str_contains($actionsHtml, 'data-label-active="Desativar da loja"'), 'Label active toggle');
assert(str_contains($actionsHtml, 'data-label-inactive="Ativar na loja"'), 'Label inactive toggle');
assert(str_contains($actionsHtml, '<i class="fa-solid fa-eye"></i><span>Desativar da loja</span>'), 'Ícone e label ativo toggle');
assert(str_contains($actionsHtml, 'data-estado-atual="0"'), 'Estado atual inativo');
assert(str_contains($actionsHtml, 'data-label-active="Ocultar &lt;VIP&gt;"'), 'Label active XSS escapado');
assert(str_contains($actionsHtml, 'data-label-inactive="Ativar &quot;VIP&quot;"'), 'Label inactive XSS escapado');
assert(str_contains($actionsHtml, '<i class="fa-solid fa-eye-slash"></i><span>Ativar &quot;VIP&quot;</span>'), 'Ícone e label inativo toggle escapado');
assert(str_contains($actionsHtml, '<li><hr class="dropdown-divider"></li><li><button type="button" class="dropdown-item text-danger" data-action="async-delete"'), 'Divider antes do item delete');
assert(str_contains($actionsHtml, 'data-name="VIP &lt;Ouro&gt;"'), 'data-name escapado');
assert(str_contains($actionsHtml, 'data-confirm="Excluir &quot;VIP &lt;Ouro&gt;&quot;?"'), 'data-confirm escapado');
assert(str_contains($actionsHtml, '<i class="fa-solid fa-trash"></i><span>Excluir</span>'), 'Ícone e label padrão delete');
assert(str_contains($actionsHtml, '<a class="dropdown-item" href="/admin/logs/?id=10"><span>Logs &lt;XSS&gt;</span></a>'), 'Ação genérica com href e label escapado');
assert(str_contains($actionsHtml, 'class="dropdown-item text-danger"'), 'Variante outline-danger adiciona text-danger');
assert(str_contains($actionsHtml, '<i class="fa-solid fa-ban"></i><span>Revogar</span>'), 'Ícone e label de ação genérica');
assert(str_contains($actionsHtml, '<li><div class="dropdown-item-text small text-muted"><span class="custom-action">OK</span></div></li>'), 'String HTML preservada em dropdown-item-text');

$onlyDeleteHtml = adminActionButtons([
    ['type' => 'delete', 'url' => '/del.php', 'id' => 1, 'label' => 'Remover'],
]);
assert(!str_contains($onlyDeleteHtml, 'dropdown-divider'), 'Delete como primeiro item não deve gerar divider');
assert(str_contains($onlyDeleteHtml, '<span>Remover</span>'), 'Delete aceita label customizada');
echo "  [PASS] adminActionButtons() validado.\n";

// 4. adminStatusBadge e adminServerBadge
$stBadge = adminStatusBadge('pendente', 'Servidor <Oculto>', 'fa-solid fa-triangle-exclamation', 'Aviso "importante"', 'ms-1');
assert(str_contains($stBadge, 'class="badge-status pendente ms-1"'), 'Classes de status');
assert(str_contains($stBadge, 'title="Aviso &quot;importante&quot;"'), 'Title escapado');
assert(str_contains($stBadge, '<i class="fa-solid fa-triangle-exclamation"></i> Servidor &lt;Oculto&gt;'), 'Ícone e label escapado');

$srvBadge = adminServerBadge(['servername' => 'Survival <1>', 'themecolor' => '#10B981']);
assert(str_contains($srvBadge, 'background-color: #10B981;'), 'Cor do servidor aplicada');
assert(str_contains($srvBadge, 'Survival &lt;1&gt;'), 'Nome do servidor escapado');

$srvMalicious = adminServerBadge(['servername' => 'Skyblock', 'themecolor' => '#000" onclick="alert(1)']);
assert(!str_contains($srvMalicious, 'onclick='), 'themelor inválido deve ser neutralizado');
assert(str_contains($srvMalicious, 'background-color: #6366f1;'), 'themelor inválido cai no fallback seguro');

$globalBadge = adminServerBadge(null, 'Todos os <Servidores>');
assert(str_contains($globalBadge, 'bg-secondary-subtle text-body border'), 'Classe fallback global');
assert(str_contains($globalBadge, 'Todos os &lt;Servidores&gt;'), 'Label fallback escapada');
echo "  [PASS] adminStatusBadge() e adminServerBadge() validados.\n";

// 5. adminPageHeader e adminFlashAlerts
ob_start();
adminPageHeader('Pacotes <VIP>', '<span data-item-counter>2 pacotes</span>', [
    ['label' => 'Novo', 'icon' => 'fa-solid fa-plus', 'variant' => 'success'],
    '<a href="/loja/" class="btn btn-sm btn-outline-secondary">Loja</a>',
]);
$headerHtml = ob_get_clean();
assert(str_contains($headerHtml, '<h4 class="fw-bold mb-1">Pacotes &lt;VIP&gt;</h4>'), 'Título do header escapado');
assert(str_contains($headerHtml, '<p class="text-muted small mb-0"><span data-item-counter>2 pacotes</span></p>'), 'Subtitle HTML preservado');
assert(str_contains($headerHtml, 'btn-success'), 'Ação em array renderizada');
assert(str_contains($headerHtml, 'href="/loja/"'), 'Ação em string preservada');

$_GET = ['msg' => 'Salvo <ok>', 'erro' => 'Falha "crítica"'];
ob_start();
adminFlashAlerts();
$flashHtml = ob_get_clean();
assert(str_contains($flashHtml, 'alert-success'), 'Flash success');
assert(str_contains($flashHtml, 'Salvo &lt;ok&gt;'), 'Flash msg escapada');
assert(str_contains($flashHtml, 'alert-danger'), 'Flash danger');
assert(str_contains($flashHtml, 'Falha &quot;crítica&quot;'), 'Flash erro escapado');

$_GET = ['msg' => ['invalido'], 'erro' => ''];
ob_start();
adminFlashAlerts();
$flashEmpty = trim((string)ob_get_clean());
assert($flashEmpty === '', 'Flash vazio ou array não deve renderizar nada');
$_GET = [];
echo "  [PASS] adminPageHeader() e adminFlashAlerts() validados.\n";

// 6. adminTableCardStart, adminTableCardEnd e adminEmptyRow
ob_start();
adminTableCardStart([
    'card_class' => 'admin-card mb-4',
    'card_id' => 'card-vips',
    'header_title' => 'VIPs <Ativos>',
    'header_icon' => 'fa-solid fa-gem',
    'header_right_html' => '<span data-item-counter-ativos>0 pacotes</span>',
    'table_id' => 'tabela-vips',
    'tbody_id' => 'lista-vips',
    'columns' => [
        'Servidor',
        ['label' => 'Ações', 'class' => 'text-end', 'style' => 'width: 130px;'],
    ],
]);
adminEmptyRow(2, 'Nenhum <VIP>', 'Cadastre um "novo"', 'fa-solid fa-gem', 'row-vazia', '<button class="btn btn-sm btn-primary">Criar</button>');
adminTableCardEnd(['page' => 2, 'total_pages' => 4, 'params' => ['busca' => 'vip']]);
$tableHtml = ob_get_clean();

assert(str_contains($tableHtml, '<div class="admin-card mb-4 admin-table-section" id="card-vips">'), 'Card start com class e id');
assert(str_contains($tableHtml, 'VIPs &lt;Ativos&gt;'), 'Header title escapado');
assert(str_contains($tableHtml, '<i class="fa-solid fa-gem"></i>'), 'Header icon');
assert(str_contains($tableHtml, '<span data-item-counter-ativos>0 pacotes</span>'), 'Header right HTML');
assert(str_contains($tableHtml, '<table class="table table-admin align-middle mb-0" id="tabela-vips">'), 'Table class e id');
assert(str_contains($tableHtml, '<th>Servidor</th>'), 'Coluna string');
assert(str_contains($tableHtml, '<th class="text-end" style="width: 130px;">Ações</th>'), 'Coluna array com class e style');
assert(str_contains($tableHtml, '<tbody id="lista-vips">'), 'Tbody id');
assert(str_contains($tableHtml, '<tr class="empty-row" id="row-vazia">'), 'Empty row class e id');
assert(str_contains($tableHtml, '<td colspan="2" class="text-center py-4">'), 'Empty row colspan');
assert(str_contains($tableHtml, '<h6 class="empty-title">Nenhum &lt;VIP&gt;</h6>'), 'Empty row title escapado');
assert(str_contains($tableHtml, '<p class="empty-desc">Cadastre um &quot;novo&quot;</p>'), 'Empty row desc escapada');
assert(str_contains($tableHtml, '<button class="btn btn-sm btn-primary">Criar</button>'), 'Empty row actionHtml');
assert(str_contains($tableHtml, 'class="pagination pagination-sm"'), 'Paginação renderizada');
assert(str_contains($tableHtml, 'busca=vip&page=3'), 'Parâmetros de paginação preservados');
echo "  [PASS] adminTableCardStart(), adminTableCardEnd() e adminEmptyRow() validados.\n";

// 7. adminFilterBar
ob_start();
adminFilterBar([
    'action' => 'index.php',
    'hidden' => ['tab' => 'ativos"xss'],
    'search' => [
        'name' => 'busca',
        'value' => '"vip"',
        'placeholder' => 'Buscar <nome>...',
        'col' => 'col-12 col-md-5',
    ],
    'selects' => [
        [
            'name' => 'servidor',
            'value' => '2',
            'options' => ['' => 'Todos', '2' => 'Survival <2>'],
            'col' => 'col-12 col-md-5',
            'aria_label' => 'Filtrar servidor',
        ],
    ],
    'has_filters' => true,
    'clear_url' => 'index.php',
]);
$filterHtml = ob_get_clean();
assert(str_contains($filterHtml, '<input type="hidden" name="tab" value="ativos&quot;xss">'), 'Hidden input escapado');
assert(str_contains($filterHtml, 'value="&quot;vip&quot;"'), 'Valor da busca escapado');
assert(str_contains($filterHtml, 'placeholder="Buscar &lt;nome&gt;..."'), 'Placeholder escapado');
assert(str_contains($filterHtml, '<option value="2" selected>'), 'Opção selecionada');
assert(str_contains($filterHtml, 'Survival &lt;2&gt;'), 'Label da opção escapada');
assert(str_contains($filterHtml, 'href="index.php"') && str_contains($filterHtml, 'Limpar'), 'Botão limpar exibido quando has_filters=true');

ob_start();
adminFilterBar(['action' => 'index.php', 'has_filters' => false, 'clear_url' => 'index.php']);
$filterNoClear = ob_get_clean();
assert(!str_contains($filterNoClear, 'Limpar'), 'Botão limpar oculto quando has_filters=false');
echo "  [PASS] adminFilterBar() validado.\n";

// 8. renderAdminTopbar e renderAdminSidebar
ob_start();
renderAdminTopbar('Pacotes <VIP>', 'diretor');
$topbarDir = ob_get_clean();
assert(str_contains($topbarDir, 'data-home-href="/admin/dashboard.php"'), 'Diretor aponta para /admin/dashboard.php');
assert(str_contains($topbarDir, '<h1 class="topbar-title" id="admin-topbar-title">Pacotes &lt;VIP&gt;</h1>'), 'Título da topbar escapado');

ob_start();
renderAdminTopbar('E-Mail', 'desenvolvedor');
$topbarDev = ob_get_clean();
assert(str_contains($topbarDev, 'data-home-href="/admin/dashboard.php"'), 'Desenvolvedor aponta para /admin/dashboard.php');

ob_start();
renderAdminTopbar('E-Mail', 'coordenador');
$topbarCoord = ob_get_clean();
assert(str_contains($topbarCoord, 'data-home-href="/admin/email/"'), 'Coordenador aponta para /admin/email/');

ob_start();
renderAdminSidebar('wiki_categorias', 'Admin<XSS>', 'Fundador "Top"', 'fundador');
$sidebarHtml = ob_get_clean();
assert(str_contains($sidebarHtml, 'id="admin-sidebar"'), 'Sidebar renderizada');
assert(str_contains($sidebarHtml, '/admin/dashboard.php'), 'Fundador vê Dashboard');
assert(str_contains($sidebarHtml, 'sidebar-subnav'), 'Subnav da Wiki visível quando wiki_categorias ativa');
assert(str_contains($sidebarHtml, 'href="/admin/wiki/categorias.php"'), 'Link de categorias na subnav');
assert(str_contains($sidebarHtml, '<p class="user-info-name">Admin&lt;XSS&gt;</p>'), 'Nome do usuário escapado');
assert(str_contains($sidebarHtml, '<p class="user-info-role">Fundador &quot;Top&quot;</p>'), 'Cargo escapado');
assert(str_contains($sidebarHtml, 'id="btn-theme-toggle"'), 'Botão de alternar tema presente');
assert(str_contains($sidebarHtml, 'admin_sidebar_scroll'), 'Script de scroll preservado');

ob_start();
renderAdminSidebar('email', 'DevUser', 'Desenvolvedor', 'desenvolvedor');
$sidebarDev = ob_get_clean();
assert(str_contains($sidebarDev, '/admin/dashboard.php'), 'Desenvolvedor vê Dashboard na sidebar');
assert(str_contains($sidebarDev, '/admin/email/'), 'Desenvolvedor vê E-Mail na sidebar');

ob_start();
renderAdminSidebar('email', 'CoordUser', 'Coordenador', 'coordenador');
$sidebarCoord = ob_get_clean();
assert(!str_contains($sidebarCoord, '/admin/dashboard.php'), 'Coordenador não vê Dashboard na sidebar');
assert(str_contains($sidebarCoord, '/admin/email/'), 'Coordenador vê E-Mail na sidebar');

// 9. Retrocompatibilidade de admin/includes/admin_sidebar.php
$_SESSION = [
    'usuario_nome' => 'LegacyUser',
    'cargo' => 'Coordenador',
    'cargo_nivel' => 'coordenador',
];
$paginaAtiva = 'equipe_manage';
$nome_usuario = 'LegacyUser';
ob_start();
require __DIR__ . '/../admin/includes/admin_sidebar.php';
$legacySidebar = ob_get_clean();
assert(str_contains($legacySidebar, 'LegacyUser'), 'Wrapper admin_sidebar.php preserva usuário');
assert(str_contains($legacySidebar, 'href="/admin/equipe/" class="nav-item-link active"'), 'equipe_manage marca equipe como ativa');
echo "  [PASS] renderAdminTopbar(), renderAdminSidebar() e retrocompatibilidade validados.\n";

echo "admin_components_test.php OK\n";
