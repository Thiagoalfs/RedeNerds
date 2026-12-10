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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import DOMPurify from 'dompurify';
import {
    AlertCircle,
    CheckCircle2,
    Code2,
    FileText,
    HardDrive,
    Loader2,
    LogOut,
    Mail,
    PenLine,
    Shield,
    SlidersHorizontal,
    Upload,
} from 'lucide-react';
import * as React from 'react';
import {
    MailQuota,
    WebmailSettings,
    extractApiError,
    formatKilobytes,
    getCsrfHeaders,
} from './types';

export interface SettingsModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    settings: WebmailSettings;
    userEmail: string;
    quota: MailQuota | null;
    onSaved: (settings: WebmailSettings) => void;
}

type SettingsTab = 'geral' | 'identidade' | 'conta';

const TABS: Array<{
    id: SettingsTab;
    label: string;
    icon: React.ComponentType<{ className?: string }>;
}> = [
    { id: 'geral', label: 'Geral', icon: SlidersHorizontal },
    { id: 'identidade', label: 'Identidade & Assinatura', icon: PenLine },
    { id: 'conta', label: 'Conta', icon: Mail },
];

export function SettingsModal({
    open,
    onOpenChange,
    settings,
    userEmail,
    quota,
    onSaved,
}: SettingsModalProps) {
    const [activeTab, setActiveTab] = React.useState<SettingsTab>('geral');
    const [form, setForm] = React.useState<WebmailSettings>(settings);
    const [saving, setSaving] = React.useState(false);
    const [disconnecting, setDisconnecting] = React.useState(false);
    const htmlFileInputRef = React.useRef<HTMLInputElement | null>(null);
    const [feedback, setFeedback] = React.useState<{
        type: 'success' | 'error';
        message: string;
    } | null>(null);

    React.useEffect(() => {
        if (!open) return;
        setForm({
            nome_exibicao: settings.nome_exibicao ?? '',
            assinatura: settings.assinatura ?? '',
            assinatura_tipo: settings.assinatura_tipo === 'html' ? 'html' : 'texto',
            assinatura_em_respostas: Boolean(settings.assinatura_em_respostas),
            mensagens_por_pagina: settings.mensagens_por_pagina || 25,
            carregar_imagens_externas: Boolean(settings.carregar_imagens_externas),
            densidade: settings.densidade === 'compact' ? 'compact' : 'normal',
        });
        setFeedback(null);
    }, [open, settings]);

    const sanitizedHtmlPreview = React.useMemo(() => {
        if (form.assinatura_tipo !== 'html' || !form.assinatura.trim()) return '';
        const clean = DOMPurify.sanitize(form.assinatura, {
            FORBID_TAGS: ['script', 'iframe', 'object', 'embed', 'form', 'input', 'textarea', 'button'],
            FORBID_ATTR: ['onerror', 'onload', 'onclick', 'onmouseover', 'onfocus'],
        });
        return `<!doctype html><html><head><meta charset="utf-8"><style>html,body{margin:0;padding:10px;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#111827;background:#ffffff;}img{max-width:100%;height:auto;}</style></head><body>${clean}</body></html>`;
    }, [form.assinatura, form.assinatura_tipo]);

    const handleHtmlFileUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (!file) return;
        if (file.size > 50000) {
            setFeedback({
                type: 'error',
                message: 'O arquivo HTML deve ter no máximo 50 KB.',
            });
            return;
        }
        try {
            const content = await file.text();
            const bodyMatch = content.match(/<body[^>]*>([\s\S]*?)<\/body>/i);
            const extracted = bodyMatch ? bodyMatch[1].trim() : content.trim();
            setForm((prev) => ({
                ...prev,
                assinatura_tipo: 'html',
                assinatura: extracted,
            }));
            setFeedback(null);
        } catch {
            setFeedback({
                type: 'error',
                message: 'Não foi possível ler o arquivo HTML selecionado.',
            });
        }
    };

    const handleSave = async (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (saving) return;

        setSaving(true);
        setFeedback(null);

        try {
            const res = await fetch('/admin/email/configuracoes', {
                method: 'POST',
                headers: {
                    ...getCsrfHeaders(),
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(form),
            });

            let payload: {
                ok?: boolean;
                settings?: WebmailSettings;
                message?: string;
            } | null = null;
            try {
                payload = await res.json();
            } catch {
                payload = null;
            }

            if (!res.ok || payload?.ok === false) {
                setFeedback({
                    type: 'error',
                    message: extractApiError(
                        payload,
                        'Não foi possível salvar as configurações.',
                    ),
                });
                return;
            }

            const updatedSettings = payload?.settings ?? form;
            onSaved(updatedSettings);
            setFeedback({
                type: 'success',
                message: 'Configurações salvas com sucesso.',
            });
        } catch {
            setFeedback({
                type: 'error',
                message: 'Falha de comunicação ao salvar configurações.',
            });
        } finally {
            setSaving(false);
        }
    };

    const handleDisconnect = () => {
        if (disconnecting) return;
        setDisconnecting(true);
        router.post(
            '/admin/email/desconectar',
            {},
            {
                onFinish: () => setDisconnecting(false),
            },
        );
    };

    const quotaPercent = quota ? Math.min(100, Math.max(0, quota.percent)) : 0;

    return (
        <Dialog open={open} onOpenChange={(next) => !saving && !disconnecting && onOpenChange(next)}>
            <DialogContent className="flex max-h-[88vh] flex-col gap-0 overflow-hidden rounded-[10px] border border-[#1e293b] bg-[#111827] p-0 text-[#f8fafc] shadow-2xl sm:max-w-3xl">
                <DialogHeader className="shrink-0 border-b border-[#1e293b] px-5 py-4">
                    <DialogTitle className="text-base font-semibold text-[#f8fafc]">
                        Configurações do Webmail
                    </DialogTitle>
                    <DialogDescription className="text-xs text-[#94a3b8]">
                        Personalize a leitura, identidade de envio e preferências da sua conta.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSave} className="flex min-h-0 flex-1 flex-col">
                    {/* Mobile Tabs */}
                    <div className="flex shrink-0 gap-1 overflow-x-auto border-b border-[#1e293b] bg-[#090d16]/70 px-3 py-2 md:hidden">
                        {TABS.map((tab) => {
                            const Icon = tab.icon;
                            const isActive = activeTab === tab.id;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => setActiveTab(tab.id)}
                                    className={cn(
                                        'inline-flex shrink-0 items-center gap-1.5 rounded-[7px] px-3 py-1.5 text-xs font-medium transition-colors',
                                        isActive
                                            ? 'bg-[#3b82f6]/15 text-[#60a5fa]'
                                            : 'text-[#94a3b8] hover:bg-white/[0.05] hover:text-[#f8fafc]',
                                    )}
                                >
                                    <Icon className="h-3.5 w-3.5" />
                                    {tab.label}
                                </button>
                            );
                        })}
                    </div>

                    <div className="flex min-h-0 flex-1 flex-col md:flex-row">
                        {/* Desktop Lateral Menu */}
                        <aside className="hidden w-56 shrink-0 flex-col gap-1 border-r border-[#1e293b] bg-[#090d16]/60 p-3 md:flex">
                            {TABS.map((tab) => {
                                const Icon = tab.icon;
                                const isActive = activeTab === tab.id;
                                return (
                                    <button
                                        key={tab.id}
                                        type="button"
                                        onClick={() => setActiveTab(tab.id)}
                                        className={cn(
                                            'flex items-center gap-2.5 rounded-[8px] px-3 py-2 text-left text-xs font-medium transition-colors',
                                            isActive
                                                ? 'bg-white/[0.08] text-[#f8fafc]'
                                                : 'text-[#94a3b8] hover:bg-white/[0.04] hover:text-[#f8fafc]',
                                        )}
                                    >
                                        <Icon
                                            className={cn(
                                                'h-4 w-4 shrink-0',
                                                isActive ? 'text-[#3b82f6]' : 'opacity-75',
                                            )}
                                        />
                                        <span className="truncate">{tab.label}</span>
                                    </button>
                                );
                            })}
                        </aside>

                        {/* Tab Content */}
                        <div className="min-h-[300px] flex-1 overflow-y-auto p-5">
                            {feedback && (
                                <div
                                    className={cn(
                                        'mb-4 flex items-start gap-2 rounded-[8px] border p-3 text-xs',
                                        feedback.type === 'success'
                                            ? 'border-[#10b981]/35 bg-[#10b981]/10 text-emerald-200'
                                            : 'border-[#ef4444]/35 bg-[#ef4444]/10 text-red-200',
                                    )}
                                >
                                    {feedback.type === 'success' ? (
                                        <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-[#10b981]" />
                                    ) : (
                                        <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-[#ef4444]" />
                                    )}
                                    <span>{feedback.message}</span>
                                </div>
                            )}

                            {activeTab === 'geral' && (
                                <div className="space-y-5">
                                    <div>
                                        <h3 className="text-sm font-semibold text-[#f8fafc]">
                                            Exibição & Leitura
                                        </h3>
                                        <p className="mt-0.5 text-xs text-[#94a3b8]">
                                            Ajuste como as mensagens são listadas e carregadas.
                                        </p>
                                    </div>

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div>
                                            <label className="mb-1.5 block text-xs font-medium text-[#94a3b8]">
                                                Mensagens por página
                                            </label>
                                            <Select
                                                value={String(form.mensagens_por_pagina)}
                                                onValueChange={(value) =>
                                                    setForm((prev) => ({
                                                        ...prev,
                                                        mensagens_por_pagina: Number(value),
                                                    }))
                                                }
                                            >
                                                <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent className="border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                                    <SelectItem value="15">15 mensagens</SelectItem>
                                                    <SelectItem value="25">25 mensagens</SelectItem>
                                                    <SelectItem value="50">50 mensagens</SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <div>
                                            <label className="mb-1.5 block text-xs font-medium text-[#94a3b8]">
                                                Densidade da lista
                                            </label>
                                            <div className="grid grid-cols-2 gap-2">
                                                {(
                                                    [
                                                        { value: 'normal', label: 'Confortável' },
                                                        { value: 'compact', label: 'Compacta' },
                                                    ] as const
                                                ).map((option) => (
                                                    <button
                                                        key={option.value}
                                                        type="button"
                                                        onClick={() =>
                                                            setForm((prev) => ({
                                                                ...prev,
                                                                densidade: option.value,
                                                            }))
                                                        }
                                                        className={cn(
                                                            'h-9 rounded-[8px] border px-3 text-xs font-medium transition-colors',
                                                            form.densidade === option.value
                                                                ? 'border-[#3b82f6] bg-[#3b82f6]/15 text-[#60a5fa]'
                                                                : 'border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:text-[#f8fafc]',
                                                        )}
                                                    >
                                                        {option.label}
                                                    </button>
                                                ))}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16]/70 p-3.5">
                                        <label
                                            htmlFor="cfg-external-images"
                                            className="flex cursor-pointer items-start gap-3"
                                        >
                                            <Checkbox
                                                id="cfg-external-images"
                                                checked={form.carregar_imagens_externas}
                                                onCheckedChange={(checked) =>
                                                    setForm((prev) => ({
                                                        ...prev,
                                                        carregar_imagens_externas: checked === true,
                                                    }))
                                                }
                                                className="mt-0.5"
                                            />
                                            <div className="space-y-1">
                                                <div className="flex items-center gap-1.5 text-xs font-medium text-[#f8fafc]">
                                                    <Shield className="h-3.5 w-3.5 text-[#3b82f6]" />
                                                    Carregar imagens externas automaticamente
                                                </div>
                                                <p className="text-[11px] leading-relaxed text-[#94a3b8]">
                                                    Por privacidade, imagens hospedadas em servidores
                                                    externos (como pixels de rastreamento) ficam
                                                    bloqueadas por padrão até você clicar em carregar.
                                                </p>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            )}

                            {activeTab === 'identidade' && (
                                <div className="space-y-4">
                                    <div>
                                        <h3 className="text-sm font-semibold text-[#f8fafc]">
                                            Identidade & Assinatura
                                        </h3>
                                        <p className="mt-0.5 text-xs text-[#94a3b8]">
                                            Configure como seu nome e assinatura aparecem nos e-mails
                                            enviados.
                                        </p>
                                    </div>

                                    <div>
                                        <label
                                            htmlFor="cfg-nome-exibicao"
                                            className="mb-1.5 block text-xs font-medium text-[#94a3b8]"
                                        >
                                            Nome de exibição (remetente)
                                        </label>
                                        <Input
                                            id="cfg-nome-exibicao"
                                            type="text"
                                            value={form.nome_exibicao}
                                            onChange={(e) =>
                                                setForm((prev) => ({
                                                    ...prev,
                                                    nome_exibicao: e.target.value,
                                                }))
                                            }
                                            placeholder="Ex: Equipe Rede Nerd"
                                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc] placeholder:text-[#64748b]"
                                        />
                                    </div>

                                    <div>
                                        <label className="mb-1.5 block text-xs font-medium text-[#94a3b8]">
                                            Tipo de assinatura
                                        </label>
                                        <div className="grid grid-cols-2 gap-2">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setForm((prev) => ({
                                                        ...prev,
                                                        assinatura_tipo: 'texto',
                                                    }))
                                                }
                                                className={cn(
                                                    'flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-[8px] border px-3 text-xs font-medium transition-colors',
                                                    form.assinatura_tipo === 'texto'
                                                        ? 'border-[#3b82f6] bg-[#3b82f6]/15 text-[#60a5fa]'
                                                        : 'border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:text-[#f8fafc]',
                                                )}
                                            >
                                                <FileText className="h-3.5 w-3.5" />
                                                Texto padrão
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setForm((prev) => ({
                                                        ...prev,
                                                        assinatura_tipo: 'html',
                                                    }))
                                                }
                                                className={cn(
                                                    'flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-[8px] border px-3 text-xs font-medium transition-colors',
                                                    form.assinatura_tipo === 'html'
                                                        ? 'border-[#3b82f6] bg-[#3b82f6]/15 text-[#60a5fa]'
                                                        : 'border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:text-[#f8fafc]',
                                                )}
                                            >
                                                <Code2 className="h-3.5 w-3.5" />
                                                HTML personalizado
                                            </button>
                                        </div>
                                    </div>

                                    {form.assinatura_tipo === 'texto' ? (
                                        <div>
                                            <label
                                                htmlFor="cfg-assinatura"
                                                className="mb-1.5 block text-xs font-medium text-[#94a3b8]"
                                            >
                                                Assinatura padrão (texto)
                                            </label>
                                            <textarea
                                                id="cfg-assinatura"
                                                rows={4}
                                                value={form.assinatura}
                                                onChange={(e) =>
                                                    setForm((prev) => ({
                                                        ...prev,
                                                        assinatura: e.target.value,
                                                    }))
                                                }
                                                placeholder={'Atenciosamente,\nSeu Nome - RN Team'}
                                                className="w-full resize-y rounded-[8px] border border-[#1e293b] bg-[#090d16] px-3 py-2 text-sm text-[#f8fafc] placeholder:text-[#64748b] focus:border-[#3b82f6] focus:outline-none"
                                            />
                                        </div>
                                    ) : (
                                        <div className="space-y-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <label
                                                    htmlFor="cfg-assinatura-html"
                                                    className="block text-xs font-medium text-[#94a3b8]"
                                                >
                                                    Código HTML da assinatura
                                                </label>
                                                <div className="flex items-center gap-2">
                                                    <input
                                                        ref={htmlFileInputRef}
                                                        type="file"
                                                        accept=".html,.htm,text/html"
                                                        onChange={handleHtmlFileUpload}
                                                        className="hidden"
                                                    />
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            htmlFileInputRef.current?.click()
                                                        }
                                                        className="h-7 gap-1.5 rounded-[7px] border-[#1e293b] bg-[#090d16] px-2.5 text-[11px] text-[#cbd5e1] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                                                    >
                                                        <Upload className="h-3 w-3" />
                                                        Carregar arquivo .html
                                                    </Button>
                                                </div>
                                            </div>

                                            <textarea
                                                id="cfg-assinatura-html"
                                                rows={6}
                                                value={form.assinatura}
                                                onChange={(e) =>
                                                    setForm((prev) => ({
                                                        ...prev,
                                                        assinatura: e.target.value,
                                                    }))
                                                }
                                                placeholder="<table><tr><td><strong>Seu Nome</strong><br>RN Team</td></tr></table>"
                                                className="w-full resize-y rounded-[8px] border border-[#1e293b] bg-[#090d16] px-3 py-2 font-mono text-xs text-[#f8fafc] placeholder:text-[#64748b] focus:border-[#3b82f6] focus:outline-none"
                                            />

                                            {sanitizedHtmlPreview && (
                                                <div>
                                                    <p className="mb-1.5 text-[11px] font-medium text-[#94a3b8]">
                                                        Pré-visualização
                                                    </p>
                                                    <div className="overflow-hidden rounded-[8px] border border-[#1e293b] bg-white">
                                                        <iframe
                                                            title="Pré-visualização da assinatura HTML"
                                                            sandbox=""
                                                            srcDoc={sanitizedHtmlPreview}
                                                            className="h-36 w-full border-0 bg-white"
                                                        />
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    )}

                                    <label
                                        htmlFor="cfg-sig-replies"
                                        className="flex cursor-pointer items-center gap-2.5 text-xs text-[#cbd5e1]"
                                    >
                                        <Checkbox
                                            id="cfg-sig-replies"
                                            checked={form.assinatura_em_respostas}
                                            onCheckedChange={(checked) =>
                                                setForm((prev) => ({
                                                    ...prev,
                                                    assinatura_em_respostas: checked === true,
                                                }))
                                            }
                                        />
                                        <span>
                                            Inserir assinatura em respostas e encaminhamentos
                                        </span>
                                    </label>
                                </div>
                            )}

                            {activeTab === 'conta' && (
                                <div className="space-y-4">
                                    <div>
                                        <h3 className="text-sm font-semibold text-[#f8fafc]">
                                            Conta
                                        </h3>
                                        <p className="mt-0.5 text-xs text-[#94a3b8]">
                                            Informações da sessão ativa e uso de armazenamento.
                                        </p>
                                    </div>

                                    <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16]/70 p-3.5">
                                        <div className="flex items-center gap-2.5">
                                            <Mail className="h-4 w-4 text-[#3b82f6]" />
                                            <div className="min-w-0">
                                                <p className="text-[11px] text-[#94a3b8]">
                                                    E-mail conectado
                                                </p>
                                                <p className="truncate font-mono text-xs font-medium text-[#f8fafc]">
                                                    {userEmail}
                                                </p>
                                            </div>
                                        </div>
                                    </div>

                                    {quota && (
                                        <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16]/70 p-3.5">
                                            <div className="mb-2 flex items-center justify-between text-xs">
                                                <span className="inline-flex items-center gap-1.5 font-medium text-[#f8fafc]">
                                                    <HardDrive className="h-3.5 w-3.5 text-[#3b82f6]" />
                                                    Uso de armazenamento
                                                </span>
                                                <span className="font-mono text-[11px] text-[#94a3b8]">
                                                    {formatKilobytes(quota.used_kb)} /{' '}
                                                    {formatKilobytes(quota.limit_kb)} (
                                                    {quotaPercent.toFixed(0)}%)
                                                </span>
                                            </div>
                                            <div className="h-2 w-full overflow-hidden rounded-full bg-[#1e293b]">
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

                                    <div className="rounded-[8px] border border-[#ef4444]/30 bg-[#ef4444]/5 p-3.5">
                                        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                            <div>
                                                <p className="text-xs font-semibold text-[#f8fafc]">
                                                    Encerrar conexão do webmail
                                                </p>
                                                <p className="text-[11px] text-[#94a3b8]">
                                                    Remove as credenciais da sessão atual; você
                                                    precisará digitar a senha do e-mail novamente.
                                                </p>
                                            </div>
                                            <Button
                                                type="button"
                                                variant="destructive"
                                                size="sm"
                                                disabled={disconnecting || saving}
                                                onClick={handleDisconnect}
                                                className="shrink-0 rounded-[8px]"
                                            >
                                                {disconnecting ? (
                                                    <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                                ) : (
                                                    <LogOut className="h-3.5 w-3.5" />
                                                )}
                                                Desconectar sessão do e-mail
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>

                    <DialogFooter className="shrink-0 flex-row items-center justify-end gap-2 border-t border-[#1e293b] px-5 py-3.5">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={saving || disconnecting}
                            onClick={() => onOpenChange(false)}
                            className="rounded-[8px] border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                        >
                            Fechar
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={saving || disconnecting}
                            className="rounded-[8px] bg-[#3b82f6] text-white hover:bg-[#2563eb]"
                        >
                            {saving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                            Salvar configurações
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
