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

    function buildActionAttrs(attrs) {
        if (!attrs || typeof attrs !== 'object') return '';
        const parts = [];
        for (const [key, val] of Object.entries(attrs)) {
            if (typeof key !== 'string' || val === null || val === undefined || val === false) {
                continue;
            }
            const safeKey = key.trim().replace(/[^A-Za-z0-9_:\-]/g, '');
            if (!safeKey) continue;
            if (val === true) {
                parts.push(escapeHtml(safeKey));
                continue;
            }
            if (typeof val === 'object') continue;
            parts.push(`${escapeHtml(safeKey)}="${escapeHtml(val)}"`);
        }
        return parts.length ? ' ' + parts.join(' ') : '';
    }

    function adminRenderActionDropdown(actions, wrapClass = '') {
        if (!Array.isArray(actions) || actions.length === 0) return '';

        const menuItems = [];
        const hasVal = (v) => v !== undefined && v !== null && String(v) !== '';

        for (const action of actions) {
            if (typeof action === 'string') {
                if (action.trim() !== '') {
                    menuItems.push(`<li><div class="dropdown-item-text small text-muted">${action}</div></li>`);
                }
                continue;
            }

            if (!action || typeof action !== 'object') continue;

            const actionType = action.type ? String(action.type) : '';
            const attrs = (action.attrs && typeof action.attrs === 'object' && !Array.isArray(action.attrs))
                ? { ...action.attrs }
                : {};
            let extraClass = action.class ? String(action.class).trim() : '';

            if (typeof attrs.class === 'string') {
                extraClass = [extraClass, attrs.class.trim()].filter(Boolean).join(' ');
                delete attrs.class;
            }
            delete attrs.href;
            delete attrs.type;

            if (actionType === 'edit') {
                const label = hasVal(action.label) ? String(action.label).trim() : 'Editar';
                const title = action.title !== undefined && action.title !== null ? String(action.title) : 'Editar';
                if (title !== '' && !Object.prototype.hasOwnProperty.call(attrs, 'title')) {
                    attrs.title = title;
                }
                const icon = hasVal(action.icon) ? String(action.icon).trim() : 'fa-solid fa-pen-to-square';
                const buttonType = hasVal(action.button_type) ? String(action.button_type).trim() : 'button';
                const itemClass = ['dropdown-item', extraClass].filter(Boolean).join(' ');
                const iconHtml = icon ? `<i class="${escapeHtml(icon)}"></i>` : '';

                menuItems.push(
                    `<li><button type="${escapeHtml(buttonType)}" class="${escapeHtml(itemClass)}"${buildActionAttrs(attrs)}>`
                    + `${iconHtml}<span>${escapeHtml(label)}</span></button></li>`
                );
                continue;
            }

            if (actionType === 'toggle') {
                const active = Boolean(action.active);
                attrs['data-action'] = 'async-toggle';
                if (hasVal(action.url)) {
                    attrs['data-url'] = String(action.url);
                }
                if (hasVal(action.id)) {
                    attrs['data-id'] = String(action.id);
                }
                if (!Object.prototype.hasOwnProperty.call(attrs, 'data-estado-atual')) {
                    attrs['data-estado-atual'] = active ? '1' : '0';
                }

                const labelActive = hasVal(action.label_active)
                    ? String(action.label_active)
                    : (hasVal(action.title_active) ? String(action.title_active) : 'Desativar');
                const labelInactive = hasVal(action.label_inactive)
                    ? String(action.label_inactive)
                    : (hasVal(action.title_inactive) ? String(action.title_inactive) : 'Ativar');

                if (!Object.prototype.hasOwnProperty.call(attrs, 'data-label-active')) {
                    attrs['data-label-active'] = labelActive;
                }
                if (!Object.prototype.hasOwnProperty.call(attrs, 'data-label-inactive')) {
                    attrs['data-label-inactive'] = labelInactive;
                }

                const label = active ? labelActive : labelInactive;
                const title = action.title !== undefined && action.title !== null
                    ? String(action.title)
                    : (active
                        ? (hasVal(action.title_active) ? String(action.title_active) : labelActive)
                        : (hasVal(action.title_inactive) ? String(action.title_inactive) : labelInactive));
                if (title !== '' && !Object.prototype.hasOwnProperty.call(attrs, 'title')) {
                    attrs.title = title;
                }

                const icon = active
                    ? (hasVal(action.icon_active) ? String(action.icon_active).trim() : 'fa-solid fa-eye')
                    : (hasVal(action.icon_inactive) ? String(action.icon_inactive).trim() : 'fa-solid fa-eye-slash');
                const itemClass = ['dropdown-item', extraClass].filter(Boolean).join(' ');
                const iconHtml = icon ? `<i class="${escapeHtml(icon)}"></i>` : '';

                menuItems.push(
                    `<li><button type="button" class="${escapeHtml(itemClass)}"${buildActionAttrs(attrs)}>`
                    + `${iconHtml}<span>${escapeHtml(label)}</span></button></li>`
                );
                continue;
            }

            if (actionType === 'delete') {
                if (menuItems.length > 0) {
                    menuItems.push('<li><hr class="dropdown-divider"></li>');
                }

                attrs['data-action'] = 'async-delete';
                if (hasVal(action.url)) {
                    attrs['data-url'] = String(action.url);
                }
                if (hasVal(action.id)) {
                    attrs['data-id'] = String(action.id);
                }
                if (hasVal(action.name)) {
                    attrs['data-name'] = String(action.name);
                }
                if (hasVal(action.confirm)) {
                    attrs['data-confirm'] = String(action.confirm);
                }

                const label = hasVal(action.label) ? String(action.label).trim() : 'Excluir';
                const title = action.title !== undefined && action.title !== null ? String(action.title) : label;
                if (title !== '' && !Object.prototype.hasOwnProperty.call(attrs, 'title')) {
                    attrs.title = title;
                }

                const icon = hasVal(action.icon) ? String(action.icon).trim() : 'fa-solid fa-trash';
                const itemClass = ['dropdown-item', 'text-danger', extraClass].filter(Boolean).join(' ');
                const iconHtml = icon ? `<i class="${escapeHtml(icon)}"></i>` : '';

                menuItems.push(
                    `<li><button type="button" class="${escapeHtml(itemClass)}"${buildActionAttrs(attrs)}>`
                    + `${iconHtml}<span>${escapeHtml(label)}</span></button></li>`
                );
                continue;
            }

            const variant = action.variant ? String(action.variant).trim() : '';
            const isDanger = variant === 'danger' || variant === 'outline-danger';
            const label = hasVal(action.label)
                ? String(action.label)
                : (hasVal(action.title) ? String(action.title) : 'Ação');
            const title = action.title !== undefined && action.title !== null ? String(action.title) : '';
            if (title !== '' && !Object.prototype.hasOwnProperty.call(attrs, 'title')) {
                attrs.title = title;
            }

            const icon = action.icon ? String(action.icon).trim() : '';
            const iconHtml = icon ? `<i class="${escapeHtml(icon)}"></i>` : '';
            const itemClass = ['dropdown-item', isDanger ? 'text-danger' : '', extraClass].filter(Boolean).join(' ');
            const href = action.href ? String(action.href).trim() : '';

            if (href !== '') {
                menuItems.push(
                    `<li><a class="${escapeHtml(itemClass)}" href="${escapeHtml(href)}"${buildActionAttrs(attrs)}>`
                    + `${iconHtml}<span>${escapeHtml(label)}</span></a></li>`
                );
            } else {
                let buttonType = hasVal(action.button_type) ? String(action.button_type).trim() : '';
                if (!buttonType && ['button', 'submit', 'reset'].includes(actionType)) {
                    buttonType = actionType;
                }
                if (!buttonType) {
                    buttonType = 'button';
                }
                menuItems.push(
                    `<li><button type="${escapeHtml(buttonType)}" class="${escapeHtml(itemClass)}"${buildActionAttrs(attrs)}>`
                    + `${iconHtml}<span>${escapeHtml(label)}</span></button></li>`
                );
            }
        }

        if (menuItems.length === 0) return '';

        const wrapperClass = ['dropdown', 'admin-row-actions', String(wrapClass || '').trim()].filter(Boolean).join(' ');
        return `<div class="${escapeHtml(wrapperClass)}">`
            + '<button type="button" class="admin-row-actions-trigger" data-bs-toggle="dropdown" data-bs-auto-close="true" aria-expanded="false" aria-label="Ações" title="Ações">'
            + '<i class="fa-solid fa-ellipsis"></i>'
            + '</button>'
            + '<ul class="dropdown-menu dropdown-menu-end admin-row-actions-menu">'
            + menuItems.join('')
            + '</ul>'
            + '</div>';
    }

    const AdminUtils = { escapeHtml, formatarDataBR, atualizarContadores, setupImagePreview, initDeepLinkModal, adminRenderActionDropdown };
    global.AdminUtils = AdminUtils;
    global.escapeHtml = escapeHtml;
    global.formatarDataBR = formatarDataBR;
    global.atualizarContadores = atualizarContadores;
    global.setupImagePreview = setupImagePreview;
    global.initDeepLinkModal = initDeepLinkModal;
    global.adminRenderActionDropdown = adminRenderActionDropdown;
})(window);
