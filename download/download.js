/**
 * download/download.js
 * Controlador da página /download/:
 * 1) Resolve o instalador .exe mais recente do Nerd Launcher via GitHub Releases (configurável).
 * 2) Carrega e filtra os modpacks oficiais a partir de /api/modpacks_api.php.
 */

const LAUNCHER_CONFIG = {
    githubRepo: "cristhyandp21/Nerd-Launcher",
    fallbackDownloadUrl: "",
    releaseCacheKey: "rn_nerd_launcher_latest_release",
    releaseCacheTtlMs: 10 * 60 * 1000, // 10 min para respeitar rate-limit da API pública do GitHub
};

const MODPACKS_API_URL = "/api/modpacks_api.php?per_page=50";

let todosModpacks = [];
let servidorDestacado = "";

document.addEventListener("DOMContentLoaded", () => {
    const params = new URLSearchParams(window.location.search);
    servidorDestacado = (params.get("servidor") || "").toLowerCase().trim();

    configurarLightbox();
    configurarParallaxOrbit();
    configurarBusca();
    inicializarLauncherDownload();
    carregarModpacks();
});

/* ==========================================================================
   1. NERD LAUNCHER — GITHUB RELEASES (.exe)
   ========================================================================== */

async function inicializarLauncherDownload() {
    const btn = document.getElementById("launcher-download-btn");
    const labelEl = document.getElementById("launcher-download-label");
    const releasesLink = document.getElementById("launcher-releases-link");
    const metaEl = document.getElementById("launcher-meta");
    if (!btn || !labelEl) return;

    const repo = LAUNCHER_CONFIG.githubRepo.trim();
    const fallbackUrl = LAUNCHER_CONFIG.fallbackDownloadUrl.trim();

    if (!repo && !fallbackUrl) {
        btn.href = "#modpacks-section";
        labelEl.textContent = "Download";
        if (metaEl) {
            metaEl.innerHTML = 'Windows 10 e 11 (64-bit) · Instalador <code>.exe</code>';
        }
        return;
    }

    if (fallbackUrl) {
        btn.href = fallbackUrl;
    }

    if (!repo) return;

    const releasesPageUrl = `https://github.com/${repo}/releases/latest`;
    btn.href = fallbackUrl || releasesPageUrl;
    if (releasesLink) {
        releasesLink.href = releasesPageUrl;
        releasesLink.hidden = false;
    }

    const aplicarRelease = (release) => {
        if (!release || typeof release !== "object") return;
        const assets = Array.isArray(release.assets) ? release.assets : [];

        // Prioridade: 1) .exe direto, 2) .zip de distribuição (ignorando -fonte / source)
        const targetAsset =
            assets.find((a) => /\.exe$/i.test(String(a.name || ""))) ||
            assets.find(
                (a) =>
                    /\.zip$/i.test(String(a.name || "")) &&
                    !/(fonte|source|src)/i.test(String(a.name || ""))
            ) ||
            null;

        if (targetAsset && targetAsset.browser_download_url) {
            btn.href = targetAsset.browser_download_url;
        } else if (release.html_url) {
            btn.href = release.html_url;
        }

        if (metaEl) {
            const parts = ["Windows 10 e 11 (64-bit)"];
            if (targetAsset && typeof targetAsset.size === "number" && targetAsset.size > 0) {
                parts.push(formatarBytes(targetAsset.size));
            }
            if (release.tag_name) {
                parts.push(String(release.tag_name));
            }
            metaEl.textContent = parts.join(" · ");
        }
    };

    try {
        const cachedRaw = sessionStorage.getItem(LAUNCHER_CONFIG.releaseCacheKey);
        if (cachedRaw) {
            const cached = JSON.parse(cachedRaw);
            if (cached && cached.ts && Date.now() - cached.ts < LAUNCHER_CONFIG.releaseCacheTtlMs && cached.data) {
                aplicarRelease(cached.data);
                return;
            }
        }
    } catch {
        // Ignora erro de sessionStorage (ex.: modo privado restrito)
    }

    try {
        const res = await fetch(`https://api.github.com/repos/${repo}/releases/latest`, {
            headers: { Accept: "application/vnd.github+json" },
        });
        if (!res.ok) return;

        const release = await res.json();
        aplicarRelease(release);

        try {
            sessionStorage.setItem(
                LAUNCHER_CONFIG.releaseCacheKey,
                JSON.stringify({ ts: Date.now(), data: release })
            );
        } catch {
            // Ignora quota de sessionStorage
        }
    } catch {
        // Mantém fallback apontando para /releases/latest sem quebrar o botão
    }
}

/* ==========================================================================
   2. CATÁLOGO DE MODPACKS — /api/modpacks_api.php
   ========================================================================== */

