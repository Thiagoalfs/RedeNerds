document.addEventListener("DOMContentLoaded", function () {
    // 1. Carrega o Navbar
    const navContainer = document.getElementById("navbar-container");
    if (navContainer) {
        fetch("/shared/navbar.html?v=14")
            .then(response => {
                if (!response.ok) throw new Error(`Erro ${response.status} ao buscar ${response.url}`);
                return response.text();
            })
            .then(data => {
                navContainer.innerHTML = data;
                initNavbar();
                marcarLinkAtivo();
                verificarStatusWikiNavbar();
                initNavbarScroll();
                initNavbarLojaTitle();
            })
            .catch(error => {
                console.error("Erro ao carregar navbar:", error);
            });
    } else {
        initNavbar();
        verificarStatusWikiNavbar();
        initNavbarScroll();
        initNavbarLojaTitle();
    }

    // 2. Carrega o Footer
    const footerContainer = document.getElementById("footer");
    if (footerContainer) {
        fetch("/shared/footer.html?v=3")
            .then(response => {
                if (!response.ok) throw new Error(`Erro ${response.status} ao buscar ${response.url}`);
                return response.text();
            })
            .then(data => {
                footerContainer.innerHTML = data;
            })
            .catch(error => {
                console.error("Erro ao carregar footer:", error);
            });
    }
});

function marcarLinkAtivo() {
    const currentPath = window.location.pathname.replace(/\/$/, '') || '/';
    const navLinks = document.querySelectorAll('#navbar li a');

    navLinks.forEach(link => {
        const url = new URL(link.href, window.location.origin);
        const linkPath = url.pathname.replace(/\/$/, '') || '/';
        const linkHash = url.hash;

        // Se o link possui uma âncora/hash (ex: /#big-header-div ou /#servers-section),
        // o estado ativo é gerenciado pela posição do scroll na home
        if (linkHash) {
            return;
        }

        if (linkPath === currentPath) {
            link.parentElement.classList.add('active');
        }
    });

    configurarScrollNavegacaoHome();
}

/**
 * Controla os estados ativos e a rolagem suave das seções da Home (Início e Servidores):
 * - "Início" só fica ativo enquanto o usuário estiver vendo a div do hero (#big-header-div).
 * - "Servidores" fica ativo enquanto a seção de servidores estiver no campo de visão.
 * - Ao passar da seção de servidores, nenhum dos dois fica ativo.
 */
