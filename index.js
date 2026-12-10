/**
 * index.js
 * Busca os servidores habilitados em /api/servidores_api.php e monta os
 * cards dentro de .servers-grid, com o mesmo visual dos cards estáticos
 * originais — mas com a cor de cada servidor vindo do banco (themecolor).
 */

const SERVIDORES_API_URL = '/api/servidores_api.php';
const PARCEIROS_API_URL = '/api/parceiros_api.php';

document.addEventListener('DOMContentLoaded', () => {
    carregarServidores();
    carregarParceiros();
    inicializarCarrosselServidores();
});


async function carregarServidores() {
    const grid = document.querySelector('.servers-grid');
    if (!grid) return;

    const render = (dados) => {
        if (!dados || !dados.success || !Array.isArray(dados.servidores)) return;
        if (dados.servidores.length === 0) {
            grid.innerHTML = '';
            return;
        }
        grid.innerHTML = '';
        dados.servidores.forEach((servidor) => {
            const cardEl = criarCardServidor(servidor);
            grid.appendChild(cardEl);
        });
        requestAnimationFrame(() => {
            inicializarCarrosselServidores();
        });
    };

    if (window.AppCache) {
        await AppCache.fetchWithCache('servidores', SERVIDORES_API_URL, {
            onCached: render,
            onFresh: render,
            onError: (erro) => console.error('Não foi possível carregar os servidores dinamicamente:', erro)
        });
    } else {
        try {
            const resposta = await fetch(SERVIDORES_API_URL);
            if (!resposta.ok) throw new Error('Falha na requisição');
            const dados = await resposta.json();
            render(dados);
        } catch (erro) {
            console.error('Não foi possível carregar os servidores dinamicamente:', erro);
        }
    }
}

function criarCardServidor(servidor) {
    const cor = servidor.themecolor || '#7DB9DF';

    const card = document.createElement('a');
    card.href = `servidores/?servidor=${encodeURIComponent(servidor.nome)}`;
    card.className = 'server-card';
    card.style.setProperty('--card-color', cor);

    // Área visual 16:10 com fundo temático + logo do servidor em destaque
    const media = document.createElement('div');
    media.className = 'server-card-media';
    if (servidor.bg_image) {
        const bg = document.createElement('div');
        bg.className = 'server-card-media-bg';
        bg.style.backgroundImage = `url('${servidor.bg_image}')`;
        media.appendChild(bg);
        media.classList.add('has-bg');
    }

    const iconWrap = document.createElement('div');
    iconWrap.className = 'server-card-icon';
    if (servidor.icon_type === 'img' && servidor.icon) {
        const img = document.createElement('img');
        img.src = servidor.icon;
        img.alt = servidor.servername || '';
        img.loading = 'lazy';
        img.onerror = () => {
            iconWrap.innerHTML = '<i class="fa-solid fa-server" aria-hidden="true"></i>';
        };
        iconWrap.appendChild(img);
    } else {
        const icone = document.createElement('i');
        icone.className = servidor.icon || 'fa-solid fa-server';
        icone.setAttribute('aria-hidden', 'true');
        iconWrap.appendChild(icone);
    }
    media.appendChild(iconWrap);

    // Conteúdo inferior limpo
    const content = document.createElement('div');
    content.className = 'server-card-content';

    const titleGroup = document.createElement('div');
    titleGroup.className = 'server-card-title-group';

    const titulo = document.createElement('h3');
    titulo.textContent = servidor.servername || servidor.nome || 'Servidor';
    titleGroup.appendChild(titulo);

    if (servidor.ip) {
        const ipEl = document.createElement('code');
        ipEl.className = 'server-card-ip';
        ipEl.textContent = servidor.ip;
        titleGroup.appendChild(ipEl);
    }

    content.appendChild(titleGroup);

    const footer = document.createElement('div');
    footer.className = 'server-card-footer';

    const link = document.createElement('span');
    link.className = 'server-card-link';
    link.innerHTML = 'Ver servidor <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>';
    footer.appendChild(link);
    content.appendChild(footer);

    card.appendChild(media);
    card.appendChild(content);

    return card;
}

