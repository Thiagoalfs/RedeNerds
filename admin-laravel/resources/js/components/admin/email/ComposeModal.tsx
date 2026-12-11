import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import DOMPurify from 'dompurify';
import { AlertCircle, ArrowLeft, Loader2, Paperclip, Send, X } from 'lucide-react';
import * as React from 'react';
import {
    ComposeDraft,
    WebmailSettings,
    extractApiError,
    formatBytes,
    getCsrfHeaders,
} from './types';

export interface ComposeSentResult {
    message?: string;
    sent_folder?: string | null;
    sent_uid?: number | null;
}

export interface ComposeModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    draft: ComposeDraft | null;
    userEmail: string;
    settings: WebmailSettings;
    onSent: (result: ComposeSentResult) => void;
}

const MODE_TITLES: Record<ComposeDraft['mode'], string> = {
    new: 'Novo E-mail',
    reply: 'Responder',
    forward: 'Encaminhar',
};

function escapeHtml(text: string): string {
    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function buildInitialBody(draft: ComposeDraft | null, settings: WebmailSettings): string {
    const baseBody = draft?.corpo ?? '';
    if (settings.assinatura_tipo === 'html') {
        return baseBody;
    }
    const sig = settings.assinatura?.trim() ?? '';
    if (!sig) return baseBody;

    const sigBlock = `-- \n${sig}`;
    if (draft?.mode === 'reply' || draft?.mode === 'forward') {
        if (!settings.assinatura_em_respostas) {
            return baseBody;
        }
        return baseBody ? `\n\n${sigBlock}\n\n${baseBody}` : `\n\n${sigBlock}`;
    }

    return baseBody ? `${baseBody}\n\n${sigBlock}` : `\n\n${sigBlock}`;
}

export function ComposeModal({
    open,
    onOpenChange,
    draft,
    userEmail,
    settings,
    onSent,
}: ComposeModalProps) {
    const [para, setPara] = React.useState('');
    const [cc, setCc] = React.useState('');
    const [cco, setCco] = React.useState('');
    const [showCcBcc, setShowCcBcc] = React.useState(false);
    const [assunto, setAssunto] = React.useState('');
    const [corpo, setCorpo] = React.useState('');
    const [includeHtmlSig, setIncludeHtmlSig] = React.useState(false);
    const [includeQuoted, setIncludeQuoted] = React.useState(true);
    const [showQuotedPreview, setShowQuotedPreview] = React.useState(false);
    const [attachments, setAttachments] = React.useState<File[]>([]);
    const [sending, setSending] = React.useState(false);
    const [error, setError] = React.useState<string | null>(null);

    const fileInputRef = React.useRef<HTMLInputElement | null>(null);

    const hasQuoted = Boolean(draft?.quoted_header || draft?.quoted_text);

    const hasHtmlSignature =
        settings.assinatura_tipo === 'html' && Boolean(settings.assinatura?.trim());

    const sanitizedHtmlSignature = React.useMemo(() => {
        if (!hasHtmlSignature) return '';
        return DOMPurify.sanitize(settings.assinatura, {
            FORBID_TAGS: ['script', 'iframe', 'object', 'embed', 'form', 'input', 'textarea', 'button'],
            FORBID_ATTR: ['onerror', 'onload', 'onclick', 'onmouseover', 'onfocus'],
        });
    }, [hasHtmlSignature, settings.assinatura]);

    const htmlSigPreviewDoc = React.useMemo(() => {
        if (!sanitizedHtmlSignature) return '';
        return `<!doctype html><html><head><meta charset="utf-8"><style>html,body{margin:0;padding:8px;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#111827;background:#ffffff;}img{max-width:100%;height:auto;}</style></head><body>${sanitizedHtmlSignature}</body></html>`;
    }, [sanitizedHtmlSignature]);

    React.useEffect(() => {
        if (!open) return;
        const initialCc = draft?.cc ?? '';
        const initialCco = draft?.cco ?? '';
        setPara(draft?.para ?? '');
        setCc(initialCc);
        setCco(initialCco);
        setShowCcBcc(Boolean(initialCc || initialCco));
        setAssunto(draft?.assunto ?? '');
        setCorpo(buildInitialBody(draft, settings));
        const isReplyOrForward = draft?.mode === 'reply' || draft?.mode === 'forward';
        setIncludeHtmlSig(
            hasHtmlSignature && (!isReplyOrForward || settings.assinatura_em_respostas),
        );
        setIncludeQuoted(Boolean(draft?.quoted_header || draft?.quoted_text));
        setShowQuotedPreview(false);
        setAttachments([]);
        setError(null);
    }, [open, draft, settings, hasHtmlSignature]);

    const handleFilesSelected = (e: React.ChangeEvent<HTMLInputElement>) => {
        const files = Array.from(e.target.files ?? []);
        if (files.length === 0) return;
        setAttachments((prev) => {
            const existingKeys = new Set(prev.map((f) => `${f.name}-${f.size}-${f.lastModified}`));
            const next = [...prev];
            for (const file of files) {
                const key = `${file.name}-${file.size}-${file.lastModified}`;
                if (!existingKeys.has(key)) {
                    next.push(file);
                }
            }
            return next;
        });
        e.target.value = '';
    };

    const removeAttachment = (index: number) => {
        setAttachments((prev) => prev.filter((_, idx) => idx !== index));
    };

    const handleOpenChange = (nextOpen: boolean) => {
        if (sending) return;
        onOpenChange(nextOpen);
    };

    const handleSubmit = async (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (sending) return;

        if (!para.trim()) {
            setError('Informe ao menos um destinatário no campo Para.');
            return;
        }

        setSending(true);
        setError(null);

        try {
            const formData = new FormData();
            formData.append('para', para.trim());
            formData.append('cc', cc.trim());
            formData.append('cco', cco.trim());
            formData.append('assunto', assunto.trim() || '(Sem assunto)');

            const shouldAttachQuoted = includeQuoted && hasQuoted;
            const quotedHeader = draft?.quoted_header?.trim() ?? '';
            const quotedText = draft?.quoted_text?.trim() ?? '';

            let plainBody = corpo;
            if (shouldAttachQuoted) {
                const quotedLines = quotedText
                    ? quotedText
                          .split('\n')
                          .map((line) => (draft?.mode === 'forward' ? line : `> ${line}`))
                          .join('\n')
                    : '';
                const quotedBlock = [quotedHeader, quotedLines].filter(Boolean).join('\n');
                plainBody = plainBody.trim()
                    ? `${plainBody.trimEnd()}\n\n${quotedBlock}`
                    : quotedBlock;
            }
            formData.append('corpo', plainBody);

            if ((includeHtmlSig && sanitizedHtmlSignature) || shouldAttachQuoted) {
                const parts: string[] = [];
                parts.push(
                    `<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;">${escapeHtml(corpo).replace(/\r?\n/g, '<br />')}</div>`,
                );
                if (includeHtmlSig && sanitizedHtmlSignature) {
                    parts.push(
                        `<div data-signature="true" style="margin-top:16px;">${sanitizedHtmlSignature}</div>`,
                    );
                }
                if (shouldAttachQuoted) {
                    const qHeaderHtml = quotedHeader
                        ? `<div style="font-size:12px;color:#64748b;margin-bottom:6px;">${escapeHtml(quotedHeader).replace(/\r?\n/g, '<br />')}</div>`
                        : '';
                    const qBodyHtml = quotedText
                        ? `<blockquote style="margin:0;padding:8px 12px;border-left:3px solid #3b82f6;color:#64748b;">${escapeHtml(quotedText).replace(/\r?\n/g, '<br />')}</blockquote>`
                        : '';
                    parts.push(
                        `<div data-quoted="true" style="margin-top:18px;padding-top:12px;border-top:1px solid #334155;">${qHeaderHtml}${qBodyHtml}</div>`,
                    );
                }
                formData.append('corpo_html', parts.join(''));
            }
            if (draft?.in_reply_to) {
                formData.append('in_reply_to', draft.in_reply_to);
            }
            if (draft?.references) {
                formData.append('references', draft.references);
            }
            for (const file of attachments) {
                formData.append('anexos[]', file);
            }

            const res = await fetch('/admin/email/enviar', {
                method: 'POST',
                headers: getCsrfHeaders(),
                body: formData,
            });

            let payload: {
                ok?: boolean;
                message?: string;
                sent_folder?: string | null;
                sent_uid?: number | null;
            } | null = null;
            try {
                payload = await res.json();
            } catch {
                payload = null;
            }

            if (!res.ok || payload?.ok === false) {
                setError(extractApiError(payload, 'Não foi possível enviar o e-mail.'));
                return;
            }

            onOpenChange(false);
            onSent({
                message: payload?.message || 'E-mail enviado com sucesso.',
                sent_folder: payload?.sent_folder ?? null,
                sent_uid: payload?.sent_uid ?? null,
            });
        } catch {
            setError('Falha de comunicação ao enviar o e-mail. Tente novamente.');
        } finally {
            setSending(false);
        }
    };

    if (!open) return null;

    const mode = draft?.mode ?? 'new';
    const senderDisplay = settings.nome_exibicao?.trim()
        ? `${settings.nome_exibicao.trim()} <${userEmail}>`
        : userEmail;

    return (
        <div className="flex h-full min-h-0 flex-col bg-[#0f172a] text-[#f8fafc]">
            <div className="flex shrink-0 items-center justify-between gap-3 border-b border-[#1e293b] bg-[#0b1120] px-5 py-3.5">
                <div className="flex min-w-0 items-center gap-2.5">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        disabled={sending}
                        onClick={() => handleOpenChange(false)}
                        aria-label="Voltar para lista"
                        className="h-8 w-8 shrink-0 text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc] md:hidden"
                    >
                        <ArrowLeft className="h-4 w-4" />
                    </Button>
                    <div className="min-w-0">
                        <h2 className="text-sm font-semibold text-[#f8fafc]">
                            {MODE_TITLES[mode]}
                        </h2>
                        <p className="truncate text-xs text-[#94a3b8]">
                            De: {senderDisplay}
                        </p>
                    </div>
                </div>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    disabled={sending}
                    onClick={() => handleOpenChange(false)}
                    title="Fechar editor"
                    aria-label="Fechar editor"
                    className="h-8 w-8 shrink-0 rounded-[7px] text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                >
                    <X className="h-4 w-4" />
                </Button>
            </div>

            <form onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col">
                <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-5 py-4">
                        {error && (
                            <div className="flex items-start gap-2 rounded-[8px] border border-[#ef4444]/35 bg-[#ef4444]/10 p-3 text-xs text-red-200">
                                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-[#ef4444]" />
                                <span className="leading-relaxed">{error}</span>
                            </div>
                        )}

                        <div>
                            <div className="mb-1 flex items-center justify-between">
                                <label
                                    htmlFor="compose-para"
                                    className="text-xs font-medium text-[#94a3b8]"
                                >
                                    Para
                                </label>
                                {!showCcBcc && (
                                    <button
                                        type="button"
                                        onClick={() => setShowCcBcc(true)}
                                        className="text-xs font-medium text-[#3b82f6] hover:underline"
                                    >
                                        + CC / CCO
                                    </button>
                                )}
                            </div>
                            <Input
                                id="compose-para"
                                type="text"
                                value={para}
                                onChange={(e) => setPara(e.target.value)}
                                placeholder="destinatario@exemplo.com, outro@exemplo.com"
                                required
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc] placeholder:text-[#64748b]"
                            />
                        </div>

                        {showCcBcc && (
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label
                                        htmlFor="compose-cc"
                                        className="mb-1 block text-xs font-medium text-[#94a3b8]"
                                    >
                                        CC
                                    </label>
                                    <Input
                                        id="compose-cc"
                                        type="text"
                                        value={cc}
                                        onChange={(e) => setCc(e.target.value)}
                                        placeholder="copia@exemplo.com"
                                        className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc] placeholder:text-[#64748b]"
                                    />
                                </div>
                                <div>
                                    <label
                                        htmlFor="compose-cco"
                                        className="mb-1 block text-xs font-medium text-[#94a3b8]"
                                    >
                                        CCO
                                    </label>
                                    <Input
                                        id="compose-cco"
                                        type="text"
                                        value={cco}
                                        onChange={(e) => setCco(e.target.value)}
                                        placeholder="copia.oculta@exemplo.com"
                                        className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc] placeholder:text-[#64748b]"
                                    />
                                </div>
                            </div>
                        )}

                        <div>
                            <label
                                htmlFor="compose-assunto"
                                className="mb-1 block text-xs font-medium text-[#94a3b8]"
                            >
                                Assunto
                            </label>
                            <Input
                                id="compose-assunto"
                                type="text"
                                value={assunto}
                                onChange={(e) => setAssunto(e.target.value)}
                                placeholder="Assunto da mensagem"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc] placeholder:text-[#64748b]"
                            />
                        </div>

                        <div>
                            <label
                                htmlFor="compose-corpo"
                                className="mb-1 block text-xs font-medium text-[#94a3b8]"
                            >
                                Mensagem
                            </label>
                            <textarea
                                id="compose-corpo"
                                value={corpo}
                                onChange={(e) => setCorpo(e.target.value)}
                                rows={10}
                                placeholder="Escreva sua mensagem..."
                                className="min-h-[220px] w-full resize-y rounded-[8px] border border-[#1e293b] bg-[#090d16] px-3 py-2.5 text-sm leading-relaxed text-[#f8fafc] placeholder:text-[#64748b] focus:border-[#3b82f6] focus:outline-none"
                            />
                        </div>

                        {hasQuoted && (
                            <div className="space-y-2 rounded-[8px] border border-[#1e293b] bg-[#090d16]/70 p-2.5">
                                <div className="flex items-center justify-between gap-2">
                                    <label
                                        htmlFor="compose-include-quoted"
                                        className="flex cursor-pointer items-center gap-2 text-xs text-[#cbd5e1]"
                                    >
                                        <Checkbox
                                            id="compose-include-quoted"
                                            checked={includeQuoted}
                                            onCheckedChange={(checked) =>
                                                setIncludeQuoted(checked === true)
                                            }
                                            className="size-4 rounded-[4px] border-[#334155] bg-[#0f172a] data-[state=checked]:border-[#3b82f6] data-[state=checked]:bg-[#3b82f6] data-[state=checked]:text-white"
                                        />
                                        <span>
                                            {draft?.mode === 'forward'
                                                ? 'Incluir mensagem encaminhada'
                                                : 'Incluir mensagem anterior citada'}
                                        </span>
                                    </label>
                                    <button
                                        type="button"
                                        onClick={() => setShowQuotedPreview((prev) => !prev)}
                                        className="cursor-pointer text-[11px] font-medium text-[#60a5fa] hover:underline"
                                    >
                                        {showQuotedPreview ? 'Ocultar' : 'Ver original'}
                                    </button>
                                </div>
                                {includeQuoted && showQuotedPreview && (
                                    <div className="max-h-40 overflow-y-auto rounded-[6px] border-l-2 border-[#3b82f6] bg-[#111827]/80 px-3 py-2 text-xs text-[#94a3b8]">
                                        {draft?.quoted_header && (
                                            <p className="mb-1.5 whitespace-pre-wrap text-[11px] font-medium text-[#cbd5e1]">
                                                {draft.quoted_header}
                                            </p>
                                        )}
                                        {draft?.quoted_text && (
                                            <pre className="font-sans whitespace-pre-wrap break-words text-xs leading-relaxed text-[#94a3b8]">
                                                {draft.quoted_text}
                                            </pre>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}

                        {hasHtmlSignature && (
                            <div className="space-y-2 rounded-[8px] border border-[#1e293b] bg-[#090d16]/70 p-2.5">
                                <label
                                    htmlFor="compose-include-html-sig"
                                    className="flex cursor-pointer items-center gap-2 text-xs text-[#cbd5e1]"
                                >
                                    <Checkbox
                                        id="compose-include-html-sig"
                                        checked={includeHtmlSig}
                                        onCheckedChange={(checked) =>
                                            setIncludeHtmlSig(checked === true)
                                        }
                                        className="size-4 rounded-[4px] border-[#334155] bg-[#0f172a] data-[state=checked]:border-[#3b82f6] data-[state=checked]:bg-[#3b82f6] data-[state=checked]:text-white"
                                    />
                                    <span>Anexar assinatura HTML ao final do e-mail</span>
                                </label>
                                {includeHtmlSig && htmlSigPreviewDoc && (
                                    <div className="overflow-hidden rounded-[6px] border border-[#1e293b] bg-white">
                                        <iframe
                                            title="Assinatura HTML"
                                            sandbox=""
                                            srcDoc={htmlSigPreviewDoc}
                                            className="h-28 w-full border-0 bg-white"
                                        />
                                    </div>
                                )}
                            </div>
                        )}

                        {attachments.length > 0 && (
                            <div className="space-y-1.5 rounded-[8px] border border-[#1e293b] bg-[#090d16]/70 p-2.5">
                                <p className="text-[11px] font-medium text-[#94a3b8]">
                                    Anexos ({attachments.length})
                                </p>
                                <div className="flex flex-wrap gap-1.5">
                                    {attachments.map((file, idx) => (
                                        <div
                                            key={`${file.name}-${file.size}-${idx}`}
                                            className="inline-flex max-w-full items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-2.5 py-1 text-xs text-[#f8fafc]"
                                        >
                                            <Paperclip className="h-3 w-3 shrink-0 text-[#3b82f6]" />
                                            <span className="max-w-[180px] truncate">
                                                {file.name}
                                            </span>
                                            <span className="shrink-0 text-[10px] text-[#94a3b8]">
                                                ({formatBytes(file.size)})
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => removeAttachment(idx)}
                                                aria-label={`Remover ${file.name}`}
                                                className="ml-0.5 rounded p-0.5 text-[#94a3b8] hover:bg-white/10 hover:text-[#ef4444]"
                                            >
                                                <X className="h-3 w-3" />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>

                    <div className="flex shrink-0 flex-row items-center justify-between gap-2 border-t border-[#1e293b] bg-[#0b1120] px-5 py-3.5">
                        <div>
                            <input
                                ref={fileInputRef}
                                type="file"
                                multiple
                                onChange={handleFilesSelected}
                                className="hidden"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={sending}
                                onClick={() => fileInputRef.current?.click()}
                                className="rounded-[8px] border-[#1e293b] bg-[#090d16] text-[#cbd5e1] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                            >
                                <Paperclip className="h-3.5 w-3.5" />
                                Anexar arquivo
                            </Button>
                        </div>

                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={sending}
                                onClick={() => handleOpenChange(false)}
                                className="rounded-[8px] border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={sending}
                                className="rounded-[8px] bg-[#3b82f6] text-white hover:bg-[#2563eb]"
                            >
                                {sending ? (
                                    <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                ) : (
                                    <Send className="h-3.5 w-3.5" />
                                )}
                                Enviar E-mail
                            </Button>
                        </div>
                    </div>
                </form>
        </div>
    );
}
