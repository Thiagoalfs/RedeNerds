<?php
declare(strict_types=1);

if (!function_exists('adminEsc')) {
    require_once __DIR__ . '/ui.php';
}
if (!function_exists('paginaInicialAdmin')) {
    require_once __DIR__ . '/../includes/permissoes.php';
}

if (!function_exists('renderAdminTopbar')) {
    function renderAdminTopbar(string $tituloPagina, ?string $cargoNivel): void
    {
        ?>
        <header class="admin-topbar" data-home-href="<?php echo adminEsc(paginaInicialAdmin($cargoNivel)); ?>">
            <div class="topbar-left">
                <button type="button" class="btn-toggle-sidebar d-lg-none" id="btn-toggle-sidebar" title="Menu" aria-label="Abrir menu lateral" aria-controls="admin-sidebar" aria-expanded="false">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <div class="topbar-heading" id="admin-topbar-heading">
                    <h1 class="topbar-title" id="admin-topbar-title"><?php echo adminEsc($tituloPagina); ?></h1>
                    <p class="topbar-subtitle d-none" id="admin-topbar-subtitle"></p>
                </div>
            </div>

            <div class="topbar-right" id="admin-topbar-actions"></div>
        </header>
        <script>
        (function () {
            if (window.adminPromoteHeaderToTopbar) return;
            window.adminPromoteHeaderToTopbar = function (headerEl) {
                const topbarTitle = document.getElementById('admin-topbar-title');
                const topbarSub = document.getElementById('admin-topbar-subtitle');
                const topbarActions = document.getElementById('admin-topbar-actions');
                if (!topbarTitle || !topbarSub || !topbarActions) return false;

                let el = headerEl;
                if (!el) {
                    const main = document.querySelector('main.admin-content');
                    if (!main) return false;
                    el = main.querySelector(':scope > .js-page-header-promote');
                    if (!el) {
                        el = Array.from(main.children).find(
                            (child) => child.classList.contains('d-flex') && child.querySelector(':scope > div > h4')
                        ) || null;
                    }
                }
                if (!el || el.dataset.promotedTopbar === '1') return false;
                el.dataset.promotedTopbar = '1';

                const h4 = el.querySelector(':scope > div > h4, :scope > h4');
                const sub = el.querySelector(':scope > div > p, :scope > p');
                if (h4 && h4.textContent.trim() !== '') {
                    topbarTitle.textContent = h4.textContent.trim();
                }
                if (sub) {
                    topbarSub.innerHTML = '';
                    while (sub.firstChild) {
                        topbarSub.appendChild(sub.firstChild);
                    }
                    topbarSub.classList.remove('d-none');
                }

                const titleWrap = h4 ? (h4.parentElement === el ? h4 : h4.parentElement) : null;
                Array.from(el.children).forEach((child) => {
                    if (child === titleWrap || child === h4 || child === sub) return;
                    topbarActions.appendChild(child);
                });

                el.remove();
                return true;
            };

            document.addEventListener('DOMContentLoaded', () => {
                window.adminPromoteHeaderToTopbar();
            });
        })();
        </script>
        <?php
    }
}
