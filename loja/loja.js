/**
 * loja.js - Controlador Oficial da Loja (Rede Nerd)
 * Gerencia identificação do jogador, abas de servidor, checkout multi-método modular (PIX e Cartão de Crédito).
 */

(function () {
  'use strict';

  const { escapeHTML, hexToRgba, copyText } = window.RNUtils;

  const STORAGE_KEY_NICK = 'redenerds_loja_nick';
  const DEFAULT_AVATAR = 'https://mc-heads.net/avatar/MHF_Steve';

  const STATE = {
    nick: localStorage.getItem(STORAGE_KEY_NICK) || '',
    tipoConta: 'original',
    servidores: [],
    selectedServer: null,
    currentCategory: 'vips', // 'vips' | 'chaves'
    mpPublicKey: '',
    mpInstance: null,
    activePaymentMethod: null, // 'pix' | 'card' | 'international'
    appliedCoupon: null, // { cupom, porcentagem, desconto, preco_original, preco_final }
    currentOrder: {
      txid: null,
      giftNick: '',
      itemData: null,
      vipData: null, // fallback compatibility alias
      tipoProduto: 'vip', // 'vip' | 'chave'
      permiteMultiplo: false,
      quantidade: 1,
      pollingInterval: null,
      countdownTimer: null,
      cardPaymentMethodId: '',
      cardIssuerId: '',
      cardInstallmentsData: []
    }
  };

  // 1. INICIALIZAÇÃO
  document.addEventListener('DOMContentLoaded', () => {
    setupEventListeners();
    setupCardFormHandlers();
    setupInternationalHandlers();
    setupCouponHandlers();
    setupGiftModalHandlers();
    carregarCatalogoVips();
    carregarRankingDoadores();
    verificarLocalidadeEstrangeira();
    verificarRetornoUrlCheckout();

    atualizarBarraPerfil();
  });

  // 2. CONFIGURAÇÃO DE EVENTOS GERAIS
  function setupEventListeners() {
    const btnTrocarNick = document.getElementById('btn-trocar-nick');
    if (btnTrocarNick) {
      btnTrocarNick.addEventListener('click', (e) => {
        e.stopPropagation();
        abrirModalNick(Boolean(STATE.nick));
      });
    }

    const profilePill = document.getElementById('loja-profile-bar');
    if (profilePill) {
      profilePill.addEventListener('click', () => {
        abrirModalNick(Boolean(STATE.nick));
      });
      profilePill.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          abrirModalNick(Boolean(STATE.nick));
        }
      });
    }

    const btnBackServers = document.getElementById('btn-back-to-servers');
    if (btnBackServers) {
      btnBackServers.addEventListener('click', (e) => {
        e.preventDefault();
        voltarParaSelecaoServidores(true);
      });
    }

    window.addEventListener('popstate', () => {
      const match = getServidorFromUrl();
      if (match) {
        abrirLojaDoServidor(match.id, false);
      } else {
        voltarParaSelecaoServidores(false);
      }
    });

    const btnCloseNick = document.getElementById('btn-close-nick-modal');
    if (btnCloseNick) {
      btnCloseNick.addEventListener('click', () => fecharModalNick());
    }

    const inputNick = document.getElementById('input-player-nick');
    if (inputNick) {
      let debounceTimer = null;
      inputNick.addEventListener('input', (e) => {
        clearTimeout(debounceTimer);
        const val = e.target.value.trim();
        debounceTimer = setTimeout(() => atualizarPreviewAvatar(val), 200);
      });
    }

    const formNick = document.getElementById('form-nick-step');
    if (formNick) {
      formNick.addEventListener('submit', (e) => {
        e.preventDefault();
        confirmarNick();
      });
    }

    const btnRetryVips = document.getElementById('btn-retry-vips');
    if (btnRetryVips) {
      btnRetryVips.addEventListener('click', carregarCatalogoVips);
    }

    // Stepper de Quantidade de Pacotes no Modal
    const btnQtyMinus = document.getElementById('btn-qty-minus');
    const btnQtyPlus = document.getElementById('btn-qty-plus');
    if (btnQtyMinus) {
      btnQtyMinus.addEventListener('click', () => alterarQuantidade(-1));
    }
    if (btnQtyPlus) {
      btnQtyPlus.addEventListener('click', () => alterarQuantidade(1));
    }

    const btnClosePix = document.getElementById('btn-close-pix-modal');
    if (btnClosePix) {
      btnClosePix.addEventListener('click', () => fecharModalCheckout());
    }

    const btnCopyPix = document.getElementById('btn-copy-pix');
    if (btnCopyPix) {
      btnCopyPix.addEventListener('click', copiarCodigoPix);
    }

    const btnFinish = document.getElementById('btn-finish-purchase');
    if (btnFinish) {
      btnFinish.addEventListener('click', () => fecharModalCheckout());
    }

    const btnCloseError = document.getElementById('btn-close-error');
    if (btnCloseError) {
      btnCloseError.addEventListener('click', () => fecharModalCheckout());
    }

    const btnRetryPix = document.getElementById('btn-retry-pix');
    if (btnRetryPix) {
      btnRetryPix.addEventListener('click', () => {
        if (STATE.currentOrder.itemData) {
          abrirCheckoutModal(STATE.currentOrder.itemData, STATE.currentOrder.tipoProduto);
        }
      });
    }

    // Seletor modular de métodos de pagamento
    const methodBtns = document.querySelectorAll('.method-nav-btn');
    methodBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        const method = btn.dataset.method;
        if (method) {
          switchPaymentMethod(method);
        }
      });
    });

    // Modal de Informação de Benefício (Mobile / Clique)
    const btnCloseBenefitInfo = document.getElementById('btn-close-benefit-info');
    if (btnCloseBenefitInfo) {
      btnCloseBenefitInfo.addEventListener('click', fecharModalBenefitInfo);
    }

    const btnOkBenefitInfo = document.getElementById('btn-ok-benefit-info');
    if (btnOkBenefitInfo) {
      btnOkBenefitInfo.addEventListener('click', fecharModalBenefitInfo);
    }

    const modalBenefitInfo = document.getElementById('modal-benefit-info');
    if (modalBenefitInfo) {
      modalBenefitInfo.addEventListener('click', (e) => {
        if (e.target === modalBenefitInfo) {
          fecharModalBenefitInfo();
        }
      });
    }

    document.addEventListener('click', (e) => {
      const categoryTabBtn = e.target.closest('.category-tab');
      if (categoryTabBtn) {
        e.preventDefault();
        const cat = categoryTabBtn.dataset.category;
        if (cat && cat !== STATE.currentCategory) {
          selecionarCategoria(cat);
        }
        return;
      }

      const openNickBtn = e.target.closest('#btn-trocar-nick');
      if (openNickBtn) {
        e.preventDefault();
        abrirModalNick(Boolean(STATE.nick));
        return;
      }

      const btn = e.target.closest('.benefit-info-btn');
      if (btn) {
        e.preventDefault();
        e.stopPropagation();
        const title = btn.dataset.title || 'Detalhes do Benefício';
        const info = btn.dataset.info || '';
        abrirModalBenefitInfo(title, info);
      }
    });
  }

  // 3. POPUP DE IDENTIFICAÇÃO (NICK)
  function abrirModalNick(podeFechar = true) {
    const dialog = document.getElementById('modal-nick-overlay');
    const btnClose = document.getElementById('btn-close-nick-modal');
    const inputNick = document.getElementById('input-player-nick');
    const errorMsg = document.getElementById('nick-error-feedback');

    if (!dialog) return;

    if (errorMsg) errorMsg.hidden = true;
    if (btnClose) btnClose.hidden = !podeFechar;

    if (inputNick) {
      inputNick.value = STATE.nick;
      atualizarPreviewAvatar(STATE.nick);
    }

    dialog.removeAttribute('hidden');
    dialog.hidden = false;
    document.body.style.overflow = 'hidden';
    if (inputNick) {
      setTimeout(() => {
        try {
          inputNick.focus();
          inputNick.select();
        } catch (_) {}
      }, 50);
    }
  }

  function fecharModalNick() {
    const dialog = document.getElementById('modal-nick-overlay');
    if (dialog) {
      dialog.setAttribute('hidden', '');
      dialog.hidden = true;
    }
    document.body.style.overflow = '';
  }

  function atualizarPreviewAvatar(nick) {
    const img = document.getElementById('nick-preview-img');
    const label = document.getElementById('nick-preview-label');
    const trimmed = (nick || '').trim();

    if (img) {
      img.src = trimmed
        ? `https://mc-heads.net/avatar/${encodeURIComponent(trimmed)}`
        : DEFAULT_AVATAR;
    }
    if (label) {
      label.textContent = trimmed || 'Steve';
    }
  }

  function confirmarNick() {
    const inputNick = document.getElementById('input-player-nick');
    const errorMsg = document.getElementById('nick-error-feedback');
    const rawNick = (inputNick ? inputNick.value : '').trim();

    if (!rawNick || rawNick.length < 3 || rawNick.length > 16) {
      if (errorMsg) {
        errorMsg.textContent = 'O nickname deve ter entre 3 e 16 caracteres.';
        errorMsg.hidden = false;
      }
      return;
    }

    if (!/^[a-zA-Z0-9_]+$/.test(rawNick)) {
      if (errorMsg) {
        errorMsg.textContent = 'O nickname deve conter apenas letras, números ou underline (_).';
        errorMsg.hidden = false;
      }
      return;
    }

    STATE.nick = rawNick;
    localStorage.setItem(STORAGE_KEY_NICK, STATE.nick);

    fecharModalNick();
    atualizarBarraPerfil();
  }

  // 4. CONTROLE DE ESTADO DA BARRA DE PERFIL
  function atualizarBarraPerfil() {
    const bar = document.getElementById('loja-profile-bar');
    const avatar = document.getElementById('profile-avatar-img');
    const nickDisplay = document.getElementById('profile-nick-display');

    if (STATE.nick) {
      if (avatar) avatar.src = `https://mc-heads.net/avatar/${encodeURIComponent(STATE.nick)}`;
      if (nickDisplay) nickDisplay.textContent = STATE.nick;
      if (bar) {
        bar.classList.add('has-nick');
        bar.classList.remove('no-nick');
        bar.hidden = false;
      }
    } else {
      if (avatar) avatar.src = DEFAULT_AVATAR;
      if (nickDisplay) nickDisplay.textContent = 'Informar Nick';
      if (bar) {
        bar.classList.add('no-nick');
        bar.classList.remove('has-nick');
        bar.hidden = false;
      }
    }
  }

  // 5. CARREGAMENTO DO CATÁLOGO DE VIPS
  async function carregarCatalogoVips() {
    const loadingBox = document.getElementById('loja-loading');
    const errorBox = document.getElementById('loja-error');
    const container = document.getElementById('loja-servers-container');

    if (loadingBox) loadingBox.hidden = false;
    if (errorBox) errorBox.hidden = true;
    if (container) container.hidden = true;

    try {
      const [resVips, resServidores] = await Promise.allSettled([
        fetch('/api/loja/vips_api.php'),
        fetch('/api/servidores_api.php')
      ]);

      if (resVips.status !== 'fulfilled' || !resVips.value.ok) {
        throw new Error(`Falha na requisição da loja (${resVips.status === 'fulfilled' ? resVips.value.status : 'erro'})`);
      }

      const data = await resVips.value.json();
      if (!data.success || !Array.isArray(data.servidores)) {
        throw new Error(data.erro || 'Formato de resposta inválido.');
      }

      let servidoresDb = [];
      if (resServidores.status === 'fulfilled' && resServidores.value.ok) {
        try {
          const srvData = await resServidores.value.json();
          if (srvData && srvData.success && Array.isArray(srvData.servidores)) {
            servidoresDb = srvData.servidores;
          }
        } catch (e) {
          console.warn('Aviso: Não foi possível obter dados adicionais de /api/servidores_api.php', e);
        }
      }

      // Sincroniza dados do banco com a mesma lógica do index.html (#servers-section)
      STATE.servidores = data.servidores.map(srv => {
        const srvNomeNorm = String(srv.nome || '').trim().toLowerCase();
        const srvIdNorm = String(srv.id || '').trim().toLowerCase();

        const matchDb = servidoresDb.find(dbS => {
          const dbNomeNorm = String(dbS.servername || dbS.title || '').trim().toLowerCase();
          const dbSlugNorm = String(dbS.nome || '').trim().toLowerCase();
          const dbId = String(dbS.id || '');
          const srvDbId = String(srv.servidor_id || '');
          return (srvDbId && srvDbId === dbId) ||
                 (dbSlugNorm && (dbSlugNorm === srvIdNorm || dbSlugNorm === srvNomeNorm)) ||
                 (dbNomeNorm && (dbNomeNorm === srvNomeNorm || dbNomeNorm === srvIdNorm));
        });

        if (matchDb) {
          return {
            ...srv,
            icon: matchDb.icon || srv.icon,
            icon_type: matchDb.icon_type || srv.icon_type,
            bg_image: matchDb.bg_image || srv.bg_image,
            cor: matchDb.themecolor || srv.cor || '#38BDF8',
            nome: matchDb.servername || srv.nome
          };
        }
        return srv;
      });

      STATE.mpPublicKey = data.mercadopago_public_key || '';

      // Inicializa Mercado Pago SDK se disponível
      if (STATE.mpPublicKey && window.MercadoPago && !STATE.mpInstance) {
        try {
          STATE.mpInstance = new window.MercadoPago(STATE.mpPublicKey, { locale: 'pt-BR' });
        } catch (e) {
          console.warn('Aviso: Falha ao inicializar SDK Mercado Pago:', e);
        }
      }

      renderServersGrid();

      const match = getServidorFromUrl();
      if (match) {
        abrirLojaDoServidor(match.id, false);
      } else {
        voltarParaSelecaoServidores(false);
      }

      if (loadingBox) loadingBox.hidden = true;

    } catch (err) {
      console.error('Erro ao carregar catálogo VIP:', err);
      if (loadingBox) loadingBox.hidden = true;
      if (errorBox) {
        const msg = document.getElementById('loja-error-msg');
        if (msg) msg.textContent = err.message || 'Erro ao carregar pacotes da loja.';
        errorBox.hidden = false;
      }
    }
  }

  // 6. NAVEGAÇÃO ENTRE VISUALIZAÇÃO DE SERVIDORES E LOJA DO SERVIDOR
  function getServidorFromUrl() {
    const params = new URLSearchParams(window.location.search);
    const urlSrv = (params.get('servidor') || params.get('server') || '').toLowerCase().trim();
    if (!urlSrv || !Array.isArray(STATE.servidores)) return null;

    return STATE.servidores.find(s => {
      const sId = String(s.id || '').toLowerCase().trim();
      const sNome = String(s.nome || '').toLowerCase().trim();
      const cleanNome = sNome.replace(/[^a-z0-9]/g, '');
      const cleanUrl = urlSrv.replace(/[^a-z0-9]/g, '');
      return sId === urlSrv || sNome === urlSrv || cleanNome === cleanUrl;
    }) || null;
  }

  function renderServersGrid() {
    const grid = document.getElementById('loja-servers-grid');
    if (!grid) return;

    if (!Array.isArray(STATE.servidores) || STATE.servidores.length === 0) {
      grid.innerHTML = `
        <div class="state-feedback" style="grid-column: 1 / -1;">
          <p>Nenhum servidor ativo disponível no momento.</p>
        </div>
      `;
      return;
    }

    grid.innerHTML = '';

    STATE.servidores.forEach(srv => {
      const srvColor = srv.cor || '#38BDF8';
      const isImg = (srv.icon_type === 'img') ||
                    Boolean(srv.icon && (srv.icon.includes('/') || srv.icon.includes('.') || srv.icon.startsWith('data:'))) ||
                    Boolean(srv.bg_image && (srv.bg_image.includes('/') || srv.bg_image.includes('.')));
      const imgSrc = (srv.icon && (srv.icon.includes('/') || srv.icon.includes('.') || srv.icon.startsWith('data:')))
                    ? srv.icon
                    : (srv.bg_image || '');

      const card = document.createElement('article');
      card.className = 'loja-server-card';
      card.style.setProperty('--server-theme', srvColor);
      card.setAttribute('role', 'button');
      card.setAttribute('tabindex', '0');
      card.setAttribute('aria-label', `Acessar loja do servidor ${srv.nome}`);

      let bannerContent = '';
      if (isImg && imgSrc) {
        bannerContent = `
          <img src="${escapeHTML(imgSrc)}" alt="${escapeHTML(srv.nome)}" class="loja-server-card-bg" loading="lazy" onerror="this.style.display='none'; const fb = this.nextElementSibling; if(fb) fb.style.display='inline-block';">
          <i class="${escapeHTML(srv.icon && !srv.icon.includes('/') ? srv.icon : 'fa-solid fa-server')}" style="display:none;"></i>
        `;
      } else {
        bannerContent = `
          <i class="${escapeHTML(srv.icon || 'fa-solid fa-server')}"></i>
        `;
      }

      card.innerHTML = `
        <div class="loja-server-card-banner">
          ${bannerContent}
        </div>
        <div class="loja-server-card-body">
          <h3 class="loja-server-name">${escapeHTML(srv.nome)}</h3>
          <div class="loja-server-card-footer">
            <span class="btn-enter-store">
              <span>Acessar Loja</span>
              <i class="fa-solid fa-arrow-right"></i>
            </span>
          </div>
        </div>
      `;

      const navigateToSrv = () => {
        abrirLojaDoServidor(srv.id, true);
      };

      card.addEventListener('click', navigateToSrv);
      card.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          navigateToSrv();
        }
      });

      grid.appendChild(card);
    });

    initServersMobileCarousel();
  }

  function atualizarNomeServidorNavbar(nome) {
    const navContainer = document.getElementById('navbar-container');
    if (!navContainer) return;

    function apply() {
      let titleEl = document.getElementById('navbar-mobile-server-title');
      if (!titleEl) {
        const nav = navContainer.querySelector('nav');
        if (nav) {
          titleEl = document.createElement('div');
          titleEl.id = 'navbar-mobile-server-title';
          titleEl.className = 'navbar-mobile-server-title';
          const toggleBtn = document.getElementById('navbar-toggle');
          if (toggleBtn) {
            nav.insertBefore(titleEl, toggleBtn);
          } else {
            nav.appendChild(titleEl);
          }
        }
      }
      if (titleEl) {
        if (nome) {
          titleEl.innerHTML = `
            <span class="nav-title-eyebrow">Loja</span>
            <span class="nav-title-main">${escapeHTML(nome)}</span>
          `;
          titleEl.style.display = '';
        } else {
          titleEl.innerHTML = `
            <span class="nav-title-main">Loja</span>
          `;
          titleEl.style.display = '';
        }
      }
    }

    apply();
    if (!document.getElementById('navbar-mobile-server-title')) {
      const observer = new MutationObserver(() => {
        apply();
        if (document.getElementById('navbar-mobile-server-title')) {
          observer.disconnect();
        }
      });
      observer.observe(navContainer, { childList: true, subtree: true });
    }
  }

  function abrirLojaDoServidor(serverId, pushState = true) {
    const srv = STATE.servidores.find(s => s.id === serverId) || STATE.servidores[0];
    if (!srv) return;

    STATE.selectedServer = srv.id;

    if (pushState) {
      try {
        const url = new URL(window.location);
        url.searchParams.set('servidor', srv.id);
        window.history.pushState({ servidor: srv.id }, '', url);
      } catch (e) {}
    }

    const titleEl = document.getElementById('selected-server-title');
    if (titleEl) titleEl.textContent = srv.nome;
    atualizarNomeServidorNavbar(srv.nome);

    const serversView = document.getElementById('loja-servers-view');
    const productsView = document.getElementById('loja-products-view');
    const productsContainer = document.getElementById('loja-servers-container');

    if (serversView) serversView.hidden = true;
    if (productsView) productsView.hidden = false;
    if (productsContainer) productsContainer.hidden = false;

    renderCategoryNav();
    renderServerSectionsWithDividers();

    const panel = document.getElementById('loja-panel');
    if (panel && window.scrollY > panel.offsetTop + 100) {
      panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  function voltarParaSelecaoServidores(pushState = true) {
    STATE.selectedServer = null;
    atualizarNomeServidorNavbar('');

    if (pushState) {
      try {
        const url = new URL(window.location);
        url.searchParams.delete('servidor');
        url.searchParams.delete('server');
        window.history.pushState({}, '', url);
      } catch (e) {}
    }

    const serversView = document.getElementById('loja-servers-view');
    const productsView = document.getElementById('loja-products-view');
    if (serversView) serversView.hidden = false;
    if (productsView) productsView.hidden = true;
    initServersMobileCarousel();

    const panel = document.getElementById('loja-panel');
    if (panel && window.scrollY > panel.offsetTop + 100) {
      panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  // 6.1 SELETOR DE CATEGORIAS (VIPS VS REDE TODA VS PACOTES)
  function renderCategoryNav() {
    const container = document.getElementById('loja-category-selector-container');
    const navBox = document.getElementById('loja-category-tabs');
    if (!navBox) return;

    const srv = STATE.servidores.find(s => s.id === STATE.selectedServer) || STATE.servidores[0];
    if (!srv) {
      navBox.innerHTML = '';
      navBox.hidden = true;
      return;
    }

    const allVips = Array.isArray(srv.vips) ? srv.vips : [];
    const vipsServidor = allVips.filter(v => !v.multiservidor && v.servidor_id && v.servidor_id !== 0);
    const vipsRede = allVips.filter(v => !!v.multiservidor || !v.servidor_id || v.servidor_id === 0);
    const chaves = Array.isArray(srv.chaves) ? srv.chaves : [];

    const hasVips = vipsServidor.length > 0;
    const hasRede = vipsRede.length > 0;
    const hasChaves = chaves.length > 0;

    const availableCategories = [];
    if (hasVips) availableCategories.push('vips');
    if (hasRede) availableCategories.push('rede');
    if (hasChaves) availableCategories.push('chaves');

    if (!availableCategories.includes(STATE.currentCategory)) {
      STATE.currentCategory = availableCategories.length > 0 ? availableCategories[0] : 'vips';
    }

    if (availableCategories.length > 1) {
      const isVipsActive = (STATE.currentCategory === 'vips');
      const isRedeActive = (STATE.currentCategory === 'rede');
      const isChavesActive = (STATE.currentCategory === 'chaves');


      let html = '';
      if (hasVips) {
        html += `
          <button type="button" class="category-tab ${isVipsActive ? 'active' : ''}" data-category="vips" role="tab" aria-selected="${isVipsActive ? 'true' : 'false'}">
            <i class="fa-solid fa-gem"></i> <span>VIPs</span>
          </button>
        `;
      }
      if (hasRede) {
        html += `
          <button type="button" class="category-tab ${isRedeActive ? 'active' : ''}" data-category="rede" role="tab" aria-selected="${isRedeActive ? 'true' : 'false'}">
            <i class="fa-solid fa-network-wired"></i> <span>Rede Toda</span>
          </button>
        `;
      }
      if (hasChaves) {
        html += `
          <button type="button" class="category-tab ${isChavesActive ? 'active' : ''}" data-category="chaves" role="tab" aria-selected="${isChavesActive ? 'true' : 'false'}">
            <i class="fa-solid fa-box-open"></i> <span>Pacotes</span>
          </button>
        `;
      }

      navBox.innerHTML = html;
      navBox.hidden = false;

      navBox.querySelectorAll('.category-tab').forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          const cat = btn.dataset.category;
          if (cat && cat !== STATE.currentCategory) {
            selecionarCategoria(cat);
          }
        });
      });
    } else {
      navBox.innerHTML = '';
      navBox.hidden = true;
    }

    if (container) container.hidden = false;
  }

  function selecionarCategoria(categoria) {
    STATE.currentCategory = categoria;

    renderCategoryNav();
    renderServerSectionsWithDividers();
  }

  // 7. RENDERIZAÇÃO DA SEÇÃO DO SERVIDOR E CATEGORIA ATIVA
  function renderServerSectionsWithDividers() {
    const container = document.getElementById('loja-servers-container');
    if (!container) return;

    if (STATE.servidores.length === 0) {
      container.innerHTML = `
        <div class="state-feedback">
          <p>Nenhum pacote disponível no momento.</p>
        </div>
      `;
      return;
    }

    const srv = STATE.servidores.find(s => s.id === STATE.selectedServer) || STATE.servidores[0];
    if (!srv) return;

    // Atualiza a visibilidade dinâmica das abas de categoria para o servidor ativo
    renderCategoryNav();

    const allVips = Array.isArray(srv.vips) ? srv.vips : [];
    const vipsServidor = allVips.filter(v => !v.multiservidor && v.servidor_id && v.servidor_id !== 0);
    const vipsRede = allVips.filter(v => !!v.multiservidor || !v.servidor_id || v.servidor_id === 0);
    const chaves = Array.isArray(srv.chaves) ? srv.chaves : [];

    const isChavesCat = (STATE.currentCategory === 'chaves');
    const isRedeCat = (STATE.currentCategory === 'rede');

    let itemsList = [];
    if (isChavesCat) {
      itemsList = chaves;
    } else if (isRedeCat) {
      itemsList = vipsRede;
    } else {
      itemsList = vipsServidor;
    }

    const renderKeyCardHtml = (chave, index) => {
      const isFeatured = !!chave.destaque;
      const precoFormatado = Number(chave.preco).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      const delay = (index * 0.05).toFixed(2);

      const cor1 = (chave.cor1 || '#ffffff').trim();
      const cor2 = (chave.cor2 || '#ffffff').trim();
      const corTipo = (chave.cor_tipo || 'colorwheel').toLowerCase();
      const corString = (chave.cor_string || '').trim();
      const hasCustomGradient = cor1 && cor2 && (cor1.toLowerCase() !== cor2.toLowerCase()) && (cor1 !== '#ffffff' || cor2 !== '#ffffff');
      const tagTextStyle = hasCustomGradient 
        ? `style="background: linear-gradient(135deg, ${escapeHTML(cor1)}, ${escapeHTML(cor2)}); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; font-weight: 800;"`
        : `style="color: ${escapeHTML(cor1)}; font-weight: 800;"`;

      const parsedTagStringHtml = (corTipo === 'string' && corString) ? parseMinecraftString(corString) : '';

      const imagemUrl = (chave.imagem || '').trim() || '/assets/images/logo.webp';

      const vantagensHtml = (chave.vantagens || []).map((v) => {
        let item = (v || '').trim();
        let infoTexto = '';

        const matchInfo = item.match(/^(.*?)\s*\((.+?)\)$/);
        if (matchInfo) {
          item = matchInfo[1].trim();
          infoTexto = matchInfo[2].trim();
        }

        const iconeCls = obterIconeVantagem(item);
        let itemHtml = escapeHTML(item);
        if (parsedTagStringHtml) {
          itemHtml = itemHtml.replace(/\[(.*?)\]/g, `<span class="vip-tag-badge"><strong class="vip-tag-mc-string" style="font-weight: 800;">${parsedTagStringHtml}</strong></span>`);
        } else {
          itemHtml = itemHtml.replace(/\[(.*?)\]/g, `<span class="vip-tag-badge"><strong ${tagTextStyle}>$1</strong></span>`);
        }

        let infoHtml = '';
        if (infoTexto) {
          const tooltipContent = renderBenefitInfoHtml(infoTexto);
          infoHtml = `
            <span class="benefit-info-trigger-wrap">
              <button type="button" class="benefit-info-btn" data-title="${escapeHTML(item)}" data-info="${escapeHTML(infoTexto)}" title="Ver detalhes" aria-label="Mais informações">
                <i class="fa-solid fa-circle-info"></i>
              </button>
              <span class="benefit-info-tooltip">${tooltipContent}</span>
            </span>
          `;
        }

        return `<li><i class="${iconeCls}"></i> <span>${itemHtml}${infoHtml}</span></li>`;
      }).join('');

      const chaveTituloHtml = (corTipo === 'string' && corString)
        ? parsedTagStringHtml
        : (hasCustomGradient ? `<span ${tagTextStyle}>${escapeHTML(chave.nome)}</span>` : escapeHTML(chave.nome));

      return `
        <div class="vip-card key-card ${isFeatured ? 'is-featured' : ''}" style="animation-delay: ${delay}s;">
          <!-- IMAGEM EM DESTAQUE NO TOPO -->
          <div class="key-card-image-box">
            <img src="${escapeHTML(imagemUrl)}" alt="${escapeHTML(chave.nome)}" class="key-card-img" loading="lazy" onerror="this.onerror=null; this.src='/assets/images/logo.webp';">
          </div>

          <div class="vip-title-row">
            <h3 class="vip-title key-title">${chaveTituloHtml}</h3>
            ${isFeatured ? `<span class="featured-pill">Mais Escolhido</span>` : ''}
          </div>

          <!-- PREÇO UNITÁRIO SEM DURAÇÃO -->
          <div class="vip-price-container key-price-container">
            <span class="price-currency">R$</span>
            <span class="price-val">${precoFormatado}</span>
            <span class="price-period">/ unidade</span>
          </div>

          <ul class="vip-benefits key-benefits">
            ${vantagensHtml}
          </ul>

          <button type="button" class="btn-purchase-card btn-purchase-key" data-item-id="${chave.id}" data-tipo="chave" data-server-id="${srv.id}">
            <span>Adquirir</span>
            <i class="fa-solid fa-arrow-right"></i>
          </button>
        </div>
      `;
    };

    let cardsHtml = '';

    if (itemsList.length === 0) {
      let msgVazio = 'Nenhum pacote cadastrado para este servidor no momento.';
      if (isChavesCat) {
        msgVazio = 'Nenhum pacote de chaves cadastrado para este servidor no momento.';
      } else if (isRedeCat) {
        msgVazio = 'Nenhum VIP global (Rede Toda) disponível no momento.';
      } else {
        msgVazio = 'Nenhum pacote VIP cadastrado para este servidor no momento.';
      }
      cardsHtml = `
        <div class="state-feedback" style="grid-column: 1 / -1;">
          <p>${escapeHTML(msgVazio)}</p>
        </div>
      `;
    } else if (isChavesCat) {
      cardsHtml = itemsList.map((chave, index) => renderKeyCardHtml(chave, index)).join('');
    } else {
      // RENDERIZAÇÃO DOS CARDS VIP (COM DURAÇÃO)
      cardsHtml = itemsList.map((vip, index) => {
        const isFeatured = !!vip.destaque;
        const isMultiservidor = !!vip.multiservidor || !vip.servidor_id || vip.servidor_id === 0;
        const duracaoDias = (vip.duracao_dias !== undefined && vip.duracao_dias !== null) ? parseInt(vip.duracao_dias, 10) : 30;
        const duracao = (duracaoDias === 0) ? 'Permanente' : `${duracaoDias} dias`;
        const precoFormatado = Number(vip.preco).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const delay = (index * 0.05).toFixed(2);

        const cor1 = (vip.cor1 || '#ffffff').trim();
        const cor2 = (vip.cor2 || '#ffffff').trim();
        const corTipo = (vip.cor_tipo || 'colorwheel').toLowerCase();
        const corString = (vip.cor_string || '').trim();

        const hasCustomGradient = cor1 && cor2 && (cor1.toLowerCase() !== cor2.toLowerCase()) && (cor1 !== '#ffffff' || cor2 !== '#ffffff');
        const tagTextStyle = hasCustomGradient 
          ? `style="background: linear-gradient(135deg, ${escapeHTML(cor1)}, ${escapeHTML(cor2)}); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; font-weight: 800;"`
          : `style="color: ${escapeHTML(cor1)}; font-weight: 800;"`;

        const parsedTagStringHtml = (corTipo === 'string' && corString) ? parseMinecraftString(corString) : '';
        const vipTagNomeLimpo = String(vip.nome || '').replace(/^\s*vip\s*/i, '').replace(/\s+/g, '');
        const tagBadgeHtml = parsedTagStringHtml
          ? `<span class="vip-tag-badge"><strong class="vip-tag-mc-string" style="font-weight: 800;">${parsedTagStringHtml}</strong></span>`
          : `<span class="vip-tag-badge"><strong ${tagTextStyle}>${escapeHTML(vipTagNomeLimpo || vip.nome || 'VIP')}</strong></span>`;
        const hardcodedTagHtml = `<li class="vip-benefit-hero"><i class="fa-solid fa-tag"></i> <span>TAG ${tagBadgeHtml} na tablist</span></li>`;
        const vipKitNomeLimpo = String(vip.nome || '').trim().replace(/^vip\s+/i, '').trim();
        const kitBenefitTitle = vipKitNomeLimpo
          ? `Kit Diario, Semanal e Mensal ${vipKitNomeLimpo}`
          : 'Kit Diario, Semanal e Mensal';
        const kitInfoTexto = String(vip.imagem_kit || '').trim() || 'Prévia dos kits ainda não cadastrada.';
        const kitTooltipContent = renderBenefitInfoHtml(kitInfoTexto);
        const hardcodedKitHtml = `<li><i class="fa-solid fa-box-open"></i> <span>${escapeHTML(kitBenefitTitle)}<span class="benefit-info-trigger-wrap"><button type="button" class="benefit-info-btn" data-title="${escapeHTML(kitBenefitTitle)}" data-info="${escapeHTML(kitInfoTexto)}" title="Ver detalhes" aria-label="Mais informações"><i class="fa-solid fa-circle-info"></i></button><span class="benefit-info-tooltip">${kitTooltipContent}</span></span></span></li>`;

        const vantagensHtml = hardcodedTagHtml + hardcodedKitHtml + (vip.vantagens || [])
          .filter((v) => {
            const txt = String(v || '').trim();
            return !/^\s*tag\s+\[.*?\]\s+na\s+tablist\s*$/i.test(txt)
              && !/^\s*kit\s+di[aá]rio,\s*semanal\s+e\s+mensal\b/i.test(txt);
          })
          .map((v, vIndex) => {
          let item = (v || '').trim();
          let infoTexto = '';

          const matchInfo = item.match(/^(.*?)\s*\((.+?)\)$/);
          if (matchInfo) {
            item = matchInfo[1].trim();
            infoTexto = matchInfo[2].trim();
          }

          const iconeCls = obterIconeVantagem(item);
          const isHero = item.toLowerCase().includes('tag [');

          let itemHtml = escapeHTML(item);
          if (parsedTagStringHtml) {
            itemHtml = itemHtml.replace(/\[(.*?)\]/g, `<span class="vip-tag-badge"><strong class="vip-tag-mc-string" style="font-weight: 800;">${parsedTagStringHtml}</strong></span>`);
          } else {
            itemHtml = itemHtml.replace(/\[(.*?)\]/g, `<span class="vip-tag-badge"><strong ${tagTextStyle}>$1</strong></span>`);
          }

          let infoHtml = '';
          if (infoTexto) {
            const tooltipContent = renderBenefitInfoHtml(infoTexto);
            infoHtml = `
              <span class="benefit-info-trigger-wrap">
                <button type="button" class="benefit-info-btn" data-title="${escapeHTML(item)}" data-info="${escapeHTML(infoTexto)}" title="Ver detalhes" aria-label="Mais informações">
                  <i class="fa-solid fa-circle-info"></i>
                </button>
                <span class="benefit-info-tooltip">${tooltipContent}</span>
              </span>
            `;
          }

          const heroClass = isHero ? ' class="vip-benefit-hero"' : '';
          return `<li${heroClass}><i class="${iconeCls}"></i> <span>${itemHtml}${infoHtml}</span></li>`;
        }).join('');

        let cardMultiStyle = '';
        let pillMultiStyle = '';

        if (isMultiservidor) {
          const tagColors = extractVipTagColors(vip);
          const c1 = tagColors.cor1;
          const c2 = tagColors.cor2;

          if (tagColors.isGradient) {
            cardMultiStyle = `background: linear-gradient(180deg, #111622 0%, #0a0d14 100%) padding-box, linear-gradient(135deg, ${c1}, ${c2}) border-box; border: 1.5px solid transparent; box-shadow: none;`;
            pillMultiStyle = ` style="background: linear-gradient(135deg, ${hexToRgba(c1, 0.16)}, ${hexToRgba(c2, 0.16)}); border: 1px solid ${hexToRgba(c1, 0.5)}; color: ${c1};"`;
          } else {
            cardMultiStyle = `border: 1px solid ${hexToRgba(c1, 0.45)}; border-top: 2px solid ${c1}; box-shadow: none;`;
            pillMultiStyle = ` style="background: ${hexToRgba(c1, 0.14)}; border: 1px solid ${hexToRgba(c1, 0.45)}; color: ${c1};"`;
          }
        }

        const featuredBadgeHtml = isFeatured
          ? `<span class="featured-pill">Mais Escolhido</span>`
          : '';

        const multiBadgeHtml = isMultiservidor
          ? `<span class="multiservidor-pill" title="Válido em todos os servidores da rede"${pillMultiStyle}>Rede Toda</span>`
          : '';

        return `
          <div class="vip-card ${isFeatured ? 'is-featured' : ''} ${isMultiservidor ? 'is-multiservidor' : ''}" style="animation-delay: ${delay}s; ${cardMultiStyle}">
            ${featuredBadgeHtml}
            <div class="vip-title-row">
              <h3 class="vip-title">
                <span>${escapeHTML(vip.nome)}</span>
              </h3>
              ${multiBadgeHtml}
            </div>

            <div class="vip-price-container">
              <span class="price-currency">R$</span>
              <span class="price-val">${precoFormatado}</span>
              <span class="price-period">/ ${duracao}</span>
            </div>

            <ul class="vip-benefits">
              ${vantagensHtml}
            </ul>

            <button type="button" class="btn-purchase-card" data-item-id="${vip.id}" data-tipo="vip" data-server-id="${srv.id}">
              <span>Adquirir ${escapeHTML(vip.nome)}</span>
              <i class="fa-solid fa-arrow-right"></i>
            </button>
          </div>
        `;
      }).join('');
    }

    if (isChavesCat) {
      const groupsMap = new Map();
      itemsList.forEach((chave) => {
        const hasCatId = chave.categoria_id !== null && chave.categoria_id !== undefined && chave.categoria_id !== '' && Number(chave.categoria_id) !== 0;
        const catKey = hasCatId ? String(chave.categoria_id) : 'outros';
        const isOutros = (catKey === 'outros');
        const catNome = isOutros ? 'Outros' : ((chave.categoria_nome || '').trim() || 'Outros');
        const rawIcon = (chave.categoria_icone || '').trim();
        const catIcone = (rawIcon && /^[a-zA-Z0-9\s\-_]+$/.test(rawIcon)) ? rawIcon : 'fa-solid fa-box-open';
        const catOrdem = isOutros ? 999999 : (Number.isFinite(Number(chave.categoria_ordem)) ? Number(chave.categoria_ordem) : 9999);

        if (!groupsMap.has(catKey)) {
          groupsMap.set(catKey, {
            key: catKey,
            isOutros,
            nome: catNome,
            icone: catIcone,
            ordem: catOrdem,
            items: []
          });
        }
        groupsMap.get(catKey).items.push(chave);
      });

      const groups = Array.from(groupsMap.values()).sort((a, b) => {
        if (a.isOutros !== b.isOutros) return a.isOutros ? 1 : -1;
        if (a.ordem !== b.ordem) return a.ordem - b.ordem;
        return a.nome.localeCompare(b.nome, 'pt-BR', { sensitivity: 'base' });
      });

      const isSingleUncategorized = (itemsList.length === 0) || (groups.length === 1 && groups[0].key === 'outros');

      if (isSingleUncategorized) {
        container.innerHTML = `
          <div class="keys-carousel-wrapper">
            <button type="button" class="keys-carousel-btn prev" id="keys-carousel-prev" aria-label="Pacote anterior">
              <i class="fa-solid fa-chevron-left"></i>
            </button>
            <div class="loja-vips-grid loja-keys-grid">
              ${cardsHtml}
            </div>
            <button type="button" class="keys-carousel-btn next" id="keys-carousel-next" aria-label="Próximo pacote">
              <i class="fa-solid fa-chevron-right"></i>
            </button>
          </div>
          <div class="loja-vips-dots" id="loja-vips-dots"></div>
        `;
        initKeysDesktopCarousel(container.querySelector('.keys-carousel-wrapper'));
      } else {
        const pillsHtml = `
          <div class="keys-category-pills" role="tablist" aria-label="Filtrar pacotes por categoria">
            <button type="button" class="keys-cat-pill active" data-cat-key="all" role="tab" aria-selected="true">
              <i class="fa-solid fa-layer-group"></i>
              <span>Todos</span>
            </button>
            ${groups.map(g => `
              <button type="button" class="keys-cat-pill" data-cat-key="${escapeHTML(g.key)}" role="tab" aria-selected="false">
                <i class="${escapeHTML(g.icone)}"></i>
                <span>${escapeHTML(g.nome)}</span>
              </button>
            `).join('')}
          </div>
        `;

        const shelvesHtml = groups.map(g => {
          const shelfCardsHtml = g.items.map((chave, idx) => renderKeyCardHtml(chave, idx)).join('');
          const countLabel = `${g.items.length} ${g.items.length === 1 ? 'pacote' : 'pacotes'}`;
          return `
            <section class="keys-category-shelf" data-cat-key="${escapeHTML(g.key)}">
              <div class="keys-shelf-header">
                <h3 class="keys-shelf-title">
                  <i class="${escapeHTML(g.icone)}"></i>
                  <span>${escapeHTML(g.nome)}</span>
                </h3>
                <span class="keys-shelf-count">${escapeHTML(countLabel)}</span>
              </div>
              <div class="keys-carousel-wrapper">
                <button type="button" class="keys-carousel-btn prev" aria-label="Pacote anterior">
                  <i class="fa-solid fa-chevron-left"></i>
                </button>
                <div class="loja-vips-grid loja-keys-grid">
                  ${shelfCardsHtml}
                </div>
                <button type="button" class="keys-carousel-btn next" aria-label="Próximo pacote">
                  <i class="fa-solid fa-chevron-right"></i>
                </button>
              </div>
              <div class="loja-vips-dots"></div>
            </section>
          `;
        }).join('');

        container.innerHTML = pillsHtml + shelvesHtml;

        const carouselUpdaters = new Map();
        container.querySelectorAll('.keys-carousel-wrapper').forEach(wrapper => {
          const updater = initKeysDesktopCarousel(wrapper);
          if (typeof updater === 'function') {
            carouselUpdaters.set(wrapper, updater);
          }
        });

        const pills = container.querySelectorAll('.keys-cat-pill');
        const shelves = container.querySelectorAll('.keys-category-shelf');
        pills.forEach(pill => {
          pill.addEventListener('click', () => {
            const selectedKey = pill.dataset.catKey || 'all';
            pills.forEach(p => {
              const isActive = (p === pill);
              p.classList.toggle('active', isActive);
              p.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
            shelves.forEach(shelf => {
              const show = (selectedKey === 'all' || shelf.dataset.catKey === selectedKey);
              shelf.hidden = !show;
              if (show) {
                const wrapper = shelf.querySelector('.keys-carousel-wrapper');
                const updater = wrapper ? carouselUpdaters.get(wrapper) : null;
                if (typeof updater === 'function') {
                  updater();
                  requestAnimationFrame(updater);
                }
              }
            });
          });
        });
      }
    } else {
      container.innerHTML = `
        <div class="loja-vips-grid">
          ${cardsHtml}
        </div>
        <div class="loja-vips-dots" id="loja-vips-dots"></div>
      `;
    }

    initVipsMobileCarousel();

    container.querySelectorAll('.btn-purchase-card').forEach(btn => {
      btn.addEventListener('click', () => {
        const itemId = parseInt(btn.dataset.itemId, 10);
        const tipo = btn.dataset.tipo || 'vip';
        const srvId = btn.dataset.serverId;
        
        const currentSrv = STATE.servidores.find(s => s.id === srvId);
        if (!currentSrv) return;

        const item = (tipo === 'chave')
          ? (currentSrv.chaves || []).find(c => c.id === itemId)
          : (currentSrv.vips || []).find(v => v.id === itemId);

        if (item) {
          const itemCompleto = {
            ...item,
            serverInfo: {
              id: currentSrv.id,
              nome: currentSrv.nome,
              cor: currentSrv.cor || '#7DB9DF',
              icon: currentSrv.icon || 'fa-solid fa-server'
            }
          };

          if (!STATE.nick) {
            abrirModalNick(true);
          } else {
            abrirCheckoutModal(itemCompleto, tipo);
          }
        }
      });
    });
  }

  // 7.1 RENDERIZAÇÃO DO PREVIEW 3D DO JOGADOR NO CHECKOUT (DESKTOP)
  function renderCheckoutPlayerPreview(itemData, tipoProduto = 'vip') {
    const leftCol = document.getElementById('checkout-left-col');
    const previewCard = document.getElementById('checkout-preview-card');
    const tagEl = document.getElementById('checkout-tag-text');
    const nickEl = document.getElementById('checkout-nick-text');
    const skinImg = document.getElementById('checkout-skin-3d-img');
    const desktopPlayerRow = document.getElementById('checkout-desktop-player-row');
    const desktopHeadImg = document.getElementById('checkout-desktop-head-img');
    const desktopNickText = document.getElementById('checkout-desktop-nick-text');

    if (!leftCol) return;

    const playerNick = obterNickDestinatarioAtual();
    const isPackage = (tipoProduto === 'chave');

    if (previewCard) {
      previewCard.classList.toggle('is-package', isPackage);
    }

    // 1. Atualiza imagem principal: foto do pacote (Pacotes) ou Skin 3D (VIPs)
    if (skinImg) {
      if (isPackage) {
        const pkgImg = (itemData.imagem || '').trim() || '/assets/images/logo.webp';
        skinImg.onerror = () => {
          skinImg.onerror = null;
          skinImg.src = '/assets/images/logo.webp';
        };
        skinImg.src = pkgImg;
        skinImg.alt = itemData.nome || 'Pacote';
      } else {
        skinImg.onerror = () => {
          skinImg.onerror = null;
          skinImg.src = 'https://mc-heads.net/body/MHF_Steve/right';
        };
        skinImg.src = `https://mc-heads.net/body/${encodeURIComponent(playerNick)}/right`;
        skinImg.alt = 'Skin 3D';
      }
    }

    if (desktopPlayerRow) {
      desktopPlayerRow.hidden = !isPackage;
    }
    if (isPackage) {
      if (desktopHeadImg) {
        desktopHeadImg.src = `https://mc-heads.net/avatar/${encodeURIComponent(playerNick)}`;
      }
      if (desktopNickText) {
        desktopNickText.textContent = playerNick;
      }
    }

    // 2. Extrai Cores e Informações da Tag
    const tagColors = extractVipTagColors(itemData);
    const c1 = tagColors.cor1 || '#38bdf8';
    const c2 = tagColors.cor2 || c1;
    const isGrad = tagColors.isGradient;
    const corTipo = (itemData.cor_tipo || 'colorwheel').toLowerCase();
    const corString = (itemData.cor_string || '').trim();

    // 3. Monta o HTML da Tag e do Nick SEM colchetes "[]"
    let tagHtml = '';
    const nickStyle = `color: ${escapeHTML(c1)}; font-weight: 400;`;

    if (tipoProduto === 'chave') {
      const nomeChave = (itemData.nome || 'PACOTE').toUpperCase();
      if (isGrad) {
        tagHtml = `<span style="background: linear-gradient(135deg, ${escapeHTML(c1)}, ${escapeHTML(c2)}); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; font-weight: 800;">${escapeHTML(nomeChave)}</span>`;
      } else {
        tagHtml = `<span style="color: ${escapeHTML(c1)}; font-weight: 800;">${escapeHTML(nomeChave)}</span>`;
      }
    } else {
      if (corTipo === 'string' && corString) {
        const cleanStr = corString.replace(/[\[\]]/g, '').trim();
        const parsed = parseMinecraftString(cleanStr);
        if (parsed) {
          tagHtml = `<strong style="font-weight: 800;">${parsed}</strong>`;
        }
      }
      
      if (!tagHtml) {
        const nomeVip = (itemData.nome || 'VIP').replace(/^vip\s*/i, '').trim() || 'VIP';
        const tagName = nomeVip.toUpperCase();
        if (isGrad) {
          tagHtml = `<span style="background: linear-gradient(135deg, ${escapeHTML(c1)}, ${escapeHTML(c2)}); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; font-weight: 800;">${escapeHTML(tagName)}</span>`;
        } else {
          tagHtml = `<span style="color: ${escapeHTML(c1)}; font-weight: 800;">${escapeHTML(tagName)}</span>`;
        }
      }
    }

    if (tagEl) {
      tagEl.innerHTML = tagHtml;
    }
    if (nickEl) {
      nickEl.hidden = isPackage;
      nickEl.innerHTML = isPackage ? '' : `<span style="${nickStyle}">${escapeHTML(playerNick)}</span>`;
    }
  }

  function obterQuantidadeAtual() {
    return (STATE.currentOrder.tipoProduto === 'chave' && STATE.currentOrder.permiteMultiplo)
      ? (STATE.currentOrder.quantidade || 1)
      : 1;
  }

  // 8. CONTROLE DO MODAL DE CHECKOUT MULTI-MÉTODO
  function abrirCheckoutModal(itemData, tipoProduto = 'vip') {
    const permiteMultiplo = (tipoProduto === 'chave')
      ? (Boolean(itemData) && itemData.permite_multiplo !== false && itemData.permite_multiplo !== 0 && itemData.permite_multiplo !== '0')
      : false;

    STATE.currentOrder.itemData = itemData;
    STATE.currentOrder.vipData = itemData; // compatibilidade
    STATE.currentOrder.tipoProduto = tipoProduto;
    STATE.currentOrder.permiteMultiplo = permiteMultiplo;
    STATE.currentOrder.quantidade = 1;
    STATE.currentOrder.txid = null;
    STATE.currentOrder.giftNick = '';
    removerCupom(false); // Reset limpo do cupom

    const dialog = document.getElementById('modal-pix-overlay');
    const headerTitle = document.getElementById('pix-modal-header-title');
    const orderSummaryBox = document.getElementById('pix-order-summary-box');
    const summaryAvatar = document.getElementById('summary-avatar-img');
    const summaryNick = document.getElementById('summary-nick-display');
    const summaryServerVip = document.getElementById('summary-server-vip');
    const methodsNav = document.getElementById('checkout-methods-nav');
    const couponBox = document.getElementById('coupon-input-container');
    const quantityGroup = document.getElementById('checkout-quantity-group');
    const inputQty = document.getElementById('input-item-quantity');

    const stateSuccess = document.getElementById('pix-success-state');
    const stateError = document.getElementById('pix-error-state');

    if (!dialog) return;

    limparTimersCheckout();

    if (headerTitle) headerTitle.textContent = (tipoProduto === 'chave') ? 'Finalizar Compra de Pacotes' : 'Finalizar Compra';
    if (orderSummaryBox) orderSummaryBox.hidden = false;
    if (couponBox) couponBox.hidden = false;
    if (methodsNav) methodsNav.hidden = false;
    if (summaryAvatar) summaryAvatar.src = `https://mc-heads.net/avatar/${encodeURIComponent(obterNickDestinatarioAtual())}`;
    if (summaryNick) summaryNick.textContent = obterNickDestinatarioAtual();
    atualizarEstadoPresenteCheckout();
    
    // Controle do seletor de quantidade (apenas para chaves que permitem múltiplas unidades)
    if (quantityGroup) {
      quantityGroup.hidden = !(tipoProduto === 'chave' && STATE.currentOrder.permiteMultiplo === true);
    }
    if (inputQty) {
      inputQty.value = 1;
    }

    if (summaryServerVip) {
      const serverColor = (itemData.serverInfo && itemData.serverInfo.cor ? itemData.serverInfo.cor : '#38bdf8').trim();
      const cor1 = (itemData.cor1 || '#ffffff').trim();
      const cor2 = (itemData.cor2 || '#ffffff').trim();
      const hasCustomGradient = cor1 && cor2 && (cor1.toLowerCase() !== cor2.toLowerCase()) && (cor1 !== '#ffffff' || cor2 !== '#ffffff');

      const serverHtml = `<span style="color: ${escapeHTML(serverColor)}; font-weight: 700;">${escapeHTML(itemData.serverInfo ? itemData.serverInfo.nome : '')}</span>`;
      const itemTextStyle = hasCustomGradient
        ? `background: linear-gradient(135deg, ${escapeHTML(cor1)}, ${escapeHTML(cor2)}); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; font-weight: 800;`
        : `color: ${escapeHTML(cor1)}; font-weight: 800;`;
      const itemHtml = `<span style="${itemTextStyle}">${escapeHTML(itemData.nome)}</span>`;

      summaryServerVip.innerHTML = `${serverHtml} <span style="color: rgba(255, 255, 255, 0.35); margin: 0 4px;">•</span> ${itemHtml}`;
      const summaryServerVipMob = document.getElementById('summary-server-vip-mobile');
      if (summaryServerVipMob) summaryServerVipMob.innerHTML = summaryServerVip.innerHTML;
    }

    renderCheckoutPlayerPreview(itemData, tipoProduto);
    
    atualizarPrecoSumario();

    if (stateSuccess) stateSuccess.hidden = true;
    if (stateError) stateError.hidden = true;

    // Reset do form de cartão
    const precoBase = obterPrecoAtualItem();
    resetCardForm(precoBase);

    // Abre o modal
    dialog.hidden = false;
    document.body.style.overflow = 'hidden';

    // Inicia sem método pré-selecionado (o usuário deve escolher uma opção)
    switchPaymentMethod(null);
  }

  function alterarQuantidade(delta) {
    if (STATE.currentOrder.tipoProduto !== 'chave' || !STATE.currentOrder.permiteMultiplo) {
      STATE.currentOrder.quantidade = 1;
      const inputQty = document.getElementById('input-item-quantity');
      if (inputQty) inputQty.value = 1;
      return;
    }

    let novaQtd = (STATE.currentOrder.quantidade || 1) + delta;
    if (novaQtd < 1) novaQtd = 1;
    if (novaQtd > 100) novaQtd = 100;

    STATE.currentOrder.quantidade = novaQtd;
    const inputQty = document.getElementById('input-item-quantity');
    if (inputQty) inputQty.value = novaQtd;

    atualizarPrecoSumario();

    // Se cupom estiver aplicado, revalida com nova quantidade
    if (STATE.appliedCoupon && STATE.appliedCoupon.cupom) {
      aplicarCupom(STATE.appliedCoupon.cupom);
    } else {
      if (STATE.activePaymentMethod === 'pix') {
        STATE.currentOrder.txid = null;
        gerarCobrancaPix(STATE.currentOrder.itemData);
      } else if (STATE.activePaymentMethod === 'card') {
        const inputCardNum = document.getElementById('card-number');
        if (inputCardNum && inputCardNum.value) {
          onCardNumberInput(inputCardNum.value);
        } else {
          resetInstallmentsSelect(obterPrecoAtualItem());
        }
      }
    }
  }

  function obterPrecoAtualItem() {
    const item = STATE.currentOrder.itemData || STATE.currentOrder.vipData;
    if (!item) return 0;

    const precoUnitario = Number(item.preco);
    const qtd = obterQuantidadeAtual();
    const totalBruto = precoUnitario * qtd;

    if (STATE.appliedCoupon && STATE.appliedCoupon.porcentagem) {
      const pct = Number(STATE.appliedCoupon.porcentagem);
      const desc = Number((totalBruto * (pct / 100)).toFixed(2));
      return Math.max(0.01, Number((totalBruto - desc).toFixed(2)));
    }

    return totalBruto;
  }

  function atualizarPrecoSumario() {
    const summaryPrice = document.getElementById('summary-price-display');
    const item = STATE.currentOrder.itemData || STATE.currentOrder.vipData;
    if (!summaryPrice || !item) return;

    const precoUnitario = Number(item.preco);
    const qtd = obterQuantidadeAtual();
    const precoOriginalTotal = precoUnitario * qtd;
    const precoFinalTotal = obterPrecoAtualItem();

    if (STATE.appliedCoupon && precoFinalTotal < precoOriginalTotal) {
      summaryPrice.innerHTML = `
        <span class="summary-amount-original">R$ ${precoOriginalTotal.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</span>
        <span class="summary-amount-discounted">R$ ${precoFinalTotal.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</span>
      `;
    } else {
      summaryPrice.innerHTML = `R$ ${precoOriginalTotal.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

    const summaryPriceMob = document.getElementById('summary-price-display-mobile');
    if (summaryPriceMob) {
      summaryPriceMob.innerHTML = summaryPrice.innerHTML;
    }



    // Atualiza label do botão de cartão
    const btnCardLabel = document.getElementById('btn-card-label');
    if (btnCardLabel) {
      btnCardLabel.textContent = `Pagar R$ ${precoFinalTotal.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }
  }

  // 8.1 TROCA MODULAR DE MÉTODO DE PAGAMENTO
  function switchPaymentMethod(methodName) {
    STATE.activePaymentMethod = methodName || null;

    // Atualiza botões da barra de navegação de métodos
    const methodBtns = document.querySelectorAll('.method-nav-btn');
    methodBtns.forEach(btn => {
      const isTarget = Boolean(methodName && btn.dataset.method === methodName);
      btn.classList.toggle('active', isTarget);
    });

    // Exibe o painel correspondente
    const panelPix = document.getElementById('panel-method-pix');
    const panelCard = document.getElementById('panel-method-card');
    const panelIntl = document.getElementById('panel-method-international');

    if (panelPix) panelPix.hidden = (methodName !== 'pix');
    if (panelCard) panelCard.hidden = (methodName !== 'card');
    if (panelIntl) panelIntl.hidden = (methodName !== 'international');

    if (methodName === 'pix') {
      const item = STATE.currentOrder.itemData || STATE.currentOrder.vipData;
      if (!STATE.currentOrder.txid && item) {
        gerarCobrancaPix(item);
      }
    } else if (methodName === 'card') {
      const inputCardNum = document.getElementById('card-number');
      if (inputCardNum && inputCardNum.value) {
        onCardNumberInput(inputCardNum.value);
      }
    } else if (methodName === 'international') {
      resetInternationalForm();
    }
  }

  // 8.2 GERENCIAMENTO DE CUPOM DE DESCONTO
  function setupCouponHandlers() {
    const btnApply = document.getElementById('btn-apply-coupon');
    const inputCode = document.getElementById('input-coupon-code');
    const btnRemove = document.getElementById('btn-remove-coupon');

    if (btnApply) {
      btnApply.addEventListener('click', () => {
        const code = inputCode ? inputCode.value.trim() : '';
        if (code) aplicarCupom(code);
      });
    }

    if (inputCode) {
      inputCode.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          const code = inputCode.value.trim();
          if (code) aplicarCupom(code);
        }
      });
    }

    if (btnRemove) {
      btnRemove.addEventListener('click', () => removerCupom(true));
    }
  }

  async function aplicarCupom(cupomCodigo) {
    const inputRow = document.getElementById('coupon-input-row');
    const successPill = document.getElementById('coupon-success-pill');
    const tagDisplay = document.getElementById('applied-coupon-tag');
    const percentDisplay = document.getElementById('applied-discount-percent');
    const errorMsg = document.getElementById('coupon-error-msg');
    const errorLabel = document.getElementById('coupon-error-label');
    const btnApplyText = document.getElementById('btn-apply-coupon-text');
    const btnApplySpinner = document.getElementById('btn-apply-coupon-spinner');
    const btnApply = document.getElementById('btn-apply-coupon');

    const item = STATE.currentOrder.itemData || STATE.currentOrder.vipData;
    if (!item) return;

    if (errorMsg) errorMsg.hidden = true;
    if (btnApply) btnApply.disabled = true;
    if (btnApplyText) btnApplyText.hidden = true;
    if (btnApplySpinner) btnApplySpinner.hidden = false;

    try {
      const res = await fetch('/api/loja/validar_cupom.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          cupom: cupomCodigo,
          tipo_produto: STATE.currentOrder.tipoProduto || 'vip',
          quantidade: obterQuantidadeAtual(),
          vip_id: item.id,
          chave_id: item.id
        })
      });

      let data = null;
      try {
        data = await res.json();
      } catch (jsonErr) {
        throw new Error(`Erro na resposta do servidor (HTTP ${res.status}).`);
      }

      if (!res.ok || data.erro || !data.success) {
        throw new Error(data.erro || 'Cupom inválido ou expirado.');
      }

      // Cupom Válido!
      STATE.appliedCoupon = data;

      if (inputRow) inputRow.hidden = true;
      if (successPill) successPill.hidden = false;
      if (tagDisplay) tagDisplay.textContent = data.cupom;
      if (percentDisplay) percentDisplay.textContent = `${Number(data.porcentagem).toLocaleString('pt-BR')}%`;

      atualizarPrecoSumario();

      // Recalcula PIX ou Cartão
      if (STATE.activePaymentMethod === 'pix') {
        STATE.currentOrder.txid = null;
        gerarCobrancaPix(item);
      } else if (STATE.activePaymentMethod === 'card') {
        const inputCardNum = document.getElementById('card-number');
        if (inputCardNum && inputCardNum.value) {
          onCardNumberInput(inputCardNum.value);
        } else {
          resetInstallmentsSelect(data.preco_final);
        }
      }

    } catch (err) {
      console.warn('Erro ao aplicar cupom:', err);
      if (errorMsg && errorLabel) {
        errorLabel.textContent = err.message || 'Cupom inválido ou expirado.';
        errorMsg.hidden = false;
      }
    } finally {
      if (btnApply) btnApply.disabled = false;
      if (btnApplyText) btnApplyText.hidden = false;
      if (btnApplySpinner) btnApplySpinner.hidden = true;
    }
  }

  function removerCupom(recriarPagamento = true) {
    STATE.appliedCoupon = null;

    const inputRow = document.getElementById('coupon-input-row');
    const inputCode = document.getElementById('input-coupon-code');
    const successPill = document.getElementById('coupon-success-pill');
    const errorMsg = document.getElementById('coupon-error-msg');

    if (inputRow) inputRow.hidden = false;
    if (inputCode) inputCode.value = '';
    if (successPill) successPill.hidden = true;
    if (errorMsg) errorMsg.hidden = true;

    atualizarPrecoSumario();

    const item = STATE.currentOrder.itemData || STATE.currentOrder.vipData;
    if (recriarPagamento && item) {
      if (STATE.activePaymentMethod === 'pix') {
        STATE.currentOrder.txid = null;
        gerarCobrancaPix(item);
      } else if (STATE.activePaymentMethod === 'card') {
        const inputCardNum = document.getElementById('card-number');
        if (inputCardNum && inputCardNum.value) {
          onCardNumberInput(inputCardNum.value);
        } else {
          resetInstallmentsSelect(obterPrecoAtualItem());
        }
      }
    }
  }

  function fecharModalCheckout() {
    limparTimersCheckout();
    const dialog = document.getElementById('modal-pix-overlay');
    if (dialog) dialog.hidden = true;
    document.body.style.overflow = '';
  }

  // 9. FLUXO DE PAGAMENTO: PIX
  async function gerarCobrancaPix(itemData) {
    const item = itemData || STATE.currentOrder.itemData || STATE.currentOrder.vipData;
    if (!item) return;

    const stateLoading = document.getElementById('pix-loading-state');
    const stateReady = document.getElementById('pix-ready-state');
    const stateError = document.getElementById('pix-error-state');

    if (stateLoading) stateLoading.hidden = false;
    if (stateReady) stateReady.hidden = true;
    if (stateError) stateError.hidden = true;

    try {
      const payload = {
        nick: STATE.nick,
        destinatario: STATE.currentOrder.giftNick || '',
        tipo_conta: STATE.tipoConta,
        servidor: item.serverInfo ? item.serverInfo.nome : '',
        tipo_produto: STATE.currentOrder.tipoProduto || 'vip',
        quantidade: obterQuantidadeAtual(),
        vip_id: item.id,
        chave_id: item.id,
        vip_nome: item.nome,
        valor: obterPrecoAtualItem(),
        cupom: STATE.appliedCoupon ? STATE.appliedCoupon.cupom : ''
      };

      const res = await fetch('/api/loja/criar_pix.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });

      let data = null;
      try {
        data = await res.json();
      } catch (jsonErr) {
        throw new Error(`Erro na resposta do servidor (HTTP ${res.status}).`);
      }

      if (!res.ok || data.erro || !data.txid) {
        throw new Error(data.erro || 'Falha ao criar transação PIX.');
      }

      STATE.currentOrder.txid = data.txid;

      const qrImg = document.getElementById('pix-qrcode-img');
      const inputCopiaCola = document.getElementById('input-pix-copiacola');

      const pixCode = String(data.pix_copia_cola || data.qr_code || '').trim();
      const pixBase64 = String(data.pix_qr_base64 || data.qr_code_base64 || '').trim();

      if (qrImg) {
        if (pixBase64) {
          if (pixBase64.startsWith('data:image')) {
            qrImg.src = pixBase64;
          } else if (pixBase64.startsWith('PHN2Zy') || pixBase64.startsWith('<svg')) {
            qrImg.src = `data:image/svg+xml;base64,${pixBase64.replace(/^data:image\/svg\+xml;base64,/, '')}`;
          } else {
            qrImg.src = `data:image/png;base64,${pixBase64}`;
          }
        } else if (pixCode) {
          qrImg.src = `https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=${encodeURIComponent(pixCode)}`;
        }
      }

      if (inputCopiaCola) {
        inputCopiaCola.value = pixCode;
      }

      if (stateLoading) stateLoading.hidden = true;
      if (stateReady) stateReady.hidden = false;

      iniciarCountdownPix(15 * 60, data.expira_em);
      iniciarPollingPix(data.txid);

    } catch (err) {
      console.error('Erro PIX:', err);
      if (stateLoading) stateLoading.hidden = true;
      if (stateError) {
        const title = document.getElementById('pix-error-title');
        const desc = document.getElementById('pix-error-desc');
        if (title) title.textContent = 'Erro na Cobrança';
        if (desc) desc.textContent = err.message || 'Não foi possível gerar a chave PIX.';
        stateError.hidden = false;
      }
    }
  }

  // 10. FLUXO DE PAGAMENTO: CARTÃO DE CRÉDITO
  function setupCardFormHandlers() {
    const inputCardNum = document.getElementById('card-number');
    const inputExpiry = document.getElementById('card-expiry');
    const inputCvv = document.getElementById('card-cvv');
    const inputCpf = document.getElementById('card-cpf');
    const selectInstallments = document.getElementById('card-installments');
    const formCard = document.getElementById('form-card-checkout');

    // Máscara do Cartão e listener de BIN para parcelamento dinâmico
    if (inputCardNum) {
      let binDebounce = null;
      inputCardNum.addEventListener('input', (e) => {
        let val = e.target.value.replace(/\D/g, '').substring(0, 16);
        val = val.replace(/(\d{4})(?=\d)/g, '$1 ');
        e.target.value = val;

        clearTimeout(binDebounce);
        binDebounce = setTimeout(() => onCardNumberInput(val), 250);
      });
    }

    // Máscara de Validade (MM/AA)
    if (inputExpiry) {
      inputExpiry.addEventListener('input', (e) => {
        let val = e.target.value.replace(/\D/g, '').substring(0, 4);
        if (val.length >= 3) {
          val = val.substring(0, 2) + '/' + val.substring(2);
        }
        e.target.value = val;
      });
    }

    // Máscara de CVV
    if (inputCvv) {
      inputCvv.addEventListener('input', (e) => {
        e.target.value = e.target.value.replace(/\D/g, '').substring(0, 4);
      });
    }

    // Máscara de CPF (000.000.000-00)
    if (inputCpf) {
      inputCpf.addEventListener('input', (e) => {
        let val = e.target.value.replace(/\D/g, '').substring(0, 11);
        if (val.length > 9) {
          val = val.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/, '$1.$2.$3-$4');
        } else if (val.length > 6) {
          val = val.replace(/(\d{3})(\d{3})(\d{1,3})/, '$1.$2.$3');
        } else if (val.length > 3) {
          val = val.replace(/(\d{3})(\d{1,3})/, '$1.$2');
        }
        e.target.value = val;
      });
    }

    // Atualiza texto do botão de pagamento ao trocar de parcela
    if (selectInstallments) {
      selectInstallments.addEventListener('change', () => {
        atualizarTextoBotaoCartao();
      });
    }

    // Submissão do Formulário de Cartão
    if (formCard) {
      formCard.addEventListener('submit', (e) => {
        e.preventDefault();
        processarPagamentoCartao();
      });
    }
  }

  // 10.1 IDENTIFICAÇÃO DE BANDEIRA E PARCELAMENTO POR BIN
  async function onCardNumberInput(cardNumberFormatted) {
    const cleanNumber = cardNumberFormatted.replace(/\D/g, '');
    const iconContainer = document.getElementById('card-brand-icon');

    if (cleanNumber.length < 6) {
      if (iconContainer) iconContainer.innerHTML = '<i class="fa-solid fa-credit-card"></i>';
      STATE.currentOrder.cardPaymentMethodId = '';
      STATE.currentOrder.cardIssuerId = '';
      resetInstallmentsSelect(obterPrecoAtualItem());
      return;
    }

    const bin = cleanNumber.substring(0, 6);

    if (!STATE.mpInstance && STATE.mpPublicKey && window.MercadoPago) {
      try {
        STATE.mpInstance = new window.MercadoPago(STATE.mpPublicKey, { locale: 'pt-BR' });
      } catch (e) {}
    }

    if (!STATE.mpInstance) return;

    try {
      // 1. Detecta bandeira
      const pmRes = await STATE.mpInstance.getPaymentMethods({ bin });
      if (pmRes && pmRes.results && pmRes.results.length > 0) {
        const pm = pmRes.results[0];
        STATE.currentOrder.cardPaymentMethodId = pm.id;
        if (iconContainer && pm.secure_thumbnail) {
          iconContainer.innerHTML = `<img src="${pm.secure_thumbnail}" alt="${pm.name}" class="brand-badge-img">`;
        }
      }

      // 2. Consulta parcelas com juros calculados pelo Mercado Pago
      const vipPreco = obterPrecoAtualItem();
      if (vipPreco > 0) {
        const instRes = await STATE.mpInstance.getInstallments({ amount: String(vipPreco), bin });
        if (instRes && instRes.length > 0) {
          const payerCosts = instRes[0].payer_costs || [];
          STATE.currentOrder.cardIssuerId = instRes[0].issuer?.id || '';
          STATE.currentOrder.cardInstallmentsData = payerCosts;
          renderInstallmentsSelect(payerCosts, vipPreco);
        }
      }
    } catch (e) {
      console.warn('Aviso: Falha na consulta de BIN do cartão:', e);
    }
  }

  function resetInstallmentsSelect(basePrice = 0) {
    const select = document.getElementById('card-installments');
    if (!select) return;
    const formatted = Number(basePrice).toLocaleString('pt-BR', { minimumFractionDigits: 2 });
    select.innerHTML = `<option value="1">1x de R$ ${formatted} (À vista sem juros)</option>`;
    atualizarTextoBotaoCartao();
  }

  function renderInstallmentsSelect(payerCosts, basePrice) {
    const select = document.getElementById('card-installments');
    if (!select) return;

    if (!payerCosts || payerCosts.length === 0) {
      resetInstallmentsSelect(basePrice);
      return;
    }

    const MAX_PARCELAS = 3;
    let optionsHtml = '';
    payerCosts.filter(cost => cost.installments <= MAX_PARCELAS).forEach(cost => {
      const n = cost.installments;
      const installmentVal = Number(cost.installment_amount).toLocaleString('pt-BR', { minimumFractionDigits: 2 });
      const totalVal = Number(cost.total_amount).toLocaleString('pt-BR', { minimumFractionDigits: 2 });
      const isSemJuros = (cost.installment_rate === 0);

      let label = `${n}x de R$ ${installmentVal}`;
      if (isSemJuros) {
        label += (n === 1) ? ' (À vista sem juros)' : ' (Sem juros)';
      } else {
        label += ` (Total: R$ ${totalVal})`;
      }

      optionsHtml += `<option value="${n}" data-total="${cost.total_amount}" data-installment-val="${cost.installment_amount}">${label}</option>`;
    });

    select.innerHTML = optionsHtml;
    atualizarTextoBotaoCartao();
  }

  function atualizarTextoBotaoCartao() {
    const select = document.getElementById('card-installments');
    const btnLabel = document.getElementById('btn-card-label');
    if (!select || !btnLabel) return;

    const selectedOption = select.options[select.selectedIndex];
    if (selectedOption) {
      const total = selectedOption.dataset.total;
      if (total) {
        btnLabel.textContent = `Pagar R$ ${Number(total).toLocaleString('pt-BR', { minimumFractionDigits: 2 })}`;
        return;
      }
    }

    const basePrice = obterPrecoAtualItem();
    btnLabel.textContent = `Pagar R$ ${basePrice.toLocaleString('pt-BR', { minimumFractionDigits: 2 })}`;
  }

  function resetCardForm(basePrice = 0) {
    const form = document.getElementById('form-card-checkout');
    if (form) form.reset();

    const iconContainer = document.getElementById('card-brand-icon');
    if (iconContainer) iconContainer.innerHTML = '<i class="fa-solid fa-credit-card"></i>';

    const errorBox = document.getElementById('card-error-box');
    if (errorBox) errorBox.hidden = true;

    setCardButtonLoading(false);
    resetInstallmentsSelect(basePrice);
  }

  function setCardButtonLoading(isLoading) {
    const btn = document.getElementById('btn-submit-card');
    const spinner = document.getElementById('btn-card-spinner');
    const icon = document.getElementById('btn-card-lock-icon');

    if (btn) btn.disabled = isLoading;
    if (spinner) spinner.hidden = !isLoading;
    if (icon) icon.hidden = isLoading;
  }

  // 10.2 PROCESSAMENTO SEGURO DO CARTÃO (TOKENIZAÇÃO + BACKEND)
  async function processarPagamentoCartao() {
    const errorBox = document.getElementById('card-error-box');
    const errorMsg = document.getElementById('card-error-msg');
    if (errorBox) errorBox.hidden = true;

    const inputCardNum = document.getElementById('card-number');
    const inputName = document.getElementById('card-holder-name');
    const inputExpiry = document.getElementById('card-expiry');
    const inputCvv = document.getElementById('card-cvv');
    const inputCpf = document.getElementById('card-cpf');
    const inputEmail = document.getElementById('card-email');
    const selectInstallments = document.getElementById('card-installments');

    const cardNum = (inputCardNum ? inputCardNum.value : '').replace(/\D/g, '');
    const cardholderName = (inputName ? inputName.value : '').trim();
    const expiry = (inputExpiry ? inputExpiry.value : '').trim();
    const cvv = (inputCvv ? inputCvv.value : '').trim();
    const cpf = (inputCpf ? inputCpf.value : '').replace(/\D/g, '');
    const email = (inputEmail ? inputEmail.value : '').trim();
    const installments = parseInt(selectInstallments ? selectInstallments.value : '1', 10) || 1;

    // Validações básicas no cliente
    if (cardNum.length < 13 || cardNum.length > 19) {
      exibirErroCartao('Informe um número de cartão de crédito válido.');
      return;
    }

    if (!cardholderName || cardholderName.length < 3) {
      exibirErroCartao('Informe o nome impresso no cartão.');
      return;
    }

    const expiryParts = expiry.split('/');
    if (expiryParts.length !== 2 || expiryParts[0].length !== 2 || expiryParts[1].length !== 2) {
      exibirErroCartao('Informe a validade no formato MM/AA.');
      return;
    }

    const expMonth = expiryParts[0];
    const expYear = '20' + expiryParts[1];

    if (cvv.length < 3 || cvv.length > 4) {
      exibirErroCartao('Informe o código de segurança (CVV) de 3 ou 4 dígitos.');
      return;
    }

    if (cpf.length !== 11) {
      exibirErroCartao('Informe um CPF válido com 11 dígitos.');
      return;
    }

    if (!email || !email.includes('@') || !email.includes('.')) {
      exibirErroCartao('Informe um e-mail válido para receber o comprovante.');
      return;
    }

    const item = STATE.currentOrder.itemData || STATE.currentOrder.vipData;
    if (!item) {
      exibirErroCartao('Sessão de compra expirada. Selecione o pacote novamente.');
      return;
    }

    setCardButtonLoading(true);

    try {
      // 1. Gera Device ID Antifraude
      let deviceId = '';
      if (window.MP_DEVICE_SESSION_ID) {
        deviceId = window.MP_DEVICE_SESSION_ID;
      } else {
        const securityInput = document.querySelector('input[name="MP_DEVICE_SESSION_ID"]');
        if (securityInput) deviceId = securityInput.value;
      }

      // 2. Tokenização no SDK do Mercado Pago
      if (!STATE.mpInstance && STATE.mpPublicKey && window.MercadoPago) {
        STATE.mpInstance = new window.MercadoPago(STATE.mpPublicKey, { locale: 'pt-BR' });
      }

      let cardToken = '';

      if (STATE.mpInstance) {
        try {
          const tokenRes = await STATE.mpInstance.createCardToken({
            cardNumber: cardNum,
            cardholderName: cardholderName,
            cardExpirationMonth: expMonth,
            cardExpirationYear: expYear,
            securityCode: cvv,
            identificationType: 'CPF',
            identificationNumber: cpf
          });

          if (tokenRes && tokenRes.id) {
            cardToken = tokenRes.id;
          } else {
            throw new Error('Não foi possível validar o cartão com a operadora.');
          }
        } catch (tokenErr) {
          console.error('Erro na tokenização MP:', tokenErr);
          throw new Error('Dados do cartão inválidos ou recusados pela operadora.');
        }
      } else {
        throw new Error('Serviço de tokenização do gateway de pagamento indisponível no momento.');
      }

      // 3. Envio seguro ao Backend PHP (sem trafegar número bruto do cartão)
      const payload = {
        token: cardToken,
        cardholder_name: cardholderName,
        email: email,
        cpf: cpf,
        installments: installments,
        payment_method_id: STATE.currentOrder.cardPaymentMethodId || 'credit_card',
        issuer_id: STATE.currentOrder.cardIssuerId || '',
        device_id: deviceId,
        nick: STATE.nick,
        destinatario: STATE.currentOrder.giftNick || '',
        tipo_conta: STATE.tipoConta,
        servidor: item.serverInfo ? item.serverInfo.nome : '',
        tipo_produto: STATE.currentOrder.tipoProduto || 'vip',
        quantidade: obterQuantidadeAtual(),
        vip_id: item.id,
        chave_id: item.id,
        vip_nome: item.nome,
        cupom: STATE.appliedCoupon ? STATE.appliedCoupon.cupom : ''
      };

      const res = await fetch('/api/loja/criar_cartao.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });

      let data = null;
      try {
        data = await res.json();
      } catch (jsonErr) {
        throw new Error(`Erro na resposta do servidor (HTTP ${res.status}).`);
      }

      if (!res.ok || data.erro || !data.success) {
        throw new Error(data.erro || 'Pagamento recusado pela operadora.');
      }

      // Pagamento aprovado com sucesso!
      setCardButtonLoading(false);
      exibirSucessoCheckout({
        ...data,
        metodo: 'Cartão de Crédito'
      });

    } catch (err) {
      console.error('Erro no pagamento com cartão:', err);
      setCardButtonLoading(false);
      exibirErroCartao(err.message || 'Não foi possível processar o pagamento com cartão.');
    }
  }

  function exibirErroCartao(msg) {
    const errorBox = document.getElementById('card-error-box');
    const errorMsg = document.getElementById('card-error-msg');
    if (errorMsg) errorMsg.textContent = msg;
    if (errorBox) errorBox.hidden = false;
  }

  // 10.3 FLUXO DE PAGAMENTO: CHECKOUT PRO INTERNACIONAL
  function setupInternationalHandlers() {
    const formIntl = document.getElementById('form-international-checkout');
    if (formIntl) {
      formIntl.addEventListener('submit', (e) => {
        e.preventDefault();
        processarCheckoutInternacional();
      });
    }

    const btnCheckStatus = document.getElementById('btn-check-intl-status');
    if (btnCheckStatus) {
      btnCheckStatus.addEventListener('click', () => {
        if (STATE.currentOrder.txid) {
          verificarStatusManualmente(STATE.currentOrder.txid);
        }
      });
    }
  }

  function resetInternationalForm() {
    const form = document.getElementById('form-international-checkout');
    const waitingState = document.getElementById('intl-waiting-state');
    const errorBox = document.getElementById('intl-error-box');

    if (form) form.hidden = false;
    if (waitingState) waitingState.hidden = true;
    if (errorBox) errorBox.hidden = true;
  }

  async function processarCheckoutInternacional() {
    const inputEmail = document.getElementById('intl-email');
    const errorBox = document.getElementById('intl-error-box');
    const errorMsg = document.getElementById('intl-error-msg');
    const btnSubmit = document.getElementById('btn-submit-intl');
    const spinner = document.getElementById('btn-intl-spinner');
    const icon = document.getElementById('btn-intl-icon');
    const waitingState = document.getElementById('intl-waiting-state');
    const form = document.getElementById('form-international-checkout');

    if (errorBox) errorBox.hidden = true;

    const email = inputEmail ? inputEmail.value.trim() : '';
    if (!email || !email.includes('@') || !email.includes('.')) {
      if (errorBox && errorMsg) {
        errorMsg.textContent = 'Please enter a valid email address.';
        errorBox.hidden = false;
      }
      return;
    }

    const item = STATE.currentOrder.itemData || STATE.currentOrder.vipData;
    if (!item) {
      if (errorBox && errorMsg) {
        errorMsg.textContent = 'No item selected.';
        errorBox.hidden = false;
      }
      return;
    }

    if (btnSubmit) btnSubmit.disabled = true;
    if (spinner) spinner.hidden = false;
    if (icon) icon.hidden = true;

    try {
      const payload = {
        nick: STATE.nick,
        destinatario: STATE.currentOrder.giftNick || '',
        tipo_conta: STATE.tipoConta,
        servidor: item.serverInfo ? item.serverInfo.nome : '',
        tipo_produto: STATE.currentOrder.tipoProduto || 'vip',
        quantidade: obterQuantidadeAtual(),
        vip_id: item.id,
        chave_id: item.id,
        email: email,
        cupom: STATE.appliedCoupon ? STATE.appliedCoupon.cupom : ''
      };

      const res = await fetch('/api/loja/criar_checkout_internacional.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });

      let data = null;
      try {
        data = await res.json();
      } catch (jsonErr) {
        throw new Error(`Erro na resposta do servidor (HTTP ${res.status}).`);
      }

      if (!res.ok || data.erro || !data.init_point) {
        throw new Error(data.erro || 'Failed to create international payment preference.');
      }

      STATE.currentOrder.txid = data.txid;

      const btnReopen = document.getElementById('btn-reopen-checkout-pro');
      if (btnReopen) btnReopen.href = data.init_point;

      if (form) form.hidden = true;
      if (waitingState) waitingState.hidden = false;

      // Inicia contagem regressiva e polling (janela de 2 horas para Checkout Pro)
      iniciarCountdownPix(2 * 3600);
      iniciarPollingPix(data.txid, 2 * 60 * 60 * 1000);

      // Redirecionamento na mesma aba para o Checkout Pro
      window.location.href = data.init_point;

    } catch (err) {
      console.error('Erro no checkout internacional:', err);
      if (errorBox && errorMsg) {
        errorMsg.textContent = err.message || 'Error communicating with payment gateway.';
        errorBox.hidden = false;
      }
    } finally {
      if (btnSubmit) btnSubmit.disabled = false;
      if (spinner) spinner.hidden = true;
      if (icon) icon.hidden = false;
    }
  }

  async function verificarStatusManualmente(txid) {
    try {
      const res = await fetch(`/api/loja/checar_status.php?txid=${encodeURIComponent(txid)}`);
      if (!res.ok) return;
      const data = await res.json();
      if (data.status === 'pago' || data.status === 'approved' || data.aprovado === true) {
        pararPollingPix();
        exibirSucessoCheckout({
          ...data,
          metodo: 'Checkout Pro Internacional'
        });
      }
    } catch (e) {}
  }

  // 10.4 DETECÇÃO INTELIGENTE DE LOCALIDADE E RETORNO DE CHECKOUT PRO
  async function verificarLocalidadeEstrangeira() {
    try {
      const tz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
      const lang = (navigator.languages && navigator.languages.length) ? navigator.languages[0] : (navigator.language || '');

      const res = await fetch(`/api/loja/localidade.php?tz=${encodeURIComponent(tz)}&lang=${encodeURIComponent(lang)}`);
      if (!res.ok) return;

      const data = await res.json();
      if (data.sugestao === 'internacional') {
        const banner = document.getElementById('loja-locality-banner');
        if (banner) {
          banner.hidden = false;
          banner.style.display = 'flex';
        }

        const btnSwitch = document.getElementById('btn-switch-international');
        if (btnSwitch) {
          btnSwitch.addEventListener('click', () => {
            STATE.activePaymentMethod = 'international';
            if (STATE.currentOrder.vipData) {
              switchPaymentMethod('international');
            } else {
              const firstVip = document.querySelector('.btn-purchase-card');
              if (firstVip) firstVip.click();
            }
          });
        }
      }
    } catch (e) {}
  }

  function verificarRetornoUrlCheckout() {
    const urlParams = new URLSearchParams(window.location.search);
    const txid = urlParams.get('txid');

    if (txid && txid.startsWith('NERD-')) {
      STATE.currentOrder.txid = txid;
      window.history.replaceState({}, document.title, window.location.pathname);
      
      const dialog = document.getElementById('modal-pix-overlay');
      if (dialog) {
        dialog.hidden = false;
        document.body.style.overflow = 'hidden';
      }
      switchPaymentMethod('international');
      const form = document.getElementById('form-international-checkout');
      const waitingState = document.getElementById('intl-waiting-state');
      if (form) form.hidden = true;
      if (waitingState) waitingState.hidden = false;

      iniciarPollingPix(txid, 2 * 60 * 60 * 1000);
    }
  }

  // 11. POLLING E CONTAGEM REGRESSIVA PRECISA (TIMESTAMP PIX)
  function pararCountdownPix() {
    if (STATE.currentOrder.countdownTimer) {
      clearInterval(STATE.currentOrder.countdownTimer);
      STATE.currentOrder.countdownTimer = null;
    }
  }

  function pararPollingPix() {
    if (STATE.currentOrder.pollingInterval) {
      clearTimeout(STATE.currentOrder.pollingInterval);
      clearInterval(STATE.currentOrder.pollingInterval);
      STATE.currentOrder.pollingInterval = null;
    }
  }

  function limparTimersCheckout() {
    pararPollingPix();
    pararCountdownPix();
  }

  function iniciarCountdownPix(segundosTotais = 900, timestampExpiracao = null) {
    const countdownEl = document.getElementById('pix-countdown');
    if (!countdownEl) return;

    pararCountdownPix();

    // Se fornecido expira_em da API, baseia o término com precisão
    let endTime;
    if (timestampExpiracao) {
      const parsedTs = new Date(timestampExpiracao).getTime();
      endTime = (!isNaN(parsedTs) && parsedTs > Date.now()) ? parsedTs : (Date.now() + (segundosTotais * 1000));
    } else {
      endTime = Date.now() + (segundosTotais * 1000);
    }

    function atualizarTimer() {
      const now = Date.now();
      const diffSegundos = Math.max(0, Math.ceil((endTime - now) / 1000));

      const m = Math.floor(diffSegundos / 60);
      const s = diffSegundos % 60;
      countdownEl.textContent = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;

      if (diffSegundos <= 0) {
        pararCountdownPix();
        const textoDuracao = segundosTotais >= 3600
          ? `${Math.round(segundosTotais / 3600)} ${Math.round(segundosTotais / 3600) === 1 ? 'hora' : 'horas'}`
          : `${Math.round(segundosTotais / 60)} ${Math.round(segundosTotais / 60) === 1 ? 'minuto' : 'minutos'}`;
        exibirExpiradoPix(STATE.currentOrder.txid, `Tempo de ${textoDuracao} esgotado.`);
      }
    }

    atualizarTimer();
    STATE.currentOrder.countdownTimer = setInterval(atualizarTimer, 1000);
  }

  function iniciarPollingPix(txid, maxPollingMs = 30 * 60 * 1000) {
    pararPollingPix();

    const startTime = Date.now();
    const MAX_POLLING_MS = maxPollingMs;
    let intervalMs = 5000; // Inicia em 5 segundos

    const pollTask = async () => {
      // Se atingiu o tempo limite máximo de polling, interrompe o polling automático mantendo botão manual
      if (Date.now() - startTime > MAX_POLLING_MS) {
        pararPollingPix();
        return;
      }

      // Executa apenas se a aba estiver visível para economizar recursos
      if (document.visibilityState === 'visible') {
        try {
          const res = await fetch(`/api/loja/checar_status.php?txid=${encodeURIComponent(txid)}`);
          if (res.ok) {
            const data = await res.json();
            const isPago = (data.status === 'pago' || data.status === 'approved' || data.aprovado === true);
            const isExpirado = (data.status === 'expirado' || data.status === 'cancelado' || data.expirado === true);

            if (isPago) {
              limparTimersCheckout();
              exibirSucessoCheckout({
                ...data,
                metodo: data.metodo || (STATE.activePaymentMethod === 'international' ? 'Checkout Pro Internacional' : (STATE.activePaymentMethod === 'card' ? 'Cartão de Crédito' : 'PIX'))
              });
              return;
            } else if (isExpirado) {
              limparTimersCheckout();
              exibirExpiradoPix(txid, data.mensagem || 'A cobrança expirou no sistema.');
              return;
            }
          }
        } catch (e) {
          // Silencioso
        }
      }

      // Backoff progressivo até 10s
      intervalMs = Math.min(10000, intervalMs + 1000);
      STATE.currentOrder.pollingInterval = setTimeout(pollTask, intervalMs);
    };

    STATE.currentOrder.pollingInterval = setTimeout(pollTask, intervalMs);
  }

  // 12. TELAS DE RESULTADO: EXPIRADO / ERRO
  async function exibirExpiradoPix(txid, motivo = 'O tempo limite para pagamento se esgotou.') {
    limparTimersCheckout();

    const inputCopiaCola = document.getElementById('input-pix-copiacola');
    const qrImg = document.getElementById('pix-qrcode-img');
    if (inputCopiaCola) inputCopiaCola.value = '';
    if (qrImg) qrImg.src = '';

    if (txid) {
      try {
        fetch(`/api/loja/cancelar_pedido.php?txid=${encodeURIComponent(txid)}&status=expirado`, {
          method: 'POST'
        }).catch(() => {});
      } catch (e) {}
    }

    const orderSummaryBox = document.getElementById('pix-order-summary-box');
    const methodsNav = document.getElementById('checkout-methods-nav');
    const panelPix = document.getElementById('panel-method-pix');
    const panelCard = document.getElementById('panel-method-card');
    const panelIntl = document.getElementById('panel-method-international');
    const stateSuccess = document.getElementById('pix-success-state');
    const stateError = document.getElementById('pix-error-state');
    const headerTitle = document.getElementById('pix-modal-header-title');

    if (orderSummaryBox) orderSummaryBox.hidden = true;
    if (methodsNav) methodsNav.hidden = true;
    if (panelPix) panelPix.hidden = true;
    if (panelCard) panelCard.hidden = true;
    if (panelIntl) panelIntl.hidden = true;
    if (stateSuccess) stateSuccess.hidden = true;
    if (headerTitle) headerTitle.textContent = 'Pagamento Não Efetivado';

    if (stateError) {
      const title = document.getElementById('pix-error-title');
      const desc = document.getElementById('pix-error-desc');
      if (title) title.textContent = 'Pagamento Não Efetivado';
      if (desc) desc.textContent = motivo;
      stateError.hidden = false;
    }
  }

  // 13. TELA DE CONFIRMAÇÃO DE PAGAMENTO APROVADO
  function exibirSucessoCheckout(data) {
    const headerTitle = document.getElementById('pix-modal-header-title');
    const orderSummaryBox = document.getElementById('pix-order-summary-box');
    const methodsNav = document.getElementById('checkout-methods-nav');
    const panelPix = document.getElementById('panel-method-pix');
    const panelCard = document.getElementById('panel-method-card');
    const panelIntl = document.getElementById('panel-method-international');
    const stateError = document.getElementById('pix-error-state');
    const stateSuccess = document.getElementById('pix-success-state');

    if (orderSummaryBox) orderSummaryBox.hidden = true;
    if (methodsNav) methodsNav.hidden = true;
    if (panelPix) panelPix.hidden = true;
    if (panelCard) panelCard.hidden = true;
    if (panelIntl) panelIntl.hidden = true;
    if (stateError) stateError.hidden = true;

    if (headerTitle) headerTitle.textContent = 'Confirmação de Pagamento';

    const rNick = document.getElementById('receipt-player-nick');
    const rVip = document.getElementById('receipt-vip-name');
    const rServer = document.getElementById('receipt-server-name');
    const rMethod = document.getElementById('receipt-method-name');
    const rTxid = document.getElementById('receipt-txid');

    const item = STATE.currentOrder.itemData || STATE.currentOrder.vipData;
    const isChave = (STATE.currentOrder.tipoProduto === 'chave');
    const qtd = obterQuantidadeAtual();
    let vipNome = data.vip_nome || item?.nome || 'Item';
    if (isChave && qtd > 1) {
      vipNome = `${vipNome} (x${qtd})`;
    }
    const giftBar = document.getElementById('checkout-gift-bar');
    if (giftBar) giftBar.hidden = true;
    const serverNome = data.servidor || item?.serverInfo?.nome || 'Servidor';
    const dest = (data.destinatario || STATE.currentOrder.giftNick || '').trim();
    const comprador = data.nick || STATE.nick || 'Jogador';
    const nick = dest ? `${dest} (Presente de ${comprador})` : comprador;
    const txid = data.txid || STATE.currentOrder.txid || 'N/A';
    const metodo = data.metodo || (STATE.activePaymentMethod === 'card' ? 'Cartão de Crédito' : (STATE.activePaymentMethod === 'international' ? 'Checkout Pro Internacional' : 'PIX'));

    if (rNick) rNick.textContent = nick;
    if (rVip) rVip.textContent = vipNome;
    if (rServer) rServer.textContent = serverNome;
    if (rMethod) rMethod.textContent = metodo;
    if (rTxid) rTxid.textContent = txid;

    if (stateSuccess) stateSuccess.hidden = false;
  }

  function copiarCodigoPix() {
    const input = document.getElementById('input-pix-copiacola');
    const btnText = document.getElementById('copy-btn-text');

    if (!input || !input.value) return;

    copyText(input.value).then(() => {
      if (btnText) btnText.textContent = 'Copiado!';
      setTimeout(() => {
        if (btnText) btnText.textContent = 'Copiar';
      }, 2000);
    }).catch((err) => {
      console.warn('Falha ao copiar PIX:', err);
    });
  }

  // 13. MODAL DE INFORMAÇÃO DE BENEFÍCIO
  function abrirModalBenefitInfo(title, info) {
    const dialog = document.getElementById('modal-benefit-info');
    const titleEl = document.getElementById('benefit-info-title');
    const textEl = document.getElementById('benefit-info-text');

    if (!dialog) return;

    if (titleEl) titleEl.textContent = title;
    if (textEl) {
      textEl.innerHTML = renderBenefitInfoHtml(info);
    }

    dialog.hidden = false;
    document.body.style.overflow = 'hidden';
  }

  function fecharModalBenefitInfo() {
    const dialog = document.getElementById('modal-benefit-info');
    if (dialog) dialog.hidden = true;
    document.body.style.overflow = '';
  }

  // 14. UTILITÁRIOS
  function isImageUrl(url) {
    if (!url || typeof url !== 'string') return false;
    const cleanUrl = url.split('?')[0].split('#')[0].toLowerCase();
    return /\.(png|jpe?g|webp|gif|svg|bmp|avif)$/i.test(cleanUrl);
  }

  function obterIconeVantagem(texto) {
    const t = (texto || '').toLowerCase();
    if (t.includes('tag') || t.includes('cosmético') || t.includes('efeito') || t.includes('partícula') || t.includes('cor ')) {
      return 'fa-solid fa-tag';
    }
    if (t.includes('home') || t.includes('/') || t.includes('cooldown') || t.includes('comando') || t.includes('fly')) {
      return 'fa-solid fa-terminal';
    }
    if (t.includes('kit') || t.includes('caixa') || t.includes('item') || t.includes('ferramenta') || t.includes('chave') || t.includes('sanduíche') || t.includes('candy') || t.includes('ball') || t.includes('armadura')) {
      return 'fa-solid fa-box-open';
    }
    if (t.includes('chunk') || t.includes('proteg') || t.includes('terreno')) {
      return 'fa-solid fa-shield-halved';
    }
    if (t.includes('coin') || t.includes('dinheiro') || t.includes('comércio') || t.includes('econ')) {
      return 'fa-solid fa-coins';
    }
    if (t.includes('fila') || t.includes('priorit') || t.includes('prioridade') || t.includes('vaga')) {
      return 'fa-solid fa-star';
    }
    return 'fa-solid fa-check';
  }

  function renderBenefitInfoHtml(rawText) {
    if (!rawText) return '';
    let text = String(rawText).trim();

    // 1. Suporte a sintaxe markdown de imagem ![alt](url)
    text = text.replace(/!\[(.*?)\]\(((?:https?:\/\/|\/assets\/)[^\s\)]+)\)/gi, (match, alt, url) => {
      return `__IMG_TAG__${url}__ALT__${alt || 'Imagem do benefício'}__END__`;
    });

    // 2. Identifica URLs no texto (absolutas ou /assets/...)
    const urlRegex = /((?:https?:\/\/|\/assets\/)[^\s<>"'()]+)/gi;
    const parts = [];
    let lastIndex = 0;
    let match;

    while ((match = urlRegex.exec(text)) !== null) {
      const pre = text.substring(lastIndex, match.index);
      if (pre) parts.push({ type: 'text', value: pre });

      const url = match[0];
      if (url.startsWith('__IMG_TAG__') || isImageUrl(url)) {
        let finalUrl = url;
        let alt = 'Imagem do benefício';
        if (url.startsWith('__IMG_TAG__')) {
          const parsed = url.replace('__IMG_TAG__', '').split('__ALT__');
          finalUrl = parsed[0];
          alt = (parsed[1] || '').replace('__END__', '') || 'Imagem do benefício';
        }
        parts.push({ type: 'image', url: finalUrl, alt: alt });
      } else {
        parts.push({ type: 'link', url: url });
      }
      lastIndex = urlRegex.lastIndex;
    }

    const post = text.substring(lastIndex);
    if (post) parts.push({ type: 'text', value: post });

    if (parts.length === 0) {
      return `<span class="benefit-info-text-part">${escapeHTML(text)}</span>`;
    }

    return parts.map(p => {
      if (p.type === 'image') {
        const safeUrl = escapeHTML(p.url);
        const safeAlt = escapeHTML(p.alt);
        return `
          <div class="benefit-info-img-wrapper">
            <a href="${safeUrl}" target="_blank" rel="noopener noreferrer" class="benefit-info-img-link" title="Clique para abrir imagem em tela cheia">
              <img src="${safeUrl}" alt="${safeAlt}" class="benefit-info-img" loading="lazy" onerror="this.onerror=null; this.parentElement.innerHTML='<a href=\\'${safeUrl}\\' target=\\'_blank\\' rel=\\'noopener noreferrer\\' class=\\'benefit-info-link\\'>Ver imagem <i class=\\'fa-solid fa-arrow-up-right-from-square ms-1\\'></i></a>';">
            </a>
            <span class="benefit-info-img-hint"><i class="fa-solid fa-magnifying-glass-plus me-1"></i>Clique na imagem para expandir</span>
          </div>
        `;
      } else if (p.type === 'link') {
        const safeUrl = escapeHTML(p.url);
        return `<a href="${safeUrl}" target="_blank" rel="noopener noreferrer" class="benefit-info-link">${safeUrl} <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a>`;
      } else {
        let val = p.value;
        if (val.includes('__IMG_TAG__')) {
          val = val.replace(/__IMG_TAG__(.*?)__ALT__(.*?)__END__/g, (m, u, a) => {
            const safeUrl = escapeHTML(u);
            const safeAlt = escapeHTML(a || 'Imagem');
            return `<div class="benefit-info-img-wrapper"><a href="${safeUrl}" target="_blank" rel="noopener noreferrer"><img src="${safeUrl}" alt="${safeAlt}" class="benefit-info-img" loading="lazy"></a></div>`;
          });
          return val;
        }
        return `<span class="benefit-info-text-part">${escapeHTML(val)}</span>`;
      }
    }).join('');
  }

  const MC_LEGACY_COLORS = {
    '0': '#000000', '1': '#0000AA', '2': '#00AA00', '3': '#00AAAA',
    '4': '#AA0000', '5': '#AA00AA', '6': '#FFAA00', '7': '#AAAAAA',
    '8': '#555555', '9': '#5555FF', 'a': '#55FF55', 'b': '#55FFFF',
    'c': '#FF5555', 'd': '#FF55FF', 'e': '#FFFF55', 'f': '#FFFFFF'
  };

  function readMcColorAt(raw, i) {
    if (raw.substr(i, 2) === '&#' && /^[0-9A-Fa-f]{6}$/.test(raw.substr(i + 2, 6))) {
      return { color: '#' + raw.substr(i + 2, 6), length: 8 };
    }
    if (raw[i] === '#' && /^[0-9A-Fa-f]{6}$/.test(raw.substr(i + 1, 6))) {
      return { color: '#' + raw.substr(i + 1, 6), length: 7 };
    }
    if ((raw[i] === '&' || raw[i] === '§') && (raw[i + 1] === 'x' || raw[i + 1] === 'X')) {
      let hex = '';
      let k = i + 2;
      for (let step = 0; step < 6; step++) {
        if (k + 1 < raw.length && (raw[k] === '&' || raw[k] === '§') && /^[0-9A-Fa-f]$/.test(raw[k + 1])) {
          hex += raw[k + 1];
          k += 2;
        } else {
          break;
        }
      }
      if (hex.length === 6) return { color: '#' + hex, length: k - i };
    }
    if ((raw[i] === '&' || raw[i] === '§') && i + 1 < raw.length) {
      const code = raw[i + 1].toLowerCase();
      if (MC_LEGACY_COLORS[code] !== undefined) {
        return { color: MC_LEGACY_COLORS[code], length: 2 };
      }
    }
    return null;
  }

  function extractVipTagColors(vip) {
    const corTipo = (vip.cor_tipo || 'colorwheel').toLowerCase();
    const cor1 = (vip.cor1 || '').trim();
    const cor2 = (vip.cor2 || '').trim();
    const corString = (vip.cor_string || '').trim();

    if (corTipo === 'string' && corString) {
      const colors = [];
      let i = 0;
      while (i < corString.length) {
        const tok = readMcColorAt(corString, i);
        if (tok) {
          colors.push(tok.color);
          i += tok.length;
        } else {
          i++;
        }
      }

      if (colors.length > 0) {
        const c1 = colors[0];
        const c2 = colors[colors.length - 1];
        const isGrad = colors.length > 1 && c1.toLowerCase() !== c2.toLowerCase();
        return { cor1: c1, cor2: c2, isGradient: isGrad };
      }
    }

    const c1 = (cor1 && cor1 !== '#ffffff') ? cor1 : (cor1 || '#38bdf8');
    const c2 = (cor2 && cor2 !== '#ffffff') ? cor2 : (cor2 || c1);
    const isGrad = cor1 && cor2 && (cor1.toLowerCase() !== cor2.toLowerCase()) && (cor1 !== '#ffffff' || cor2 !== '#ffffff');
    return {
      cor1: c1,
      cor2: isGrad ? c2 : c1,
      isGradient: isGrad
    };
  }

  function parseMinecraftString(raw) {
    if (!raw || typeof raw !== 'string') return '';
    let currentColor = '';
    let isBold = false, isItalic = false, isUnderline = false, isStrikethrough = false;
    let i = 0;
    let result = '';

    while (i < raw.length) {
      const tok = readMcColorAt(raw, i);
      if (tok) {
        currentColor = tok.color;
        isBold = isItalic = isUnderline = isStrikethrough = false;
        i += tok.length;
        continue;
      }
      if ((raw[i] === '&' || raw[i] === '§') && i + 1 < raw.length) {
        const code = raw[i + 1].toLowerCase();
        if (code === 'l') { isBold = true; i += 2; continue; }
        if (code === 'o') { isItalic = true; i += 2; continue; }
        if (code === 'n') { isUnderline = true; i += 2; continue; }
        if (code === 'm') { isStrikethrough = true; i += 2; continue; }
        if (code === 'r') {
          currentColor = '';
          isBold = isItalic = isUnderline = isStrikethrough = false;
          i += 2;
          continue;
        }
      }

      const style = [];
      if (currentColor) style.push('color:' + currentColor);
      if (isBold) style.push('font-weight:800');
      if (isItalic) style.push('font-style:italic');
      if (isUnderline && isStrikethrough) {
        style.push('text-decoration:underline line-through');
      } else if (isUnderline) {
        style.push('text-decoration:underline');
      } else if (isStrikethrough) {
        style.push('text-decoration:line-through');
      }

      const safeChar = escapeHTML(raw[i]);
      result += style.length > 0 ? `<span style="${style.join(';')}">${safeChar}</span>` : safeChar;
      i++;
    }
    return result;
  }


  // 7.1.5 CARROSSEL DESKTOP DE PACOTES (4 POR LINHA)
  function initKeysDesktopCarousel(wrapper) {
    if (!wrapper) return null;
    const grid = wrapper.querySelector('.loja-keys-grid');
    const prevBtn = wrapper.querySelector('.keys-carousel-btn.prev');
    const nextBtn = wrapper.querySelector('.keys-carousel-btn.next');
    if (!grid || !prevBtn || !nextBtn) return null;

    const updateState = () => {
      if (!wrapper.isConnected) return;
      const hasOverflow = grid.scrollWidth > grid.clientWidth + 4;
      const canLeft = hasOverflow && grid.scrollLeft > 2;
      const canRight = hasOverflow && (grid.scrollLeft + grid.clientWidth) < (grid.scrollWidth - 2);
      wrapper.classList.toggle('has-overflow', hasOverflow);
      wrapper.classList.toggle('can-scroll-left', canLeft);
      wrapper.classList.toggle('can-scroll-right', canRight);
      prevBtn.disabled = !canLeft;
      nextBtn.disabled = !canRight;
    };

    const getStep = () => {
      const card = grid.querySelector('.key-card');
      return card ? (card.offsetWidth + 16) : 260;
    };

    prevBtn.addEventListener('click', () => {
      grid.scrollBy({ left: -getStep(), behavior: 'smooth' });
    });

    nextBtn.addEventListener('click', () => {
      grid.scrollBy({ left: getStep(), behavior: 'smooth' });
    });

    grid.addEventListener('scroll', () => {
      requestAnimationFrame(updateState);
    }, { passive: true });

    const onResize = () => {
      if (!wrapper.isConnected) {
        window.removeEventListener('resize', onResize);
        return;
      }
      updateState();
    };
    window.addEventListener('resize', onResize);
    requestAnimationFrame(updateState);
    return updateState;
  }

  // 7.2 CARROSSEL MOBILE DE VIPS E PACOTES
  function initVipsMobileCarousel() {
    const container = document.getElementById('loja-servers-container');
    if (!container) return;

    const shelves = container.querySelectorAll('.keys-category-shelf');
    if (shelves.length > 0) {
      shelves.forEach(shelf => {
        const grid = shelf.querySelector('.loja-vips-grid');
        const dotsBox = shelf.querySelector('.loja-vips-dots');
        if (grid && dotsBox) {
          initSingleMobileCarousel(grid, dotsBox);
        }
      });
      return;
    }

    const grid = container.querySelector('.loja-vips-grid');
    const dotsBox = document.getElementById('loja-vips-dots');
    if (grid && dotsBox) {
      initSingleMobileCarousel(grid, dotsBox);
    }
  }

  function initSingleMobileCarousel(grid, dotsBox) {
    if (!grid || !dotsBox) return;

    const cards = grid.querySelectorAll('.vip-card');
    if (cards.length <= 1) {
      dotsBox.innerHTML = '';
      return;
    }

    // Identifica o primeiro card em destaque (se houver) para inicializar focado nele
    let targetIdx = Array.from(cards).findIndex(c => c.classList.contains('is-featured'));
    if (targetIdx === -1) targetIdx = 0;

    function scrollToCard(idx, smooth = false) {
      const card = cards[idx];
      if (!card) return;

      const targetScroll = card.offsetLeft - ((grid.clientWidth - card.clientWidth) / 2);

      if (!smooth) {
        grid.style.scrollSnapType = 'none';
        grid.style.scrollBehavior = 'auto';
        grid.scrollLeft = targetScroll;
        requestAnimationFrame(() => {
          grid.style.scrollSnapType = '';
          grid.style.scrollBehavior = '';
        });
      } else {
        grid.scrollTo({ left: targetScroll, behavior: 'smooth' });
      }
    }

    dotsBox.innerHTML = '';
    cards.forEach((card, idx) => {
      const dot = document.createElement('button');
      dot.type = 'button';
      dot.className = 'loja-vips-dot' + (idx === targetIdx ? ' active' : '');
      dot.setAttribute('aria-label', `Ir para o pacote ${idx + 1}`);
      dot.addEventListener('click', () => {
        scrollToCard(idx, true);
      });
      dotsBox.appendChild(dot);
    });

    function updateActiveDot() {
      const dots = dotsBox.querySelectorAll('.loja-vips-dot');
      if (!dots.length || !cards.length) return;
      const gridCenter = grid.scrollLeft + (grid.clientWidth / 2);
      let activeIdx = 0;
      let minDiff = Infinity;
      cards.forEach((card, idx) => {
        const cardCenter = card.offsetLeft + (card.clientWidth / 2);
        const diff = Math.abs(cardCenter - gridCenter);
        if (diff < minDiff) {
          minDiff = diff;
          activeIdx = idx;
        }
      });
      dots.forEach((dot, idx) => {
        dot.classList.toggle('active', idx === activeIdx);
      });
    }

    grid.addEventListener('scroll', () => {
      window.requestAnimationFrame(updateActiveDot);
    }, { passive: true });

    // Foca no primeiro VIP em destaque (ou primeiro card) se houver no mobile
    if (targetIdx > 0 && window.innerWidth <= 768) {
      const focusFeatured = () => {
        scrollToCard(targetIdx, false);
        updateActiveDot();
      };
      focusFeatured();
      requestAnimationFrame(focusFeatured);
      setTimeout(focusFeatured, 50);
      setTimeout(focusFeatured, 150);
      setTimeout(focusFeatured, 350);
    }
  }


  // 7.3 CARROSSEL MOBILE DE ESCOLHA DE SERVIDORES
  function initServersMobileCarousel() {
    const grid = document.getElementById('loja-servers-grid');
    const dotsBox = document.getElementById('loja-servers-dots');
    if (!grid || !dotsBox) return;

    const cards = grid.querySelectorAll('.loja-server-card');
    if (cards.length <= 1) {
      dotsBox.innerHTML = '';
      dotsBox.style.display = 'none';
      return;
    }

    dotsBox.innerHTML = '';
    dotsBox.style.display = '';

    cards.forEach((card, idx) => {
      const dot = document.createElement('button');
      dot.type = 'button';
      dot.className = 'loja-servers-dot' + (idx === 0 ? ' active' : '');
      dot.setAttribute('aria-label', `Ir para o servidor ${idx + 1}`);
      dot.addEventListener('click', () => {
        const gridRect = grid.getBoundingClientRect();
        const cardRect = card.getBoundingClientRect();
        const cardLeftInGrid = (cardRect.left - gridRect.left) + grid.scrollLeft;
        const cardCenter = cardLeftInGrid + (cardRect.width / 2);
        const targetScroll = cardCenter - (gridRect.width / 2);
        grid.scrollTo({ left: targetScroll, behavior: 'smooth' });
      });
      dotsBox.appendChild(dot);
    });

    function updateActiveDot() {
      const dots = dotsBox.querySelectorAll('.loja-servers-dot');
      if (!dots.length || !cards.length) return;
      const gridRect = grid.getBoundingClientRect();
      const gridCenter = gridRect.left + (gridRect.width / 2);
      let activeIdx = 0;
      let minDiff = Infinity;
      cards.forEach((card, idx) => {
        const cardRect = card.getBoundingClientRect();
        const cardCenter = cardRect.left + (cardRect.width / 2);
        const diff = Math.abs(cardCenter - gridCenter);
        if (diff < minDiff) {
          minDiff = diff;
          activeIdx = idx;
        }
      });
      dots.forEach((dot, idx) => {
        dot.classList.toggle('active', idx === activeIdx);
      });
    }

    grid.addEventListener('scroll', () => {
      window.requestAnimationFrame(updateActiveDot);
    }, { passive: true });
  }

  // 8. COMPRA COMO PRESENTE (DESTINATÁRIO NO CHECKOUT)
  function obterNickDestinatarioAtual() {
    const gift = (STATE.currentOrder.giftNick || '').trim();
    return gift || (STATE.nick || 'Jogador').trim();
  }

  function atualizarEstadoPresenteCheckout() {
    const giftBar = document.getElementById('checkout-gift-bar');
    const btnOpen = document.getElementById('btn-open-gift-modal');
    const banner = document.getElementById('checkout-gift-banner');
    const recipientLabel = document.getElementById('gift-recipient-label');
    const donorLabel = document.getElementById('gift-donor-label');
    const summaryAvatar = document.getElementById('summary-avatar-img');
    const summaryNick = document.getElementById('summary-nick-display');

    const giftNick = (STATE.currentOrder.giftNick || '').trim();
    const isGift = giftNick !== '';
    const destinatario = obterNickDestinatarioAtual();

    if (giftBar) giftBar.hidden = false;
    if (btnOpen) btnOpen.hidden = isGift;
    if (banner) banner.hidden = !isGift;
    if (recipientLabel) recipientLabel.textContent = giftNick;
    if (donorLabel) donorLabel.textContent = STATE.nick || '';
    if (summaryAvatar) summaryAvatar.src = `https://mc-heads.net/avatar/${encodeURIComponent(destinatario)}`;
    if (summaryNick) summaryNick.textContent = destinatario;

    if (STATE.currentOrder.itemData) {
      renderCheckoutPlayerPreview(STATE.currentOrder.itemData, STATE.currentOrder.tipoProduto || 'vip');
    }
  }

  function aplicarDestinatarioPresente(novoNick) {
    const clean = (novoNick || '').trim();
    const finalGift = (clean !== '' && clean.toLowerCase() !== (STATE.nick || '').toLowerCase()) ? clean : '';
    if (finalGift === (STATE.currentOrder.giftNick || '')) return;

    STATE.currentOrder.giftNick = finalGift;
    if (STATE.currentOrder.txid) {
      limparTimersCheckout();
      STATE.currentOrder.txid = null;
      switchPaymentMethod(null);
    }
    atualizarEstadoPresenteCheckout();
  }

  function setupGiftModalHandlers() {
    const modal = document.getElementById('modal-gift-nick-overlay');
    const form = document.getElementById('form-gift-nick');
    const input = document.getElementById('input-gift-nick');
    const errEl = document.getElementById('gift-nick-error');
    const previewImg = document.getElementById('gift-preview-img');
    const previewLabel = document.getElementById('gift-preview-label');
    const btnOpen = document.getElementById('btn-open-gift-modal');
    const btnEdit = document.getElementById('btn-edit-gift-nick');
    const btnRemove = document.getElementById('btn-remove-gift');
    const btnClose = document.getElementById('btn-close-gift-modal');
    const btnCancel = document.getElementById('btn-cancel-gift-modal');

    if (!modal || !form || !input) return;

    const atualizarPreviewPresente = (val) => {
      const clean = (val || '').trim();
      const target = /^[a-zA-Z0-9_]{3,16}$/.test(clean) ? clean : 'MHF_Steve';
      if (previewImg) previewImg.src = `https://mc-heads.net/avatar/${encodeURIComponent(target)}`;
      if (previewLabel) previewLabel.textContent = clean || 'Destinatário';
    };

    const abrirModalPresente = () => {
      input.value = STATE.currentOrder.giftNick || '';
      atualizarPreviewPresente(input.value);
      if (errEl) {
        errEl.textContent = '';
        errEl.hidden = true;
      }
      modal.hidden = false;
      setTimeout(() => input.focus(), 50);
    };

    input.addEventListener('input', () => atualizarPreviewPresente(input.value));

    const fecharModalPresente = () => {
      modal.hidden = true;
    };

    if (btnOpen) btnOpen.addEventListener('click', abrirModalPresente);
    if (btnEdit) btnEdit.addEventListener('click', abrirModalPresente);
    if (btnRemove) btnRemove.addEventListener('click', () => aplicarDestinatarioPresente(''));
    if (btnClose) btnClose.addEventListener('click', fecharModalPresente);
    if (btnCancel) btnCancel.addEventListener('click', fecharModalPresente);
    modal.addEventListener('click', (e) => {
      if (e.target === modal) fecharModalPresente();
    });

    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const nick = input.value.trim();
      if (!/^[a-zA-Z0-9_]{3,16}$/.test(nick)) {
        if (errEl) {
          errEl.textContent = 'Nick inválido. Use de 3 a 16 caracteres (letras, números ou _).';
          errEl.hidden = false;
        }
        return;
      }
      if (nick.toLowerCase() === (STATE.nick || '').toLowerCase()) {
        if (errEl) {
          errEl.textContent = 'Informe um nickname diferente da sua conta principal.';
          errEl.hidden = false;
        }
        return;
      }
      aplicarDestinatarioPresente(nick);
      fecharModalPresente();
    });
  }

  // 9. RANKING DE MAIORES DOADORES
  async function carregarRankingDoadores() {
    const section = document.getElementById('loja-ranking-section');
    const podiumEl = document.getElementById('loja-ranking-podium');
    const tableWrap = document.getElementById('loja-ranking-table-wrap');
    const tableBody = document.getElementById('loja-ranking-table-body');
    if (!section || !podiumEl || !tableWrap || !tableBody) return;

    try {
      const res = await fetch('/api/loja/ranking_api.php');
      if (!res.ok) return;
      const data = await res.json();
      const lista = (data && data.success && Array.isArray(data.ranking)) ? data.ranking : [];

      if (lista.length === 0) {
        section.hidden = true;
        return;
      }

      const formatBRL = (val) => Number(val || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
      const top3 = lista.slice(0, 3);
      const rest = lista.slice(3, 5);

      podiumEl.innerHTML = top3.map((item, idx) => {
        const pos = parseInt(item.posicao, 10) || (idx + 1);
        const nick = String(item.nick || 'Steve');
        const safeNick = escapeHTML(nick);
        const bodyUrl = `https://mc-heads.net/body/${encodeURIComponent(nick)}/right`;
        const crownHtml = pos === 1
          ? '<i class="fa-solid fa-crown ranking-crown" aria-hidden="true"></i>'
          : '';
        return `
          <article class="ranking-podium-card pos-${pos}">
            <div class="ranking-nametag" title="${safeNick}">
              ${crownHtml}
              <span class="ranking-nametag-text">${safeNick}</span>
            </div>
            <div class="ranking-skin-wrap">
              <img class="ranking-skin-body" src="${bodyUrl}" alt="Skin de ${safeNick}" loading="lazy" onerror="this.onerror=null;this.src='https://mc-heads.net/body/MHF_Steve/right';">
            </div>
            <div class="ranking-pedestal">
              <span class="ranking-pedestal-rank">${pos}º</span>
            </div>
            <div class="ranking-player-total">${formatBRL(item.total)}</div>
          </article>
        `;
      }).join('');

      if (rest.length > 0) {
        tableBody.innerHTML = rest.map((item, idx) => {
          const pos = parseInt(item.posicao, 10) || (idx + 4);
          const nick = String(item.nick || 'Steve');
          const safeNick = escapeHTML(nick);
          const headUrl = `https://mc-heads.net/avatar/${encodeURIComponent(nick)}`;
          return `
            <tr>
              <td class="ranking-cell-pos">#${pos}</td>
              <td>
                <div class="ranking-cell-player">
                  <img class="ranking-head-avatar" src="${headUrl}" alt="" loading="lazy" onerror="this.onerror=null;this.src='${DEFAULT_AVATAR}';">
                  <span class="ranking-cell-nick" title="${safeNick}">${safeNick}</span>
                </div>
              </td>
              <td class="ranking-cell-total">${formatBRL(item.total)}</td>
            </tr>
          `;
        }).join('');
        tableWrap.hidden = false;
      } else {
        tableBody.innerHTML = '';
        tableWrap.hidden = true;
      }

      section.hidden = false;
    } catch (err) {
      console.error('Erro ao carregar ranking de doadores:', err);
    }
  }

})();
