export type MailFolderRole = 'inbox' | 'sent' | 'drafts' | 'trash' | 'spam' | 'other';

export interface MailFolder {
    name: string;
    label: string;
    role: MailFolderRole;
    unread: number;
    total: number;
}

export interface MailAddress {
    name?: string | null;
    email: string;
}

export interface MailAttachment {
    part: string;
    filename: string;
    mime?: string;
    size?: number;
    content_id?: string | null;
}

export interface MailMessageSummary {
    uid: number;
    subject: string;
    from: MailAddress;
    to?: MailAddress[];
    date: string;
    date_formatted?: string;
    seen: boolean;
    flagged: boolean;
    answered?: boolean;
    has_attachments: boolean;
    size?: number;
    snippet?: string;
}

export interface MailMessageDetail {
    uid: number;
    folder?: string;
    subject: string;
    from: MailAddress;
    to: MailAddress[];
    cc?: MailAddress[];
    reply_to?: MailAddress[];
    date: string;
    date_formatted?: string;
    seen: boolean;
    flagged: boolean;
    answered?: boolean;
    message_id?: string | null;
    in_reply_to?: string | null;
    references?: string | null;
    html: string | null;
    text: string | null;
    has_external_images: boolean;
    attachments: MailAttachment[];
}

export interface MailQuota {
    used_kb: number;
    limit_kb: number;
    percent: number;
}

export interface ConnectionInfo {
    imap_host: string;
    imap_port: number;
    smtp_host: string;
    smtp_port: number;
}

export interface WebmailSettings {
    nome_exibicao: string;
    assinatura: string;
    assinatura_tipo: 'texto' | 'html';
    assinatura_em_respostas: boolean;
    mensagens_por_pagina: number;
    carregar_imagens_externas: boolean;
    densidade: 'compact' | 'normal';
}

export type ComposeMode = 'new' | 'reply' | 'forward';

export interface ComposeDraft {
    mode: ComposeMode;
    para: string;
    cc: string;
    cco: string;
    assunto: string;
    corpo: string;
    quoted_header?: string;
    quoted_text?: string;
    in_reply_to?: string;
    references?: string;
}

export interface EmailIndexProps {
    userEmail: string;
    connected: boolean;
    connectionError: string | null;
    connectionInfo?: ConnectionInfo;
    folders: MailFolder[];
    quota: MailQuota | null;
    settings: WebmailSettings;
}

/**
 * Returns CSRF + JSON Accept headers for authenticated Laravel POST requests.
 * Prioritizes the encrypted XSRF-TOKEN cookie and falls back to meta[name="csrf-token"].
 */
export function getCsrfHeaders(): Record<string, string> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
    };

    if (typeof document === 'undefined') {
        return headers;
    }

    const xsrfCookie = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    if (xsrfCookie) {
        headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrfCookie);
    } else {
        const csrfMeta = document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content');
        if (csrfMeta) {
            headers['X-CSRF-TOKEN'] = csrfMeta;
            headers['X-XSRF-TOKEN'] = csrfMeta;
        }
    }

    return headers;
}

export function formatMailAddress(addr?: MailAddress | null): string {
    if (!addr) return 'Desconhecido';
    const name = addr.name?.trim();
    const email = addr.email?.trim();
    if (name && email && name.toLowerCase() !== email.toLowerCase()) {
        return `${name} <${email}>`;
    }
    return email || name || 'Desconhecido';
}

export function formatMailAddressShort(addr?: MailAddress | null): string {
    if (!addr) return 'Desconhecido';
    return addr.name?.trim() || addr.email?.trim() || 'Desconhecido';
}

export function formatBytes(bytes?: number): string {
    if (bytes === undefined || bytes === null || Number.isNaN(bytes) || bytes < 0) {
        return '';
    }
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function formatKilobytes(kb: number): string {
    if (!Number.isFinite(kb) || kb < 0) return '0 KB';
    if (kb < 1024) return `${Math.round(kb)} KB`;
    if (kb < 1024 * 1024) return `${(kb / 1024).toFixed(1)} MB`;
    return `${(kb / (1024 * 1024)).toFixed(2)} GB`;
}

export function formatMailDateShort(rawDate: string, formatted?: string): string {
    if (!rawDate) return formatted ?? '';
    const parsed = new Date(rawDate);
    if (Number.isNaN(parsed.getTime())) {
        return formatted || rawDate;
    }

    const now = new Date();
    const sameDay =
        parsed.getFullYear() === now.getFullYear() &&
        parsed.getMonth() === now.getMonth() &&
        parsed.getDate() === now.getDate();

    if (sameDay) {
        return parsed.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    }

    if (parsed.getFullYear() === now.getFullYear()) {
        return parsed.toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' });
    }

    return parsed.toLocaleDateString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        year: '2-digit',
    });
}

export function formatMailDateFull(rawDate: string, formatted?: string): string {
    if (!rawDate) return formatted ?? '';
    const parsed = new Date(rawDate);
    if (Number.isNaN(parsed.getTime())) {
        return formatted || rawDate;
    }

    return parsed.toLocaleString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function extractApiError(
    payload: unknown,
    fallback = 'Ocorreu um erro inesperado.',
): string {
    if (!payload || typeof payload !== 'object') {
        return fallback;
    }
    const obj = payload as {
        message?: string;
        erro?: string;
        error?: string;
        errors?: Record<string, string[] | string>;
    };

    if (obj.errors && typeof obj.errors === 'object') {
        const firstKey = Object.keys(obj.errors)[0];
        if (firstKey) {
            const firstErr = obj.errors[firstKey];
            if (Array.isArray(firstErr) && firstErr[0]) return firstErr[0];
            if (typeof firstErr === 'string' && firstErr) return firstErr;
        }
    }

    return obj.message || obj.erro || obj.error || fallback;
}
