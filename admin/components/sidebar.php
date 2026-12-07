<?php
declare(strict_types=1);

if (!function_exists('adminEsc')) {
    require_once __DIR__ . '/ui.php';
}
if (!function_exists('adminModulosRegistro') || !function_exists('usuarioPodeAcessar')) {
    require_once __DIR__ . '/../includes/permissoes.php';
}

if (!function_exists('renderAdminSidebar')) {
    function renderAdminSidebar(string $paginaAtiva, string $nomeUsuario, string $cargoExibicao, ?string $cargoNivel): void
    {
        $gruposSidebar = ['geral' => 'Geral', 'loja' => 'Loja & Vendas', 'rede' => 'Rede & Comunidade'];
        $modulosSidebar = adminModulosRegistro();
        ?>
        <!-- OVERLAY PARA MOBILE -->
        <div class="sidebar-overlay" id="sidebar-overlay"></div>

        <aside class="admin-sidebar" id="admin-sidebar">
            <div class="sidebar-header">
                <a href="<?php echo adminEsc(paginaInicialAdmin($cargoNivel)); ?>" class="sidebar-brand-link" title="Rede Nerd">
                    <img src="/assets/images/logo.webp" alt="Rede Nerd">
                    <h1 class="sidebar-brand-title">Rede Nerd</h1>
                </a>
                <button type="button"
                        class="btn-sidebar-collapse d-none d-lg-inline-flex"
                        id="btn-collapse-sidebar"
                        title="Recolher menu"
                        aria-label="Recolher menu lateral"
                        aria-pressed="false">
                    <i class="fa-solid fa-angles-left"></i>
                </button>
            </div>

            <nav class="sidebar-nav">
                <?php foreach ($gruposSidebar as $grupoKey => $grupoTitulo):
                    $itensGrupo = [];
                    foreach ($modulosSidebar as $modKey => $mod) {
                        if (($mod['grupo'] ?? '') === $grupoKey && ($mod['sidebar'] ?? true) && usuarioPodeAcessar($modKey, $cargoNivel)) {
                            $itensGrupo[$modKey] = $mod;
                        }
                    }
                    if (empty($itensGrupo)) {
                        continue;
                    }
                ?>
                <span class="sidebar-group-title"><?php echo adminEsc($grupoTitulo); ?></span>
                <?php foreach ($itensGrupo as $modKey => $mod):
                    $ativo = ($paginaAtiva === $modKey)
                        || ($modKey === 'equipe' && $paginaAtiva === 'equipe_manage')
                        || ($modKey === 'wiki' && $paginaAtiva === 'wiki_categorias');
                ?>
                <a href="<?php echo adminEsc((string)$mod['href']); ?>" class="nav-item-link <?php echo $ativo ? 'active' : ''; ?>" title="<?php echo adminEsc((string)$mod['label']); ?>">
                    <div class="icon-wrap">
                        <i class="<?php echo adminEsc((string)$mod['icon']); ?>"></i>
                        <span><?php echo adminEsc((string)$mod['label']); ?></span>
                    </div>
                </a>
                <?php if ($modKey === 'wiki' && $ativo): ?>
                    <div class="sidebar-subnav">
                        <a href="/admin/wiki/" class="sidebar-subnav-link <?php echo ($paginaAtiva === 'wiki') ? 'active' : ''; ?>">
                            <i class="fa-regular fa-file-lines"></i> <span>Artigos</span>
                        </a>
                        <a href="/admin/wiki/categorias.php" class="sidebar-subnav-link <?php echo ($paginaAtiva === 'wiki_categorias') ? 'active' : ''; ?>">
                            <i class="fa-solid fa-folder-tree"></i> <span>Categorias</span>
                        </a>
                    </div>
                <?php endif; ?>
                <?php endforeach; ?>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-footer">
                <div class="user-profile-mini" title="<?php echo adminEsc($nomeUsuario . ' — ' . $cargoExibicao); ?>">
                    <img class="user-avatar-mini" src="https://mc-heads.net/avatar/<?php echo adminEsc(urlencode($nomeUsuario)); ?>" alt="Avatar" onerror="this.src='https://mc-heads.net/avatar/MHF_Steve'">
                    <div class="user-info-text">
                        <p class="user-info-name"><?php echo adminEsc($nomeUsuario); ?></p>
                        <p class="user-info-role"><?php echo adminEsc($cargoExibicao); ?></p>
                    </div>
                </div>
                <div class="sidebar-footer-actions">
                    <button type="button" class="btn-sidebar-logout" id="btn-theme-toggle" onclick="alternarTemaAdmin()" title="Alternar tema (Claro / Escuro)" aria-label="Alternar tema">
                        <i class="fa-solid fa-moon theme-icon-dark"></i>
                        <i class="fa-solid fa-sun theme-icon-light"></i>
                    </button>
                    <a href="/admin/logout.php" class="btn-sidebar-logout btn-sidebar-logout-danger" title="Sair do Painel" aria-label="Sair do Painel">
                        <i class="fa-solid fa-right-from-bracket"></i>
                    </a>
                </div>
            </div>
        </aside>
        <script>
        (function () {
            const nav = document.querySelector('#admin-sidebar .sidebar-nav');
            if (nav) {
                const saved = sessionStorage.getItem('admin_sidebar_scroll');
                if (saved !== null) nav.scrollTop = parseInt(saved, 10) || 0;
                nav.addEventListener('scroll', () => sessionStorage.setItem('admin_sidebar_scroll', String(nav.scrollTop)), { passive: true });
            }

            const btnCollapse = document.getElementById('btn-collapse-sidebar');
            if (btnCollapse) {
                const syncCollapseBtn = () => {
                    const collapsed = document.documentElement.classList.contains('sidebar-collapsed');
                    btnCollapse.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
                    btnCollapse.title = collapsed ? 'Expandir menu' : 'Recolher menu';
                    btnCollapse.setAttribute('aria-label', collapsed ? 'Expandir menu lateral' : 'Recolher menu lateral');
                };
                syncCollapseBtn();
                btnCollapse.addEventListener('click', () => {
                    const collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
                    localStorage.setItem('admin_sidebar_collapsed', collapsed ? '1' : '0');
                    syncCollapseBtn();
                });
            }
        })();
        </script>
        <?php
    }
}
