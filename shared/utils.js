(function () {
    'use strict';

    function escapeHTML(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function hexToRgba(hex, alpha) {
        let clean = typeof hex === 'string' ? hex.replace('#', '').trim() : '';
        if (clean.length === 3) clean = clean.split('').map(c => c + c).join('');
        if (!/^[0-9a-fA-F]{6}$/.test(clean)) return `rgba(56, 189, 248, ${alpha})`;
        const n = parseInt(clean, 16);
        return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${alpha})`;
    }

    async function copyText(text) {
        const str = String(text ?? '');
        if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
            try {
                await navigator.clipboard.writeText(str);
                return true;
            } catch (_) {}
        }
        const ta = document.createElement('textarea');
        ta.value = str;
        ta.setAttribute('readonly', '');
        ta.style.cssText = 'position:fixed;left:-9999px;opacity:0;';
        document.body.appendChild(ta);
        ta.select();
        let ok = false;
        try { ok = document.execCommand('copy'); } catch (_) {}
        document.body.removeChild(ta);
        if (!ok) throw new Error('Falha ao copiar');
        return true;
    }

    function sanitizeUrl(url, fallback = '') {
        if (!url || typeof url !== 'string') return fallback;
        const trimmed = url.trim();
        return /^(https?:\/\/|\/|\.\.\/|data:image\/|#)/i.test(trimmed) ? trimmed : fallback;
    }

    function createCarousel({ track, prevBtn, nextBtn, dotsContainer, wrapper, cardSelector, dotClass, dotLabelPrefix }) {
        if (!track) return;

        const getCards = () => track.querySelectorAll(cardSelector);

        const getScrollStep = () => {
            const cards = getCards();
            if (!cards.length) return 360;
            const gap = parseFloat(window.getComputedStyle(track).gap) || 24;
            return (cards[0].offsetWidth || 350) + gap;
        };

        const atualizarDots = () => {
            if (!dotsContainer) return;
            const dots = dotsContainer.querySelectorAll('.' + dotClass);
            const cards = getCards();
            if (!dots.length || !cards.length) return;

            let activeIndex = 0;
            let minDiff = Infinity;
            const viewCenter = track.scrollLeft + (track.clientWidth / 2);

            cards.forEach((card, index) => {
                const cardCenter = (card.offsetLeft - track.offsetLeft) + (card.offsetWidth / 2);
                const diff = Math.abs(cardCenter - viewCenter);
                if (diff < minDiff) {
                    minDiff = diff;
                    activeIndex = index;
                }
            });

            dots.forEach((dot, idx) => dot.classList.toggle('active', idx === activeIndex));
        };

        const atualizarEstado = () => {
            const cards = getCards();
            if (!cards.length) return;

            const gap = parseFloat(window.getComputedStyle(track).gap) || 24;
            let totalWidth = 0;
            cards.forEach((c, idx) => {
                totalWidth += c.offsetWidth + (idx > 0 ? gap : 0);
            });

            const canScroll = totalWidth > (track.clientWidth + 5);
            if (wrapper) {
                if (canScroll) {
                    const eraSemOverflow = !wrapper.classList.contains('has-overflow');
                    wrapper.classList.add('has-overflow');
                    if (eraSemOverflow && track.scrollLeft !== 0) track.scrollLeft = 0;
                } else {
                    wrapper.classList.remove('has-overflow');
                    track.scrollLeft = 0;
                }
            }

            const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
            const showBtns = canScroll && window.innerWidth >= 768 ? 'flex' : 'none';
            if (prevBtn) {
                prevBtn.disabled = track.scrollLeft <= 5;
                prevBtn.style.display = showBtns;
            }
            if (nextBtn) {
                nextBtn.disabled = track.scrollLeft >= maxScroll - 5;
                nextBtn.style.display = showBtns;
            }

            if (dotsContainer) {
                const isMobile = window.innerWidth < 768;
                if (cards.length <= 1 || (!isMobile && !canScroll)) {
                    dotsContainer.style.display = 'none';
                } else {
                    dotsContainer.style.display = 'flex';
                    atualizarDots();
                }
            }
        };

        const criarDots = () => {
            if (!dotsContainer) return;
            dotsContainer.innerHTML = '';
            const cards = getCards();
            if (cards.length <= 1) return;

            cards.forEach((card, index) => {
                const dot = document.createElement('button');
                dot.type = 'button';
                dot.className = dotClass + (index === 0 ? ' active' : '');
                dot.setAttribute('aria-label', `${dotLabelPrefix}${index + 1}`);
                dot.addEventListener('click', () => {
                    const cardCenter = (card.offsetLeft - track.offsetLeft) + (card.offsetWidth / 2);
                    track.scrollTo({ left: cardCenter - (track.clientWidth / 2), behavior: 'smooth' });
                });
                dotsContainer.appendChild(dot);
            });
        };

        if (prevBtn && !prevBtn.dataset.listenerAttached) {
            prevBtn.dataset.listenerAttached = 'true';
            prevBtn.addEventListener('click', () => track.scrollBy({ left: -getScrollStep(), behavior: 'smooth' }));
        }
        if (nextBtn && !nextBtn.dataset.listenerAttached) {
            nextBtn.dataset.listenerAttached = 'true';
            nextBtn.addEventListener('click', () => track.scrollBy({ left: getScrollStep(), behavior: 'smooth' }));
        }

        if (!track.dataset.carouselEventsAttached) {
            track.dataset.carouselEventsAttached = 'true';
            track.addEventListener('scroll', atualizarEstado, { passive: true });

            let isDown = false, startX = 0, scrollLeftStart = 0, hasDragged = false;
            track.addEventListener('mousedown', (e) => {
                if (e.button !== 0 || !wrapper || !wrapper.classList.contains('has-overflow')) return;
                isDown = true;
                hasDragged = false;
                track.classList.add('is-dragging');
                startX = e.pageX - track.offsetLeft;
                scrollLeftStart = track.scrollLeft;
            });
            window.addEventListener('mouseup', () => {
                if (!isDown) return;
                isDown = false;
                track.classList.remove('is-dragging');
                setTimeout(() => { hasDragged = false; }, 60);
            });
            track.addEventListener('mousemove', (e) => {
                if (!isDown) return;
                const walk = ((e.pageX - track.offsetLeft) - startX) * 1.3;
                if (Math.abs(walk) > 6) hasDragged = true;
                track.scrollLeft = scrollLeftStart - walk;
            });
            track.addEventListener('click', (e) => {
                if (hasDragged) {
                    e.preventDefault();
                    e.stopPropagation();
                    hasDragged = false;
                }
            }, true);
            window.addEventListener('resize', atualizarEstado);
        }

        criarDots();
        atualizarEstado();
    }

    window.RNUtils = { escapeHTML, hexToRgba, copyText, sanitizeUrl, createCarousel };
})();
