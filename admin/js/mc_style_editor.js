(function(global) {
    'use strict';

    const LEGACY_COLORS = {
        '0': '#000000', '1': '#0000AA', '2': '#00AA00', '3': '#00AAAA',
        '4': '#AA0000', '5': '#AA00AA', '6': '#FFAA00', '7': '#AAAAAA',
        '8': '#555555', '9': '#5555FF', 'a': '#55FF55', 'b': '#55FFFF',
        'c': '#FF5555', 'd': '#FF55FF', 'e': '#FFFF55', 'f': '#FFFFFF'
    };

    const activeColorSlots = {};

    function cfgFor(prefix) {
        const isVip = String(prefix).includes('vip');
        return isVip
            ? { kind: 'vip', def1: '#ffffff', def2: '#ffffff' }
            : { kind: 'chave', def1: '#FFD700', def2: '#FFA500' };
    }

    function escapeFallback(ch) {
        return ch === '&' ? '&amp;' : (ch === '<' ? '&lt;' : (ch === '>' ? '&gt;' : ch));
    }

    function parseMinecraftString(raw) {
        if (!raw || typeof raw !== 'string') return '';
        let currentColor = '';
        let isBold = false, isItalic = false, isUnderline = false, isStrikethrough = false;
        let i = 0;
        let result = '';

        while (i < raw.length) {
            if (raw.substr(i, 2) === '&#' && i + 8 <= raw.length && /^[0-9A-Fa-f]{6}$/.test(raw.substr(i + 2, 6))) {
                currentColor = '#' + raw.substr(i + 2, 6);
                isBold = isItalic = isUnderline = isStrikethrough = false;
                i += 8;
                continue;
            }
            if (raw[i] === '#' && i + 7 <= raw.length && /^[0-9A-Fa-f]{6}$/.test(raw.substr(i + 1, 6))) {
                currentColor = '#' + raw.substr(i + 1, 6);
                isBold = isItalic = isUnderline = isStrikethrough = false;
                i += 7;
                continue;
            }
            if ((raw[i] === '&' || raw[i] === '§') && (raw[i + 1] === 'x' || raw[i + 1] === 'X')) {
                let bungeeHex = '';
                let k = i + 2;
                for (let step = 0; step < 6; step++) {
                    if (k + 1 < raw.length && (raw[k] === '&' || raw[k] === '§') && /^[0-9A-Fa-f]$/.test(raw[k + 1])) {
                        bungeeHex += raw[k + 1];
                        k += 2;
                    } else {
                        break;
                    }
                }
                if (bungeeHex.length === 6) {
                    currentColor = '#' + bungeeHex;
                    isBold = isItalic = isUnderline = isStrikethrough = false;
                    i = k;
                    continue;
                }
            }
            if ((raw[i] === '&' || raw[i] === '§') && i + 1 < raw.length) {
                const code = raw[i + 1].toLowerCase();
                if (LEGACY_COLORS[code] !== undefined) {
                    currentColor = LEGACY_COLORS[code];
                    isBold = isItalic = isUnderline = isStrikethrough = false;
                    i += 2;
                    continue;
                }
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
            if (isUnderline && isStrikethrough) style.push('text-decoration:underline line-through');
            else if (isUnderline) style.push('text-decoration:underline');
            else if (isStrikethrough) style.push('text-decoration:line-through');

            const safeChar = escapeFallback(raw[i]);
            result += style.length > 0 ? `<span style="${style.join(';')}">${safeChar}</span>` : safeChar;
            i++;
        }
        return result;
    }

    function atualizarPreview(prefix) {
        const cfg = cfgFor(prefix);
        const previewEl = document.getElementById(`${prefix}-tag-preview-content`);
        const modeBadge = document.getElementById(`${prefix}-tag-mode-badge`);
        const modo = document.getElementById(`${prefix}-cor_tipo`)?.value || 'colorwheel';

        if (modeBadge) {
            modeBadge.textContent = modo === 'string' ? 'String' : 'Degradê';
            modeBadge.className = modo === 'string'
                ? 'badge bg-info text-dark text-uppercase position-absolute top-0 end-0 m-2'
                : 'badge bg-secondary text-uppercase position-absolute top-0 end-0 m-2';
        }

        let previewHtml = '';
        if (modo === 'string') {
            const str = (document.getElementById(`${prefix}-cor_string`)?.value || '').trim();
            if (!str) {
                previewHtml = '<span class="text-muted" style="font-weight: 400; font-size: 0.8rem; font-style: italic;">Sem cor definida</span>';
            } else {
                const parsed = parseMinecraftString(str);
                if (!parsed) {
                    previewHtml = '<span class="text-warning" style="font-size: 0.78rem;">Formato inválido</span>';
                } else if (cfg.kind === 'vip') {
                    const hasBrackets = str.includes('[') || str.includes(']');
                    previewHtml = hasBrackets ? parsed : `<span style="color: #94a3b8; font-weight: normal;">[</span>${parsed}<span style="color: #94a3b8; font-weight: normal;">]</span>`;
                } else {
                    previewHtml = parsed;
                }
            }
        } else {
            const c1 = document.getElementById(`${prefix}-cor1`)?.value || cfg.def1;
            const c2 = document.getElementById(`${prefix}-cor2`)?.value || cfg.def2;
            const hasCustomGrad = c1 && c2 && (c1.toLowerCase() !== c2.toLowerCase()) && (c1 !== '#ffffff' || c2 !== '#ffffff');
            const titleStyle = hasCustomGrad
                ? `background: linear-gradient(135deg, ${c1}, ${c2}); -webkit-background-clip: text; -webkit-text-fill-color: transparent; font-weight: 800;`
                : `color: ${c1}; font-weight: 800;`;

            if (cfg.kind === 'vip') {
                const nomeVip = (document.getElementById(`${prefix}-nome`)?.value || 'VIP').replace(/^vip\s*/i, '').trim() || 'TAG';
                const esc = global.escapeHtml ? global.escapeHtml(nomeVip.toUpperCase()) : nomeVip.toUpperCase();
                previewHtml = `<span style="color: #94a3b8; font-weight: normal;">[</span><span style="${titleStyle}">${esc}</span><span style="color: #94a3b8; font-weight: normal;">]</span>`;
            } else {
                const nomeInput = document.getElementById(`${prefix}-nome`) || document.getElementById(prefix === 'criar-chave' ? 'criar-nome' : 'edit-nome');
                const nome = (nomeInput?.value || 'PACOTE').trim() || 'PACOTE';
                const esc = global.escapeHtml ? global.escapeHtml(nome) : nome;
                previewHtml = `<span style="${titleStyle}">${esc}</span>`;
            }
        }

        if (previewEl) previewEl.innerHTML = previewHtml;
    }

    function atualizarMiniGradiente(prefix) {
        const cfg = cfgFor(prefix);
        const c1 = document.getElementById(`${prefix}-cor1`)?.value || cfg.def1;
        const c2 = document.getElementById(`${prefix}-cor2`)?.value || cfg.def2;
        const bar = document.getElementById(`${prefix}-scratch-mini-gradient-bar`);
        if (bar) bar.style.background = `linear-gradient(90deg, ${c1}, ${c2})`;
    }

    function fecharSeletor(prefix) {
        const popover = document.getElementById(`${prefix}-scratch-popover`);
        if (popover) popover.style.display = 'none';
        document.getElementById(`${prefix}-swatch-cor1-btn`)?.classList.remove('active');
        document.getElementById(`${prefix}-swatch-cor2-btn`)?.classList.remove('active');
    }

    function abrirSeletor(prefix, slot, event) {
        if (event) event.stopPropagation();
        activeColorSlots[prefix] = slot;

        document.getElementById(`${prefix}-swatch-cor1-btn`)?.classList.toggle('active', slot === 'cor1');
        document.getElementById(`${prefix}-swatch-cor2-btn`)?.classList.toggle('active', slot === 'cor2');

        const cfg = cfgFor(prefix);
        const fallback = slot === 'cor1' ? cfg.def1 : cfg.def2;
        const inputVal = document.getElementById(`${prefix}-${slot}`)?.value || fallback;
        const title = document.getElementById(`${prefix}-scratch-popover-title`);
        if (title) title.textContent = slot === 'cor1' ? 'Cor Inicial (Gradiente)' : 'Cor Final (Gradiente)';

        const nativePicker = document.getElementById(`${prefix}-scratch-native-picker`);
        if (nativePicker) nativePicker.value = inputVal;
        const hexInput = document.getElementById(`${prefix}-scratch-hex-input`);
        if (hexInput) hexInput.value = inputVal.replace('#', '').toUpperCase();

        const popover = document.getElementById(`${prefix}-scratch-popover`);
        if (popover) popover.style.display = 'block';
    }

    function definirModo(prefix, modo) {
        const inputModo = document.getElementById(`${prefix}-cor_tipo`);
        const panelColorwheel = document.getElementById(`${prefix}-panel-colorwheel`);
        const panelString = document.getElementById(`${prefix}-panel-string`);
        const btnColorwheel = document.getElementById(`${prefix}-btn-mode-colorwheel`);
        const btnString = document.getElementById(`${prefix}-btn-mode-string`);
        const stringHelper = document.getElementById(`${prefix}-string-helper`);

        if (inputModo) inputModo.value = modo;
        const isString = modo === 'string';
        if (panelColorwheel) panelColorwheel.style.display = isString ? 'none' : 'block';
        if (panelString) panelString.style.display = isString ? 'block' : 'none';
        if (btnColorwheel) btnColorwheel.classList.toggle('active', !isString);
        if (btnString) btnString.classList.toggle('active', isString);
        if (stringHelper) stringHelper.style.display = isString ? 'flex' : 'none';
        if (isString) fecharSeletor(prefix);

        atualizarPreview(prefix);
    }

    function aplicarCor(prefix, hex) {
        if (!hex.startsWith('#')) hex = '#' + hex;
        const slot = activeColorSlots[prefix] || 'cor1';
        const input = document.getElementById(`${prefix}-${slot}`);
        if (input) input.value = hex;
        const swatch = document.getElementById(`${prefix}-preview-swatch-${slot}`);
        if (swatch) swatch.style.backgroundColor = hex;

        atualizarMiniGradiente(prefix);
        atualizarPreview(prefix);
    }

    function onNativeColorChange(prefix, hex) {
        const hexInput = document.getElementById(`${prefix}-scratch-hex-input`);
        if (hexInput) hexInput.value = hex.replace('#', '').toUpperCase();
        aplicarCor(prefix, hex);
    }

    function onHexInputChange(prefix, val) {
        const clean = val.trim().replace('#', '');
        if (/^[0-9A-Fa-f]{6}$/.test(clean)) {
            const hex = '#' + clean.toUpperCase();
            const nativePicker = document.getElementById(`${prefix}-scratch-native-picker`);
            if (nativePicker) nativePicker.value = hex;
            aplicarCor(prefix, hex);
        }
    }

    function setPresetColor(prefix, hex) {
        const nativePicker = document.getElementById(`${prefix}-scratch-native-picker`);
        if (nativePicker) nativePicker.value = hex;
        const hexInput = document.getElementById(`${prefix}-scratch-hex-input`);
        if (hexInput) hexInput.value = hex.replace('#', '').toUpperCase();
        aplicarCor(prefix, hex);
    }

    function trocarCores(prefix, e) {
        if (e) e.stopPropagation();
        const c1Input = document.getElementById(`${prefix}-cor1`);
        const c2Input = document.getElementById(`${prefix}-cor2`);
        if (!c1Input || !c2Input) return;

        [c1Input.value, c2Input.value] = [c2Input.value, c1Input.value];

        const sw1 = document.getElementById(`${prefix}-preview-swatch-cor1`);
        const sw2 = document.getElementById(`${prefix}-preview-swatch-cor2`);
        if (sw1) sw1.style.backgroundColor = c1Input.value;
        if (sw2) sw2.style.backgroundColor = c2Input.value;

        const slot = activeColorSlots[prefix] || 'cor1';
        const currentVal = document.getElementById(`${prefix}-${slot}`)?.value || cfgFor(prefix).def1;
        const nativePicker = document.getElementById(`${prefix}-scratch-native-picker`);
        if (nativePicker) nativePicker.value = currentVal;
        const hexInput = document.getElementById(`${prefix}-scratch-hex-input`);
        if (hexInput) hexInput.value = currentVal.replace('#', '').toUpperCase();

        atualizarMiniGradiente(prefix);
        atualizarPreview(prefix);
    }

    function resetarCores(prefix) {
        const cfg = cfgFor(prefix);
        const c1Input = document.getElementById(`${prefix}-cor1`);
        const c2Input = document.getElementById(`${prefix}-cor2`);
        if (c1Input) c1Input.value = cfg.def1;
        if (c2Input) c2Input.value = cfg.def2;

        const sw1 = document.getElementById(`${prefix}-preview-swatch-cor1`);
        const sw2 = document.getElementById(`${prefix}-preview-swatch-cor2`);
        if (sw1) sw1.style.backgroundColor = cfg.def1;
        if (sw2) sw2.style.backgroundColor = cfg.def2;

        const nativePicker = document.getElementById(`${prefix}-scratch-native-picker`);
        if (nativePicker) nativePicker.value = cfg.def1;
        const hexInput = document.getElementById(`${prefix}-scratch-hex-input`);
        if (hexInput) hexInput.value = cfg.def1.replace('#', '').toUpperCase();

        if (cfg.kind === 'chave') fecharSeletor(prefix);
        atualizarMiniGradiente(prefix);
        atualizarPreview(prefix);
    }

    function limparString(prefix) {
        const input = document.getElementById(`${prefix}-cor_string`);
        if (input) {
            input.value = '';
            input.focus();
        }
        atualizarPreview(prefix);
    }

    function preencherExemploVip(prefix) {
        const input = document.getElementById(`${prefix}-cor_string`);
        if (input) {
            input.value = '#FFE082&lC&#FFD76B&lO&#FFCE54&lM&#FFC53D&lA&#FFBC26&lN&#FFB30F&lD&#FFAA00&lA&#FFA000&lN&#FF9700&lT&#FF8E00&lE&#FF8E00';
            atualizarPreview(prefix);
        }
    }

    function registerPrefixes(prefixes) {
        prefixes.forEach((p) => {
            if (!activeColorSlots[p]) activeColorSlots[p] = 'cor1';
        });
    }

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.scratch-gradient-wrapper')) {
            Object.keys(activeColorSlots).forEach(fecharSeletor);
        }
    });

    global.parseMinecraftString = parseMinecraftString;
    global.McStyleEditor = {
        parseMinecraftString,
        registerPrefixes,
        atualizarPreview,
        atualizarMiniGradiente,
        definirModo,
        abrirSeletor,
        fecharSeletor,
        onNativeColorChange,
        onHexInputChange,
        setPresetColor,
        trocarCores,
        resetarCores,
        limparString,
        preencherExemploVip,
    };
})(window);