async function carregarParceiros() {
    const grid = document.querySelector('.parceiros-grid');
    if (!grid) return;

    const render = (dados) => {
        if (!dados || !dados.success || !Array.isArray(dados.parceiros)) return;
        if (dados.parceiros.length === 0) {
            grid.innerHTML = '<p class="text-muted text-center" style="grid-column: 1/-1; color: var(--color-text-muted);">Nenhum parceiro cadastrado no momento.</p>';
            return;
        }
        grid.innerHTML = '';

        const track = document.createElement('div');
        track.className = 'parceiros-track';

        // Cards originais
        dados.parceiros.forEach((parceiro) => {
            const cardEl = criarCardParceiro(parceiro);
            track.appendChild(cardEl);
        });

        // Clona os itens para permitir animação contínua infinita (marquee) no mobile
        const totalClones = Math.max(1, Math.ceil(8 / dados.parceiros.length));
        for (let i = 0; i < totalClones; i++) {
            dados.parceiros.forEach((parceiro) => {
                const cloneEl = criarCardParceiro(parceiro);
                cloneEl.classList.add('parceiro-clone');
                cloneEl.setAttribute('aria-hidden', 'true');
                track.appendChild(cloneEl);
            });
        }

        grid.appendChild(track);
    };

    if (window.AppCache) {
        await AppCache.fetchWithCache('parceiros', PARCEIROS_API_URL, {
            onCached: render,
            onFresh: render,
            onError: (erro) => console.error('Não foi possível carregar os parceiros dinamicamente:', erro)
        });
    } else {
        try {
            const resposta = await fetch(PARCEIROS_API_URL);
            if (!resposta.ok) throw new Error('Falha na requisição');
            const dados = await resposta.json();
            render(dados);
        } catch (erro) {
            console.error('Não foi possível carregar os parceiros dinamicamente:', erro);
        }
    }
}

function criarCardParceiro(parceiro) {
    const card = document.createElement('div');
    card.className = 'parceiro';

    // Avatar / Foto
    const avatarDiv = document.createElement('div');
    avatarDiv.className = 'parceiro-avatar';

    const img = document.createElement('img');
    img.src = parceiro.foto || '/assets/images/logo.webp';
    img.alt = parceiro.nome;
    img.onerror = () => { img.src = '/assets/images/logo.webp'; };
    avatarDiv.appendChild(img);

    // Nome
    const nomeP = document.createElement('p');
    nomeP.className = 'parceiro-nome';
    nomeP.textContent = parceiro.nome;

    // Redes Sociais
    const socialDiv = document.createElement('div');
    socialDiv.className = 'parceiro-social';

    if (Array.isArray(parceiro.redes)) {
        parceiro.redes.forEach((rede) => {
            if (rede && rede.url) {
                const link = document.createElement('a');
                link.href = rede.url;
                link.target = '_blank';
                link.rel = 'noopener';
                link.setAttribute('aria-label', rede.label || rede.tipo);
                link.className = `parceiro-social-link ${rede.classe || rede.tipo}`;

                const icon = document.createElement('i');
                icon.className = rede.icone || `fa-brands fa-${rede.tipo}`;
                link.appendChild(icon);

                socialDiv.appendChild(link);
            }
        });
    }

    card.appendChild(avatarDiv);
    card.appendChild(nomeP);
    card.appendChild(socialDiv);

    return card;
}

/**
 * Inicializa o Carrossel interativo de servidores para Desktop e Mobile
 */
function inicializarCarrosselServidores() {
    RNUtils.createCarousel({
        track: document.getElementById('servers-carousel-track') || document.querySelector('.servers-grid'),
        prevBtn: document.getElementById('servers-carousel-prev'),
        nextBtn: document.getElementById('servers-carousel-next'),
        dotsContainer: document.getElementById('servers-carousel-dots'),
        wrapper: document.querySelector('.servers-carousel-wrapper'),
        cardSelector: '.server-card',
        dotClass: 'servers-carousel-dot',
        dotLabelPrefix: 'Ir para o servidor '
    });
}
