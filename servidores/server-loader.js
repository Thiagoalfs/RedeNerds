/**
 * server-loader.js - Controlador da Página de Detalhes do Servidor (Rede Nerd)
 * Carrega dinamicamente as informações do servidor a partir da API oficial.
 */

document.addEventListener("DOMContentLoaded", function () {
    carregarServidor();
});

const SERVIDORES_API_URL = "/api/servidores_api.php";

function renderizarServidorDados(dados, key) {
    const containerEl = document.getElementById("container");
    if (!dados || !dados.success || !Array.isArray(dados.servidores) || dados.servidores.length === 0) {
        if (containerEl) containerEl.classList.remove("is-loading");
        return;
    }

    const servidores = dados.servidores;

    // Busca pelo slug (nome) vindo da URL; se não encontrar, usa o primeiro servidor ativo
    const server = servidores.find(s => {
        const sSlug = String(s.nome || "").toLowerCase().trim();
        const sName = String(s.servername || "").toLowerCase().replace(/[^a-z0-9]/g, "");
        const cleanKey = key.replace(/[^a-z0-9]/g, "");
        return sSlug === key || sName === cleanKey;
    }) || servidores[0];

    // 1. Atualiza o título da página
    document.title = `${server.servername} - Rede Nerd`;

    // 2. Injeta as cores dinâmicas no :root CSS
    const themeColor = server.themecolor || "#7DB9DF";
    document.documentElement.style.setProperty("--theme-color", themeColor);
    document.documentElement.style.setProperty("--theme-shadow-color", RNUtils.hexToRgba(themeColor, 0.2));
    document.documentElement.style.setProperty("--theme-hover-bg", RNUtils.hexToRgba(themeColor, 0.12));

    // 3. Cabeçalho & Título
    const titleEl = document.getElementById("server-section-title");
    if (titleEl) titleEl.textContent = server.servername;

    // 3.1 Fundo Temático Dinâmico do Servidor (via Banco de Dados ou Fallback)
    const bgBackdrop = document.getElementById("server-bg-backdrop");
    if (bgBackdrop) {
        const bgUrl = server.bg_image || (
            (String(server.nome || "").toLowerCase().includes("dead") || String(server.servername || "").toLowerCase().includes("dead"))
                ? "/assets/servidores/nerddead.webp"
                : ""
        );

        if (bgUrl) {
            bgBackdrop.style.backgroundImage = `url('${bgUrl}')`;
            bgBackdrop.classList.add("has-bg");
        } else {
            bgBackdrop.style.backgroundImage = "";
            bgBackdrop.classList.remove("has-bg");
        }
    }

    // Ícone do Servidor
    atualizarIconeServidor(server);

    // IP de Conexão no Hero
    const ipDisplay = document.getElementById("server-ip-display");
    if (ipDisplay) ipDisplay.textContent = server.ip;

    // 4. Descrição / Sobre o Servidor
    const aboutEl = document.getElementById("server-about");
    if (aboutEl) aboutEl.textContent = server.descricao;

    // 5. Recursos & Destaques (Features)
    const featuresContainer = document.getElementById("server-features");
    if (featuresContainer) {
        const features = Array.isArray(server.features) ? server.features : [];
        if (features.length > 0) {
            featuresContainer.innerHTML = features
                .map(f => `<li><i class="fa-solid fa-check"></i> <span>${RNUtils.escapeHTML(f)}</span></li>`)
                .join("");
        } else {
            featuresContainer.innerHTML = `<li><i class="fa-solid fa-check"></i> <span>Experiência multiplayer estável e otimizada</span></li>`;
        }
    }

    // 6. Botões de Ação
    const btnModpack = document.getElementById("btn-modpack");
    if (btnModpack) {
        btnModpack.href = server.nome
            ? `/download/?servidor=${encodeURIComponent(server.nome)}`
            : "/download/";
    }

    const btnHeroCopy = document.getElementById("btn-hero-copy-ip");
    if (btnHeroCopy) {
        btnHeroCopy.onclick = () => copiarIp(server.ip, btnHeroCopy, true);
    }

    const btnSidebarCopy = document.getElementById("btn-copy-ip");
    if (btnSidebarCopy) {
        btnSidebarCopy.setAttribute("data-copy-ip", server.ip);
        btnSidebarCopy.onclick = () => copiarIp(server.ip, btnSidebarCopy, false);
    }

    // Link para a Loja VIP
    const btnVipStore = document.getElementById("btn-server-vip-store");
    if (btnVipStore) {
        btnVipStore.href = `/loja?servidor=${encodeURIComponent(server.nome || 'potatonerds')}`;
    }

    if (containerEl) {
        containerEl.classList.remove("is-loading");
    }
}

async function carregarServidor() {
    const urlParams = new URLSearchParams(window.location.search);
    const key = (urlParams.get("servidor") || "").toLowerCase().trim();

    if (window.AppCache) {
        await AppCache.fetchWithCache('servidores', SERVIDORES_API_URL, {
            onCached: (dados) => renderizarServidorDados(dados, key),
            onFresh: (dados) => renderizarServidorDados(dados, key),
            onError: (err) => {
                console.error("Erro ao carregar servidor:", err);
                const containerEl = document.getElementById("container");
                if (containerEl && containerEl.classList.contains("is-loading")) {
                    containerEl.classList.remove("is-loading");
                    const titleEl = document.getElementById("server-section-title");
                    if (titleEl) titleEl.textContent = "Servidor indisponível";
                    const aboutEl = document.getElementById("server-about");
                    if (aboutEl) aboutEl.textContent = "Não foi possível carregar as informações deste servidor no momento. Tente atualizar a página.";
                }
            }
        });
    } else {
        try {
            const response = await fetch(SERVIDORES_API_URL);
            if (!response.ok) throw new Error("Erro ao carregar dados dos servidores.");
            const dados = await response.json();
            renderizarServidorDados(dados, key);
        } catch (error) {
            console.error("Erro ao carregar servidor:", error);
        }
    }
}

/**
 * Atualiza o ícone do servidor (suporta imagem ou classe FontAwesome)
 */
function atualizarIconeServidor(server) {
    const imgEl = document.getElementById("server-icon-img");
    const faEl = document.getElementById("server-icon-fa");

    if (!imgEl || !faEl) return;

    if (server.icon_type === "img" || (server.icon && server.icon.startsWith("/"))) {
        imgEl.src = server.icon;
        imgEl.alt = server.servername;
        imgEl.style.display = "block";
        faEl.style.display = "none";
        imgEl.onerror = () => {
            imgEl.style.display = "none";
            faEl.style.display = "block";
            faEl.className = "fa-solid fa-server server-hero-icon-fa";
        };
    } else {
        imgEl.style.display = "none";
        faEl.style.display = "block";
        faEl.className = `${server.icon || "fa-solid fa-server"} server-hero-icon-fa`;
    }
}

/**
 * Copia o IP para a área de transferência com feedback visual
 */
function copiarIp(ip, botao, isIconOnly = false) {
    const conteudoOriginal = botao.innerHTML;
    RNUtils.copyText(ip).then(() => {
        botao.classList.add("copied");
        botao.innerHTML = isIconOnly
            ? '<i class="fa-solid fa-check"></i>'
            : '<i class="fa-solid fa-check"></i> <span>IP Copiado com Sucesso!</span>';
        setTimeout(() => {
            botao.classList.remove("copied");
            botao.innerHTML = conteudoOriginal;
        }, 2200);
    }).catch((e) => {
        console.error("Não foi possível copiar o IP:", e);
    });
}
