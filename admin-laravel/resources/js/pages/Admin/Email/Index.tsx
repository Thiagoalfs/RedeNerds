import { AdminLayout } from '@/components/admin/AdminLayout';
import { ComposeModal } from '@/components/admin/email/ComposeModal';
import { ConnectMailboxCard } from '@/components/admin/email/ConnectMailboxCard';
import { SettingsModal } from '@/components/admin/email/SettingsModal';
import {
    ComposeDraft,
    EmailIndexProps,
    MailFolder,
    MailFolderRole,
    MailMessageDetail,
    MailMessageSummary,
    WebmailSettings,
    extractApiError,
    formatBytes,
    formatKilobytes,
    formatMailAddress,
    formatMailAddressShort,
    formatMailDateFull,
    formatMailDateShort,
    getCsrfHeaders,
} from '@/components/admin/email/types';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import DOMPurify from 'dompurify';
import {
    AlertCircle,
    ArrowLeft,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Download,
    FileText,
    Folder,
    Forward,
    HardDrive,
    ImageOff,
    Inbox,
    Loader2,
    Mail,
    MailOpen,
    Menu,
    Paperclip,
    Plus,
    Reply,
    RotateCw,
    Search,
    Send,
    Settings,
    ShieldAlert,
    Star,
    Trash2,
    X,
} from 'lucide-react';
import * as React from 'react';

const FOLDER_ICONS: Record<MailFolderRole, React.ComponentType<{ className?: string }>> = {
    inbox: Inbox,
    sent: Send,
    drafts: FileText,
    trash: Trash2,
    spam: ShieldAlert,
    other: Folder,
};

