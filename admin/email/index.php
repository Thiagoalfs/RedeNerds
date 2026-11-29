<?php
$paginaAtiva = 'email';
$tituloPagina = 'E-Mail';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<style>
.admin-content:has(.email-frame-shell) {
    padding: 0 !important;
    max-width: none !important;
    margin: 0 !important;
}

.email-frame-shell {
    position: relative;
    width: 100%;
    height: calc(100vh - 60px);
    min-height: 480px;
    background: var(--admin-surface);
    border: 0;
    border-radius: 0;
    box-shadow: none;
    overflow: hidden;
}

.email-frame {
    width: 100%;
    height: 100%;
    border: 0;
    display: block;
    background: var(--admin-bg);
}

@media (max-width: 768px) {
    .email-frame-shell {
        height: calc(100dvh - 60px);
        min-height: 0;
    }
}

.email-fallback-banner {
    position: absolute;
    inset: 0;
    z-index: 20;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.85rem;
    padding: 1.5rem;
    text-align: center;
    background: var(--admin-bg);
    color: var(--text-main);
}

.email-fallback-banner[hidden] {
    display: none;
}
</style>

<div class="email-frame-shell">
    <iframe
        id="snappymail-frame"
        class="email-frame"
        src="/webmail/"
        title="Cliente de E-Mail RNMail"
        loading="eager"
    ></iframe>
    <div id="email-fallback-banner" class="email-fallback-banner" hidden>
        <p class="mb-0 text-muted">O cliente de e-mail demorou para responder.</p>
        <button type="button" id="btn-reload-webmail" class="btn btn-primary btn-sm">
            <i class="fa-solid fa-rotate-right me-1"></i> Recarregar E-Mail
        </button>
    </div>
</div>

