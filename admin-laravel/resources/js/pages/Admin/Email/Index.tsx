import { AdminLayout } from '@/components/admin/AdminLayout';
import { Button } from '@/components/ui/button';
import { AdminSharedProps } from '@/types';
import { usePage } from '@inertiajs/react';
import { RotateCw } from 'lucide-react';
import * as React from 'react';

interface EmailIndexProps {
    webmailUrl: string;
    themeCssUrl: string;
}

export default function EmailIndex({ webmailUrl, themeCssUrl }: EmailIndexProps) {
    const { auth } = usePage<AdminSharedProps>().props;
    const userEmail = (auth.user?.email ?? '').trim();
    const defaultDomain = userEmail.includes('@') ? userEmail.split('@')[1] : 'redenerds.com.br';

    const frameRef = React.useRef<HTMLIFrameElement | null>(null);
    const themeCssPromiseRef = React.useRef<Promise<string> | null>(null);
    const [showFallback, setShowFallback] = React.useState(false);
    const [frameKey, setFrameKey] = React.useState(0);

    const loadThemeCss = React.useCallback(() => {
        if (!themeCssPromiseRef.current) {
            themeCssPromiseRef.current = fetch(themeCssUrl)
                .then((res) => (res.ok ? res.text() : ''))
                .catch(() => '');
        }
        return themeCssPromiseRef.current;
    }, [themeCssUrl]);

    const isWebmailRendered = React.useCallback((doc: Document | null): boolean => {
        if (!doc || !doc.body) return false;
        const loading = doc.getElementById('rl-loading');
        const loadingVisible =
            loading &&
            doc.defaultView &&
            doc.defaultView.getComputedStyle(loading).display !== 'none';
        if (loadingVisible) return false;
        return Boolean(
            doc.querySelector('.LoginView, #V-MailFolderList, #V-SettingsMenu, #rl-app .b-content'),
        );
    }, []);

    const applyThemeToIframe = React.useCallback(() => {
        const frame = frameRef.current;
        if (!frame) return;
        try {
            const doc = frame.contentDocument;
            if (!doc || !doc.head) return;

            if (!doc.getElementById('admin-snappymail-fonts')) {
                const fontLink = doc.createElement('link');
                fontLink.id = 'admin-snappymail-fonts';
                fontLink.rel = 'stylesheet';
                fontLink.href =
                    'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Poppins:wght@400;500;600&display=swap';
                doc.head.appendChild(fontLink);
            }

            doc.documentElement.setAttribute('data-rn-theme', 'dark');
            doc.documentElement.classList.remove('rl-fullscreen');

            let styleEl = doc.getElementById('admin-snappymail-theme') as HTMLStyleElement | null;
            if (!styleEl) {
                styleEl = doc.createElement('style');
                styleEl.id = 'admin-snappymail-theme';
                doc.head.appendChild(styleEl);
            }
            if (!styleEl.textContent) {
                loadThemeCss().then((css) => {
                    if (css && styleEl && styleEl.isConnected) {
                        styleEl.textContent = css;
                    }
                });
            }

            if (doc.title && /snappymail/i.test(doc.title)) {
                doc.title = doc.title.replace(/snappymail/gi, 'RNMail');
            }
            const loginDesc = doc.querySelector('.LoginView .descWrapper');
            if (loginDesc && loginDesc.textContent?.trim() !== 'RNMail') {
                loginDesc.textContent = 'RNMail';
            }

            // Garante que o formulário de login do SnappyMail nunca envie nick sem @domínio (causa InvalidInputArgument[903])
            const loginForm = doc.querySelector('.LoginView form') as HTMLFormElement | null;
            const emailInput = loginForm?.querySelector('input[name="Email"]') as HTMLInputElement | null;
            if (emailInput) {
                const normalizeEmailValue = (raw: string): string => {
                    const trimmed = raw.trim();
                    if (!trimmed || trimmed.includes('@')) return trimmed;
                    return `${trimmed}@${defaultDomain}`;
                };

                const syncKnockoutValue = (input: HTMLInputElement, value: string) => {
                    if (input.value === value) return;
                    input.value = value;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                };

                if (!emailInput.dataset.rnEmailGuard) {
                    emailInput.dataset.rnEmailGuard = '1';
                    if (userEmail && !emailInput.value.trim()) {
                        syncKnockoutValue(emailInput, userEmail);
                    }
                    emailInput.addEventListener('blur', () => {
                        const normalized = normalizeEmailValue(emailInput.value);
                        if (normalized) {
                            syncKnockoutValue(emailInput, normalized);
                        }
                    });
                }

                if (loginForm && !loginForm.dataset.rnSubmitGuard) {
                    loginForm.dataset.rnSubmitGuard = '1';
                    loginForm.addEventListener(
                        'submit',
                        () => {
                            const normalized = normalizeEmailValue(emailInput.value);
                            if (normalized) {
                                syncKnockoutValue(emailInput, normalized);
                            }
                        },
                        true,
                    );
                }
            }

            if (isWebmailRendered(doc)) {
                setShowFallback(false);
            }
        } catch {
            // Cross-origin or iframe not ready yet.
        }
    }, [defaultDomain, isWebmailRendered, loadThemeCss, userEmail]);

    React.useEffect(() => {
        setShowFallback(false);

        const checkIfAlreadyLoaded = () => {
            try {
                const doc = frameRef.current?.contentDocument ?? null;
                if (doc && doc.readyState === 'complete' && doc.location?.href !== 'about:blank') {
                    applyThemeToIframe();
                }
            } catch {
                // ignore
            }
        };

        checkIfAlreadyLoaded();
        const pollId = window.setInterval(checkIfAlreadyLoaded, 700);
        const stopPollId = window.setTimeout(() => window.clearInterval(pollId), 10000);

        const timer = window.setTimeout(() => {
            try {
                const doc = frameRef.current?.contentDocument ?? null;
                if (!isWebmailRendered(doc)) {
                    setShowFallback(true);
                }
            } catch {
                setShowFallback(true);
            }
        }, 9000);

        return () => {
            window.clearInterval(pollId);
            window.clearTimeout(stopPollId);
            window.clearTimeout(timer);
        };
    }, [applyThemeToIframe, frameKey, isWebmailRendered]);

    const handleReload = () => {
        setShowFallback(false);
        setFrameKey((k) => k + 1);
    };

    const iframeSrc = frameKey === 0 ? webmailUrl : `${webmailUrl}?_=${frameKey}`;

    return (
        <AdminLayout title="E-Mail" activeModule="email" fullBleed>
            <div className="relative h-[calc(100dvh-60px)] w-full overflow-hidden bg-[#111827]">
                <iframe
                    key={frameKey}
                    ref={frameRef}
                    src={iframeSrc}
                    onLoad={applyThemeToIframe}
                    title="Cliente de E-Mail RNMail"
                    loading="eager"
                    className="block h-full w-full border-0 bg-[#090d16]"
                />

                {showFallback && (
                    <div className="absolute inset-0 z-20 flex flex-col items-center justify-center gap-3.5 bg-[#090d16] p-6 text-center text-[#f8fafc]">
                        <p className="text-sm text-[#94a3b8]">
                            O cliente de e-mail demorou para responder.
                        </p>
                        <Button
                            type="button"
                            size="sm"
                            onClick={handleReload}
                            className="rounded-[8px] bg-[#3b82f6] text-white hover:bg-[#2563eb]"
                        >
                            <RotateCw className="h-3.5 w-3.5" />
                            Recarregar E-Mail
                        </Button>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