function configurarScrollNavegacaoHome() {
    const serversSection = document.getElementById('servers-section');
    const serversLink = document.querySelector('#navbar li a[href*="#servers-section"]');
    const inicioLi = document.querySelector('#navbar li.nav-inicio-item');
    const inicioLink = document.querySelector('#navbar li.nav-inicio-item a, #navbar li a[href*="#big-header-div"]');
    const heroSection = document.getElementById('big-header-div');
    const isRoot = window.location.pathname.replace(/\/$/, '') === '' || window.location.pathname === '/';

    if (!isRoot) return;

    function checkActiveSection() {
        const windowHeight = window.innerHeight || document.documentElement.clientHeight;
        const triggerPoint = Math.max(100, windowHeight * 0.35);

        // 1. Verifica se a seção de servidores está ativa
        let isServersActive = false;
        if (serversSection) {
            const rect = serversSection.getBoundingClientRect();
            isServersActive = (rect.top <= triggerPoint && rect.bottom >= triggerPoint);
        }

        // 2. O "Início" só fica ativo se o usuário estiver vendo a div do hero
        let isHeroActive = false;
        if (heroSection) {
            const heroRect = heroSection.getBoundingClientRect();
            // A div do hero está visível se sua parte inferior ainda está no campo de visão
            isHeroActive = (heroRect.bottom > 80);
        }

        if (isServersActive) {
            if (serversLink) serversLink.parentElement.classList.add('active');
            if (inicioLi) inicioLi.classList.remove('active');
        } else if (isHeroActive) {
            if (serversLink) serversLink.parentElement.classList.remove('active');
            if (inicioLi) inicioLi.classList.add('active');
        } else {
            // Passou de servidores ou saiu do hero: nenhum dos dois fica destacado
            if (serversLink) serversLink.parentElement.classList.remove('active');
            if (inicioLi) inicioLi.classList.remove('active');
        }
    }

    const brandLink = document.getElementById('navbar-brand') || document.querySelector('.navbar-brand');
    if (brandLink) {
        brandLink.addEventListener('click', function (e) {
            if (isRoot) {
                e.preventDefault();
                if (heroSection) {
                    heroSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                } else {
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
                if (window.history && window.history.pushState) {
                    window.history.pushState(null, '', '/');
                }
                setTimeout(checkActiveSection, 200);
            }
        });
    }

    if (inicioLink) {
        inicioLink.addEventListener('click', function (e) {
            e.preventDefault();
            if (heroSection) {
                heroSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
            if (window.history && window.history.pushState) {
                window.history.pushState(null, '', '/');
            }
            setTimeout(checkActiveSection, 200);
        });
    }

    const serversLinks = document.querySelectorAll('#navbar a[href*="#servers-section"], #navbar a[href*="#servidores"]');
    if (serversSection) {
        serversLinks.forEach(function (link) {
            link.addEventListener('click', function (e) {
                if (isRoot) {
                    e.preventDefault();
                    serversSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    const targetHash = link.getAttribute('href').includes('#') ? ('#' + link.getAttribute('href').split('#')[1]) : '#servidores';
                    if (window.history && window.history.pushState) {
                        window.history.pushState(null, '', targetHash);
                    } else {
                        window.location.hash = targetHash;
                    }
                    setTimeout(checkActiveSection, 200);
                }
            });
        });
    }

    let ticking = false;
    window.addEventListener('scroll', function () {
        if (!ticking) {
            window.requestAnimationFrame(function () {
                checkActiveSection();
                ticking = false;
            });
            ticking = true;
        }
    }, { passive: true });

    window.addEventListener('resize', checkActiveSection, { passive: true });
    window.addEventListener('hashchange', checkActiveSection);

    // Verificação inicial
    checkActiveSection();

    // Compensação de Layout Shift se a página foi acessada com âncora (#servidores ou #servers-section)
    const currentHash = window.location.hash;
    if (currentHash === '#servidores' || currentHash === '#servers-section') {
        const target = serversSection || document.getElementById('servidores');
        const atualizacoes = document.getElementById('atualizacoes-section');

        let userHasScrolled = false;
        const onUserGesture = () => { userHasScrolled = true; };
        window.addEventListener('wheel', onUserGesture, { once: true, passive: true });
        window.addEventListener('touchmove', onUserGesture, { once: true, passive: true });

        const reajustarScroll = () => {
            if (!userHasScrolled && target) {
                target.scrollIntoView({ behavior: 'instant', block: 'start' });
            }
        };

        // Reajuste rápido pós-parse inicial
        setTimeout(reajustarScroll, 60);

        // Observa a div de atualizações caso ela expanda com o retorno da API
        if (atualizacoes) {
            const observer = new MutationObserver(() => {
                if (!atualizacoes.hidden) {
                    requestAnimationFrame(reajustarScroll);
                }
            });
            observer.observe(atualizacoes, { attributes: true, attributeFilter: ['hidden', 'style', 'class'] });
            setTimeout(() => observer.disconnect(), 3500);
        }
    }
}

function verificarStatusWikiNavbar() {
    fetch("/api/status_wiki.php")
        .then(res => {
            if (!res.ok) throw new Error("Erro ao buscar status");
            return res.json();
        })
        .then(data => {
            if (data && data.wiki_habilitada === false) {
                document.querySelectorAll(".nav-wiki-item, #navbar a[href*='/wiki/']").forEach(el => {
                    const li = el.closest('li') || el;
                    li.style.display = 'none';
                });
            }
        })
        .catch(() => {});
}

function initNavbar() {
    const nav = document.querySelector('nav');
    const toggle = document.getElementById('navbar-toggle');
    const navbar = document.getElementById('navbar');

    // Se os elementos não existirem na página carregada, interrompe
    if (!nav || !toggle || !navbar) return;

    const openIcon = '<i class="fa-solid fa-bars" aria-hidden="true"></i>';
    const closeIcon = '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';

    function setOpen(isOpen) {
        nav.classList.toggle('navbar-open', isOpen);
        toggle.setAttribute('aria-expanded', String(isOpen));
        toggle.setAttribute('aria-label', isOpen ? 'Fechar menu' : 'Abrir menu');
        toggle.innerHTML = isOpen ? closeIcon : openIcon;
    }

    // Alternar menu ao clicar no botão do hambúrguer
    toggle.addEventListener('click', function (e) {
        e.stopPropagation();
        const isOpen = nav.classList.contains('navbar-open');
        setOpen(!isOpen);
    });

    // Fechar ao clicar em qualquer link
    navbar.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', function () {
            setOpen(false);
        });
    });

    // Fechar ao clicar fora da navbar
    document.addEventListener('click', function (e) {
        if (!nav.classList.contains('navbar-open')) return;
        if (!nav.contains(e.target)) setOpen(false);
    });

    // Fechar ao pressionar a tecla ESC
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && nav.classList.contains('navbar-open')) {
            setOpen(false);
            toggle.focus();
        }
    });

    // Garante fechamento do menu mobile se redimensionar para desktop
    window.addEventListener('resize', function () {
        if (window.innerWidth > 1024 && nav.classList.contains('navbar-open')) {
            setOpen(false);
        }
    });
}

