<?php
// Sidebar de navegação do painel administrativo
$cargoNivel = $_SESSION['cargo_nivel'] ?? null;
$cargoExibicao = $_SESSION['cargo'] ?? 'Administrador';
$gruposSidebar = ['geral' => 'Geral', 'loja' => 'Loja & Vendas', 'rede' => 'Rede & Comunidade'];
$modulosSidebar = adminModulosRegistro();
?>
<!-- OVERLAY PARA MOBILE -->
<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-header">
        <img src="/assets/images/logo.webp" alt="Rede Nerd">
        <div>
            <h1 class="sidebar-brand-title">Rede Nerd</h1>
            <span class="sidebar-brand-badge">Painel Admin</span>
        </div>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($gruposSidebar as $grupoKey => $grupoTitulo):
            $itensGrupo = [];
            foreach ($modulosSidebar as $modKey => $mod) {
                if (($mod['grupo'] ?? '') === $grupoKey && ($mod['sidebar'] ?? true) && usuarioPodeAcessar($modKey, $cargoNivel)) {
                    $itensGrupo[$modKey] = $mod;
                }
            }
            if (empty($itensGrupo)) continue;
        ?>
        <span class="sidebar-group-title"><?php echo htmlspecialchars($grupoTitulo, ENT_QUOTES, 'UTF-8'); ?></span>
        <?php foreach ($itensGrupo as $modKey => $mod):
            $ativo = ($paginaAtiva === $modKey)
                || ($modKey === 'equipe' && $paginaAtiva === 'equipe_manage')
                || ($modKey === 'wiki' && $paginaAtiva === 'wiki_categorias');
        ?>
        <a href="<?php echo htmlspecialchars($mod['href'], ENT_QUOTES, 'UTF-8'); ?>" class="nav-item-link <?php echo $ativo ? 'active' : ''; ?>">
            <div class="icon-wrap">
                <i class="<?php echo htmlspecialchars($mod['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>
                <span><?php echo htmlspecialchars($mod['label'], ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        </a>
        <?php if ($modKey === 'wiki' && $ativo): ?>
            <div class="sidebar-subnav ps-4 my-1 d-flex flex-column gap-1">
                <a href="/admin/wiki/" class="small text-decoration-none py-1 px-2 rounded d-flex align-items-center <?php echo ($paginaAtiva === 'wiki') ? 'bg-primary text-white fw-semibold' : ''; ?>" style="<?php echo ($paginaAtiva === 'wiki') ? '' : 'color: rgb(148, 163, 184);'; ?>">
                    <i class="fa-regular fa-file-lines me-2"></i> <span>Artigos</span>
                </a>
                <a href="/admin/wiki/categorias.php" class="small text-decoration-none py-1 px-2 rounded d-flex align-items-center <?php echo ($paginaAtiva === 'wiki_categorias') ? 'bg-primary text-white fw-semibold' : ''; ?>" style="<?php echo ($paginaAtiva === 'wiki_categorias') ? '' : 'color: rgb(148, 163, 184);'; ?>">
                    <i class="fa-solid fa-folder-tree me-2"></i> <span>Categorias</span>
                </a>
            </div>
        <?php endif; ?>
        <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="user-profile-mini">
            <img class="user-avatar-mini" src="https://mc-heads.net/avatar/<?php echo urlencode($nome_usuario); ?>" alt="Avatar" onerror="this.src='https://mc-heads.net/avatar/MHF_Steve'">
            <div class="user-info-text">
                <p class="user-info-name"><?php echo htmlspecialchars($nome_usuario, ENT_QUOTES, 'UTF-8'); ?></p>
                <p class="user-info-role"><?php echo htmlspecialchars($cargoExibicao, ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
        </div>
        <div class="d-flex align-items-center gap-1 flex-shrink-0">
            <button type="button" class="btn-sidebar-logout" id="btn-theme-toggle" onclick="alternarTemaAdmin()" title="Alternar tema (Claro / Escuro)" aria-label="Alternar tema">
                <i class="fa-solid fa-moon theme-icon-dark"></i>
                <i class="fa-solid fa-sun theme-icon-light"></i>
            </button>
            <a href="/admin/logout.php" class="btn-sidebar-logout" title="Sair do Painel">
                <i class="fa-solid fa-right-from-bracket"></i>
            </a>
        </div>
    </div>
</aside>
<script>
(function () {
    const nav = document.querySelector('#admin-sidebar .sidebar-nav');
    if (!nav) return;
    const saved = sessionStorage.getItem('admin_sidebar_scroll');
    if (saved !== null) nav.scrollTop = parseInt(saved, 10) || 0;
    nav.addEventListener('scroll', () => sessionStorage.setItem('admin_sidebar_scroll', String(nav.scrollTop)), { passive: true });
})();
</script>
