import { AdminLayout } from '@/components/admin/AdminLayout';
import { Button } from '@/components/ui/button';
import { RotateCw } from 'lucide-react';
import * as React from 'react';

interface EmailIndexProps {
    webmailUrl: string;
    themeCssUrl: string;
}

export default function EmailIndex({ webmailUrl, themeCssUrl }: EmailIndexProps) {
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

            if (isWebmailRendered(doc)) {
                setShowFallback(false);
            }
        } catch {
            // Cross-origin or iframe not ready yet.
        }
    }, [isWebmailRendered, loadThemeCss]);

    React.useEffect(() => {
        setShowFallback(false);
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

        return () => window.clearTimeout(timer);
    }, [frameKey, isWebmailRendered]);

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
