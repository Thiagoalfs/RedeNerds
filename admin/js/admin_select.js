/**
 * admin_select.js — Aprimora <select class="form-select"> em modais minimalistas
 * para usar o mesmo componente visual de dropdown do painel (.admin-row-actions-menu),
 * mantendo o <select> nativo sincronizado para FormData, required e eventos change.
 */
(function (window, document) {
  'use strict';

  function enhanceSelect(selectEl) {
    if (!selectEl || selectEl.dataset.adminSelectEnhanced === '1') return;
    if (selectEl.multiple || selectEl.dataset.nativeSelect === 'true') return;

    selectEl.dataset.adminSelectEnhanced = '1';

    const wrapper = document.createElement('div');
    wrapper.className = 'dropdown admin-select-dropdown';

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'admin-select-trigger';
    trigger.setAttribute('data-bs-toggle', 'dropdown');
    trigger.setAttribute('data-bs-auto-close', 'true');
    trigger.setAttribute('aria-expanded', 'false');

    const labelSpan = document.createElement('span');
    labelSpan.className = 'admin-select-label text-truncate';

    const caret = document.createElement('i');
    caret.className = 'fa-solid fa-chevron-down admin-select-caret';
    caret.setAttribute('aria-hidden', 'true');

    trigger.appendChild(labelSpan);
    trigger.appendChild(caret);

    const menu = document.createElement('ul');
    menu.className = 'dropdown-menu admin-row-actions-menu admin-select-menu';

    const rebuildOptions = () => {
      menu.innerHTML = '';
      const opts = Array.from(selectEl.options);
      const selectedOpt = selectEl.selectedOptions[0] || opts[0] || null;
      const isPlaceholder = !selectedOpt || selectedOpt.value === '';

      labelSpan.textContent = selectedOpt ? selectedOpt.textContent.trim() : 'Selecione...';
      labelSpan.classList.toggle('is-placeholder', isPlaceholder);
      trigger.disabled = selectEl.disabled;

      opts.forEach((opt) => {
        const li = document.createElement('li');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'dropdown-item admin-select-option';
        if (opt.selected) btn.classList.add('active');
        if (opt.disabled) btn.disabled = true;
        btn.dataset.value = opt.value;

        const textEl = document.createElement('span');
        textEl.className = 'text-truncate flex-grow-1';
        textEl.textContent = opt.textContent.trim();

        const checkEl = document.createElement('i');
        checkEl.className = 'fa-solid fa-check admin-select-check';
        checkEl.setAttribute('aria-hidden', 'true');

        btn.appendChild(textEl);
        btn.appendChild(checkEl);

        btn.addEventListener('click', () => {
          if (opt.disabled) return;
          const mudou = selectEl.value !== opt.value;
          selectEl.value = opt.value;
          syncState();
          if (mudou) {
            selectEl.dispatchEvent(new Event('change', { bubbles: true }));
          }
          if (window.bootstrap && window.bootstrap.Dropdown) {
            const inst = window.bootstrap.Dropdown.getInstance(trigger);
            if (inst) inst.hide();
          }
        });

        li.appendChild(btn);
        menu.appendChild(li);
      });
    };

    const syncState = () => {
      const selectedOpt = selectEl.selectedOptions[0] || selectEl.options[0] || null;
      const isPlaceholder = !selectedOpt || selectedOpt.value === '';
      labelSpan.textContent = selectedOpt ? selectedOpt.textContent.trim() : 'Selecione...';
      labelSpan.classList.toggle('is-placeholder', isPlaceholder);
      trigger.disabled = selectEl.disabled;

      menu.querySelectorAll('.admin-select-option').forEach((item) => {
        item.classList.toggle('active', item.dataset.value === selectEl.value);
      });
    };

    // Insere wrapper no lugar do select e move o select oculto para dentro
    selectEl.parentNode.insertBefore(wrapper, selectEl);
    selectEl.classList.add('admin-select-native-hidden');
    selectEl.tabIndex = -1;
    wrapper.appendChild(selectEl);
    wrapper.appendChild(trigger);
    wrapper.appendChild(menu);

    rebuildOptions();

    // Inicializa com strategy: fixed para nunca cortar dentro de modal-body scrollable
    trigger.addEventListener('click', () => {
      if (window.bootstrap && window.bootstrap.Dropdown) {
        window.bootstrap.Dropdown.getOrCreateInstance(trigger, {
          popperConfig: { strategy: 'fixed' },
        });
      }
      menu.style.minWidth = `${Math.max(trigger.offsetWidth, 180)}px`;
    }, true);

    selectEl.addEventListener('change', syncState);

    const form = selectEl.closest('form');
    if (form) {
      form.addEventListener('reset', () => {
        setTimeout(syncState, 0);
      });
    }

    const modal = selectEl.closest('.modal');
    if (modal) {
      modal.addEventListener('show.bs.modal', () => {
        setTimeout(rebuildOptions, 0);
      });
    }

    // Observa mudanças dinâmicas de <option> (ex: selects populados via JS)
    const obs = new MutationObserver(() => rebuildOptions());
    obs.observe(selectEl, { childList: true, attributes: true, attributeFilter: ['disabled'] });

    selectEl._adminSelectSync = syncState;
    selectEl._adminSelectRebuild = rebuildOptions;
  }

  function initAll(root) {
    const scope = root || document;
    scope.querySelectorAll('.admin-modal-minimal select.form-select').forEach(enhanceSelect);
  }

  window.AdminSelect = { enhance: enhanceSelect, initAll };

  document.addEventListener('DOMContentLoaded', () => initAll(document));
})(window, document);