async function carregarModpacks() {
    if (window.AppCache) {
        await AppCache.fetchWithCache("modpacks", MODPACKS_API_URL, {
            onCached: (dados) => processarModpacks(dados),
            onFresh: (dados) => processarModpacks(dados),
            onError: () => renderizarErroModpacks(),
        });
        return;
    }

    try {
        const res = await fetch(MODPACKS_API_URL, {
            headers: { Accept: "application/json" },
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const dados = await res.json();
        processarModpacks(dados);
    } catch {
        renderizarErroModpacks();
    }
}

function processarModpacks(dados) {
    if (!dados || dados.status !== "ok" || !Array.isArray(dados.modpacks)) {
        renderizarErroModpacks();
        return;
    }

    todosModpacks = dados.modpacks;
    aplicarFiltroERenderizar();
}

function configurarBusca() {
    const input = document.getElementById("modpacks-search");
    if (!input) return;

    input.addEventListener("input", () => {
        aplicarFiltroERenderizar();
    });
}

function aplicarFiltroERenderizar() {
    const input = document.getElementById("modpacks-search");
    const termo = (input ? input.value : "").toLowerCase().trim();

    let lista = todosModpacks;
    if (termo !== "") {
        lista = todosModpacks.filter((m) => {
            const hay = `${m.nome || ""} ${m.slug || ""} ${m.descricao || ""}`.toLowerCase();
            return hay.includes(termo);
        });
    }

    // Se o usuário veio de /servidores/?servidor=..., coloca o modpack correspondente primeiro
    if (servidorDestacado && termo === "") {
        lista = [...lista].sort((a, b) => {
            const aMatch = correspondeServidor(a, servidorDestacado) ? 0 : 1;
            const bMatch = correspondeServidor(b, servidorDestacado) ? 0 : 1;
            return aMatch - bMatch;
        });
    }

    renderizarModpacks(lista, termo);
}

function correspondeServidor(modpack, servidorKey) {
    if (!servidorKey) return false;
    const cleanKey = servidorKey.replace(/[^a-z0-9]/g, "");
    const cleanSlug = String(modpack.slug || "").toLowerCase().replace(/[^a-z0-9]/g, "");
    const cleanName = String(modpack.nome || "").toLowerCase().replace(/[^a-z0-9]/g, "");
    return cleanSlug === cleanKey || cleanName === cleanKey || cleanSlug.includes(cleanKey) || cleanKey.includes(cleanSlug);
}

function renderizarModpacks(lista, termo) {
    const container = document.getElementById("modpacks-list");
    if (!container) return;

    if (lista.length === 0) {
        const msg = termo
            ? `Nenhum modpack encontrado para "${escapeHtml(termo)}".`
            : "Nenhum modpack publicado no momento. Volte em breve ou use o Nerd Launcher acima.";
        const clearBtn = termo
            ? `<button type="button" class="modpacks-retry-btn" id="btn-clear-modpacks-search">Limpar filtro</button>`
            : "";

        container.innerHTML = `
            <div class="modpacks-state-box">
                <i class="fa-solid fa-box-open" aria-hidden="true"></i>
                <p>${msg}</p>
                ${clearBtn}
            </div>
        `;

        const btnClear = document.getElementById("btn-clear-modpacks-search");
        if (btnClear) {
            btnClear.addEventListener("click", () => {
                const input = document.getElementById("modpacks-search");
                if (input) input.value = "";
                aplicarFiltroERenderizar();
            });
        }
        return;
    }

    container.innerHTML = lista.map((m) => criarHtmlModpackRow(m)).join("");
}

function criarHtmlModpackRow(m) {
    const rawNome = String(m.nome || "").trim();
    const rawDesc = String(m.descricao || "").trim();
    const tituloPrincipal = escapeHtml(rawDesc || rawNome || "Modpack");
    const subtitulo = rawDesc && rawNome && rawDesc.toLowerCase() !== rawNome.toLowerCase()
        ? escapeHtml(rawNome)
        : "";
    const foto = escapeHtml(m.foto || "/assets/images/logo.webp");
    const versaoAtual = m.versao_atual || null;
    const versaoTag = versaoAtual && versaoAtual.versao ? `v${escapeHtml(versaoAtual.versao)}` : "";
    const tamanho = versaoAtual && versaoAtual.tamanho_formatado ? escapeHtml(versaoAtual.tamanho_formatado) : "";
    const downloads = Number(m.downloads_total || 0).toLocaleString("pt-BR");
    const atualizado = formatarDataCurta(versaoAtual?.created_at || m.updated_at || "");
    const downloadUrl = m.download_url ? escapeHtml(m.download_url) : "";
    const temVersao = Boolean(versaoAtual && downloadUrl);
    const destacado = correspondeServidor(m, servidorDestacado);

    const metaItems = [];
    if (tamanho) {
        metaItems.push(`<span><i class="fa-solid fa-hard-drive" aria-hidden="true"></i> ${tamanho}</span>`);
    }
    metaItems.push(`<span><i class="fa-solid fa-download" aria-hidden="true"></i> ${downloads} downloads</span>`);
    if (atualizado) {
        metaItems.push(`<span><i class="fa-regular fa-clock" aria-hidden="true"></i> Atualizado em ${atualizado}</span>`);
    }

    return `
        <article class="modpack-row${destacado ? " is-highlighted" : ""}">
            <img
                src="${foto}"
                alt="Capa do modpack ${tituloPrincipal}"
                class="modpack-thumb"
                loading="lazy"
                onerror="this.onerror=null;this.src='/assets/images/logo.webp';"
            >
            <div class="modpack-info">
                <div class="modpack-title-line">
                    <h3 class="modpack-name">${tituloPrincipal}</h3>
                    ${versaoTag ? `<span class="modpack-version">${versaoTag}</span>` : ""}
                </div>
                ${subtitulo ? `<p class="modpack-desc">${subtitulo}</p>` : ""}
                <div class="modpack-meta-row">
                    ${metaItems.join("")}
                </div>
            </div>
            <div class="modpack-actions">
                <a
                    href="${temVersao ? downloadUrl : "#"}"
                    class="modpack-download-btn${temVersao ? "" : " is-disabled"}"
                    ${temVersao ? 'rel="noopener noreferrer"' : 'aria-disabled="true" tabindex="-1"'}
                >
                    <i class="fa-solid fa-file-zipper" aria-hidden="true"></i>
                    <span>${temVersao ? "Baixar .zip" : "Sem versão ativa"}</span>
                </a>
            </div>
        </article>
    `;
}

function renderizarErroModpacks() {
    const container = document.getElementById("modpacks-list");
    if (!container) return;

    container.innerHTML = `
        <div class="modpacks-state-box">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            <p>Não foi possível carregar os modpacks agora. Verifique sua conexão ou tente novamente.</p>
            <button type="button" class="modpacks-retry-btn" id="btn-retry-modpacks">
                <i class="fa-solid fa-rotate-right" aria-hidden="true"></i> Tentar novamente
            </button>
        </div>
    `;

    const retryBtn = document.getElementById("btn-retry-modpacks");
    if (retryBtn) {
        retryBtn.addEventListener("click", () => {
            carregarModpacks();
        });
    }
}

/* ==========================================================================
   3. LIGHTBOX & UTILITÁRIOS
   ========================================================================== */

function configurarParallaxOrbit() {
    if (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
        return;
    }

    const tiles = Array.from(document.querySelectorAll(".t3-orbit-tile"));
    if (tiles.length === 0) return;

    let targetX = 0;
    let targetY = 0;
    let currentX = 0;
    let currentY = 0;
    let rafId = 0;

    const animar = () => {
        currentX += (targetX - currentX) * 0.08;
        currentY += (targetY - currentY) * 0.08;

        for (let i = 0; i < tiles.length; i++) {
            const tile = tiles[i];
            const depth = Number(tile.getAttribute("data-depth") || 24);
            const dir = i % 2 === 0 ? 1 : -0.85;
            const px = (currentX * depth * dir).toFixed(2);
            const py = (currentY * depth * dir).toFixed(2);
            tile.style.setProperty("--px", `${px}px`);
            tile.style.setProperty("--py", `${py}px`);
        }

        if (Math.abs(targetX - currentX) > 0.002 || Math.abs(targetY - currentY) > 0.002) {
            rafId = window.requestAnimationFrame(animar);
        } else {
            rafId = 0;
        }
    };

    const iniciar = () => {
        if (!rafId) {
            rafId = window.requestAnimationFrame(animar);
        }
    };

    window.addEventListener("mousemove", (e) => {
        if (window.innerWidth < 960) return;
        targetX = (e.clientX / window.innerWidth - 0.5) * 2;
        targetY = (e.clientY / window.innerHeight - 0.5) * 2;
        iniciar();
    }, { passive: true });

    document.addEventListener("mouseleave", () => {
        targetX = 0;
        targetY = 0;
        iniciar();
    });
}

function configurarLightbox() {
    const trigger = document.getElementById("launcher-preview-trigger");
    const dialog = document.getElementById("launcher-lightbox");
    const closeBtn = document.getElementById("lightbox-close");
    if (!trigger || !dialog) return;

    trigger.addEventListener("click", () => {
        if (typeof dialog.showModal === "function") {
            dialog.showModal();
        }
    });

    if (closeBtn) {
        closeBtn.addEventListener("click", () => dialog.close());
    }

    dialog.addEventListener("click", (e) => {
        if (e.target === dialog) {
            dialog.close();
        }
    });
}

function escapeHtml(str) {
    if (window.RNUtils && typeof window.RNUtils.escapeHTML === "function") {
        return window.RNUtils.escapeHTML(String(str));
    }
    return String(str)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function formatarBytes(bytes) {
    if (!bytes || bytes <= 0) return "";
    const units = ["B", "KB", "MB", "GB"];
    let val = bytes;
    let idx = 0;
    while (val >= 1024 && idx < units.length - 1) {
        val /= 1024;
        idx++;
    }
    return `${val.toFixed(val >= 100 ? 0 : 1)} ${units[idx]}`;
}

function formatarDataCurta(raw) {
    if (!raw) return "";
    const normalized = String(raw).replace(" ", "T");
    const dt = new Date(normalized);
    if (Number.isNaN(dt.getTime())) return "";
    return dt.toLocaleDateString("pt-BR", { day: "2-digit", month: "2-digit", year: "numeric" });
}
