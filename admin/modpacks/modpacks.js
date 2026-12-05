/**
 * modpacks.js — Lógica da interface administrativa de Modpacks (Rede Nerd)
 */
(function (window, document) {
  'use strict';

  function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.content) return meta.content;
    const input = document.querySelector('input[name="csrf_token"]');
    if (input && input.value) return input.value;
    return '';
  }

  function slugify(texto) {
    if (!texto) return '';
    const semAcento = String(texto)
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '');
    let slug = semAcento
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '');
    if (slug.length > 100) {
      slug = slug.slice(0, 100).replace(/-+$/g, '');
    }
    return slug;
  }

  function formatBytes(bytes) {
    const n = Number(bytes);
    if (!Number.isFinite(n) || n < 0) return '—';
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${(n / 1024).toFixed(1).replace('.', ',')} KB`;
    if (n < 1024 * 1024 * 1024) return `${(n / (1024 * 1024)).toFixed(2).replace('.', ',')} MB`;
    return `${(n / (1024 * 1024 * 1024)).toFixed(2).replace('.', ',')} GB`;
  }

  function parseVersaoSemantica(versao) {
    let v = String(versao || '').trim();
    if (/^[vV](?=\d)/.test(v)) v = v.slice(1);
    const plusIdx = v.indexOf('+');
    if (plusIdx !== -1) v = v.slice(0, plusIdx);

    const dashIdx = v.indexOf('-');
    const coreStr = dashIdx !== -1 ? v.slice(0, dashIdx) : v;
    let preStr = dashIdx !== -1 ? v.slice(dashIdx + 1) : '';

    const core = [];
    coreStr.split(/[._]+/).forEach((seg) => {
      if (!seg) return;
      if (/^\d+$/.test(seg)) {
        core.push(Number(seg));
      } else {
        const m = /^(\d+)([A-Za-z]+.*)$/.exec(seg);
        if (m) {
          core.push(Number(m[1]));
          preStr = preStr ? `${m[2]}.${preStr}` : m[2];
        } else {
          core.push(seg.toLowerCase());
        }
      }
    });
    if (core.length === 0) core.push(0);

    const pre = [];
    if (preStr) {
      preStr.split(/[._-]+/).forEach((seg) => {
        if (!seg) return;
        pre.push(/^\d+$/.test(seg) ? Number(seg) : seg.toLowerCase());
      });
    }
    return { core, pre };
  }

  function compararVersoes(versaoA, versaoB) {
    const a = parseVersaoSemantica(versaoA);
    const b = parseVersaoSemantica(versaoB);
    const lenCore = Math.max(a.core.length, b.core.length);
    for (let i = 0; i < lenCore; i++) {
      const va = a.core[i] ?? 0;
      const vb = b.core[i] ?? 0;
      if (va === vb) continue;
      if (typeof va === 'number' && typeof vb === 'number') return va < vb ? -1 : 1;
      if (typeof va === 'number' && typeof vb === 'string') return 1;
      if (typeof va === 'string' && typeof vb === 'number') return -1;
      return String(va) < String(vb) ? -1 : 1;
    }

    const preA = a.pre;
    const preB = b.pre;
    if (preA.length === 0 && preB.length === 0) return 0;
    if (preA.length === 0) return 1;
    if (preB.length === 0) return -1;

    const lenPre = Math.max(preA.length, preB.length);
    for (let i = 0; i < lenPre; i++) {
      if (i >= preA.length) return -1;
      if (i >= preB.length) return 1;
      const pa = preA[i];
      const pb = preB[i];
      if (pa === pb) continue;
      if (typeof pa === 'number' && typeof pb === 'number') return pa < pb ? -1 : 1;
      if (typeof pa === 'number' && typeof pb === 'string') return -1;
      if (typeof pa === 'string' && typeof pb === 'number') return 1;
      return String(pa) < String(pb) ? -1 : 1;
    }
    return 0;
  }

  async function copiarTexto(texto, msgSucesso, btnEl) {
    if (!texto) return;
    let copiou = false;
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(texto);
        copiou = true;
      }
    } catch (_) {
      copiou = false;
    }

    if (!copiou) {
      const ta = document.createElement('textarea');
      ta.value = texto;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      ta.style.left = '-9999px';
      document.body.appendChild(ta);
      ta.select();
      try {
        copiou = document.execCommand('copy');
      } catch (_) {
        copiou = false;
      }
      ta.remove();
    }

    if (!copiou) {
      window.AdminToast?.error('Não foi possível copiar automaticamente.');
      return;
    }

    window.AdminToast?.success(msgSucesso || 'Copiado para a área de transferência!');

    if (btnEl && btnEl.dataset.copyOriginalHtml === undefined) {
      btnEl.dataset.copyOriginalHtml = btnEl.innerHTML;
      const temTexto = btnEl.textContent.trim().length > 0;
      btnEl.innerHTML = temTexto
        ? '<i class="fa-solid fa-check me-1"></i>Copiado!'
        : '<i class="fa-solid fa-check"></i>';
      setTimeout(() => {
        if (btnEl.dataset.copyOriginalHtml !== undefined) {
          btnEl.innerHTML = btnEl.dataset.copyOriginalHtml;
          delete btnEl.dataset.copyOriginalHtml;
        }
      }, 1500);
    }
  }

  function renderPreviewPlaceholder(boxEl, emptyLabel) {
    if (!boxEl) return;
    boxEl.classList.remove('has-image', 'is-removing');
    boxEl.innerHTML = '';
    const icon = document.createElement('i');
    icon.className = 'fa-regular fa-image text-muted fs-4 mb-1';
    const span = document.createElement('span');
    span.className = 'text-muted small';
    span.textContent = emptyLabel || 'Sem foto';
    boxEl.appendChild(icon);
    boxEl.appendChild(span);
  }

  function renderPreviewImage(boxEl, src, alt, emptyLabel) {
    if (!boxEl) return;
    if (!src) {
      renderPreviewPlaceholder(boxEl, emptyLabel);
      return;
    }
    boxEl.classList.add('has-image');
    boxEl.classList.remove('is-removing');
    const img = document.createElement('img');
    img.src = src;
    img.alt = alt || 'Preview da imagem do modpack';
    boxEl.innerHTML = '';
    boxEl.appendChild(img);
  }

  document.addEventListener('DOMContentLoaded', () => {
    const bs = window.bootstrap || null;

    // ------------------------------------------------------------------
    // 1. AÇÕES DE CÓPIA (URLs Públicas e SHA-256)
    // ------------------------------------------------------------------
    document.addEventListener('click', (e) => {
      const btnCopyUrl = e.target.closest('[data-copy-url]');
      if (btnCopyUrl) {
        e.preventDefault();
        e.stopPropagation();
        const url = btnCopyUrl.dataset.copyUrl || '';
        const label = btnCopyUrl.dataset.copyLabel || 'Link copiado!';
        copiarTexto(url, label, btnCopyUrl);
        return;
      }

      const btnCopySha = e.target.closest('[data-copy-sha]');
      if (btnCopySha) {
        e.preventDefault();
        e.stopPropagation();
        const sha = btnCopySha.dataset.copySha || '';
        copiarTexto(sha, 'Checksum SHA-256 copiado!', btnCopySha);
        return;
      }

      const btnChangelog = e.target.closest('.js-toggle-changelog');
      if (btnChangelog) {
        e.preventDefault();
        const wrapper = btnChangelog.closest('.js-changelog-cell');
        const textEl = wrapper ? wrapper.querySelector('.modpack-changelog-text') : null;
        if (textEl) {
          const expandido = !textEl.classList.toggle('is-clamped');
          btnChangelog.textContent = expandido ? 'Ver menos' : 'Ver completo';
          btnChangelog.setAttribute('aria-expanded', expandido ? 'true' : 'false');
        }
      }
    });

    // ------------------------------------------------------------------
    // 2. MODAL CRIAR / EDITAR MODPACK (#modalModpack)
    // ------------------------------------------------------------------
    const modalModpackEl = document.getElementById('modalModpack');
    const formModpack = document.getElementById('formModpack');
    const bsModalModpack = modalModpackEl && bs ? bs.Modal.getOrCreateInstance(modalModpackEl) : null;

    const modalModpackTitle = document.getElementById('modalModpackLabel');
    const btnSubmitModpack = document.getElementById('btn-submit-modpack');
    const inputModpackId = document.getElementById('modpack-id');
    const inputVersaoHash = document.getElementById('modpack-versao-hash');
    const inputNome = document.getElementById('modpack-nome');
    const inputSlug = document.getElementById('modpack-slug');
    const inputDescricao = document.getElementById('modpack-descricao');
    const inputFoto = document.getElementById('modpack-foto');
    const fotoNomeEl = document.getElementById('modpack-foto-nome');
    const previewBox = document.getElementById('modpack-foto-preview');
    const inputBanner = document.getElementById('modpack-banner');
    const bannerNomeEl = document.getElementById('modpack-banner-nome');
    const bannerPreviewBox = document.getElementById('modpack-banner-preview');
    const inputAtivo = document.getElementById('modpack-ativo');
    const feedbackModpack = document.getElementById('modpack-form-erro');
    const btnCancelarModpack = document.getElementById('btn-cancelar-modpack');

    // Primeira versão (somente na criação, sempre arquivo)
    const primeiraVersaoWrap = document.getElementById('modpack-primeira-versao-wrap');
    const inputPrimeiraVersao = document.getElementById('modpack-versao');
    const inputModpackArquivo = document.getElementById('modpack-versao-arquivo');
    const infoModpackArquivo = document.getElementById('modpack-versao-arquivo-info');
    const mpProgressWrap = document.getElementById('modpack-upload-progress-wrap');
    const mpProgressBar = document.getElementById('modpack-upload-progress-bar');
    const mpProgressLabel = document.getElementById('modpack-upload-progress-label');
    const mpProgressBytes = document.getElementById('modpack-upload-progress-bytes');

    let modoModpack = 'criar';
    let slugEditadoManualmente = false;
    let xhrModpackAtivo = null;

    function createImageFieldController({
      inputEl,
      nomeEl,
      previewEl,
      emptyLabel,
      loadedLabel,
      altFallback,
    }) {
      let currentUrl = '';

      function reset(url = '') {
        currentUrl = url || '';
        if (inputEl) inputEl.value = '';

        if (currentUrl) {
          renderPreviewImage(previewEl, currentUrl, inputNome?.value || altFallback, emptyLabel);
          if (nomeEl) nomeEl.textContent = loadedLabel;
        } else {
          renderPreviewPlaceholder(previewEl, emptyLabel);
          if (nomeEl) nomeEl.textContent = 'Nenhuma imagem selecionada';
        }
      }

      if (inputEl && previewEl) {
        inputEl.addEventListener('change', function () {
          const file = this.files && this.files[0];
          if (!file) {
            if (currentUrl) {
              renderPreviewImage(previewEl, currentUrl, inputNome?.value || altFallback, emptyLabel);
              if (nomeEl) nomeEl.textContent = loadedLabel;
            } else {
              renderPreviewPlaceholder(previewEl, emptyLabel);
              if (nomeEl) nomeEl.textContent = 'Nenhuma imagem selecionada';
            }
            return;
          }

          if (nomeEl) nomeEl.textContent = `${file.name} (${formatBytes(file.size)})`;

          const reader = new FileReader();
          reader.onload = (ev) => {
            renderPreviewImage(previewEl, ev.target?.result || '', file.name, emptyLabel);
          };
          reader.readAsDataURL(file);
        });
      }

      return {
        reset,
        isRemoving: () => false,
      };
    }

    const fotoCtrl = createImageFieldController({
      inputEl: inputFoto,
      nomeEl: fotoNomeEl,
      previewEl: previewBox,
      emptyLabel: 'Sem foto',
      loadedLabel: 'Foto atual carregada (opcional enviar nova)',
      altFallback: 'Foto de perfil do modpack',
    });

    const bannerCtrl = createImageFieldController({
      inputEl: inputBanner,
      nomeEl: bannerNomeEl,
      previewEl: bannerPreviewBox,
      emptyLabel: 'Sem banner',
      loadedLabel: 'Banner atual carregado (opcional enviar novo)',
      altFallback: 'Banner do modpack',
    });

    function resetarProgressoModpack() {
      if (mpProgressWrap) mpProgressWrap.classList.add('d-none');
      if (mpProgressBar) {
        mpProgressBar.style.width = '0%';
        mpProgressBar.textContent = '0%';
        mpProgressBar.setAttribute('aria-valuenow', '0');
        mpProgressBar.classList.remove('bg-success', 'bg-danger');
      }
      if (mpProgressLabel) mpProgressLabel.textContent = 'Enviando modpack...';
      if (mpProgressBytes) mpProgressBytes.textContent = '';
    }

    function atualizarObrigatoriedadePrimeiraVersao() {
      const emCriacao = modoModpack === 'criar';
      if (inputPrimeiraVersao) inputPrimeiraVersao.required = emCriacao;
      if (inputModpackArquivo) inputModpackArquivo.required = emCriacao;
    }

    if (inputModpackArquivo && infoModpackArquivo) {
      inputModpackArquivo.addEventListener('change', function () {
        const file = this.files && this.files[0];
        if (!file) {
          infoModpackArquivo.textContent = 'Nenhum arquivo selecionado';
          return;
        }
        infoModpackArquivo.textContent = `${file.name} (${formatBytes(file.size)})`;
      });
    }

    function limparErroModpack() {
      if (!feedbackModpack) return;
      feedbackModpack.classList.add('d-none');
      feedbackModpack.textContent = '';
    }

    function mostrarErroModpack(msg) {
      if (!feedbackModpack) return;
      feedbackModpack.textContent = msg;
      feedbackModpack.classList.remove('d-none');
    }

    function abrirModalCriarModpack() {
      if (!formModpack) return;
      modoModpack = 'criar';
      slugEditadoManualmente = false;
      formModpack.reset();
      limparErroModpack();
      resetarProgressoModpack();

      if (inputModpackId) inputModpackId.value = '';
      if (inputVersaoHash) inputVersaoHash.value = '';
      if (inputAtivo) inputAtivo.checked = true;
      if (primeiraVersaoWrap) primeiraVersaoWrap.classList.remove('d-none');
      if (infoModpackArquivo) infoModpackArquivo.textContent = 'Nenhum arquivo selecionado';
      atualizarObrigatoriedadePrimeiraVersao();
      fotoCtrl.reset('');
      bannerCtrl.reset('');

      if (modalModpackTitle) modalModpackTitle.textContent = 'Novo Modpack';
      if (btnSubmitModpack) {
        btnSubmitModpack.disabled = false;
        btnSubmitModpack.innerHTML = '<i class="fa-solid fa-check me-1"></i> Criar Modpack';
      }

      bsModalModpack?.show();
    }

    function abrirModalEditarModpack(sourceEl) {
      if (!formModpack || !sourceEl) return;
      const d = sourceEl.dataset;
      modoModpack = 'editar';
      slugEditadoManualmente = true;
      formModpack.reset();
      limparErroModpack();
      resetarProgressoModpack();

      if (primeiraVersaoWrap) primeiraVersaoWrap.classList.add('d-none');
      atualizarObrigatoriedadePrimeiraVersao();

      if (inputModpackId) inputModpackId.value = d.modpackId || d.id || '';
      if (inputVersaoHash) inputVersaoHash.value = d.versaoHash || '';
      if (inputNome) inputNome.value = d.nome || '';
      if (inputSlug) inputSlug.value = d.slug || '';
      if (inputDescricao) inputDescricao.value = d.descricao || '';
      if (inputAtivo) inputAtivo.checked = d.ativo !== '0';

      fotoCtrl.reset(d.fotoUrl || '');
      bannerCtrl.reset(d.bannerUrl || '');

      if (modalModpackTitle) modalModpackTitle.textContent = 'Editar Modpack';
      if (btnSubmitModpack) {
        btnSubmitModpack.disabled = false;
        btnSubmitModpack.innerHTML = '<i class="fa-solid fa-floppy-disk me-1"></i> Salvar Alterações';
      }

      bsModalModpack?.show();
    }

    if (inputNome && inputSlug) {
      inputNome.addEventListener('input', () => {
        if (modoModpack === 'criar' && !slugEditadoManualmente) {
          inputSlug.value = slugify(inputNome.value);
        }
      });

      inputSlug.addEventListener('input', () => {
        slugEditadoManualmente = true;
      });

      inputSlug.addEventListener('blur', () => {
        if (inputSlug.value.trim() !== '') {
          inputSlug.value = slugify(inputSlug.value);
        }
      });
    }

    if (modalModpackEl) {
      modalModpackEl.addEventListener('hidden.bs.modal', () => {
        if (xhrModpackAtivo) {
          try { xhrModpackAtivo.abort(); } catch (_) {}
          xhrModpackAtivo = null;
        }
        formModpack?.reset();
        limparErroModpack();
        resetarProgressoModpack();
        slugEditadoManualmente = false;
        if (infoModpackArquivo) infoModpackArquivo.textContent = 'Nenhum arquivo selecionado';
        if (btnSubmitModpack) {
          btnSubmitModpack.disabled = false;
        }
        fotoCtrl.reset('');
        bannerCtrl.reset('');
      });
    }

    if (btnCancelarModpack) {
      btnCancelarModpack.addEventListener('click', () => {
        if (xhrModpackAtivo) {
          try { xhrModpackAtivo.abort(); } catch (_) {}
          xhrModpackAtivo = null;
        }
      });
    }

    document.addEventListener('click', (e) => {
      const btnNovo = e.target.closest('.js-btn-novo-modpack');
      if (btnNovo) {
        e.preventDefault();
        abrirModalCriarModpack();
        return;
      }

      const btnEditar = e.target.closest('.js-btn-editar-modpack');
      if (btnEditar) {
        e.preventDefault();
        e.stopPropagation();
        const container = btnEditar.closest('[data-modpack-id]') || btnEditar;
        abrirModalEditarModpack(container);
      }
    });

    if (formModpack) {
      formModpack.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (xhrModpackAtivo) return;
        limparErroModpack();

        const nomeVal = (inputNome?.value || '').trim();
        const slugVal = slugify(inputSlug?.value || nomeVal);
        if (inputSlug && slugVal !== '') {
          inputSlug.value = slugVal;
        }

        if (!nomeVal) {
          mostrarErroModpack('Informe o nome do modpack.');
          inputNome?.focus();
          return;
        }
        if (!slugVal) {
          mostrarErroModpack('Informe um slug válido (letras, números e hífen).');
          inputSlug?.focus();
          return;
        }

        const formData = new FormData(formModpack);
        formData.set('nome', nomeVal);
        formData.set('slug', slugVal);
        formData.set('ativo', inputAtivo && inputAtivo.checked ? '1' : '0');

        if (modoModpack === 'editar') {
          formData.set('remover_foto', fotoCtrl.isRemoving() ? '1' : '0');
          formData.set('remover_banner', bannerCtrl.isRemoving() ? '1' : '0');
          formData.delete('versao');
          formData.delete('arquivo');
          formData.delete('changelog');

          const originalHtml = btnSubmitModpack ? btnSubmitModpack.innerHTML : '';
          if (btnSubmitModpack) {
            btnSubmitModpack.disabled = true;
            btnSubmitModpack.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Salvando...';
          }

          try {
            const res = await window.AdminApi.post('/admin/api/modpacks/editar.php', formData);
            bsModalModpack?.hide();
            window.AdminToast?.success(res.mensagem || 'Modpack atualizado com sucesso!');
            setTimeout(() => window.location.reload(), 300);
          } catch (err) {
            const msg = err.message || 'Erro ao salvar modpack.';
            mostrarErroModpack(msg);
            window.AdminToast?.error(msg);
          } finally {
            if (btnSubmitModpack) {
              btnSubmitModpack.disabled = false;
              btnSubmitModpack.innerHTML = originalHtml;
            }
          }
          return;
        }

        // Modo criação: valida primeira versão obrigatória (sempre upload de arquivo)
        const versaoVal = (inputPrimeiraVersao?.value || '').trim();
        if (!versaoVal || !/^[A-Za-z0-9._+-]{1,50}$/.test(versaoVal) || versaoVal === '.' || versaoVal.includes('..')) {
          mostrarErroModpack('Informe uma versão inicial válida (ex: 1.0.0). Use apenas letras, números, ".", "_", "+" e "-".');
          inputPrimeiraVersao?.focus();
          return;
        }

        if (!inputModpackArquivo || !inputModpackArquivo.files || inputModpackArquivo.files.length === 0) {
          mostrarErroModpack('Selecione o arquivo da primeira versão do modpack.');
          inputModpackArquivo?.focus();
          return;
        }

        formData.delete('id');
        formData.delete('_versao_hash');
        formData.delete('remover_foto');
        formData.delete('remover_banner');
        formData.set('versao', versaoVal);
        formData.set('tipo_origem', 'upload');
        if (!formData.has('csrf_token')) {
          formData.append('csrf_token', getCsrfToken());
        }

        const originalHtml = btnSubmitModpack ? btnSubmitModpack.innerHTML : '';
        if (btnSubmitModpack) {
          btnSubmitModpack.disabled = true;
          btnSubmitModpack.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Criando...';
        }

        if (mpProgressWrap) {
          mpProgressWrap.classList.remove('d-none');
          if (mpProgressBar) {
            mpProgressBar.style.width = '0%';
            mpProgressBar.textContent = '0%';
            mpProgressBar.setAttribute('aria-valuenow', '0');
            mpProgressBar.classList.remove('bg-success', 'bg-danger');
          }
          if (mpProgressLabel) mpProgressLabel.textContent = 'Iniciando upload...';
          if (mpProgressBytes) mpProgressBytes.textContent = '';
        }

        const xhr = new XMLHttpRequest();
        xhrModpackAtivo = xhr;
        xhr.open('POST', '/admin/api/modpacks/criar.php', true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('X-CSRF-Token', getCsrfToken());

        xhr.upload.onprogress = (ev) => {
          if (!ev.lengthComputable) return;
          const pct = Math.min(100, Math.round((ev.loaded / ev.total) * 100));
          if (mpProgressBar) {
            mpProgressBar.style.width = `${pct}%`;
            mpProgressBar.textContent = `${pct}%`;
            mpProgressBar.setAttribute('aria-valuenow', String(pct));
          }
          if (mpProgressLabel) {
            mpProgressLabel.textContent = pct >= 100
              ? 'Processando arquivo e calculando SHA-256 no servidor...'
              : `Enviando arquivo... ${pct}%`;
          }
          if (mpProgressBytes) {
            mpProgressBytes.textContent = `${formatBytes(ev.loaded)} / ${formatBytes(ev.total)}`;
          }
        };

        const finalizarCriacao = () => {
          xhrModpackAtivo = null;
          if (btnSubmitModpack) {
            btnSubmitModpack.disabled = false;
            btnSubmitModpack.innerHTML = originalHtml;
          }
        };

        xhr.onload = () => {
          let json = null;
          try {
            json = JSON.parse(xhr.responseText);
          } catch (_) {
            json = null;
          }

          if (xhr.status >= 200 && xhr.status < 300 && json && json.success !== false && !json.erro) {
            if (mpProgressBar) {
              mpProgressBar.style.width = '100%';
              mpProgressBar.textContent = '100%';
              mpProgressBar.classList.add('bg-success');
            }
            if (mpProgressLabel) mpProgressLabel.textContent = 'Modpack criado com sucesso!';
            xhrModpackAtivo = null;
            bsModalModpack?.hide();
            window.AdminToast?.success(json.mensagem || 'Modpack e versão inicial criados com sucesso!');
            setTimeout(() => window.location.reload(), 300);
            return;
          }

          const msgErro = (json && (json.erro || json.mensagem)) || `Falha ao criar modpack (HTTP ${xhr.status}).`;
          if (mpProgressBar) mpProgressBar.classList.add('bg-danger');
          if (mpProgressLabel) mpProgressLabel.textContent = 'Falha no envio';
          mostrarErroModpack(msgErro);
          window.AdminToast?.error(msgErro);
          finalizarCriacao();
        };

        xhr.onerror = () => {
          const msgErro = 'Erro de conexão durante a criação do modpack.';
          if (mpProgressBar) mpProgressBar.classList.add('bg-danger');
          mostrarErroModpack(msgErro);
          window.AdminToast?.error(msgErro);
          finalizarCriacao();
        };

        xhr.onabort = () => {
          resetarProgressoModpack();
          finalizarCriacao();
        };

        xhr.send(formData);
      });
    }

    // ------------------------------------------------------------------
    // 3. EXCLUIR MODPACK & TOGGLE STATUS DO MODPACK
    // ------------------------------------------------------------------
    document.addEventListener('click', async (e) => {
      const btnExcluir = e.target.closest('.js-btn-excluir-modpack');
      if (btnExcluir) {
        e.preventDefault();
        e.stopPropagation();

        const container = btnExcluir.closest('[data-modpack-id]') || btnExcluir;
        const id = container.dataset.modpackId || btnExcluir.dataset.id || '';
        const nome = container.dataset.nome || btnExcluir.dataset.nome || 'este modpack';
        const redirectLista = btnExcluir.dataset.redirectAfter === '1';

        if (!id) return;

        const confirmado = await window.AdminConfirm(
          `Excluir o modpack "${nome}"? Todas as versões e arquivos enviados serão removidos permanentemente.`,
          { titulo: 'Excluir Modpack', textoBotao: 'Excluir' }
        );
        if (!confirmado) return;

        const originalHtml = btnExcluir.innerHTML;
        btnExcluir.disabled = true;
        btnExcluir.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

        try {
          const res = await window.AdminApi.post('/admin/api/modpacks/deletar.php', { id, format: 'json' });
          window.AdminToast?.success(res.mensagem || `Modpack "${nome}" excluído!`);
          setTimeout(() => {
            if (redirectLista) {
              window.location.href = '/admin/modpacks/';
            } else {
              window.location.reload();
            }
          }, 300);
        } catch (err) {
          btnExcluir.disabled = false;
          btnExcluir.innerHTML = originalHtml;
          window.AdminToast?.error(err.message || 'Erro ao excluir modpack.');
        }
        return;
      }

      const btnToggle = e.target.closest('.js-btn-toggle-modpack');
      if (btnToggle) {
        e.preventDefault();
        const headerCard = document.getElementById('modpack-header-card');
        const id = btnToggle.dataset.id || headerCard?.dataset.modpackId || '';
        const estadoAtual = btnToggle.dataset.estadoAtual ?? headerCard?.dataset.ativo ?? '1';
        if (!id) return;

        const originalHtml = btnToggle.innerHTML;
        btnToggle.disabled = true;
        btnToggle.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Alterando...';

        try {
          let res;
          try {
            res = await window.AdminApi.post('/admin/api/modpacks/toggle.php', {
              id,
              estado_esperado: estadoAtual,
              format: 'json'
            });
          } catch (errToggle) {
            // Fallback seguro caso apenas editar.php esteja disponível
            if (headerCard && String(errToggle.message || '').includes('HTTP 404')) {
              const novoAtivo = estadoAtual === '1' ? '0' : '1';
              res = await window.AdminApi.post('/admin/api/modpacks/editar.php', {
                id,
                _versao_hash: headerCard.dataset.versaoHash || '',
                nome: headerCard.dataset.nome || '',
                slug: headerCard.dataset.slug || '',
                descricao: headerCard.dataset.descricao || '',
                ativo: novoAtivo,
                format: 'json'
              });
            } else {
              throw errToggle;
            }
          }

          window.AdminToast?.success(res.mensagem || 'Status do modpack atualizado!');
          setTimeout(() => window.location.reload(), 250);
        } catch (err) {
          btnToggle.disabled = false;
          btnToggle.innerHTML = originalHtml;
          window.AdminToast?.error(err.message || 'Erro ao alterar status do modpack.');
        }
      }
    });

    // ------------------------------------------------------------------
    // 4. MODAL NOVA VERSÃO (#modalNovaVersao) COM PROGRESSO REAL (XHR)
    // ------------------------------------------------------------------
    const modalNovaVersaoEl = document.getElementById('modalNovaVersao');
    const formNovaVersao = document.getElementById('formNovaVersao');
    const bsModalNovaVersao = modalNovaVersaoEl && bs ? bs.Modal.getOrCreateInstance(modalNovaVersaoEl) : null;

    const inputArquivo = document.getElementById('versao-arquivo');
    const infoArquivoEl = document.getElementById('versao-arquivo-info');
    const inputVersaoNum = document.getElementById('versao-numero');
    const inputVersaoAtivo = document.getElementById('versao-ativo');
    const progressWrap = document.getElementById('versao-upload-progress-wrap');
    const progressBar = document.getElementById('versao-upload-progress-bar');
    const progressLabel = document.getElementById('versao-upload-progress-label');
    const progressBytes = document.getElementById('versao-upload-progress-bytes');
    const erroNovaVersaoEl = document.getElementById('versao-upload-erro');
    const btnSubmitNovaVersao = document.getElementById('btn-submit-nova-versao');
    const btnCancelarNovaVersao = document.getElementById('btn-cancelar-nova-versao');

    let xhrUploadAtivo = null;

    function limparErroNovaVersao() {
      if (!erroNovaVersaoEl) return;
      erroNovaVersaoEl.classList.add('d-none');
      erroNovaVersaoEl.textContent = '';
    }

    function mostrarErroNovaVersao(msg) {
      if (!erroNovaVersaoEl) return;
      erroNovaVersaoEl.textContent = msg;
      erroNovaVersaoEl.classList.remove('d-none');
    }

    function resetarProgressoUpload() {
      if (progressWrap) progressWrap.classList.add('d-none');
      if (progressBar) {
        progressBar.style.width = '0%';
        progressBar.textContent = '0%';
        progressBar.setAttribute('aria-valuenow', '0');
        progressBar.classList.remove('bg-success', 'bg-danger');
      }
      if (progressLabel) progressLabel.textContent = 'Enviando arquivo...';
      if (progressBytes) progressBytes.textContent = '';
    }

    if (inputArquivo && infoArquivoEl) {
      inputArquivo.addEventListener('change', function () {
        const file = this.files && this.files[0];
        if (!file) {
          infoArquivoEl.textContent = 'Nenhum arquivo selecionado';
          return;
        }
        infoArquivoEl.textContent = `${file.name} (${formatBytes(file.size)})`;
      });
    }

    if (modalNovaVersaoEl) {
      modalNovaVersaoEl.addEventListener('hidden.bs.modal', () => {
        if (xhrUploadAtivo) {
          try { xhrUploadAtivo.abort(); } catch (_) {}
          xhrUploadAtivo = null;
        }
        formNovaVersao?.reset();
        if (inputVersaoAtivo) inputVersaoAtivo.checked = true;
        if (infoArquivoEl) infoArquivoEl.textContent = 'Nenhum arquivo selecionado';
        limparErroNovaVersao();
        resetarProgressoUpload();
        if (btnSubmitNovaVersao) {
          btnSubmitNovaVersao.disabled = false;
          btnSubmitNovaVersao.innerHTML = '<i class="fa-solid fa-cloud-arrow-up me-1"></i> Enviar Versão';
        }
      });
    }

    if (btnCancelarNovaVersao) {
      btnCancelarNovaVersao.addEventListener('click', () => {
        if (xhrUploadAtivo) {
          try { xhrUploadAtivo.abort(); } catch (_) {}
          xhrUploadAtivo = null;
        }
      });
    }

    if (formNovaVersao) {
      formNovaVersao.addEventListener('submit', (e) => {
        e.preventDefault();
        if (xhrUploadAtivo) return;
        limparErroNovaVersao();

        const versaoVal = (inputVersaoNum?.value || '').trim();
        if (!versaoVal || !/^[A-Za-z0-9._+-]{1,50}$/.test(versaoVal) || versaoVal === '.' || versaoVal.includes('..')) {
          mostrarErroNovaVersao('Informe uma versão válida (ex: 1.0.0, 1.2.0-beta). Use apenas letras, números, ".", "_", "+" e "-".');
          inputVersaoNum?.focus();
          return;
        }

        const ultimaVersao = (formNovaVersao.dataset.ultimaVersao || '').trim();
        if (ultimaVersao !== '') {
          const cmp = compararVersoes(versaoVal, ultimaVersao);
          if (cmp < 0) {
            mostrarErroNovaVersao(`A versão '${versaoVal}' não pode ser menor que a versão mais recente adicionada ('${ultimaVersao}').`);
            inputVersaoNum?.focus();
            return;
          }
          if (cmp === 0) {
            mostrarErroNovaVersao(`A versão '${versaoVal}' é equivalente à versão mais recente adicionada ('${ultimaVersao}'). Informe uma versão superior.`);
            inputVersaoNum?.focus();
            return;
          }
        }

        if (!inputArquivo || !inputArquivo.files || inputArquivo.files.length === 0) {
          mostrarErroNovaVersao('Selecione o arquivo do modpack para enviar.');
          inputArquivo?.focus();
          return;
        }

        const formData = new FormData(formNovaVersao);
        formData.set('versao', versaoVal);
        formData.set('tipo_origem', 'upload');
        formData.set('is_latest', '1');
        formData.set('ativo', inputVersaoAtivo && inputVersaoAtivo.checked ? '1' : '0');
        if (!formData.has('csrf_token')) {
          formData.append('csrf_token', getCsrfToken());
        }

        const originalBtnHtml = btnSubmitNovaVersao ? btnSubmitNovaVersao.innerHTML : '';
        if (btnSubmitNovaVersao) {
          btnSubmitNovaVersao.disabled = true;
          btnSubmitNovaVersao.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Enviando...';
        }

        if (progressWrap) {
          progressWrap.classList.remove('d-none');
          if (progressBar) {
            progressBar.style.width = '0%';
            progressBar.textContent = '0%';
            progressBar.setAttribute('aria-valuenow', '0');
            progressBar.classList.remove('bg-success', 'bg-danger');
          }
          if (progressLabel) progressLabel.textContent = 'Iniciando upload...';
          if (progressBytes) progressBytes.textContent = '';
        }

        const xhr = new XMLHttpRequest();
        xhrUploadAtivo = xhr;
        xhr.open('POST', '/admin/api/modpacks/versao_criar.php', true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('X-CSRF-Token', getCsrfToken());

        xhr.upload.onprogress = (ev) => {
          if (!ev.lengthComputable) return;
          const pct = Math.min(100, Math.round((ev.loaded / ev.total) * 100));
          if (progressBar) {
            progressBar.style.width = `${pct}%`;
            progressBar.textContent = `${pct}%`;
            progressBar.setAttribute('aria-valuenow', String(pct));
          }
          if (progressLabel) {
            progressLabel.textContent = pct >= 100
              ? 'Processando arquivo e calculando SHA-256 no servidor...'
              : `Enviando arquivo... ${pct}%`;
          }
          if (progressBytes) {
            progressBytes.textContent = `${formatBytes(ev.loaded)} / ${formatBytes(ev.total)}`;
          }
        };

        const finalizarUpload = () => {
          xhrUploadAtivo = null;
          if (btnSubmitNovaVersao) {
            btnSubmitNovaVersao.disabled = false;
            btnSubmitNovaVersao.innerHTML = originalBtnHtml;
          }
        };

        xhr.onload = () => {
          let json = null;
          try {
            json = JSON.parse(xhr.responseText);
          } catch (_) {
            json = null;
          }

          if (xhr.status >= 200 && xhr.status < 300 && json && json.success !== false && !json.erro) {
            if (progressBar) {
              progressBar.style.width = '100%';
              progressBar.textContent = '100%';
              progressBar.classList.add('bg-success');
            }
            if (progressLabel) progressLabel.textContent = 'Versão publicada com sucesso!';
            xhrUploadAtivo = null;
            bsModalNovaVersao?.hide();
            window.AdminToast?.success(json.mensagem || 'Nova versão enviada com sucesso!');
            setTimeout(() => window.location.reload(), 300);
            return;
          }

          const msgErro = (json && (json.erro || json.mensagem)) || `Falha no envio (HTTP ${xhr.status}).`;
          if (progressBar) progressBar.classList.add('bg-danger');
          if (progressLabel) progressLabel.textContent = 'Falha no envio';
          mostrarErroNovaVersao(msgErro);
          window.AdminToast?.error(msgErro);
          finalizarUpload();
        };

        xhr.onerror = () => {
          const msgErro = 'Erro de conexão durante o envio da versão.';
          if (progressBar) progressBar.classList.add('bg-danger');
          mostrarErroNovaVersao(msgErro);
          window.AdminToast?.error(msgErro);
          finalizarUpload();
        };

        xhr.onabort = () => {
          resetarProgressoUpload();
          finalizarUpload();
        };

        xhr.send(formData);
      });
    }

    // ------------------------------------------------------------------
    // 5. MODAL EDITAR VERSÃO (#modalEditarVersao)
    // ------------------------------------------------------------------
    const modalEditarVersaoEl = document.getElementById('modalEditarVersao');
    const formEditarVersao = document.getElementById('formEditarVersao');
    const bsModalEditarVersao = modalEditarVersaoEl && bs ? bs.Modal.getOrCreateInstance(modalEditarVersaoEl) : null;

    const editVersaoId = document.getElementById('edit-versao-id');
    const editVersaoNum = document.getElementById('edit-versao-numero');
    const editVersaoChangelog = document.getElementById('edit-versao-changelog');
    const editVersaoUrlWrap = document.getElementById('edit-versao-url-wrap');
    const editVersaoUrl = document.getElementById('edit-versao-url');
    const editVersaoNomeArquivo = document.getElementById('edit-versao-nome-arquivo');
    const editVersaoAtivo = document.getElementById('edit-versao-ativo');
    const editVersaoErro = document.getElementById('edit-versao-erro');
    const btnSubmitEditarVersao = document.getElementById('btn-submit-editar-versao');

    let editVersaoTipoOrigem = 'upload';

    function limparErroEditarVersao() {
      if (!editVersaoErro) return;
      editVersaoErro.classList.add('d-none');
      editVersaoErro.textContent = '';
    }

    document.addEventListener('click', (e) => {
      const btn = e.target.closest('.js-btn-editar-versao');
      if (!btn || !formEditarVersao) return;
      e.preventDefault();

      const row = btn.closest('tr[data-versao-id]') || btn;
      const d = row.dataset;
      editVersaoTipoOrigem = d.tipoOrigem || 'upload';

      formEditarVersao.reset();
      limparErroEditarVersao();

      if (editVersaoId) editVersaoId.value = d.versaoId || '';
      if (editVersaoNum) editVersaoNum.value = d.versao || '';
      if (editVersaoChangelog) editVersaoChangelog.value = d.changelog || '';
      if (editVersaoNomeArquivo) editVersaoNomeArquivo.value = d.nomeArquivo || '';
      if (editVersaoAtivo) editVersaoAtivo.checked = d.ativo !== '0';

      const ehUrl = editVersaoTipoOrigem === 'url';
      if (editVersaoUrlWrap) editVersaoUrlWrap.classList.toggle('d-none', !ehUrl);
      if (editVersaoUrl) {
        editVersaoUrl.required = ehUrl;
        editVersaoUrl.value = ehUrl ? (d.arquivoUrl || '') : '';
      }

      bsModalEditarVersao?.show();
    });

    if (formEditarVersao) {
      formEditarVersao.addEventListener('submit', async (e) => {
        e.preventDefault();
        limparErroEditarVersao();

        const versaoVal = (editVersaoNum?.value || '').trim();
        if (!versaoVal || !/^[A-Za-z0-9._+-]{1,50}$/.test(versaoVal) || versaoVal === '.' || versaoVal.includes('..')) {
          if (editVersaoErro) {
            editVersaoErro.textContent = 'Informe uma versão válida.';
            editVersaoErro.classList.remove('d-none');
          }
          editVersaoNum?.focus();
          return;
        }

        const originalHtml = btnSubmitEditarVersao ? btnSubmitEditarVersao.innerHTML : '';
        if (btnSubmitEditarVersao) {
          btnSubmitEditarVersao.disabled = true;
          btnSubmitEditarVersao.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Salvando...';
        }

        try {
          const formData = new FormData(formEditarVersao);
          formData.set('versao', versaoVal);
          formData.set('ativo', editVersaoAtivo && editVersaoAtivo.checked ? '1' : '0');
          if (editVersaoTipoOrigem !== 'url') {
            formData.delete('arquivo_url');
          }

          const res = await window.AdminApi.post('/admin/api/modpacks/versao_editar.php', formData);
          bsModalEditarVersao?.hide();
          window.AdminToast?.success(res.mensagem || 'Versão atualizada com sucesso!');
          setTimeout(() => window.location.reload(), 300);
        } catch (err) {
          const msg = err.message || 'Erro ao atualizar versão.';
          if (editVersaoErro) {
            editVersaoErro.textContent = msg;
            editVersaoErro.classList.remove('d-none');
          }
          window.AdminToast?.error(msg);
        } finally {
          if (btnSubmitEditarVersao) {
            btnSubmitEditarVersao.disabled = false;
            btnSubmitEditarVersao.innerHTML = originalHtml;
          }
        }
      });
    }

    // ------------------------------------------------------------------
    // 6. DEFINIR VERSÃO COMO ATUAL & EXCLUIR VERSÃO
    // ------------------------------------------------------------------
    document.addEventListener('click', async (e) => {
      const btnDefinir = e.target.closest('.js-btn-definir-atual');
      if (btnDefinir) {
        e.preventDefault();
        const row = btnDefinir.closest('tr[data-versao-id]') || btnDefinir;
        const id = row.dataset.versaoId || btnDefinir.dataset.id || '';
        const modpackId = row.dataset.modpackId || btnDefinir.dataset.modpackId || '';
        const versao = row.dataset.versao || '';
        if (!id) return;

        const originalHtml = btnDefinir.innerHTML;
        btnDefinir.disabled = true;
        btnDefinir.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

        try {
          const res = await window.AdminApi.post('/admin/api/modpacks/versao_definir_atual.php', {
            id,
            modpack_id: modpackId,
            format: 'json'
          });
          window.AdminToast?.success(res.mensagem || `Versão ${versao} definida como atual!`);
          setTimeout(() => window.location.reload(), 250);
        } catch (err) {
          btnDefinir.disabled = false;
          btnDefinir.innerHTML = originalHtml;
          window.AdminToast?.error(err.message || 'Erro ao definir versão atual.');
        }
        return;
      }

      const btnExcluirVersao = e.target.closest('.js-btn-excluir-versao');
      if (btnExcluirVersao) {
        e.preventDefault();
        const row = btnExcluirVersao.closest('tr[data-versao-id]') || btnExcluirVersao;
        const id = row.dataset.versaoId || btnExcluirVersao.dataset.id || '';
        const versao = row.dataset.versao || 'esta versão';
        if (!id) return;

        const confirmado = await window.AdminConfirm(
          `Excluir a versão "${versao}"? O arquivo armazenado (se houver) também será removido.`,
          { titulo: 'Excluir Versão', textoBotao: 'Excluir' }
        );
        if (!confirmado) return;

        const originalHtml = btnExcluirVersao.innerHTML;
        btnExcluirVersao.disabled = true;
        btnExcluirVersao.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

        try {
          const res = await window.AdminApi.post('/admin/api/modpacks/versao_deletar.php', {
            id,
            format: 'json'
          });
          window.AdminToast?.success(res.mensagem || `Versão "${versao}" excluída!`);
          setTimeout(() => window.location.reload(), 300);
        } catch (err) {
          btnExcluirVersao.disabled = false;
          btnExcluirVersao.innerHTML = originalHtml;
          window.AdminToast?.error(err.message || 'Erro ao excluir versão.');
        }
      }
    });
  });
})(window, document);