/**
 * Controla a transição dinâmica da navbar:
 * - No topo da página: transparente.
 * - Ao rolar para baixo: cor de fundo (#030407) com opacidade suave e blur.
 */
function initNavbarScroll() {
    const nav = document.querySelector('#navbar-container nav, nav.navbar-main, nav');
    if (!nav) return;

    let ticking = false;

    function handleScroll() {
        const isScrolled = window.scrollY > 15;
        nav.classList.toggle('scrolled', isScrolled);
        ticking = false;
    }

    window.addEventListener('scroll', function () {
        if (!ticking) {
            window.requestAnimationFrame(handleScroll);
            ticking = true;
        }
    }, { passive: true });

    // Verificação inicial imediata (ex: recarga com scroll preservado)
    handleScroll();
}

/**
 * Na página /loja/, exibe o título mobile ("Loja / <Servidor>") na própria navbar
 * lendo o slug de ?servidor= diretamente da URL e traduzindo via /api/servidores_api.php.
 */
function initNavbarLojaTitle() {
    if (!/^\/loja(\/|$)/i.test(window.location.pathname)) return;

    const nav = document.querySelector('#navbar-container nav, nav.navbar-main, nav');
    if (!nav) return;

    let servidores = [];

    function getSlugFromUrl() {
        const params = new URLSearchParams(window.location.search);
        return (params.get('servidor') || params.get('server') || '').trim();
    }

    function resolverNomeServidor(slug) {
        if (!slug) return '';
        const cleanKey = slug.toLowerCase().replace(/[^a-z0-9]/g, '');
        const match = servidores.find(function (s) {
            const sSlug = String(s.nome || '').toLowerCase().trim();
            const sCleanSlug = sSlug.replace(/[^a-z0-9]/g, '');
            const sCleanName = String(s.servername || '').toLowerCase().replace(/[^a-z0-9]/g, '');
            return sSlug === slug.toLowerCase() || sCleanSlug === cleanKey || sCleanName === cleanKey;
        });
        return match ? (match.servername || match.nome || slug) : '';
    }

    function render() {
        let titleEl = document.getElementById('navbar-mobile-server-title');
        if (!titleEl) {
            titleEl = document.createElement('div');
            titleEl.id = 'navbar-mobile-server-title';
            titleEl.className = 'navbar-mobile-server-title';
            const toggleBtn = document.getElementById('navbar-toggle');
            if (toggleBtn && toggleBtn.parentNode) {
                toggleBtn.parentNode.insertBefore(titleEl, toggleBtn);
            } else {
                (nav.querySelector('.navbar-inner') || nav).appendChild(titleEl);
            }
        }

        const slug = getSlugFromUrl();
        const nome = resolverNomeServidor(slug);

        titleEl.textContent = '';
        if (nome) {
            const eyebrow = document.createElement('span');
            eyebrow.className = 'nav-title-eyebrow';
            eyebrow.textContent = 'Loja';
            const main = document.createElement('span');
            main.className = 'nav-title-main';
            main.textContent = nome;
            titleEl.appendChild(eyebrow);
            titleEl.appendChild(main);
        } else {
            const main = document.createElement('span');
            main.className = 'nav-title-main';
            main.textContent = 'Loja';
            titleEl.appendChild(main);
        }
        titleEl.style.display = '';
    }

    function aplicarLista(dados) {
        if (dados && dados.success && Array.isArray(dados.servidores)) {
            servidores = dados.servidores;
            render();
        }
    }

    render();

    if (window.AppCache && typeof window.AppCache.fetchWithCache === 'function') {
        window.AppCache.fetchWithCache('servidores', '/api/servidores_api.php', {
            onCached: aplicarLista,
            onFresh: aplicarLista,
        });
    } else {
        fetch('/api/servidores_api.php')
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(aplicarLista)
            .catch(function () {});
    }

    window.addEventListener('popstate', render);
    window.addEventListener('rn:url-change', render);
}