<script>
(function() {
    const frame = document.getElementById('snappymail-frame');
    if (!frame) return;

    let themeCssPromise = null;
    function loadThemeCss() {
        if (!themeCssPromise) {
            themeCssPromise = fetch('/admin/email/snappymail_theme.css?v=1')
                .then((r) => (r.ok ? r.text() : ''))
                .catch(() => '');
        }
        return themeCssPromise;
    }

    function syncQuotaWidget(widget, quota) {
        const rawText = (quota.textContent || '').trim();
        const match = rawText.match(/(\d+(?:[.,]\d+)?)/);
        const pct = match ? Math.min(100, Math.max(0, parseFloat(match[1].replace(',', '.')))) : 0;

        const fill = widget.querySelector('.admin-quota-fill');
        const pctEl = widget.querySelector('.admin-quota-pct');
        const tipEl = widget.querySelector('.admin-quota-tooltip');

        const nextWidth = pct > 0 ? Math.max(pct, 3) + '%' : '0%';
        const nextBg = pct >= 90 ? '#ef4444' : (pct >= 75 ? '#f59e0b' : '#2563eb');
        const nextPct = rawText || (pct + '%');
        const rawTitle = (quota.getAttribute('title') || quota.dataset.originalTitle || '').trim();
        const sizes = rawTitle.match(/\d+(?:[.,]\d+)?\s*[KMGT]?i?B/gi);
        const nextTip = sizes && sizes.length >= 2
            ? `Disco: ${sizes[0]} / ${sizes[1]}`
            : `Disco: ${rawText || (pct + '%')}`;

        if (fill) {
            if (fill.style.width !== nextWidth) fill.style.width = nextWidth;
            if (fill.style.background !== nextBg) fill.style.background = nextBg;
        }
        if (pctEl && pctEl.textContent !== nextPct) {
            pctEl.textContent = nextPct;
        }
        if (tipEl && tipEl.textContent !== nextTip) {
            tipEl.textContent = nextTip;
        }
    }

    function syncFlaggedCategory(doc, systemList) {
        if (!systemList) return;
        const inboxLi = Array.from(systemList.children).find(
            (li) => li.id !== 'admin-flagged-folder-item' && li.querySelector('.flag-icon')
        );
        if (!inboxLi) return;
        let flaggedLi = doc.getElementById('admin-flagged-folder-item');
        if (!flaggedLi) {
            flaggedLi = doc.createElement('li');
            flaggedLi.id = 'admin-flagged-folder-item';
            flaggedLi.innerHTML = `<a href="#flagged" class="selectable" data-icon="☆" title="Favoritos"> Favoritos</a>`;
            flaggedLi.querySelector('a').addEventListener('click', (e) => {
                e.preventDefault();
                const flagIcon = inboxLi.querySelector('.flag-icon');
                if (flagIcon) flagIcon.click();
            });
        }
        if (inboxLi.nextElementSibling !== flaggedLi) {
            inboxLi.after(flaggedLi);
        }
        const isFlaggedView = /(?:^|[\/?&])flagged(?:[\/?&]|$)/i.test(doc.location.hash || '');
        const flaggedLink = flaggedLi.querySelector('a');
        const inboxLink = inboxLi.querySelector('a');
        if (flaggedLink) flaggedLink.classList.toggle('selected', isFlaggedView);
        if (inboxLink) inboxLink.classList.toggle('admin-muted-selected', isFlaggedView);
        if (!doc._adminFlaggedHashListener && doc.defaultView) {
            doc._adminFlaggedHashListener = true;
            doc.defaultView.addEventListener('hashchange', () => {
                syncFlaggedCategory(doc, doc.querySelector('#rl-left .b-folders-system'));
            });
        }
    }

    function ensureSidebarHeader(doc) {
        const app = doc.getElementById('rl-app');
        if (!app) return;
        let brand = doc.getElementById('admin-snappymail-brand');
        if (!brand) {
            brand = doc.createElement('div');
            brand.id = 'admin-snappymail-brand';
            brand.className = 'admin-snappymail-brand';
            brand.innerHTML = `
                <button type="button" class="admin-hamburger-btn" title="Recolher / expandir barra lateral" aria-label="Alternar barra lateral">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
                <button type="button" class="admin-back-btn" title="Voltar" aria-label="Voltar">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="15 18 9 12 15 6"></polyline>
                    </svg>
                </button>
                <img src="/assets/images/rn-monogram.webp" alt="RN">
            `;
            brand.querySelector('.admin-hamburger-btn').addEventListener('click', () => {
                const orig = doc.querySelector('.b-footer .toggleLeft');
                if (orig) orig.click();
            });
            brand.querySelector('.admin-back-btn').addEventListener('click', () => {
                const back = doc.querySelector('#V-SettingsMenu a[data-i18n="GLOBAL/BACK"]');
                if (back) back.click();
            });
            app.prepend(brand);
        } else if (app.firstElementChild !== brand) {
            app.prepend(brand);
        }
        const composeText = doc.querySelector('#rl-left .buttonComposeText');
        if (composeText && composeText.textContent.trim() !== 'Escrever') {
            composeText.textContent = 'Escrever';
        }
        const composeBtn = doc.querySelector('#rl-left .buttonCompose');
        if (composeBtn && composeBtn.getAttribute('title') !== 'Escrever') {
            composeBtn.setAttribute('title', 'Escrever');
        }
        const composeToolbar = doc.querySelector('#rl-left #V-MailFolderList .b-toolbar');
        const systemList = doc.querySelector('#rl-left .b-folders-system');
        if (composeToolbar && systemList && systemList.nextElementSibling !== composeToolbar) {
            systemList.after(composeToolbar);
        }
        syncFlaggedCategory(doc, systemList);

        const msgActions = doc.querySelector('#V-MailMessageList .btn-toolbar');
        const searchBar = doc.querySelector('#V-MailMessageList .second-toolbar, #V-MailMessageList .b-list-toolbar');
        if (msgActions && searchBar) {
            msgActions.classList.add('admin-actions-bar');
            if (searchBar.nextElementSibling !== msgActions) {
                searchBar.after(msgActions);
            }
            const folderAddBtn = doc.querySelector('#V-MailFolderList .b-footer .icon-folder-add');
            if (folderAddBtn && folderAddBtn.parentElement !== msgActions) {
                const moreGroup = msgActions.querySelector('.btn-group:has(#more-list-dropdown-id)');
                if (moreGroup) {
                    msgActions.insertBefore(folderAddBtn, moreGroup);
                } else {
                    msgActions.appendChild(folderAddBtn);
                }
            }
        }

        const folderSettingsBtn = doc.querySelector('#V-MailFolderList .b-footer a[data-bind*="configureFolders"]');
        const sysToolbar = doc.querySelector('#V-SystemDropDown > .btn-toolbar');
        const accountDropdown = sysToolbar ? sysToolbar.querySelector('.btn-group.dropdown') : null;
        if (folderSettingsBtn && sysToolbar && accountDropdown && folderSettingsBtn.parentElement !== sysToolbar) {
            folderSettingsBtn.classList.add('admin-header-settings-btn');
            sysToolbar.insertBefore(folderSettingsBtn, accountDropdown);
        }
    }

    function pickSettingsIconSvg(labelText, href) {
        const key = (labelText + ' ' + href).toLowerCase();
        const wrap = (inner) => `<svg class="admin-settings-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${inner}</svg>`;
        if (/geral|general/.test(key)) {
            return wrap('<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>');
        }
        if (/conta|account|identit|perfil|profile/.test(key)) {
            return wrap('<circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/>');
        }
        if (/contato|contact/.test(key)) {
            return wrap('<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>');
        }
        if (/pasta|folder/.test(key)) {
            return wrap('<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>');
        }
        if (/filtro|filter|sieve/.test(key)) {
            return wrap('<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>');
        }
        if (/tema|theme|apar|appear/.test(key)) {
            return wrap('<circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.93 0 1.65-.75 1.65-1.69 0-.43-.18-.83-.44-1.12-.29-.29-.44-.65-.44-1.13a1.64 1.64 0 0 1 1.67-1.67h2c3.05 0 5.56-2.5 5.56-5.55C22 6.01 17.5 2 12 2Z"/>');
        }
        if (/segur|secur|2fa|totp|auth/.test(key)) {
            return wrap('<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>');
        }
        if (/pgp|cript|encrypt|chave|key/.test(key)) {
            return wrap('<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/>');
        }
        if (/sobre|about|info/.test(key)) {
            return wrap('<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>');
        }
        return wrap('<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>');
    }

    function enhanceSettingsIcons(doc) {
        const links = doc.querySelectorAll('#V-SettingsMenu nav a');
        links.forEach((a) => {
            if (a.querySelector('.admin-settings-icon')) return;
            const label = (a.textContent || '').trim();
            const href = a.getAttribute('href') || a.getAttribute('data-target') || '';
            const holder = doc.createElement('span');
            holder.innerHTML = pickSettingsIconSvg(label, href);
            if (holder.firstElementChild) {
                a.prepend(holder.firstElementChild);
            }
        });
    }

    function moveQuotaToSidebar(doc) {
        const quota = doc.querySelector('.e-quota');
        const sidebarFolders = doc.querySelector('#rl-left .b-folders .b-content') || doc.querySelector('#rl-left .b-folders');
        if (!quota || !sidebarFolders) return;

        let widget = doc.getElementById('admin-quota-widget');
        if (!widget) {
            widget = doc.createElement('div');
            widget.id = 'admin-quota-widget';
            widget.className = 'admin-quota-widget';
            widget.innerHTML = `
                <svg class="admin-quota-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4 13h16l-2-6H6l-2 6Z"></path>
                    <rect x="4" y="13" width="16" height="6" rx="1.5"></rect>
                    <circle cx="15.5" cy="16" r="0.8" fill="currentColor"></circle>
                    <circle cx="18" cy="16" r="0.8" fill="currentColor"></circle>
                </svg>
                <div class="admin-quota-track"><div class="admin-quota-fill"></div></div>
                <span class="admin-quota-pct">0%</span>
                <div class="admin-quota-tooltip">Armazenamento: 0%</div>
            `;
            sidebarFolders.appendChild(widget);
            const getFloatingTip = () => {
                let ft = doc.getElementById('admin-quota-floating-tooltip');
                if (!ft && doc.body) {
                    ft = doc.createElement('div');
                    ft.id = 'admin-quota-floating-tooltip';
                    ft.className = 'admin-quota-floating-tooltip';
                    doc.body.appendChild(ft);
                }
                return ft;
            };
            widget.addEventListener('mouseenter', () => {
                const tip = widget.querySelector('.admin-quota-tooltip');
                const ft = getFloatingTip();
                if (!tip || !ft) return;
                if (doc.documentElement.classList.contains('rl-left-panel-disabled')) {
                    const r = widget.getBoundingClientRect();
                    ft.textContent = tip.textContent || '';
                    ft.style.left = (r.right + 8) + 'px';
                    ft.style.top = (r.top + r.height / 2) + 'px';
                    ft.classList.add('visible');
                }
            });
            widget.addEventListener('mouseleave', () => {
                doc.getElementById('admin-quota-floating-tooltip')?.classList.remove('visible');
            });
        } else if (widget.parentElement !== sidebarFolders) {
            sidebarFolders.appendChild(widget);
        }

        if (quota.parentElement !== widget) {
            widget.appendChild(quota);
        }
        syncQuotaWidget(widget, quota);
    }

    function parseRgb(str) {
        const m = (str || '').match(/rgba?\(\s*(\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\s*\)/i);
        if (!m) return null;
        return {
            r: Number(m[1]),
            g: Number(m[2]),
            b: Number(m[3]),
            a: m[4] === undefined ? 1 : Number(m[4])
        };
    }

    function luminance({ r, g, b }) {
        const toLin = (c) => {
            const s = c / 255;
            return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
        };
        return 0.2126 * toLin(r) + 0.7152 * toLin(g) + 0.0722 * toLin(b);
    }

    function contrastRatio(c1, c2) {
        const l1 = luminance(c1);
        const l2 = luminance(c2);
        return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
    }

    function getEffectiveBg(el, stopAt, fallbackRgb) {
        let cur = el;
        while (cur && cur.nodeType === 1) {
            const bg = parseRgb(el.ownerDocument.defaultView.getComputedStyle(cur).backgroundColor);
            if (bg && bg.a >= 0.25) return bg;
            if (cur === stopAt) break;
            cur = cur.parentElement;
        }
        return fallbackRgb;
    }

    function enhanceComposeModal(doc) {
        const compose = doc.getElementById('V-PopupsCompose');
        if (!compose) return;
        const header = compose.querySelector('header');
        if (!header) return;

        let titleEl = header.querySelector('.admin-compose-title');
        if (!titleEl) {
            titleEl = doc.createElement('span');
            titleEl.className = 'admin-compose-title';
            titleEl.textContent = 'Nova mensagem';
            header.prepend(titleEl);
        }

        let footer = compose.querySelector('#admin-compose-footer');
        if (!footer) {
            footer = doc.createElement('footer');
            footer.id = 'admin-compose-footer';
            footer.className = 'admin-compose-footer g-ui-user-select-none';
            compose.appendChild(footer);
        }

        const sendBtn = header.querySelector('a[data-bind*="sendCommand"]');
        const saveBtn = header.querySelector('.button-save');
        const savedText = header.querySelector('.saved-text');
        if (sendBtn && sendBtn.parentElement !== footer) footer.appendChild(sendBtn);
        if (saveBtn && saveBtn.parentElement !== footer) footer.appendChild(saveBtn);
        if (savedText && savedText.parentElement !== footer) footer.appendChild(savedText);

        const attachmentList = compose.querySelector('ul.attachmentList');
        if (attachmentList && attachmentList.parentElement !== compose) {
            compose.insertBefore(attachmentList, footer);
        }

        compose.querySelectorAll('.squire-toolbar select[data-action="fontFamily"], .squire-toolbar select[data-action="fontSize"]').forEach((sel) => {
            const defOpt = sel.querySelector('option[value=""]');
            if (defOpt) {
                const wasDefault = sel.value === '';
                defOpt.remove();
                if (wasDefault) {
                    const fallback = sel.dataset.action === 'fontSize'
                        ? (sel.querySelector('option[value="13px"]') || sel.options[0])
                        : (sel.querySelector('option[value*="Arial"]') || sel.options[0]);
                    if (fallback) {
                        sel.value = fallback.value;
                        if (!sel.dataset.adminDefaultApplied) {
                            sel.dataset.adminDefaultApplied = '1';
                            sel.dispatchEvent(new Event('input', { bubbles: true }));
                        }
                    }
                }
            }
        });

        const wysiwyg = compose.querySelector('.squire-wysiwyg');
        const tabBody = compose.querySelector('#tab-body');
        const tabAttachments = compose.querySelector('#tab-attachments');
        if (tabBody && tabAttachments) {
            const keepBodyTab = () => {
                if (tabAttachments.checked) tabBody.click();
            };
            if (!tabAttachments.dataset.adminDisabled) {
                tabAttachments.dataset.adminDisabled = '1';
                tabAttachments.disabled = true;
                tabAttachments.addEventListener('change', keepBodyTab);
            }
            keepBodyTab();
        }
        const fontSel = compose.querySelector('.squire-toolbar select[data-action="fontFamily"]');
        const sizeSel = compose.querySelector('.squire-toolbar select[data-action="fontSize"]');
        if (wysiwyg && !wysiwyg.dataset.adminFontSync) {
            wysiwyg.dataset.adminFontSync = '1';
            const syncToolbarFromSelection = () => {
                const selection = doc.getSelection();
                if (!selection || !selection.anchorNode || !wysiwyg.contains(selection.anchorNode)) return;
                const startEl = selection.anchorNode.nodeType === 1 ? selection.anchorNode : selection.anchorNode.parentElement;
                if (!startEl) return;
                const fontNode = startEl.closest('[style*="font-family"]');
                if (fontSel && fontNode && wysiwyg.contains(fontNode)) {
                    const ff = (fontNode.style.fontFamily || '').toLowerCase();
                    const matchOpt = Array.from(fontSel.options).find((o) => ff.includes((o.textContent || '').trim().toLowerCase()));
                    if (matchOpt && fontSel.value !== matchOpt.value) fontSel.value = matchOpt.value;
                }
                const sizeNode = startEl.closest('[style*="font-size"]');
                if (sizeSel && sizeNode && wysiwyg.contains(sizeNode)) {
                    const fsOpt = sizeSel.querySelector(`option[value="${sizeNode.style.fontSize}"]`);
                    if (fsOpt && sizeSel.value !== fsOpt.value) sizeSel.value = fsOpt.value;
                }
            };
            ['mouseup', 'keyup'].forEach((evt) => wysiwyg.addEventListener(evt, syncToolbarFromSelection));
        }

        const toolbar = compose.querySelector('.squire-toolbar');
        if (toolbar && !toolbar.dataset.adminOverflowInit) {
            toolbar.dataset.adminOverflowInit = '1';

            const alignIcons = {
                justifyLeft: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="10" x2="15" y2="10"/><line x1="3" y1="14" x2="21" y2="14"/><line x1="3" y1="18" x2="15" y2="18"/></svg>',
                justifyCenter: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="6" y1="10" x2="18" y2="10"/><line x1="3" y1="14" x2="21" y2="14"/><line x1="6" y1="18" x2="18" y2="18"/></svg>',
                justifyRight: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="9" y1="10" x2="21" y2="10"/><line x1="3" y1="14" x2="21" y2="14"/><line x1="9" y1="18" x2="21" y2="18"/></svg>'
            };
            const caretSvg = '<svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6,9 18,9 12,16"/></svg>';

            const alignGroup = doc.createElement('div');
            alignGroup.className = 'btn-group admin-align-group';
            const alignBtn = doc.createElement('button');
            alignBtn.type = 'button';
            alignBtn.className = 'btn admin-align-btn';
            alignBtn.title = 'Alinhamento de texto';
            alignBtn.setAttribute('aria-label', 'Alinhamento de texto');
            alignBtn.innerHTML = alignIcons.justifyLeft + caretSvg;
            alignGroup.appendChild(alignBtn);

            const blockGroup = toolbar.querySelector('#squire-toolgroup-block');
            if (blockGroup) toolbar.insertBefore(alignGroup, blockGroup);
            else toolbar.appendChild(alignGroup);

            const alignMenu = doc.createElement('div');
            alignMenu.className = 'admin-align-menu';
            alignMenu.hidden = true;
            [
                ['justifyLeft', 'Alinhar à esquerda'],
                ['justifyCenter', 'Centralizar'],
                ['justifyRight', 'Alinhar à direita']
            ].forEach(([cmd, label]) => {
                const opt = doc.createElement('button');
                opt.type = 'button';
                opt.className = 'admin-align-option' + (cmd === 'justifyLeft' ? ' is-active' : '');
                opt.title = label;
                opt.setAttribute('aria-label', label);
                opt.dataset.alignCmd = cmd;
                opt.innerHTML = alignIcons[cmd];
                opt.addEventListener('mousedown', (e) => e.preventDefault());
                opt.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (wysiwyg && doc.activeElement !== wysiwyg) wysiwyg.focus();
                    doc.execCommand(cmd, false, null);
                    alignBtn.innerHTML = alignIcons[cmd] + caretSvg;
                    alignMenu.querySelectorAll('.admin-align-option').forEach((b) =>
                        b.classList.toggle('is-active', b.dataset.alignCmd === cmd)
                    );
                    alignMenu.hidden = true;
                });
                alignMenu.appendChild(opt);
            });
            compose.appendChild(alignMenu);

            alignBtn.addEventListener('mousedown', (e) => e.preventDefault());
            alignBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (!alignMenu.hidden) {
                    alignMenu.hidden = true;
                    return;
                }
                const rect = alignBtn.getBoundingClientRect();
                alignMenu.style.top = (rect.bottom + 6) + 'px';
                alignMenu.style.left = rect.left + 'px';
                alignMenu.hidden = false;
            });
            doc.addEventListener('click', (e) => {
                if (!alignMenu.hidden && !alignMenu.contains(e.target) && !alignBtn.contains(e.target)) {
                    alignMenu.hidden = true;
                }
            });

            const targetsGroup = toolbar.querySelector('#squire-toolgroup-targets');
            const attachBtn = compose.querySelector('#composeUploadButton');
            if (targetsGroup && attachBtn && attachBtn.parentElement !== targetsGroup) {
                const attachRow = attachBtn.closest('.b-header > div');
                attachBtn.style.paddingLeft = '';
                attachBtn.style.paddingRight = '';
                attachBtn.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>';
                attachBtn.dataset.adminLabel = attachBtn.getAttribute('title') || 'Anexar arquivos';
                targetsGroup.appendChild(attachBtn);
                if (attachRow) {
                    const hasVisibleBtn = Array.from(attachRow.querySelectorAll('a.btn')).some(
                        (b) => doc.defaultView.getComputedStyle(b).display !== 'none'
                    );
                    if (!hasVisibleBtn) attachRow.classList.add('admin-hidden-row');
                }
            }

            toolbar.querySelectorAll('button, .btn').forEach((btn) => {
                if (!btn.dataset.adminLabel) {
                    const rawTitle = (btn.getAttribute('title') || '').replace(/\s*\([^)]+\)\s*$/, '').trim();
                    const fallback = (btn.dataset.action || '').replace(/([A-Z])/g, ' $1').trim();
                    const label = rawTitle || fallback;
                    if (label) btn.dataset.adminLabel = label;
                }
            });

            const overflowWrap = doc.createElement('div');
            overflowWrap.className = 'admin-toolbar-overflow';
            overflowWrap.hidden = true;

            const overflowBtn = doc.createElement('button');
            overflowBtn.type = 'button';
            overflowBtn.className = 'admin-toolbar-overflow-btn';
            overflowBtn.title = 'Mais opções';
            overflowBtn.setAttribute('aria-label', 'Mais opções');
            overflowBtn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
            overflowWrap.appendChild(overflowBtn);
            toolbar.appendChild(overflowWrap);

            const overflowMenu = doc.createElement('div');
            overflowMenu.className = 'admin-toolbar-overflow-menu';
            overflowMenu.hidden = true;
            compose.appendChild(overflowMenu);

            ['#squire-toolgroup-dir', '#squire-toolgroup-colors'].forEach((sel) => {
                const grp = toolbar.querySelector(sel);
                if (grp) {
                    grp.classList.add('admin-pinned-overflow');
                    overflowMenu.appendChild(grp);
                }
            });

            const subBtn = toolbar.querySelector('button[data-action="sub"]');
            const supBtn = toolbar.querySelector('button[data-action="sup"]');
            if (subBtn || supBtn) {
                const scriptGroup = doc.createElement('div');
                scriptGroup.className = 'btn-group admin-pinned-overflow';
                if (subBtn) scriptGroup.appendChild(subBtn);
                if (supBtn) scriptGroup.appendChild(supBtn);
                overflowMenu.appendChild(scriptGroup);
            }

            const closeMenu = () => { overflowMenu.hidden = true; };

            overflowBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (!overflowMenu.hidden) {
                    closeMenu();
                    return;
                }
                const rect = overflowBtn.getBoundingClientRect();
                overflowMenu.style.top = (rect.bottom + 6) + 'px';
                overflowMenu.style.right = Math.max(8, doc.defaultView.innerWidth - rect.right) + 'px';
                overflowMenu.hidden = false;
            });

            overflowMenu.addEventListener('click', (e) => {
                if (e.target && e.target.closest('button, .btn')) closeMenu();
            });
            doc.addEventListener('click', (e) => {
                if (!overflowMenu.hidden && !overflowMenu.contains(e.target) && !overflowBtn.contains(e.target)) {
                    closeMenu();
                }
            });

            const relayoutToolbar = () => {
                closeMenu();
                Array.from(overflowMenu.children)
                    .filter((g) => !g.classList.contains('admin-pinned-overflow'))
                    .forEach((g) => toolbar.insertBefore(g, overflowWrap));
                overflowWrap.hidden = !overflowMenu.children.length;

                const visibleGroups = Array.from(toolbar.children).filter((el) =>
                    el.classList.contains('btn-group') && doc.defaultView.getComputedStyle(el).display !== 'none'
                );
                if (toolbar.scrollWidth <= toolbar.clientWidth + 1 || visibleGroups.length <= 1) return;

                overflowWrap.hidden = false;
                for (let i = visibleGroups.length - 1; i >= 1; i--) {
                    if (toolbar.scrollWidth <= toolbar.clientWidth + 1) break;
                    overflowMenu.prepend(visibleGroups[i]);
                }
            };

            if (doc.defaultView.ResizeObserver) {
                new doc.defaultView.ResizeObserver(relayoutToolbar).observe(toolbar);
            }
            requestAnimationFrame(relayoutToolbar);
        }
    }

    function syncPreviewHeaderBar(doc, msgView) {
        if (!msgView) return;

        const applySearchBarHeight = () => {
            const searchBar = doc.querySelector('#V-MailMessageList .second-toolbar, #V-MailMessageList .b-list-toolbar');
            if (!searchBar) return;
            const h = searchBar.getBoundingClientRect().height;
            if (h > 20) {
                msgView.style.setProperty('--admin-preview-bar-h', h.toFixed(2) + 'px');
            }
            if (!searchBar.dataset.adminPreviewResizeBound && doc.defaultView && typeof doc.defaultView.ResizeObserver === 'function') {
                searchBar.dataset.adminPreviewResizeBound = '1';
                const ro = new doc.defaultView.ResizeObserver(() => {
                    const nextH = searchBar.getBoundingClientRect().height;
                    if (nextH > 20) {
                        msgView.style.setProperty('--admin-preview-bar-h', nextH.toFixed(2) + 'px');
                    }
                });
                ro.observe(searchBar);
            }
        };

        applySearchBarHeight();
        if (doc.defaultView && typeof doc.defaultView.requestAnimationFrame === 'function') {
            doc.defaultView.requestAnimationFrame(applySearchBarHeight);
        }

        const messageViewEl = msgView.querySelector('.messageView');
        if (!messageViewEl) return;

        // Remove barra antiga caso tenha sido inserida fora de .messageView
        const staleOuterBar = msgView.querySelector(':scope > #admin-preview-bar');
        if (staleOuterBar) staleOuterBar.remove();

        let bar = messageViewEl.querySelector(':scope > #admin-preview-bar');
        if (!bar) {
            bar = doc.createElement('div');
            bar.id = 'admin-preview-bar';
            bar.className = 'admin-preview-bar';

            const titleWrap = doc.createElement('div');
            titleWrap.className = 'admin-preview-title';
            const actionsWrap = doc.createElement('div');
            actionsWrap.className = 'admin-preview-actions';
            bar.appendChild(titleWrap);
            bar.appendChild(actionsWrap);

            messageViewEl.prepend(bar);
        } else if (messageViewEl.firstElementChild !== bar) {
            messageViewEl.prepend(bar);
        }

        const titleWrap = bar.querySelector('.admin-preview-title');
        const actionsWrap = bar.querySelector('.admin-preview-actions');
        const bMsg = msgView.querySelector('.b-message');
        const hasVisibleMessage = Boolean(bMsg && bMsg.style.display !== 'none');

        if (!hasVisibleMessage) {
            if (titleWrap && titleWrap.childNodes.length) titleWrap.textContent = '';
            if (actionsWrap && actionsWrap.childNodes.length) {
                // Não remove fixedToolbar se ainda estiver dentro de bMsg, só limpa elementos soltos
                Array.from(actionsWrap.children).forEach((el) => {
                    if (!el.classList.contains('message-fixed-button-toolbar')) el.remove();
                });
            }
            return;
        }

        const subjectParent = bMsg.querySelector('.messageItemHeader .subjectParent');
        const fixedToolbar = msgView.querySelector('.message-fixed-button-toolbar');
        const closeBtn = (subjectParent && subjectParent.querySelector('.close'))
            || bMsg.querySelector('.messageItemHeader .close')
            || actionsWrap.querySelector(':scope > .close');
        const tagsWrap = bMsg.querySelector('.messageTags');
        const tagTrigger = (tagsWrap
            ? Array.from(tagsWrap.children).find((el) => !el.matches('[data-i18n="MESSAGE/TAGS"], .messageAssignedTags'))
            : null) || actionsWrap.querySelector(':scope > .admin-preview-tag-trigger');

        if (subjectParent) {
            Array.from(titleWrap.children).forEach((el) => {
                if (el !== subjectParent) el.remove();
            });
            if (subjectParent.parentElement !== titleWrap) {
                titleWrap.appendChild(subjectParent);
            }
        }

        // Aguarda o i18nUpdate do Knockout traduzir os itens de data-i18n antes de mover para fora de .b-message
        const fixedToolbarReady = fixedToolbar && (
            fixedToolbar.parentElement === actionsWrap ||
            Array.from(fixedToolbar.querySelectorAll('a[data-i18n]')).some((a) => a.textContent.trim().length > 0)
        );
        if (fixedToolbar && !fixedToolbarReady) {
            setTimeout(() => syncPreviewHeaderBar(doc, msgView), 50);
        }

        // Remove botões antigos antes de anexar os da mensagem atual (fixedToolbar é reutilizada pelo Knockout)
        Array.from(actionsWrap.children).forEach((el) => {
            if (el !== fixedToolbar && el !== tagTrigger && el !== closeBtn) {
                el.remove();
            }
        });

        if (fixedToolbar && fixedToolbarReady && fixedToolbar.parentElement !== actionsWrap) {
            actionsWrap.appendChild(fixedToolbar);
        }
        if (tagTrigger) {
            tagTrigger.classList.add('admin-preview-tag-trigger');
            if (tagTrigger.parentElement !== actionsWrap) {
                if (fixedToolbar && fixedToolbar.parentElement === actionsWrap) {
                    actionsWrap.insertBefore(tagTrigger, fixedToolbar);
                } else {
                    actionsWrap.appendChild(tagTrigger);
                }
            }
        }
        if (closeBtn && closeBtn.parentElement !== actionsWrap) {
            actionsWrap.appendChild(closeBtn);
        }

        // Move botões Responder / Responder a todos para baixo do cabeçalho do remetente/destinatário
        const msgItemHeader = bMsg.querySelector('#messageItem > .messageItemHeader');
        if (msgItemHeader) {
            let replyBar = msgItemHeader.querySelector(':scope > .admin-reply-bar');
            const replyWrap = (fixedToolbar && fixedToolbar.querySelector('span:has(.buttonReply, .buttonReplyAll)'))
                || (replyBar && replyBar.querySelector('span:has(.buttonReply, .buttonReplyAll)'));
            if (replyWrap) {
                if (!replyBar) {
                    replyBar = doc.createElement('div');
                    replyBar.className = 'admin-reply-bar';
                    msgItemHeader.appendChild(replyBar);
                }
                if (replyWrap.parentElement !== replyBar) {
                    replyBar.textContent = '';
                    replyBar.appendChild(replyWrap);
                }
            }
        }
    }

    function enhanceMessageView(doc) {
        const msgView = doc.getElementById('V-MailMessageView');
        if (msgView) {
            syncPreviewHeaderBar(doc, msgView);
            const accountEmail = (doc.querySelector('#top-system-dropdown-id .accountPlace')?.getAttribute('title') || '').trim().toLowerCase();
            const senderEl = msgView.querySelector('.b-message > .messageItemHeader .from a, .b-message > .messageItemHeader .from, .informationFull tr:first-child td:last-child');
            const senderText = (senderEl ? senderEl.textContent : '').toLowerCase();
            const isOwnEmail = Boolean(accountEmail && senderText.includes(accountEmail));

            const editAsNewLi = msgView.querySelector('a[data-bind*="editAsNewCommand"]')?.closest('li');
            if (editAsNewLi) {
                const nextDisplay = isOwnEmail ? '' : 'none';
                if (editAsNewLi.style.display !== nextDisplay) editAsNewLi.style.display = nextDisplay;
            }
        }

        const infoRow = doc.querySelector('#V-MailMessageView .b-message > .messageItemHeader .informationShort');
        if (infoRow) {
            const staleAvatar = infoRow.querySelector(':scope > .admin-sender-avatar');
            if (staleAvatar) staleAvatar.remove();

            const fromEl = infoRow.querySelector('.from');
            if (fromEl && !fromEl.querySelector('.admin-sender-top')) {
                const rawText = (fromEl.textContent || '').trim();
                const linkEl = fromEl.querySelector('a');
                const emailText = linkEl ? linkEl.textContent.trim() : '';
                const ltIdx = rawText.indexOf('<');
                let displayName = ltIdx > 0 ? rawText.slice(0, ltIdx).trim() : rawText;
                displayName = displayName.replace(/^["']+|["']+$/g, '').trim();
                if (!displayName && emailText) {
                    displayName = emailText.split('@')[0];
                }

                const initialMatch = displayName.match(/[A-Za-zÀ-ÖØ-öø-ÿ0-9]/);
                const initial = initialMatch ? initialMatch[0].toUpperCase() : '?';

                const topRow = doc.createElement('div');
                topRow.className = 'admin-sender-top';

                const avatar = doc.createElement('span');
                avatar.className = 'admin-sender-avatar';
                avatar.setAttribute('aria-hidden', 'true');
                avatar.textContent = initial;

                const nameEl = doc.createElement('span');
                nameEl.className = 'admin-sender-name';
                nameEl.textContent = displayName || emailText;

                topRow.appendChild(avatar);
                topRow.appendChild(nameEl);

                let emailRow = null;
                if (emailText && emailText !== displayName) {
                    emailRow = doc.createElement('div');
                    emailRow.className = 'admin-sender-email';
                    emailRow.appendChild(linkEl || doc.createTextNode(emailText));
                }

                fromEl.textContent = '';
                fromEl.appendChild(topRow);
                if (emailRow) fromEl.appendChild(emailRow);
            }
        }

        const tagsWrap = doc.querySelector('#V-MailMessageView .messageTags');
        if (tagsWrap) {
            const assigned = tagsWrap.querySelector('.messageAssignedTags');
            let visibleCount = 0;
            if (assigned) {
                Array.from(assigned.children).forEach((tagEl) => {
                    const txt = (tagEl.textContent || '').trim();
                    if (txt.startsWith('$')) {
                        if (tagEl.style.display !== 'none') tagEl.style.display = 'none';
                    } else if (txt) {
                        visibleCount++;
                    }
                });
            }
            tagsWrap.classList.toggle('admin-no-user-tags', visibleCount === 0);
            tagsWrap.style.display = visibleCount === 0 ? 'none' : '';
            const labelEl = tagsWrap.querySelector('[data-i18n="MESSAGE/TAGS"]');
            if (labelEl) {
                labelEl.style.display = visibleCount === 0 ? 'none' : '';
            }
            // Oculta o ":" solto fora do span quando não há marcadores de usuário
            Array.from(tagsWrap.childNodes).forEach((node) => {
                if (node.nodeType === 3 && node.textContent.trim() === ':') {
                    node.textContent = visibleCount === 0 ? '' : ':';
                }
            });
        }
    }

    function fixEmailContrast(doc, isDark) {
        const win = doc.defaultView;
        if (!win) return;
        const containers = doc.querySelectorAll('.b-text-part, .b-message .b-view-content');
        const darkFallback = { r: 17, g: 24, b: 39, a: 1 };

        containers.forEach((root) => {
            const nodes = [root, ...root.querySelectorAll('*')];
            nodes.forEach((el) => {
                const tag = el.tagName;
                if (!tag || tag === 'SCRIPT' || tag === 'STYLE' || tag === 'IMG' || tag === 'SVG' || tag === 'PATH') return;

                if (el.dataset.origColor === undefined) {
                    el.dataset.origColor = el.style.getPropertyValue('color') || '';
                    el.dataset.origColorPri = el.style.getPropertyPriority('color') || '';
                }

                if (!isDark) {
                    if (el.dataset.origColor) {
                        el.style.setProperty('color', el.dataset.origColor, el.dataset.origColorPri);
                    } else {
                        el.style.removeProperty('color');
                    }
                    return;
                }

                const fg = parseRgb(win.getComputedStyle(el).color);
                if (!fg || fg.a < 0.1) return;

                const bg = getEffectiveBg(el, root, darkFallback);
                if (contrastRatio(fg, bg) >= 4.5) return;

                const bgIsDark = luminance(bg) < 0.25;
                if (bgIsDark) {
                    const isLink = tag === 'A' || !!el.closest('a');
                    const isBlueish = fg.b > fg.r + 30 && fg.b >= fg.g;
                    el.style.setProperty('color', (isLink || isBlueish) ? '#93c5fd' : '#e2e8f0', 'important');
                } else {
                    el.style.setProperty('color', '#0f172a', 'important');
                }
            });
        });
    }

    function applyBranding(doc) {
        if (doc.title && /snappymail/i.test(doc.title)) {
            doc.title = doc.title.replace(/snappymail/gi, 'RNMail');
        }
        const loadingDesc = doc.getElementById('rl-loading-desc');
        if (loadingDesc && !loadingDesc.querySelector('img.admin-rnmail-splash-logo')) {
            loadingDesc.innerHTML = '<img src="/assets/images/rn-monogram.webp" alt="RNMail" class="admin-rnmail-splash-logo" style="width: 72px; height: 72px; object-fit: contain; display: block; margin: 0 auto;">';
        }
        const loginDesc = doc.querySelector('.LoginView .descWrapper');
        if (loginDesc && loginDesc.textContent.trim() !== 'RNMail') {
            loginDesc.textContent = 'RNMail';
        }
    }

    function applyThemeToIframe() {
        try {
            const doc = frame.contentDocument;
            if (!doc || !doc.head) return;

            if (!doc.getElementById('admin-snappymail-fonts')) {
                const fontLink = doc.createElement('link');
                fontLink.id = 'admin-snappymail-fonts';
                fontLink.rel = 'stylesheet';
                fontLink.href = 'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Poppins:wght@400;500;600&display=swap';
                doc.head.appendChild(fontLink);
            }

            const isDark = (document.documentElement.getAttribute('data-theme') || 'dark') === 'dark';
            doc.documentElement.setAttribute('data-rn-theme', isDark ? 'dark' : 'light');
            let styleEl = doc.getElementById('admin-snappymail-theme');
            if (!styleEl) {
                styleEl = doc.createElement('style');
                styleEl.id = 'admin-snappymail-theme';
                doc.head.appendChild(styleEl);
            }
            if (!styleEl.textContent) {
                loadThemeCss().then((css) => {
                    if (css && styleEl.isConnected) styleEl.textContent = css;
                });
            }

            ensureSidebarHeader(doc);
            moveQuotaToSidebar(doc);
            enhanceSettingsIcons(doc);
            enhanceMessageView(doc);
            enhanceComposeModal(doc);
            applyBranding(doc);
            fixEmailContrast(doc, isDark);
            if (!doc._adminNoDblClick) {
                doc._adminNoDblClick = true;
                doc.addEventListener('dblclick', (e) => {
                    if (e.target && e.target.closest && e.target.closest('.messageItem, #V-MailMessageList, #V-MailMessageView')) {
                        e.stopImmediatePropagation();
                    }
                }, true);
            }
            if (!doc._adminLogoutHandler) {
                doc._adminLogoutHandler = true;
                doc.addEventListener('click', async (e) => {
                    const logoutBtn = e.target && e.target.closest && e.target.closest('#V-SystemDropDown .dropdown-menu a[data-i18n="GLOBAL/LOGOUT"]');
                    if (!logoutBtn) return;
                    const accountLinks = Array.from(doc.querySelectorAll('#V-SystemDropDown .dropdown-menu a.email-title'));
                    const activeAdditional = accountLinks.slice(1).find((a) => a.getAttribute('data-icon') === '✔');
                    if (!activeAdditional) return;
                    const email = (activeAdditional.getAttribute('title') || activeAdditional.textContent || '').trim();
                    if (!email) return;
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    try {
                        const appRes = await fetch('/webmail/?/AppData/', { credentials: 'same-origin' });
                        const appData = await appRes.json();
                        const token = appData?.System?.token || '';
                        const res = await fetch('/webmail/?/Json/', {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                                ...(token ? { 'X-SM-Token': token } : {}),
                            },
                            body: new URLSearchParams({ Action: 'AccountDelete', emailToDelete: email, XToken: token }),
                        });
                        const json = await res.json();
                        if (json && json.Result) {
                            doc.location.hash = '';
                            doc.location.reload();
                            return;
                        }
                    } catch (err) {
                        console.error('Erro ao sair da conta adicional:', err);
                    }
                }, true);
            }
            doc.documentElement.classList.remove('rl-fullscreen');
            if (!doc.body) {
                if ((applyThemeToIframe._bodyRetries || 0) < 40) {
                    applyThemeToIframe._bodyRetries = (applyThemeToIframe._bodyRetries || 0) + 1;
                    setTimeout(applyThemeToIframe, 50);
                }
                return;
            }
            applyThemeToIframe._bodyRetries = 0;
            checkWebmailRendered(doc);
            if (!doc._adminQuotaObserver) {
                let scheduled = false;
                doc._adminQuotaObserver = new MutationObserver((mutations) => {
                    const onlyOwnWidget = mutations.every((m) =>
                        m.target && m.target.closest && m.target.closest('#admin-quota-widget') && !m.target.classList.contains('e-quota')
                    );
                    if (onlyOwnWidget || scheduled) return;
                    scheduled = true;
                    requestAnimationFrame(() => {
                        scheduled = false;
                        const darkNow = (document.documentElement.getAttribute('data-theme') || 'dark') === 'dark';
                        ensureSidebarHeader(doc);
                        moveQuotaToSidebar(doc);
                        enhanceSettingsIcons(doc);
                        enhanceMessageView(doc);
                        enhanceComposeModal(doc);
                        applyBranding(doc);
                        fixEmailContrast(doc, darkNow);
                        checkWebmailRendered(doc);
                    });
                });
                doc._adminQuotaObserver.observe(doc.body, { childList: true, subtree: true });
            }
        } catch (_) {
            // Ignora se o iframe ainda não estiver no mesmo domínio
        }
    }

    const fallbackBanner = document.getElementById('email-fallback-banner');
    const reloadBtn = document.getElementById('btn-reload-webmail');
    let watchdogTimer = null;

    function isWebmailRendered(doc) {
        if (!doc || !doc.body) return false;
        const loading = doc.getElementById('rl-loading');
        const loadingVisible = loading && doc.defaultView && doc.defaultView.getComputedStyle(loading).display !== 'none';
        if (loadingVisible) return false;
        return Boolean(doc.querySelector('.LoginView, #V-MailFolderList, #V-SettingsMenu, #rl-app .b-content'));
    }

    function checkWebmailRendered(doc) {
        if (isWebmailRendered(doc)) {
            clearTimeout(watchdogTimer);
            if (fallbackBanner) fallbackBanner.hidden = true;
        }
    }

    function startWatchdog() {
        clearTimeout(watchdogTimer);
        if (fallbackBanner) fallbackBanner.hidden = true;
        watchdogTimer = setTimeout(() => {
            try {
                const doc = frame.contentDocument;
                if (!isWebmailRendered(doc) && fallbackBanner) {
                    fallbackBanner.hidden = false;
                }
            } catch (_) {
                if (fallbackBanner) fallbackBanner.hidden = false;
            }
        }, 9000);
    }

    if (reloadBtn) {
        reloadBtn.addEventListener('click', () => {
            startWatchdog();
            frame.src = '/webmail/?_=' + Date.now();
        });
    }

    frame.addEventListener('load', () => {
        applyThemeToIframe();
    });

    startWatchdog();

    // Se o iframe já terminou de carregar (cache) antes do listener ser registrado
    try {
        const doc = frame.contentDocument;
        if (doc && doc.readyState === 'complete' && doc.location && doc.location.href !== 'about:blank') {
            applyThemeToIframe();
        }
    } catch (_) {}

    const observer = new MutationObserver(applyThemeToIframe);
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
})();
</script>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