const EXTERNAL_URL_RE = /^\s*(https?:)?\/\//i;
const CSS_EXTERNAL_URL_RE = /url\(\s*(['"]?)(https?:)?\/\/[^)]+\1\s*\)/gi;

function sanitizeEmailHtml(rawHtml: string, allowExternalImages: boolean): string {
    const clean = DOMPurify.sanitize(rawHtml, {
        WHOLE_DOCUMENT: false,
        FORBID_TAGS: [
            'script',
            'iframe',
            'object',
            'embed',
            'form',
            'input',
            'textarea',
            'button',
            'meta',
            'base',
        ],
        FORBID_ATTR: ['onerror', 'onload', 'onclick', 'onmouseover', 'onfocus', 'srcset'],
    });

    const parser = new DOMParser();
    const doc = parser.parseFromString(clean, 'text/html');

    doc.querySelectorAll('a[href]').forEach((anchor) => {
        anchor.setAttribute('target', '_blank');
        anchor.setAttribute('rel', 'noopener noreferrer');
    });

    let extraStyles = '';
    doc.querySelectorAll('style').forEach((styleEl) => {
        let cssText = styleEl.textContent ?? '';
        if (!allowExternalImages) {
            cssText = cssText.replace(CSS_EXTERNAL_URL_RE, 'none');
        }
        extraStyles += `${cssText}\n`;
        styleEl.remove();
    });

    if (!allowExternalImages) {
        doc.querySelectorAll('img[src], source[src]').forEach((el) => {
            const src = el.getAttribute('src') ?? '';
            if (EXTERNAL_URL_RE.test(src)) {
                el.setAttribute('data-rn-blocked', '1');
                el.removeAttribute('src');
            }
        });

        doc.querySelectorAll('video[poster]').forEach((el) => {
            const poster = el.getAttribute('poster') ?? '';
            if (EXTERNAL_URL_RE.test(poster)) {
                el.removeAttribute('poster');
            }
        });

        doc.querySelectorAll('[background]').forEach((el) => {
            const bg = el.getAttribute('background') ?? '';
            if (EXTERNAL_URL_RE.test(bg)) {
                el.removeAttribute('background');
            }
        });

        doc.querySelectorAll('[style]').forEach((el) => {
            const styleAttr = el.getAttribute('style') ?? '';
            if (CSS_EXTERNAL_URL_RE.test(styleAttr)) {
                el.setAttribute('style', styleAttr.replace(CSS_EXTERNAL_URL_RE, 'none'));
            }
        });
    }

    return `<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8" />
<style>
  :root { color-scheme: dark; }
  * { box-sizing: border-box; }
  html, body {
    margin: 0;
    padding: 0;
    background-color: #0f172a;
    color: #e2e8f0;
    font-family: 'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    font-size: 14px;
    line-height: 1.6;
    word-wrap: break-word;
    overflow-wrap: anywhere;
  }
  body { padding: 20px 24px; }
  a { color: #60a5fa; text-decoration: underline; }
  img { max-width: 100%; height: auto; }
  img[data-rn-blocked="1"] {
    display: inline-block;
    min-width: 20px;
    min-height: 20px;
    border: 1px dashed #334155;
    border-radius: 4px;
    background: #1e293b;
  }
  blockquote {
    margin: 10px 0;
    padding: 8px 14px;
    border-left: 3px solid #3b82f6;
    background: rgba(30, 41, 59, 0.45);
    border-radius: 0 6px 6px 0;
    color: #94a3b8 !important;
  }
  [data-quoted="true"] {
    margin-top: 18px;
    padding-top: 12px;
    border-top: 1px solid #1e293b;
  }
  pre {
    white-space: pre-wrap;
    background: #1e293b;
    border-radius: 6px;
    padding: 12px;
    font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 13px;
  }
  code {
    font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
  }
  table { max-width: 100%; }
</style>
${extraStyles ? `<style>${extraStyles}</style>` : ''}
</head>
<body>${doc.body.innerHTML}</body>
</html>`;
}

const STRUCTURAL_HTML_RE =
    /<\s*(?:div|p|br|table|tbody|tr|td|th|blockquote|ul|ol|li|h[1-6]|section|article|span|a|img|strong|em|b|i|hr)\b/i;

function extractPlainText(msg: MailMessageDetail): string {
    if (msg.text && msg.text.trim()) {
        return msg.text.trim();
    }
    if (msg.html) {
        const clean = DOMPurify.sanitize(msg.html, {
            ALLOWED_TAGS: ['br', 'p', 'div', 'li', 'tr', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'],
        });
        const withBreaks = clean
            .replace(/<\s*br\s*\/?>/gi, '\n')
            .replace(/<\/\s*(?:p|div|li|tr|blockquote|h[1-6])\s*>/gi, '\n');
        const doc = new DOMParser().parseFromString(withBreaks, 'text/html');
        return (doc.body.textContent ?? '').replace(/\n{3,}/g, '\n\n').trim();
    }
    return '';
}

function splitPlainTextQuote(rawText: string): { main: string; quoted: string } {
    const normalized = rawText.replace(/\r\n/g, '\n');
    const lines = normalized.split('\n');

    const quoteStartIdx = lines.findIndex((line, idx) => {
        const trimmed = line.trim();
        if (idx === 0) return false;
        if (/^Em\s+.+escreveu:\s*$/i.test(trimmed)) return true;
        if (/^On\s+.+wrote:\s*$/i.test(trimmed)) return true;
        if (/^-{4,}\s*Mensagem encaminhada\s*-{4,}$/i.test(trimmed)) return true;
        if (/^-{4,}\s*Original Message\s*-{4,}$/i.test(trimmed)) return true;
        if (trimmed.startsWith('>') && lines[idx - 1]?.trim() === '') return true;
        return false;
    });

    if (quoteStartIdx === -1) {
        return { main: normalized, quoted: '' };
    }

    return {
        main: lines.slice(0, quoteStartIdx).join('\n').trimEnd(),
        quoted: lines.slice(quoteStartIdx).join('\n').trim(),
    };
}

function buildReplyDraft(msg: MailMessageDetail): ComposeDraft {
    const replyTarget =
        msg.reply_to && msg.reply_to.length > 0 ? msg.reply_to[0].email : msg.from?.email ?? '';
    const subject = msg.subject?.trim() || '(Sem assunto)';
    const replySubject = /^re:/i.test(subject) ? subject : `Re: ${subject}`;
    const references = [msg.references, msg.message_id].filter(Boolean).join(' ').trim();

    const bodyText = extractPlainText(msg);
    const headerLine = `Em ${formatMailDateFull(msg.date, msg.date_formatted)}, ${formatMailAddress(msg.from)} escreveu:`;

    return {
        mode: 'reply',
        para: replyTarget,
        cc: '',
        cco: '',
        assunto: replySubject,
        corpo: '',
        quoted_header: headerLine,
        quoted_text: bodyText,
        in_reply_to: msg.message_id || undefined,
        references: references || undefined,
    };
}

function buildForwardDraft(msg: MailMessageDetail): ComposeDraft {
    const subject = msg.subject?.trim() || '(Sem assunto)';
    const fwdSubject = /^(fwd|enc):/i.test(subject) ? subject : `Fwd: ${subject}`;
    const bodyText = extractPlainText(msg);
    const toList = (msg.to ?? []).map(formatMailAddress).join(', ');

    const headerBlock = [
        '---------- Mensagem encaminhada ----------',
        `De: ${formatMailAddress(msg.from)}`,
        `Data: ${formatMailDateFull(msg.date, msg.date_formatted)}`,
        `Assunto: ${subject}`,
        toList ? `Para: ${toList}` : null,
    ]
        .filter(Boolean)
        .join('\n');

    return {
        mode: 'forward',
        para: '',
        cc: '',
        cco: '',
        assunto: fwdSubject,
        corpo: '',
        quoted_header: headerBlock,
        quoted_text: bodyText,
    };
}

export default function EmailIndex({
    userEmail,
    connected,
    connectionError,
    folders: initialFolders,
    quota,
    settings: initialSettings,
}: EmailIndexProps) {
    if (!connected) {
        return (
            <AdminLayout title="E-Mail" activeModule="email" fullBleed>
                <ConnectMailboxCard
                    userEmail={userEmail}
                    connectionError={connectionError}
                />
            </AdminLayout>
        );
    }

    return (
        <ConnectedWebmail
            userEmail={userEmail}
            initialFolders={initialFolders}
            quota={quota}
            initialSettings={initialSettings}
        />
    );
}

interface ConnectedWebmailProps {
    userEmail: string;
    initialFolders: MailFolder[];
    quota: EmailIndexProps['quota'];
    initialSettings: WebmailSettings;
}

function ConnectedWebmail({
    userEmail,
    initialFolders,
    quota,
    initialSettings,
}: ConnectedWebmailProps) {
    const [folders, setFolders] = React.useState<MailFolder[]>(initialFolders ?? []);
    const [settings, setSettings] = React.useState<WebmailSettings>(initialSettings);

    const inboxFolderName = React.useMemo(
        () =>
            folders.find((f) => f.role === 'inbox')?.name ??
            folders[0]?.name ??
            'INBOX',
        [folders],
    );

    const trashFolder = React.useMemo(
        () => folders.find((f) => f.role === 'trash') ?? null,
        [folders],
    );

    const [activeFolder, setActiveFolder] = React.useState<string>(inboxFolderName);
    const [flaggedOnly, setFlaggedOnly] = React.useState<boolean>(false);
    const [page, setPage] = React.useState<number>(1);
    const [searchInput, setSearchInput] = React.useState<string>('');
    const [appliedSearch, setAppliedSearch] = React.useState<string>('');

    const [messages, setMessages] = React.useState<MailMessageSummary[]>([]);
    const [total, setTotal] = React.useState<number>(0);
    const [lastPage, setLastPage] = React.useState<number>(1);
    const [listLoading, setListLoading] = React.useState<boolean>(true);
    const [listError, setListError] = React.useState<string | null>(null);

    const [selectedUid, setSelectedUid] = React.useState<number | null>(null);
    const [selectedMessage, setSelectedMessage] = React.useState<MailMessageDetail | null>(null);
    const [checkedUids, setCheckedUids] = React.useState<number[]>([]);
    const [messageLoading, setMessageLoading] = React.useState<boolean>(false);
    const [messageError, setMessageError] = React.useState<string | null>(null);
    const [revealedImageUids, setRevealedImageUids] = React.useState<Set<number>>(
        () => new Set(),
    );

    const [actionBusy, setActionBusy] = React.useState<boolean>(false);
    const [deleteConfirmOpen, setDeleteConfirmOpen] = React.useState<boolean>(false);
    const [composeOpen, setComposeOpen] = React.useState<boolean>(false);
    const [composeDraft, setComposeDraft] = React.useState<ComposeDraft | null>(null);
    const [settingsOpen, setSettingsOpen] = React.useState<boolean>(false);

    const [mobileFoldersOpen, setMobileFoldersOpen] = React.useState<boolean>(false);
    const [mobileView, setMobileView] = React.useState<'list' | 'reader'>('list');

    const [toast, setToast] = React.useState<{
        type: 'success' | 'error';
        message: string;
    } | null>(null);

    const listAbortRef = React.useRef<AbortController | null>(null);
    const messageAbortRef = React.useRef<AbortController | null>(null);

    const showToast = React.useCallback((type: 'success' | 'error', message: string) => {
        setToast({ type, message });
    }, []);

    React.useEffect(() => {
        if (!toast) return;
        const timer = window.setTimeout(() => setToast(null), 4500);
        return () => window.clearTimeout(timer);
    }, [toast]);

    // Debounce search input
    React.useEffect(() => {
        const timer = window.setTimeout(() => {
            if (appliedSearch !== searchInput) {
                setPage(1);
                setAppliedSearch(searchInput);
            }
        }, 350);
        return () => window.clearTimeout(timer);
    }, [searchInput, appliedSearch]);

    const fetchMessages = React.useCallback(
        async (opts?: { refreshFolders?: boolean; targetPage?: number }) => {
            listAbortRef.current?.abort();
            const controller = new AbortController();
            listAbortRef.current = controller;

            const currentPage = opts?.targetPage ?? page;
            setListLoading(true);
            setListError(null);

            try {
                const params = new URLSearchParams({
                    folder: activeFolder,
                    page: String(currentPage),
                    per_page: String(settings.mensagens_por_pagina || 25),
                    busca: appliedSearch,
                    flagged: flaggedOnly ? '1' : '0',
                    refresh_folders: opts?.refreshFolders ? '1' : '0',
                });

                const res = await fetch(`/admin/email/mensagens?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });

                const payload = (await res.json().catch(() => null)) as {
                    ok?: boolean;
                    messages?: MailMessageSummary[];
                    total?: number;
                    page?: number;
                    last_page?: number;
                    folders?: MailFolder[];
                    message?: string;
                } | null;

                if (!res.ok || !payload?.ok) {
                    setListError(
                        extractApiError(payload, 'Não foi possível carregar as mensagens.'),
                    );
                    return;
                }

                setMessages(payload.messages ?? []);
                setTotal(payload.total ?? 0);
                setLastPage(Math.max(1, payload.last_page ?? 1));
                if (payload.folders && Array.isArray(payload.folders)) {
                    setFolders(payload.folders);
                }
            } catch (err) {
                if ((err as { name?: string })?.name === 'AbortError') return;
                setListError('Erro de conexão ao carregar mensagens.');
            } finally {
                if (listAbortRef.current === controller) {
                    setListLoading(false);
                }
            }
        },
        [activeFolder, appliedSearch, flaggedOnly, page, settings.mensagens_por_pagina],
    );

    React.useEffect(() => {
        fetchMessages();
        return () => {
            listAbortRef.current?.abort();
        };
    }, [fetchMessages]);

    const openMessageByUid = React.useCallback(
        async (folder: string, uid: number, markSeenLocally = false) => {
            messageAbortRef.current?.abort();
            const controller = new AbortController();
            messageAbortRef.current = controller;

            setComposeOpen(false);
            setSelectedUid(uid);
            setMobileView('reader');
            setMessageLoading(true);
            setMessageError(null);

            try {
                const params = new URLSearchParams({ folder });
                const res = await fetch(
                    `/admin/email/mensagens/${uid}?${params.toString()}`,
                    {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    },
                );

                const payload = (await res.json().catch(() => null)) as {
                    ok?: boolean;
                    message?: MailMessageDetail;
                } | null;

                if (!res.ok || !payload?.ok || !payload.message) {
                    setMessageError(
                        extractApiError(payload, 'Não foi possível abrir a mensagem.'),
                    );
                    return;
                }

                setSelectedMessage(payload.message);

                if (markSeenLocally) {
                    setMessages((prev) =>
                        prev.map((m) => (m.uid === uid ? { ...m, seen: true } : m)),
                    );
                    setFolders((prev) =>
                        prev.map((f) =>
                            f.name === folder
                                ? { ...f, unread: Math.max(0, f.unread - 1) }
                                : f,
                        ),
                    );
                }
            } catch (err) {
                if ((err as { name?: string })?.name === 'AbortError') return;
                setMessageError('Falha ao carregar o conteúdo do e-mail.');
            } finally {
                if (messageAbortRef.current === controller) {
                    setMessageLoading(false);
                }
            }
        },
        [],
    );

    const openMessage = React.useCallback(
        async (summary: MailMessageSummary) => {
            await openMessageByUid(activeFolder, summary.uid, !summary.seen);
        },
        [activeFolder, openMessageByUid],
    );

    const handleSelectFolder = (folderName: string, isFlagged = false) => {
        setComposeOpen(false);
        setActiveFolder(folderName);
        setFlaggedOnly(isFlagged);
        setPage(1);
        setSelectedUid(null);
        setSelectedMessage(null);
        setMessageError(null);
        setMobileFoldersOpen(false);
        setMobileView('list');
    };

    const toggleFlag = async (
        uid: number,
        flag: 'seen' | 'flagged',
        nextValue: boolean,
    ) => {
        const previousMessages = messages;
        const previousSelected = selectedMessage;

        setMessages((prev) => {
            const updated = prev.map((m) =>
                m.uid === uid ? { ...m, [flag]: nextValue } : m,
            );
            if (flaggedOnly && flag === 'flagged' && !nextValue) {
                return updated.filter((m) => m.uid !== uid);
            }
            return updated;
        });

        if (selectedMessage && selectedMessage.uid === uid) {
            setSelectedMessage({ ...selectedMessage, [flag]: nextValue });
        }

        if (flag === 'seen') {
            setFolders((prev) =>
                prev.map((f) =>
                    f.name === activeFolder
                        ? {
                              ...f,
                              unread: Math.max(0, f.unread + (nextValue ? -1 : 1)),
                          }
                        : f,
                ),
            );
        }

        try {
            const res = await fetch(`/admin/email/mensagens/${uid}/flag`, {
                method: 'POST',
                headers: {
                    ...getCsrfHeaders(),
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    folder: activeFolder,
                    flag,
                    value: nextValue,
                }),
            });

            const payload = await res.json().catch(() => null);
            if (!res.ok || payload?.ok === false) {
                throw new Error(extractApiError(payload, 'Erro ao atualizar marcador.'));
            }
        } catch (err) {
            setMessages(previousMessages);
            setSelectedMessage(previousSelected);
            showToast(
                'error',
                err instanceof Error ? err.message : 'Erro ao atualizar marcador.',
            );
        }
    };

    const activeFolderObj = React.useMemo(
        () => folders.find((f) => f.name === activeFolder) ?? null,
        [folders, activeFolder],
    );
    const isInTrash = activeFolderObj?.role === 'trash';

    const handleMoveToTrashOrDelete = async (forcePermanent = false) => {
        if (!selectedMessage || actionBusy) return;

        const shouldMoveToTrash = !forcePermanent && !isInTrash && Boolean(trashFolder);
        if (!shouldMoveToTrash && !forcePermanent) {
            setDeleteConfirmOpen(true);
            return;
        }

        setActionBusy(true);
        const uid = selectedMessage.uid;

        try {
            const endpoint = shouldMoveToTrash
                ? `/admin/email/mensagens/${uid}/mover`
                : `/admin/email/mensagens/${uid}/excluir`;
            const body = shouldMoveToTrash
                ? { folder: activeFolder, target_folder: trashFolder!.name }
                : { folder: activeFolder };

            const res = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    ...getCsrfHeaders(),
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(body),
            });

            const payload = await res.json().catch(() => null);
            if (!res.ok || payload?.ok === false) {
                showToast(
                    'error',
                    extractApiError(payload, 'Não foi possível remover a mensagem.'),
                );
                return;
            }

            setDeleteConfirmOpen(false);
            setSelectedUid(null);
            setSelectedMessage(null);
            setMobileView('list');
            showToast(
                'success',
                shouldMoveToTrash
                    ? 'Mensagem movida para a lixeira.'
                    : 'Mensagem excluída permanentemente.',
            );
            fetchMessages({ refreshFolders: true });
        } catch {
            showToast('error', 'Falha de comunicação ao remover a mensagem.');
        } finally {
            setActionBusy(false);
        }
    };

    const openComposeNew = () => {
        setComposeDraft({
            mode: 'new',
            para: '',
            cc: '',
            cco: '',
            assunto: '',
            corpo: '',
        });
        setComposeOpen(true);
        setMobileView('reader');
    };

    const openComposeReply = () => {
        if (!selectedMessage) return;
        setComposeDraft(buildReplyDraft(selectedMessage));
        setComposeOpen(true);
        setMobileView('reader');
    };

    const openComposeForward = () => {
        if (!selectedMessage) return;
        setComposeDraft(buildForwardDraft(selectedMessage));
        setComposeOpen(true);
        setMobileView('reader');
    };

    // Reset selection when list context changes
    React.useEffect(() => {
        setCheckedUids([]);
    }, [activeFolder, flaggedOnly, page, appliedSearch]);

    // Prune checked UIDs that are no longer on the current page
    React.useEffect(() => {
        setCheckedUids((prev) => {
            if (prev.length === 0) return prev;
            const visibleSet = new Set(messages.map((m) => m.uid));
            const next = prev.filter((uid) => visibleSet.has(uid));
            return next.length === prev.length ? prev : next;
        });
    }, [messages]);

    const visibleUids = React.useMemo(() => messages.map((m) => m.uid), [messages]);
    const checkedSet = React.useMemo(() => new Set(checkedUids), [checkedUids]);
    const allVisibleChecked =
        visibleUids.length > 0 && visibleUids.every((uid) => checkedSet.has(uid));
    const someVisibleChecked =
        !allVisibleChecked && visibleUids.some((uid) => checkedSet.has(uid));

    const toggleCheckUid = (uid: number) => {
        setCheckedUids((prev) =>
            prev.includes(uid) ? prev.filter((id) => id !== uid) : [...prev, uid],
        );
    };

    const toggleSelectAllVisible = () => {
        if (allVisibleChecked) {
            setCheckedUids([]);
        } else {
            setCheckedUids(visibleUids);
        }
    };

    const checkedMessages = React.useMemo(
        () => messages.filter((m) => checkedSet.has(m.uid)),
        [messages, checkedSet],
    );
    const allCheckedFlagged =
        checkedMessages.length > 0 && checkedMessages.every((m) => m.flagged);

    const handleBulkReply = async () => {
        if (checkedUids.length !== 1 || actionBusy) return;
        const targetUid = checkedUids[0];

        if (selectedMessage && selectedMessage.uid === targetUid) {
            setComposeDraft(buildReplyDraft(selectedMessage));
            setComposeOpen(true);
            setMobileView('reader');
            return;
        }

        setActionBusy(true);
        try {
            const params = new URLSearchParams({ folder: activeFolder });
            const res = await fetch(
                `/admin/email/mensagens/${targetUid}?${params.toString()}`,
                { headers: { Accept: 'application/json' } },
            );
            const payload = await res.json().catch(() => null);
            if (!res.ok || payload?.ok === false) {
                showToast(
                    'error',
                    extractApiError(payload, 'Não foi possível carregar o e-mail para resposta.'),
                );
                return;
            }
            const detail = (payload?.message ?? payload) as MailMessageDetail;
            setComposeDraft(buildReplyDraft(detail));
            setComposeOpen(true);
            setMobileView('reader');
        } catch {
            showToast('error', 'Falha de comunicação ao carregar a mensagem.');
        } finally {
            setActionBusy(false);
        }
    };

    const handleBulkFavorite = async () => {
        if (checkedUids.length === 0 || actionBusy) return;
        const targetValue = !allCheckedFlagged;
        setActionBusy(true);

        try {
            const results = await Promise.all(
                checkedUids.map(async (uid) => {
                    const res = await fetch(`/admin/email/mensagens/${uid}/flag`, {
                        method: 'POST',
                        headers: {
                            ...getCsrfHeaders(),
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            folder: activeFolder,
                            flag: 'flagged',
                            value: targetValue,
                        }),
                    });
                    const payload = await res.json().catch(() => null);
                    return { uid, ok: res.ok && payload?.ok !== false };
                }),
            );

            const succeeded = new Set(results.filter((r) => r.ok).map((r) => r.uid));
            if (succeeded.size === 0) {
                showToast('error', 'Não foi possível atualizar os favoritos.');
                return;
            }

            setMessages((prev) =>
                prev.map((m) => (succeeded.has(m.uid) ? { ...m, flagged: targetValue } : m)),
            );
            setSelectedMessage((prev) =>
                prev && succeeded.has(prev.uid) ? { ...prev, flagged: targetValue } : prev,
            );
            showToast(
                'success',
                targetValue
                    ? `${succeeded.size} ${succeeded.size === 1 ? 'mensagem favoritada' : 'mensagens favoritadas'}.`
                    : `${succeeded.size} ${succeeded.size === 1 ? 'mensagem removida dos favoritos' : 'mensagens removidas dos favoritos'}.`,
            );
            if (flaggedOnly) {
                setCheckedUids([]);
                fetchMessages();
            }
        } catch {
            showToast('error', 'Falha de comunicação ao atualizar favoritos.');
        } finally {
            setActionBusy(false);
        }
    };

    const handleBulkDelete = async () => {
        if (checkedUids.length === 0 || actionBusy) return;
        const shouldMoveToTrash = !isInTrash && Boolean(trashFolder);
        if (!shouldMoveToTrash) {
            const ok = window.confirm(
                `Excluir permanentemente ${checkedUids.length} ${checkedUids.length === 1 ? 'mensagem selecionada' : 'mensagens selecionadas'}? Esta ação não pode ser desfeita.`,
            );
            if (!ok) return;
        }

        setActionBusy(true);
        const uidsToRemove = [...checkedUids];

        try {
            const results = await Promise.all(
                uidsToRemove.map(async (uid) => {
                    const endpoint = shouldMoveToTrash
                        ? `/admin/email/mensagens/${uid}/mover`
                        : `/admin/email/mensagens/${uid}/excluir`;
                    const body = shouldMoveToTrash
                        ? { folder: activeFolder, target_folder: trashFolder!.name }
                        : { folder: activeFolder };

                    const res = await fetch(endpoint, {
                        method: 'POST',
                        headers: {
                            ...getCsrfHeaders(),
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify(body),
                    });
                    const payload = await res.json().catch(() => null);
                    return { uid, ok: res.ok && payload?.ok !== false };
                }),
            );

            const succeeded = new Set(results.filter((r) => r.ok).map((r) => r.uid));
            if (succeeded.size === 0) {
                showToast('error', 'Não foi possível remover as mensagens selecionadas.');
                return;
            }

            if (selectedUid !== null && succeeded.has(selectedUid)) {
                setSelectedUid(null);
                setSelectedMessage(null);
                setMobileView('list');
            }
            setCheckedUids([]);
            showToast(
                'success',
                shouldMoveToTrash
                    ? `${succeeded.size} ${succeeded.size === 1 ? 'mensagem movida' : 'mensagens movidas'} para a lixeira.`
                    : `${succeeded.size} ${succeeded.size === 1 ? 'mensagem excluída' : 'mensagens excluídas'} permanentemente.`,
            );
            fetchMessages({ refreshFolders: true });
        } catch {
            showToast('error', 'Falha de comunicação ao remover mensagens.');
        } finally {
            setActionBusy(false);
        }
    };

    const handleSearchSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        setPage(1);
        setAppliedSearch(searchInput);
    };

    const allowExternalImages = React.useMemo(() => {
        if (!selectedMessage) return settings.carregar_imagens_externas;
        return (
            settings.carregar_imagens_externas ||
            revealedImageUids.has(selectedMessage.uid)
        );
    }, [selectedMessage, settings.carregar_imagens_externas, revealedImageUids]);

    const sanitizedSrcDoc = React.useMemo(() => {
        if (!selectedMessage?.html) return null;
        if (!STRUCTURAL_HTML_RE.test(selectedMessage.html)) return null;
        return sanitizeEmailHtml(selectedMessage.html, allowExternalImages);
    }, [selectedMessage?.html, allowExternalImages]);

    const activeFolderLabel = flaggedOnly
        ? 'Favoritos'
        : activeFolderObj?.label ?? activeFolder;

    const quotaPercent = quota ? Math.min(100, Math.max(0, quota.percent)) : 0;
    const isCompact = settings.densidade === 'compact';

    const renderSidebarContent = () => (
        <div className="flex h-full flex-col bg-[#090d16]">
            <div className="p-3">
                <Button
                    type="button"
                    onClick={() => {
                        setMobileFoldersOpen(false);
                        openComposeNew();
                    }}
                    className="h-9 w-full rounded-[8px] bg-[#3b82f6] text-xs font-semibold text-white hover:bg-[#2563eb]"
                >
                    <Plus className="h-4 w-4" />
                    Novo E-mail
                </Button>
            </div>

            <nav className="min-h-0 flex-1 space-y-0.5 overflow-y-auto px-2.5 pb-3">
                {folders.map((folder) => {
                    const Icon = FOLDER_ICONS[folder.role] ?? Folder;
                    const isSelected = !flaggedOnly && activeFolder === folder.name;
                    return (
                        <React.Fragment key={folder.name}>
                            <button
                                type="button"
                                onClick={() => handleSelectFolder(folder.name, false)}
                                className={cn(
                                    'flex w-full items-center justify-between gap-2 rounded-[7px] px-2.5 py-2 text-left text-xs font-medium transition-colors',
                                    isSelected
                                        ? 'bg-white/[0.08] font-semibold text-white'
                                        : 'text-[#94a3b8] hover:bg-white/[0.05] hover:text-[#f8fafc]',
                                )}
                            >
                                <span className="flex min-w-0 items-center gap-2.5">
                                    <Icon
                                        className={cn(
                                            'h-4 w-4 shrink-0',
                                            isSelected ? 'text-[#3b82f6]' : 'opacity-75',
                                        )}
                                    />
                                    <span className="truncate">{folder.label}</span>
                                </span>
                                {folder.unread > 0 && (
                                    <span className="shrink-0 rounded-full bg-[#3b82f6]/20 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-[#60a5fa]">
                                        {folder.unread}
                                    </span>
                                )}
                            </button>

                            {folder.role === 'inbox' && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        handleSelectFolder(inboxFolderName, true)
                                    }
                                    className={cn(
                                        'flex w-full items-center justify-between gap-2 rounded-[7px] px-2.5 py-2 text-left text-xs font-medium transition-colors',
                                        flaggedOnly
                                            ? 'bg-white/[0.08] font-semibold text-white'
                                            : 'text-[#94a3b8] hover:bg-white/[0.05] hover:text-[#f8fafc]',
                                    )}
                                >
                                    <span className="flex min-w-0 items-center gap-2.5">
                                        <Star
                                            className={cn(
                                                'h-4 w-4 shrink-0',
                                                flaggedOnly
                                                    ? 'fill-amber-400 text-amber-400'
                                                    : 'opacity-75',
                                            )}
                                        />
                                        <span className="truncate">Favoritos</span>
                                    </span>
                                </button>
                            )}
                        </React.Fragment>
                    );
                })}
                {!folders.some((f) => f.role === 'inbox') && (
                    <button
                        type="button"
                        onClick={() => handleSelectFolder(inboxFolderName, true)}
                        className={cn(
                            'flex w-full items-center justify-between gap-2 rounded-[7px] px-2.5 py-2 text-left text-xs font-medium transition-colors',
                            flaggedOnly
                                ? 'bg-white/[0.08] font-semibold text-white'
                                : 'text-[#94a3b8] hover:bg-white/[0.05] hover:text-[#f8fafc]',
                        )}
                    >
                        <span className="flex min-w-0 items-center gap-2.5">
                            <Star
                                className={cn(
                                    'h-4 w-4 shrink-0',
                                    flaggedOnly
                                        ? 'fill-amber-400 text-amber-400'
                                        : 'opacity-75',
                                )}
                            />
                            <span className="truncate">Favoritos</span>
                        </span>
                    </button>
                )}
            </nav>

            <div className="mt-auto space-y-2.5 border-t border-[#1e293b] p-3">
                {quota && (
                    <div className="space-y-1.5">
                        <div className="flex items-center justify-between text-[11px] text-[#94a3b8]">
                            <span className="inline-flex items-center gap-1">
                                <HardDrive className="h-3 w-3 text-[#3b82f6]" />
                                Cota
                            </span>
                            <span className="font-mono text-[10px]">
                                {formatKilobytes(quota.used_kb)} /{' '}
                                {formatKilobytes(quota.limit_kb)}
                            </span>
                        </div>
                        <div className="h-1.5 w-full overflow-hidden rounded-full bg-[#1e293b]">
                            <div
                                className={cn(
                                    'h-full rounded-full transition-all',
                                    quotaPercent >= 90
                                        ? 'bg-[#ef4444]'
                                        : quotaPercent >= 75
                                          ? 'bg-amber-500'
                                          : 'bg-[#3b82f6]',
                                )}
                                style={{ width: `${quotaPercent}%` }}
                            />
                        </div>
                    </div>
                )}

                <button
                    type="button"
                    onClick={() => {
                        setMobileFoldersOpen(false);
                        setSettingsOpen(true);
                    }}
                    className="flex w-full items-center gap-2.5 rounded-[7px] px-2.5 py-2 text-xs font-medium text-[#94a3b8] transition-colors hover:bg-white/[0.05] hover:text-[#f8fafc]"
                >
                    <Settings className="h-4 w-4 shrink-0 opacity-80" />
                    <span>Configurações</span>
                </button>
            </div>
        </div>
    );

    return (
        <AdminLayout
            title="E-Mail"
            subtitle={userEmail}
            activeModule="email"
            fullBleed
            actions={
                <div className="flex items-center gap-2 lg:hidden">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setMobileFoldersOpen(true)}
                        className="h-8 rounded-[8px] border-[#1e293b] bg-[#111827] text-xs text-[#f8fafc] hover:bg-[#1e293b]"
                    >
                        <Menu className="h-3.5 w-3.5" />
                        {activeFolderLabel}
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        onClick={openComposeNew}
                        className="h-8 rounded-[8px] bg-[#3b82f6] text-xs text-white hover:bg-[#2563eb]"
                    >
                        <Plus className="h-3.5 w-3.5" />
                        Novo
                    </Button>
                </div>
            }
        >
            <div className="relative flex h-[calc(100dvh-60px)] w-full overflow-hidden bg-[#090d16]">
                {/* Mobile / Tablet Folder Drawer */}
                {mobileFoldersOpen && (
                    <div className="fixed inset-0 z-50 flex lg:hidden">
                        <div
                            className="fixed inset-0 bg-black/70"
                            onClick={() => setMobileFoldersOpen(false)}
                            aria-hidden="true"
                        />
                        <aside className="relative z-10 h-full w-64 border-r border-[#1e293b] bg-[#090d16]">
                            <div className="flex items-center justify-between border-b border-[#1e293b] px-3.5 py-3">
                                <span className="text-xs font-semibold text-[#f8fafc]">
                                    Pastas do E-mail
                                </span>
                                <button
                                    type="button"
                                    onClick={() => setMobileFoldersOpen(false)}
                                    aria-label="Fechar pastas"
                                    className="rounded p-1 text-[#94a3b8] hover:text-[#f8fafc]"
                                >
                                    <X className="h-4 w-4" />
                                </button>
                            </div>
                            <div className="h-[calc(100%-45px)]">{renderSidebarContent()}</div>
                        </aside>
                    </div>
                )}

                {/* Column 1: Folder Sidebar (Desktop >= lg) */}
                <aside className="hidden w-[220px] shrink-0 border-r border-[#1e293b] lg:block">
                    {renderSidebarContent()}
                </aside>

                {/* Column 2: Message List */}
                <section
                    className={cn(
                        'flex min-h-0 w-full shrink-0 flex-col border-r border-[#1e293b] bg-[#090d16] md:w-[340px] xl:w-[375px]',
                        mobileView === 'reader' && 'hidden md:flex',
                    )}
                >
                    {/* Search & Refresh Bar */}
                    <div
                        className={cn(
                            'flex shrink-0 items-center gap-2.5 border-b border-[#1e293b] border-l-2 border-l-transparent py-2.5',
                            isCompact ? 'px-3' : 'px-3.5',
                        )}
                    >
                        <Checkbox
                            checked={
                                allVisibleChecked
                                    ? true
                                    : someVisibleChecked
                                      ? 'indeterminate'
                                      : false
                            }
                            onCheckedChange={() => toggleSelectAllVisible()}
                            disabled={messages.length === 0 || actionBusy}
                            aria-label="Selecionar todos os e-mails desta página"
                            title="Selecionar todos os e-mails desta página"
                            className="size-4 shrink-0 rounded-[4px] border-[#334155] bg-[#0f172a] data-[state=checked]:border-[#3b82f6] data-[state=checked]:bg-[#3b82f6] data-[state=checked]:text-white data-[state=indeterminate]:border-[#3b82f6] data-[state=indeterminate]:bg-[#3b82f6]/40"
                        />
                        <form onSubmit={handleSearchSubmit} className="relative flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-[#64748b]" />
                            <Input
                                type="text"
                                value={searchInput}
                                onChange={(e) => setSearchInput(e.target.value)}
                                placeholder={`Buscar em ${activeFolderLabel}...`}
                                className="h-8 rounded-[7px] border-[#1e293b] bg-[#111827] pr-7 pl-8 text-xs text-[#f8fafc] placeholder:text-[#64748b]"
                            />
                            {searchInput && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSearchInput('');
                                        setAppliedSearch('');
                                        setPage(1);
                                    }}
                                    aria-label="Limpar busca"
                                    className="absolute top-1/2 right-2 -translate-y-1/2 text-[#94a3b8] hover:text-[#f8fafc]"
                                >
                                    <X className="h-3.5 w-3.5" />
                                </button>
                            )}
                        </form>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            onClick={() => fetchMessages({ refreshFolders: true })}
                            disabled={listLoading}
                            title="Atualizar mensagens"
                            aria-label="Atualizar mensagens"
                            className="h-8 w-8 shrink-0 rounded-[7px] border-[#1e293b] bg-[#111827] text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                        >
                            <RotateCw
                                className={cn('h-3.5 w-3.5', listLoading && 'animate-spin')}
                            />
                        </Button>
                    </div>

                    {/* Bulk Actions Toolbar */}
                    <div
                        className={cn(
                            'flex shrink-0 items-center justify-between gap-2 border-b border-[#1e293b] border-l-2 border-l-transparent bg-[#0b1120] py-1.5',
                            isCompact ? 'px-3' : 'px-3.5',
                        )}
                    >
                        <div className="flex items-center gap-1">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                disabled={checkedUids.length !== 1 || actionBusy}
                                onClick={handleBulkReply}
                                title={
                                    checkedUids.length > 1
                                        ? 'Selecione apenas 1 e-mail para responder'
                                        : 'Responder e-mail selecionado'
                                }
                                className="h-7 gap-1 rounded-[6px] px-2 text-[11px] text-[#cbd5e1] hover:bg-[#1e293b] hover:text-[#f8fafc] disabled:opacity-40"
                            >
                                <Reply className="h-3.5 w-3.5" />
                                <span className="hidden xl:inline">Responder</span>
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                disabled={checkedUids.length === 0 || actionBusy}
                                onClick={handleBulkFavorite}
                                title={
                                    allCheckedFlagged
                                        ? 'Remover dos favoritos'
                                        : 'Marcar como favorito'
                                }
                                className="h-7 gap-1 rounded-[6px] px-2 text-[11px] text-[#cbd5e1] hover:bg-[#1e293b] hover:text-amber-400 disabled:opacity-40"
                            >
                                <Star
                                    className={cn(
                                        'h-3.5 w-3.5',
                                        allCheckedFlagged && 'fill-amber-400 text-amber-400',
                                    )}
                                />
                                <span className="hidden xl:inline">Favoritar</span>
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                disabled={checkedUids.length === 0 || actionBusy}
                                onClick={handleBulkDelete}
                                title={
                                    isInTrash
                                        ? 'Excluir permanentemente'
                                        : 'Mover selecionados para a lixeira'
                                }
                                className="h-7 gap-1 rounded-[6px] px-2 text-[11px] text-[#fca5a5] hover:bg-[#ef4444]/15 hover:text-[#f87171] disabled:opacity-40"
                            >
                                <Trash2 className="h-3.5 w-3.5" />
                                <span className="hidden xl:inline">Excluir</span>
                            </Button>
                        </div>

                        {checkedUids.length > 0 && (
                            <span className="text-[11px] font-medium text-[#94a3b8]">
                                {checkedUids.length}{' '}
                                {checkedUids.length === 1 ? 'selecionado' : 'selecionados'}
                            </span>
                        )}
                    </div>

                    {/* Message List Body */}
                    <div className="min-h-0 flex-1 overflow-y-auto divide-y divide-[#1e293b]/70">
                        {listLoading && messages.length === 0 ? (
                            <div className="space-y-1 p-3">
                                {Array.from({ length: 7 }).map((_, idx) => (
                                    <div
                                        key={idx}
                                        className="animate-pulse space-y-2 rounded-[8px] border border-[#1e293b]/50 bg-[#111827]/60 p-3"
                                    >
                                        <div className="flex items-center justify-between">
                                            <div className="h-3 w-28 rounded bg-[#1e293b]" />
                                            <div className="h-2.5 w-10 rounded bg-[#1e293b]" />
                                        </div>
                                        <div className="h-3 w-4/5 rounded bg-[#1e293b]" />
                                    </div>
                                ))}
                            </div>
                        ) : listError ? (
                            <div className="flex h-full flex-col items-center justify-center gap-3 p-6 text-center">
                                <AlertCircle className="h-7 w-7 text-[#ef4444]" />
                                <p className="text-xs text-[#94a3b8]">{listError}</p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => fetchMessages()}
                                    className="rounded-[8px] border-[#1e293b] bg-[#111827] text-xs text-[#f8fafc]"
                                >
                                    Tentar novamente
                                </Button>
                            </div>
                        ) : messages.length === 0 ? (
                            <div className="flex h-full flex-col items-center justify-center gap-2 p-6 text-center">
                                <Inbox className="h-8 w-8 text-[#334155]" />
                                <p className="text-xs font-medium text-[#94a3b8]">
                                    Nenhuma mensagem encontrada
                                </p>
                                <p className="text-[11px] text-[#64748b]">
                                    {appliedSearch
                                        ? 'Tente ajustar os termos da busca.'
                                        : 'Esta pasta está vazia no momento.'}
                                </p>
                            </div>
                        ) : (
                            messages.map((msg) => {
                                const isSelected = selectedUid === msg.uid;
                                const isChecked = checkedSet.has(msg.uid);
                                const isUnread = !msg.seen;
                                return (
                                    <div
                                        key={msg.uid}
                                        onClick={() => openMessage(msg)}
                                        role="button"
                                        tabIndex={0}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter' || e.key === ' ') {
                                                e.preventDefault();
                                                openMessage(msg);
                                            }
                                        }}
                                        className={cn(
                                            'group flex cursor-pointer items-start gap-2.5 border-l-2 transition-colors outline-none',
                                            isCompact ? 'px-3 py-2' : 'px-3.5 py-3',
                                            isSelected
                                                ? 'border-l-[#3b82f6] bg-[#1e293b]/70'
                                                : isChecked
                                                  ? 'border-l-[#3b82f6]/60 bg-[#1e293b]/35'
                                                  : 'border-l-transparent hover:bg-[#111827]',
                                        )}
                                    >
                                        <div
                                            className="flex shrink-0 items-center pt-0.5"
                                            onClick={(e) => e.stopPropagation()}
                                            onKeyDown={(e) => e.stopPropagation()}
                                        >
                                            <Checkbox
                                                checked={isChecked}
                                                onCheckedChange={() => toggleCheckUid(msg.uid)}
                                                aria-label={`Selecionar e-mail ${msg.subject?.trim() || '(Sem assunto)'}`}
                                                className="size-4 rounded-[4px] border-[#334155] bg-[#0f172a] data-[state=checked]:border-[#3b82f6] data-[state=checked]:bg-[#3b82f6] data-[state=checked]:text-white"
                                            />
                                        </div>

                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex min-w-0 flex-1 items-center gap-1.5">
                                                    {isUnread && (
                                                        <span
                                                            className="h-2 w-2 shrink-0 rounded-full bg-[#3b82f6]"
                                                            aria-hidden="true"
                                                        />
                                                    )}
                                                    <span
                                                        className={cn(
                                                            'max-w-[42%] shrink-0 truncate text-xs',
                                                            isUnread
                                                                ? 'font-semibold text-[#f8fafc]'
                                                                : 'font-medium text-[#cbd5e1]',
                                                        )}
                                                    >
                                                        {formatMailAddressShort(msg.from)}
                                                    </span>
                                                    <span
                                                        className="shrink-0 text-[11px] text-[#475569]"
                                                        aria-hidden="true"
                                                    >
                                                        —
                                                    </span>
                                                    <span
                                                        className={cn(
                                                            'min-w-0 flex-1 truncate text-xs',
                                                            isUnread
                                                                ? 'font-semibold text-[#e2e8f0]'
                                                                : 'text-[#94a3b8]',
                                                        )}
                                                    >
                                                        {msg.subject?.trim() || '(Sem assunto)'}
                                                    </span>
                                                </div>
                                                <div className="flex shrink-0 items-center gap-1.5 text-[11px] text-[#64748b]">
                                                    {msg.flagged && (
                                                        <Star
                                                            className="h-3 w-3 fill-amber-400 text-amber-400"
                                                            aria-label="Favorito"
                                                        />
                                                    )}
                                                    {msg.has_attachments && (
                                                        <Paperclip className="h-3 w-3 text-[#94a3b8]" />
                                                    )}
                                                    <span>
                                                        {formatMailDateShort(
                                                            msg.date,
                                                            msg.date_formatted,
                                                        )}
                                                    </span>
                                                </div>
                                            </div>

                                            {!isCompact && msg.snippet && (
                                                <p className="mt-0.5 truncate text-[11px] text-[#64748b]">
                                                    {msg.snippet}
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>

                    {/* Pagination Footer */}
                    <div className="flex shrink-0 items-center justify-between border-t border-[#1e293b] bg-[#090d16] px-3 py-2 text-[11px] text-[#94a3b8]">
                        <span>
                            {total > 0
                                ? `Pág. ${page} de ${lastPage} · ${total} msg`
                                : '0 mensagens'}
                        </span>
                        <div className="flex items-center gap-1">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={page <= 1 || listLoading}
                                onClick={() => setPage((p) => Math.max(1, p - 1))}
                                className="h-7 rounded-[6px] border-[#1e293b] bg-[#111827] px-2 text-[11px] text-[#cbd5e1] hover:bg-[#1e293b]"
                            >
                                <ChevronLeft className="h-3.5 w-3.5" />
                                Anterior
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={page >= lastPage || listLoading}
                                onClick={() => setPage((p) => Math.min(lastPage, p + 1))}
                                className="h-7 rounded-[6px] border-[#1e293b] bg-[#111827] px-2 text-[11px] text-[#cbd5e1] hover:bg-[#1e293b]"
                            >
                                Próxima
                                <ChevronRight className="h-3.5 w-3.5" />
                            </Button>
                        </div>
                    </div>
                </section>

                {/* Column 3: Message Reader or Inline Compose */}
                <section
                    className={cn(
                        'flex min-h-0 min-w-0 flex-1 flex-col bg-[#0f172a]',
                        mobileView === 'list' && 'hidden md:flex',
                    )}
                >
                    {composeOpen ? (
                        <ComposeModal
                            open={composeOpen}
                            onOpenChange={(next) => {
                                setComposeOpen(next);
                                if (!next && !selectedUid) {
                                    setMobileView('list');
                                }
                            }}
                            draft={composeDraft}
                            userEmail={userEmail}
                            settings={settings}
                            onSent={({ message, sent_folder, sent_uid }) => {
                                showToast('success', message || 'E-mail enviado com sucesso.');
                                const targetSentFolder =
                                    sent_folder ||
                                    folders.find((f) => f.role === 'sent')?.name ||
                                    null;

                                if (targetSentFolder && sent_uid) {
                                    const sameFolder =
                                        activeFolder === targetSentFolder && !flaggedOnly && page === 1;
                                    setActiveFolder(targetSentFolder);
                                    setFlaggedOnly(false);
                                    setPage(1);
                                    openMessageByUid(targetSentFolder, sent_uid, false);
                                    if (sameFolder) {
                                        fetchMessages({ refreshFolders: true, targetPage: 1 });
                                    }
                                } else {
                                    fetchMessages({ refreshFolders: true });
                                }
                            }}
                        />
                    ) : !selectedUid ? (
                        <div className="flex h-full flex-col items-center justify-center gap-2.5 p-6 text-center">
                            <div className="flex h-12 w-12 items-center justify-center rounded-full border border-[#1e293b] bg-[#111827] text-[#64748b]">
                                <MailOpen className="h-6 w-6" />
                            </div>
                            <p className="text-sm font-medium text-[#cbd5e1]">
                                Selecione uma mensagem para ler
                            </p>
                            <p className="max-w-xs text-xs text-[#64748b]">
                                Escolha um e-mail na lista ao lado ou clique em Novo E-mail para
                                iniciar uma conversa.
                            </p>
                        </div>
                    ) : messageLoading ? (
                        <div className="flex h-full flex-col items-center justify-center gap-2.5 p-6 text-center text-xs text-[#94a3b8]">
                            <Loader2 className="h-6 w-6 animate-spin text-[#3b82f6]" />
                            <span>Carregando mensagem...</span>
                        </div>
                    ) : messageError || !selectedMessage ? (
                        <div className="flex h-full flex-col items-center justify-center gap-3 p-6 text-center">
                            <AlertCircle className="h-7 w-7 text-[#ef4444]" />
                            <p className="text-xs text-[#94a3b8]">
                                {messageError || 'Mensagem não encontrada.'}
                            </p>
                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setMobileView('list')}
                                    className="rounded-[8px] border-[#1e293b] bg-[#111827] text-xs text-[#f8fafc] md:hidden"
                                >
                                    <ArrowLeft className="h-3.5 w-3.5" />
                                    Voltar
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        const match = messages.find((m) => m.uid === selectedUid);
                                        if (match) openMessage(match);
                                    }}
                                    className="rounded-[8px] border-[#1e293b] bg-[#111827] text-xs text-[#f8fafc]"
                                >
                                    Tentar novamente
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <>
                            {/* Reader Header & Actions Toolbar */}
                            <div className="shrink-0 space-y-3 border-b border-[#1e293b] bg-[#111827]/90 px-4 py-3.5 sm:px-6">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2 md:hidden">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setMobileView('list')}
                                            className="h-8 rounded-[7px] border-[#1e293b] bg-[#090d16] text-xs text-[#f8fafc]"
                                        >
                                            <ArrowLeft className="h-3.5 w-3.5" />
                                            Lista
                                        </Button>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={openComposeReply}
                                            className="h-8 rounded-[7px] border-[#1e293b] bg-[#090d16] text-xs text-[#f8fafc] hover:bg-[#1e293b]"
                                        >
                                            <Reply className="h-3.5 w-3.5" />
                                            Responder
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={openComposeForward}
                                            className="h-8 rounded-[7px] border-[#1e293b] bg-[#090d16] text-xs text-[#f8fafc] hover:bg-[#1e293b]"
                                        >
                                            <Forward className="h-3.5 w-3.5" />
                                            Encaminhar
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                toggleFlag(
                                                    selectedMessage.uid,
                                                    'seen',
                                                    !selectedMessage.seen,
                                                )
                                            }
                                            className="h-8 rounded-[7px] border-[#1e293b] bg-[#090d16] text-xs text-[#cbd5e1] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                                        >
                                            <Mail className="h-3.5 w-3.5" />
                                            {selectedMessage.seen
                                                ? 'Marcar não lida'
                                                : 'Marcar lida'}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                toggleFlag(
                                                    selectedMessage.uid,
                                                    'flagged',
                                                    !selectedMessage.flagged,
                                                )
                                            }
                                            className="h-8 rounded-[7px] border-[#1e293b] bg-[#090d16] text-xs text-[#cbd5e1] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                                        >
                                            <Star
                                                className={cn(
                                                    'h-3.5 w-3.5',
                                                    selectedMessage.flagged &&
                                                        'fill-amber-400 text-amber-400',
                                                )}
                                            />
                                            {selectedMessage.flagged
                                                ? 'Favoritada'
                                                : 'Favoritar'}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={actionBusy}
                                            onClick={() => handleMoveToTrashOrDelete(false)}
                                            className="h-8 rounded-[7px] border-[#ef4444]/35 bg-[#ef4444]/10 text-xs text-red-300 hover:bg-[#ef4444]/20 hover:text-red-200"
                                        >
                                            {actionBusy ? (
                                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                            ) : (
                                                <Trash2 className="h-3.5 w-3.5" />
                                            )}
                                            {!isInTrash && trashFolder ? 'Lixeira' : 'Excluir'}
                                        </Button>
                                    </div>
                                </div>

                                <div>
                                    <h2 className="text-base font-semibold leading-snug text-[#f8fafc] sm:text-lg">
                                        {selectedMessage.subject?.trim() || '(Sem assunto)'}
                                    </h2>

                                    <div className="mt-2 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 text-xs">
                                        <div className="min-w-0 space-y-0.5">
                                            <p className="text-[#e2e8f0]">
                                                <span className="text-[#94a3b8]">De: </span>
                                                <span className="font-medium">
                                                    {formatMailAddress(selectedMessage.from)}
                                                </span>
                                            </p>
                                            {selectedMessage.to && selectedMessage.to.length > 0 && (
                                                <p className="truncate text-[#94a3b8]">
                                                    <span>Para: </span>
                                                    <span className="text-[#cbd5e1]">
                                                        {selectedMessage.to
                                                            .map(formatMailAddress)
                                                            .join(', ')}
                                                    </span>
                                                </p>
                                            )}
                                            {selectedMessage.cc && selectedMessage.cc.length > 0 && (
                                                <p className="truncate text-[#94a3b8]">
                                                    <span>CC: </span>
                                                    <span className="text-[#cbd5e1]">
                                                        {selectedMessage.cc
                                                            .map(formatMailAddress)
                                                            .join(', ')}
                                                    </span>
                                                </p>
                                            )}
                                        </div>

                                        <span className="shrink-0 text-[11px] text-[#94a3b8]">
                                            {formatMailDateFull(
                                                selectedMessage.date,
                                                selectedMessage.date_formatted,
                                            )}
                                        </span>
                                    </div>
                                </div>

                                {selectedMessage.has_external_images && !allowExternalImages && (
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-[8px] border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-200">
                                        <span className="inline-flex items-center gap-2">
                                            <ImageOff className="h-3.5 w-3.5 shrink-0 text-amber-400" />
                                            Imagens externas bloqueadas por privacidade
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setRevealedImageUids((prev) => {
                                                    const next = new Set(prev);
                                                    next.add(selectedMessage.uid);
                                                    return next;
                                                })
                                            }
                                            className="font-semibold text-amber-300 underline underline-offset-2 hover:text-amber-100"
                                        >
                                            Carregar imagens
                                        </button>
                                    </div>
                                )}
                            </div>

                            {/* Reader Body */}
                            <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                                {sanitizedSrcDoc ? (
                                    <iframe
                                        key={`${selectedMessage.uid}-${allowExternalImages ? '1' : '0'}`}
                                        title={selectedMessage.subject || 'Conteúdo do e-mail'}
                                        sandbox="allow-popups allow-popups-to-escape-sandbox"
                                        srcDoc={sanitizedSrcDoc}
                                        className="h-full w-full flex-1 border-0 bg-[#0f172a]"
                                    />
                                ) : selectedMessage.text || selectedMessage.html ? (
                                    (() => {
                                        const { main, quoted } = splitPlainTextQuote(
                                            selectedMessage.text || selectedMessage.html || '',
                                        );
                                        return (
                                            <div className="flex-1 space-y-5 overflow-y-auto p-5 sm:p-6">
                                                <pre className="font-sans text-sm leading-relaxed whitespace-pre-wrap break-words text-[#e2e8f0]">
                                                    {main}
                                                </pre>
                                                {quoted && (
                                                    <details className="group rounded-[8px] border border-[#1e293b] bg-[#0b1120]/80">
                                                        <summary className="cursor-pointer select-none px-3.5 py-2 text-xs font-medium text-[#94a3b8] hover:text-[#f8fafc]">
                                                            Mostrar mensagem anterior
                                                        </summary>
                                                        <div className="border-t border-[#1e293b] px-4 py-3">
                                                            <pre className="border-l-2 border-[#3b82f6] pl-3 font-sans text-xs leading-relaxed whitespace-pre-wrap break-words text-[#94a3b8]">
                                                                {quoted}
                                                            </pre>
                                                        </div>
                                                    </details>
                                                )}
                                            </div>
                                        );
                                    })()
                                ) : (
                                    <div className="flex flex-1 items-center justify-center p-6 text-xs text-[#64748b]">
                                        Esta mensagem não possui conteúdo de texto.
                                    </div>
                                )}
                            </div>

                            {/* Attachments Footer */}
                            {selectedMessage.attachments &&
                                selectedMessage.attachments.length > 0 && (
                                    <div className="shrink-0 border-t border-[#1e293b] bg-[#111827]/80 px-4 py-3 sm:px-6">
                                        <p className="mb-2 flex items-center gap-1.5 text-[11px] font-medium text-[#94a3b8]">
                                            <Paperclip className="h-3.5 w-3.5 text-[#3b82f6]" />
                                            Anexos ({selectedMessage.attachments.length})
                                        </p>
                                        <div className="flex flex-wrap gap-2">
                                            {selectedMessage.attachments.map((att) => {
                                                const href = `/admin/email/mensagens/${selectedMessage.uid}/anexos/${encodeURIComponent(att.part)}?folder=${encodeURIComponent(activeFolder)}`;
                                                return (
                                                    <a
                                                        key={att.part}
                                                        href={href}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        download={att.filename}
                                                        className="inline-flex max-w-xs items-center gap-2 rounded-[7px] border border-[#1e293b] bg-[#090d16] px-3 py-1.5 text-xs text-[#e2e8f0] transition-colors hover:border-[#3b82f6]/60 hover:bg-[#1e293b]"
                                                    >
                                                        <Download className="h-3.5 w-3.5 shrink-0 text-[#3b82f6]" />
                                                        <span className="truncate font-medium">
                                                            {att.filename}
                                                        </span>
                                                        {att.size !== undefined && (
                                                            <span className="shrink-0 text-[10px] text-[#94a3b8]">
                                                                ({formatBytes(att.size)})
                                                            </span>
                                                        )}
                                                    </a>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}
                        </>
                    )}
                </section>

                {/* Toast Feedback */}
                {toast && (
                    <div className="fixed right-4 bottom-4 z-50 flex max-w-sm items-start gap-2.5 rounded-[8px] border border-[#1e293b] bg-[#111827] px-4 py-3 text-xs text-[#f8fafc] shadow-xl">
                        {toast.type === 'success' ? (
                            <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-[#10b981]" />
                        ) : (
                            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-[#ef4444]" />
                        )}
                        <span className="flex-1 leading-relaxed">{toast.message}</span>
                        <button
                            type="button"
                            onClick={() => setToast(null)}
                            aria-label="Fechar aviso"
                            className="text-[#94a3b8] hover:text-[#f8fafc]"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    </div>
                )}
            </div>

            {/* Settings Modal */}
            <SettingsModal
                open={settingsOpen}
                onOpenChange={setSettingsOpen}
                settings={settings}
                userEmail={userEmail}
                quota={quota}
                onSaved={(updated) => {
                    setSettings(updated);
                    setPage(1);
                }}
            />

            {/* Permanent Delete Confirmation Dialog */}
            <Dialog open={deleteConfirmOpen} onOpenChange={setDeleteConfirmOpen}>
                <DialogContent className="rounded-[10px] border border-[#1e293b] bg-[#111827] text-[#f8fafc] sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-base font-semibold text-[#f8fafc]">
                            Excluir mensagem permanentemente
                        </DialogTitle>
                        <DialogDescription className="text-xs leading-relaxed text-[#94a3b8]">
                            Esta ação removerá a mensagem definitivamente e não poderá ser
                            desfeita.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2 sm:justify-end">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={actionBusy}
                            onClick={() => setDeleteConfirmOpen(false)}
                            className="rounded-[8px] border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            disabled={actionBusy}
                            onClick={() => handleMoveToTrashOrDelete(true)}
                            className="rounded-[8px]"
                        >
                            {actionBusy && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                            Excluir definitivamente
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
