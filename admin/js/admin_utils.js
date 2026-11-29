(function(global) {
    'use strict';

    const HTML_ESC = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

    function escapeHtml(str) {
        if (str === null || str === undefined || str === false) return '';
        return String(str).replace(/[&<>"']/g, (ch) => HTML_ESC[ch]);
    }

    function formatarDataBR(dataStr, opts = {}) {
        const comHora = opts.comHora !== false;
        if (!dataStr) {
            if (!opts.fallbackHoje) return opts.fallback !== undefined ? opts.fallback : '';
            dataStr = new Date();
        }
        let d = dataStr instanceof Date ? dataStr : new Date(dataStr);
        if (isNaN(d.getTime()) && typeof dataStr === 'string') {
            d = new Date(dataStr.replace(' ', 'T'));
        }
        if (isNaN(d.getTime())) return String(dataStr);

        const pad = (n) => String(n).padStart(2, '0');
        const data = `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
        return comHora ? `${data} ${pad(d.getHours())}:${pad(d.getMinutes())}` : data;
    }

    function atualizarContadores(cfg) {
        if (!cfg || typeof cfg !== 'object') return;
        const fmt = (n, sing, plur) => `${n} ${n === 1 ? sing : plur}`;

        if (cfg.listSelector) {
            const total = document.querySelectorAll(cfg.listSelector).length;
            document.querySelectorAll(cfg.counterSelector || '[data-item-counter]').forEach((el) => {
                el.textContent = fmt(total, cfg.singular, cfg.plural);
            });
            return;
        }

        const ativas = cfg.activeSelector ? document.querySelectorAll(cfg.activeSelector).length : 0;
        const inativas = cfg.inactiveSelector ? document.querySelectorAll(cfg.inactiveSelector).length : 0;
        const total = ativas + inativas;
        const [actS, actP] = cfg.activeLabel || ['ativo', 'ativos'];
        const [inactS, inactP] = cfg.inactiveLabel || ['inativo', 'inativos'];

        const set = (sel, txt) => {
            const el = document.querySelector(sel);
            if (el) el.textContent = txt;
        };
        set('[data-item-counter]', fmt(total, cfg.singular, cfg.plural));
        set('[data-item-counter-ativos-summary]', fmt(ativas, actS, actP));
        set('[data-item-counter-inativos-summary]', fmt(inativas, inactS, inactP));
        set('[data-item-counter-ativos]', fmt(ativas, cfg.singular, cfg.plural));
        set('[data-item-counter-inativos]', fmt(inativas, cfg.singular, cfg.plural));
    }

    function setupImagePreview(inputEl, previewEl, opts = {}) {
        const input = typeof inputEl === 'string' ? document.getElementById(inputEl) : inputEl;
        const preview = typeof previewEl === 'string' ? document.getElementById(previewEl) : previewEl;
        if (!input || !preview) return;

        const nameEl = opts.nameEl
            ? (typeof opts.nameEl === 'string' ? document.getElementById(opts.nameEl) : opts.nameEl)
            : (input.id ? document.getElementById(input.id + '-name') : null);
        const mode = opts.mode || (preview.tagName === 'IMG' ? 'img' : 'box');

        input.addEventListener('change', function() {
            const file = this.files && this.files[0];
            if (!file) {
                if (nameEl && opts.emptyName !== undefined) nameEl.textContent = opts.emptyName;
                return;
            }
            if (nameEl) nameEl.textContent = file.name;
            const reader = new FileReader();
            reader.onload = (ev) => {
                if (mode === 'img') {
                    preview.src = ev.target.result;
                    if (opts.opacity !== undefined) preview.style.opacity = opts.opacity;
                } else {
                    if (opts.borderSolid) preview.style.borderStyle = 'solid';
                    const cls = opts.imgClass || 'w-100 h-100';
                    const style = opts.imgStyle || `object-fit: ${opts.objectFit || 'cover'};`;
                    preview.innerHTML = `<img src="${ev.target.result}" class="${cls}" style="${style}" alt="${escapeHtml(opts.alt || 'Preview')}">`;
                }
            };
            reader.readAsDataURL(file);
        });
    }

    function initDeepLinkModal(opts = {}) {
        const params = new URLSearchParams(window.location.search);
        if (params.get('action') === 'novo' && opts.createModal) {
            if (typeof opts.onCreate === 'function') opts.onCreate(params);
            opts.createModal.show();
            if (opts.cleanUrl) window.history.replaceState({}, document.title, window.location.pathname);
        } else if (params.has('edit') && params.get('edit')) {
            const row = document.getElementById((opts.rowPrefix || '') + params.get('edit'));
            if (row && typeof opts.onEdit === 'function') opts.onEdit(row);
            if (opts.cleanUrl) window.history.replaceState({}, document.title, window.location.pathname);
        }
    }

    const AdminUtils = { escapeHtml, formatarDataBR, atualizarContadores, setupImagePreview, initDeepLinkModal };
    global.AdminUtils = AdminUtils;
    global.escapeHtml = escapeHtml;
    global.formatarDataBR = formatarDataBR;
    global.atualizarContadores = atualizarContadores;
    global.setupImagePreview = setupImagePreview;
    global.initDeepLinkModal = initDeepLinkModal;
})(window);
