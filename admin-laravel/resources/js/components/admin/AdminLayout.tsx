import { ModalForm } from '@/components/admin/ModalForm';
import {
    PasswordRulesChecklist,
    allPasswordRulesValid,
} from '@/components/admin/PasswordRules';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { AdminSharedProps, NavModule } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    BookOpen,
    Boxes,
    CheckCircle2,
    ChevronsLeft,
    ClipboardList,
    CloudUpload,
    Eye,
    EyeOff,
    Gem,
    Handshake,
    Inbox,
    KeyRound,
    LogOut,
    Menu,
    Newspaper,
    PieChart,
    Receipt,
    Server,
    ShieldCheck,
    Tag,
    Users,
    Webhook,
    X,
} from 'lucide-react';
import * as React from 'react';

const GROUP_LABELS: Record<'geral' | 'loja' | 'rede', string> = {
    geral: 'Geral',
    loja: 'Loja & Vendas',
    rede: 'Rede & Comunidade',
};

const MODULE_ICONS: Record<string, React.ComponentType<{ className?: string }>> = {
    dashboard: PieChart,
    email: Inbox,
    logs: ClipboardList,
    usuarios: ShieldCheck,
    upload: CloudUpload,
    pedidos: Receipt,
    vips: Gem,
    chaves: KeyRound,
    cupons: Tag,
    servidores: Server,
    modpacks: Boxes,
    equipe: Users,
    parceiros: Handshake,
    wiki: BookOpen,
    noticias: Newspaper,
    webhooks: Webhook,
};

export interface AdminLayoutProps {
    title: string;
    subtitle?: string;
    activeModule?: string;
    actions?: React.ReactNode;
    fullBleed?: boolean;
    children: React.ReactNode;
}

export function AdminLayout({
    title,
    subtitle,
    activeModule,
    actions,
    fullBleed = false,
    children,
}: AdminLayoutProps) {
    const { auth, flash, navModules = [] } = usePage<AdminSharedProps>().props;
    const user = auth.user;

    const [collapsed, setCollapsed] = React.useState<boolean>(() => {
        if (typeof window === 'undefined') return false;
        return window.localStorage.getItem('admin_sidebar_collapsed') === '1';
    });
    const [mobileOpen, setMobileOpen] = React.useState(false);
    const [toast, setToast] = React.useState<{ type: 'success' | 'error'; message: string } | null>(
        null,
    );
    const [pwdOpen, setPwdOpen] = React.useState(false);
    const [showPwd, setShowPwd] = React.useState({
        atual: false,
        nova: false,
        conf: false,
    });

    const pwdForm = useForm({
        senha_atual: '',
        nova_senha: '',
        nova_senha_confirmation: '',
    });

    React.useEffect(() => {
        if (flash?.success) {
            setToast({ type: 'success', message: flash.success });
        } else if (flash?.error) {
            setToast({ type: 'error', message: flash.error });
        }
    }, [flash?.success, flash?.error]);

    React.useEffect(() => {
        if (!toast) return;
        const timer = window.setTimeout(() => setToast(null), 5000);
        return () => window.clearTimeout(timer);
    }, [toast]);

    const toggleCollapse = () => {
        setCollapsed((prev) => {
            const next = !prev;
            window.localStorage.setItem('admin_sidebar_collapsed', next ? '1' : '0');
            return next;
        });
    };

    const handlePasswordOpenChange = (open: boolean) => {
        setPwdOpen(open);
        if (!open) {
            pwdForm.reset();
            pwdForm.clearErrors();
            setShowPwd({ atual: false, nova: false, conf: false });
        }
    };

    const submitPassword = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        pwdForm.post(route('admin.conta.password'), {
            preserveScroll: true,
            onSuccess: () => {
                handlePasswordOpenChange(false);
            },
        });
    };

    const groupedModules = React.useMemo(() => {
        const order: Array<'geral' | 'loja' | 'rede'> = ['geral', 'loja', 'rede'];
        return order
            .map((g) => ({
                key: g,
                label: GROUP_LABELS[g],
                items: navModules.filter((m: NavModule) => m.grupo === g),
            }))
            .filter((g) => g.items.length > 0);
    }, [navModules]);

    const homeHref = navModules.some((m) => m.key === 'dashboard')
        ? '/admin/dashboard'
        : '/admin/email';

    const nick = user?.nick || user?.usuario || 'Admin';
    const cargo = user?.cargo || 'Equipe';

    return (
        <>
            <Head title={title} />

            <div className="flex min-h-screen w-full bg-[#090d16] text-[#f8fafc]">
                {/* Mobile overlay */}
                {mobileOpen && (
                    <div
                        className="fixed inset-0 z-40 bg-black/70 lg:hidden"
                        onClick={() => setMobileOpen(false)}
                        aria-hidden="true"
                    />
                )}

                {/* Sidebar */}
                <aside
                    className={cn(
                        'fixed inset-y-0 left-0 z-50 flex h-screen flex-col border-r border-[#1e293b] bg-[#090d16] transition-[width,transform] duration-200 lg:sticky lg:top-0 lg:z-30 lg:translate-x-0',
                        mobileOpen ? 'translate-x-0' : '-translate-x-full',
                        collapsed ? 'w-[232px] lg:w-16' : 'w-[232px]',
                    )}
                >
                    {/* Brand Header */}
                    <div
                        className={cn(
                            'flex shrink-0 items-center justify-between gap-2 px-3.5',
                            collapsed
                                ? 'lg:flex-col lg:justify-center lg:px-2 lg:pt-3 lg:pb-2'
                                : 'h-[60px]',
                        )}
                    >
                        <Link
                            href={homeHref}
                            className="flex min-w-0 items-center gap-2.5 text-decoration-none"
                            title="Rede Nerd"
                        >
                            <img
                                src="/assets/images/logo.webp"
                                alt="Rede Nerd"
                                className="h-[26px] w-[26px] shrink-0 rounded-[6px] object-contain"
                            />
                            <span
                                className={cn(
                                    'truncate text-[0.94rem] font-bold tracking-tight text-[#f8fafc]',
                                    collapsed && 'lg:hidden',
                                )}
                            >
                                Rede Nerd
                            </span>
                        </Link>

                        <button
                            type="button"
                            onClick={toggleCollapse}
                            title={collapsed ? 'Expandir menu' : 'Recolher menu'}
                            aria-label={collapsed ? 'Expandir menu lateral' : 'Recolher menu lateral'}
                            className="hidden h-7 w-7 shrink-0 items-center justify-center rounded-[6px] text-[#94a3b8] transition-colors hover:bg-white/[0.07] hover:text-[#f8fafc] lg:inline-flex"
                        >
                            <ChevronsLeft
                                className={cn(
                                    'h-4 w-4 transition-transform duration-200',
                                    collapsed && 'rotate-180',
                                )}
                            />
                        </button>
                    </div>

                    {/* Nav */}
                    <nav
                        className={cn(
                            'flex min-h-0 flex-1 flex-col gap-0.5 overflow-x-hidden overflow-y-auto px-2.5 pb-3.5',
                            collapsed && 'lg:items-center lg:px-2',
                        )}
                    >
                        {groupedModules.map((group) => (
                            <React.Fragment key={group.key}>
                                <span
                                    className={cn(
                                        'mt-2 px-2.5 pt-2 pb-1 text-[0.72rem] font-medium text-[#94a3b8]/75 first:mt-0 first:pt-1',
                                        collapsed && 'lg:hidden',
                                    )}
                                >
                                    {group.label}
                                </span>

                                {group.items.map((mod) => {
                                    const Icon = MODULE_ICONS[mod.key] ?? PieChart;
                                    const isActive =
                                        activeModule === mod.key ||
                                        (mod.key === 'equipe' && activeModule === 'equipe_manage') ||
                                        (mod.key === 'wiki' && activeModule === 'wiki_categorias');

                                    return (
                                        <Link
                                            key={mod.key}
                                            href={mod.href}
                                            title={mod.label}
                                            onClick={() => setMobileOpen(false)}
                                            className={cn(
                                                'flex items-center gap-2.5 rounded-[7px] px-2.5 py-[0.46rem] text-[0.83rem] font-medium transition-colors',
                                                isActive
                                                    ? 'bg-white/[0.08] font-semibold text-white'
                                                    : 'text-[#94a3b8] hover:bg-white/[0.05] hover:text-[#f8fafc]',
                                                collapsed && 'lg:h-9 lg:w-10 lg:justify-center lg:p-0',
                                            )}
                                        >
                                            <Icon
                                                className={cn(
                                                    'h-4 w-4 shrink-0',
                                                    isActive ? 'text-[#3b82f6]' : 'opacity-75',
                                                )}
                                            />
                                            <span className={cn('truncate', collapsed && 'lg:hidden')}>
                                                {mod.label}
                                            </span>
                                        </Link>
                                    );
                                })}
                            </React.Fragment>
                        ))}
                    </nav>

                    {/* Footer User & Actions */}
                    <div
                        className={cn(
                            'mt-auto flex shrink-0 items-center justify-between gap-2 border-t border-[#1e293b] px-3.5 py-3',
                            collapsed && 'lg:flex-col lg:px-2 lg:py-2.5',
                        )}
                    >
                        <div className="flex min-w-0 items-center gap-2" title={`${nick} — ${cargo}`}>
                            <img
                                src={`https://mc-heads.net/avatar/${encodeURIComponent(nick)}`}
                                alt={nick}
                                onError={(e) => {
                                    e.currentTarget.src = 'https://mc-heads.net/avatar/MHF_Steve';
                                }}
                                className="h-7 w-7 shrink-0 rounded-[6px] border border-[#1e293b] bg-[#111827] [image-rendering:pixelated]"
                            />
                            <div className={cn('min-w-0', collapsed && 'lg:hidden')}>
                                <p className="truncate text-[0.8rem] leading-tight font-semibold text-[#f8fafc]">
                                    {nick}
                                </p>
                                <p className="truncate text-[0.68rem] text-[#94a3b8]">{cargo}</p>
                            </div>
                        </div>

                        <div
                            className={cn(
                                'flex shrink-0 items-center gap-0.5',
                                collapsed && 'lg:flex-col lg:gap-1',
                            )}
                        >
                            <button
                                type="button"
                                onClick={() => handlePasswordOpenChange(true)}
                                title="Alterar minha senha"
                                aria-label="Alterar minha senha"
                                className="inline-flex h-7 w-7 items-center justify-center rounded-[6px] text-[#94a3b8] transition-colors hover:bg-white/[0.08] hover:text-[#f8fafc]"
                            >
                                <KeyRound className="h-3.5 w-3.5" />
                            </button>
                            <button
                                type="button"
                                onClick={() => router.post(route('admin.logout'))}
                                title="Sair do Painel"
                                aria-label="Sair do Painel"
                                className="inline-flex h-7 w-7 items-center justify-center rounded-[6px] text-[#94a3b8] transition-colors hover:bg-[#ef4444]/15 hover:text-[#ef4444]"
                            >
                                <LogOut className="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>
                </aside>

                {/* Main Column */}
                <div className="flex min-w-0 flex-1 flex-col bg-[#090d16]">
                    {/* Sticky Non-wrapping Topbar (>= 576px) */}
                    <header className="sticky top-0 z-20 flex min-h-[60px] flex-wrap items-center justify-between gap-3 border-b border-[#1e293b] bg-[#090d16] px-4 py-2.5 sm:flex-nowrap sm:px-6">
                        <div className="flex min-w-0 flex-1 items-center gap-3">
                            <button
                                type="button"
                                onClick={() => setMobileOpen(true)}
                                aria-label="Abrir menu lateral"
                                className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-[6px] border border-[#1e293b] text-[#f8fafc] hover:bg-[#111827] lg:hidden"
                            >
                                <Menu className="h-4 w-4" />
                            </button>
                            <div className="min-w-0 flex-1">
                                <h1 className="truncate text-[1.05rem] leading-snug font-bold text-[#f8fafc]">
                                    {title}
                                </h1>
                                {subtitle && (
                                    <p className="truncate text-[0.78rem] leading-snug text-[#94a3b8]">
                                        {subtitle}
                                    </p>
                                )}
                            </div>
                        </div>

                        {actions && (
                            <div className="flex shrink-0 flex-wrap items-center gap-2 sm:flex-nowrap">
                                {actions}
                            </div>
                        )}
                    </header>

                    {/* Flash Toast */}
                    {toast && (
                        <div className="fixed top-4 right-4 z-50 flex max-w-sm items-start gap-2.5 rounded-[8px] border border-[#1e293b] bg-[#111827] px-4 py-3 text-sm text-[#f8fafc]">
                            {toast.type === 'success' ? (
                                <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-[#10b981]" />
                            ) : (
                                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-[#ef4444]" />
                            )}
                            <span className="flex-1 text-xs leading-relaxed">{toast.message}</span>
                            <button
                                type="button"
                                onClick={() => setToast(null)}
                                className="text-[#94a3b8] hover:text-[#f8fafc]"
                                aria-label="Fechar aviso"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        </div>
                    )}

                    {/* Content */}
                    <main className={cn('min-w-0 flex-1', !fullBleed && 'p-4 sm:p-6')}>
                        {children}
                    </main>
                </div>
            </div>

            {/* Change Password Floating Dialog */}
            <ModalForm
                open={pwdOpen}
                onOpenChange={handlePasswordOpenChange}
                title="Alterar Minha Senha"
                onSubmit={submitPassword}
                processing={pwdForm.processing}
                submitDisabled={
                    !pwdForm.data.senha_atual ||
                    !allPasswordRulesValid(
                        pwdForm.data.nova_senha,
                        pwdForm.data.nova_senha_confirmation,
                    )
                }
                submitLabel="Salvar Senha"
                size="md"
            >
                <div className="space-y-4">
                    <div>
                        <div className="mb-1 flex items-center justify-between">
                            <label
                                htmlFor="conta-senha-atual"
                                className="text-xs font-medium text-[#94a3b8]"
                            >
                                Senha Atual
                            </label>
                            <Link
                                href={route('admin.password.request')}
                                className="text-xs text-[#3b82f6] hover:underline"
                            >
                                Esqueci minha senha
                            </Link>
                        </div>
                        <div className="relative">
                            <Input
                                id="conta-senha-atual"
                                type={showPwd.atual ? 'text' : 'password'}
                                value={pwdForm.data.senha_atual}
                                onChange={(e) => pwdForm.setData('senha_atual', e.target.value)}
                                required
                                autoComplete="current-password"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] pr-9 text-sm text-[#f8fafc]"
                            />
                            <button
                                type="button"
                                onClick={() => setShowPwd((p) => ({ ...p, atual: !p.atual }))}
                                className="absolute top-1/2 right-2.5 -translate-y-1/2 text-[#94a3b8] hover:text-[#f8fafc]"
                                aria-label="Mostrar ou ocultar senha atual"
                            >
                                {showPwd.atual ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                            </button>
                        </div>
                        {pwdForm.errors.senha_atual && (
                            <p className="mt-1 text-xs text-[#ef4444]">{pwdForm.errors.senha_atual}</p>
                        )}
                    </div>

                    <div>
                        <label
                            htmlFor="conta-nova-senha"
                            className="mb-1 block text-xs font-medium text-[#94a3b8]"
                        >
                            Nova Senha
                        </label>
                        <div className="relative">
                            <Input
                                id="conta-nova-senha"
                                type={showPwd.nova ? 'text' : 'password'}
                                value={pwdForm.data.nova_senha}
                                onChange={(e) => pwdForm.setData('nova_senha', e.target.value)}
                                required
                                autoComplete="new-password"
                                placeholder="Mín. 8 caracteres, 1 número e 1 especial"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] pr-9 text-sm text-[#f8fafc]"
                            />
                            <button
                                type="button"
                                onClick={() => setShowPwd((p) => ({ ...p, nova: !p.nova }))}
                                className="absolute top-1/2 right-2.5 -translate-y-1/2 text-[#94a3b8] hover:text-[#f8fafc]"
                                aria-label="Mostrar ou ocultar nova senha"
                            >
                                {showPwd.nova ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                            </button>
                        </div>
                        {pwdForm.errors.nova_senha && (
                            <p className="mt-1 text-xs text-[#ef4444]">{pwdForm.errors.nova_senha}</p>
                        )}
                        <PasswordRulesChecklist
                            password={pwdForm.data.nova_senha}
                            confirm={pwdForm.data.nova_senha_confirmation}
                        />
                    </div>

                    <div>
                        <label
                            htmlFor="conta-confirmar-senha"
                            className="mb-1 block text-xs font-medium text-[#94a3b8]"
                        >
                            Confirmar Nova Senha
                        </label>
                        <div className="relative">
                            <Input
                                id="conta-confirmar-senha"
                                type={showPwd.conf ? 'text' : 'password'}
                                value={pwdForm.data.nova_senha_confirmation}
                                onChange={(e) =>
                                    pwdForm.setData('nova_senha_confirmation', e.target.value)
                                }
                                required
                                autoComplete="new-password"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] pr-9 text-sm text-[#f8fafc]"
                            />
                            <button
                                type="button"
                                onClick={() => setShowPwd((p) => ({ ...p, conf: !p.conf }))}
                                className="absolute top-1/2 right-2.5 -translate-y-1/2 text-[#94a3b8] hover:text-[#f8fafc]"
                                aria-label="Mostrar ou ocultar confirmação de senha"
                            >
                                {showPwd.conf ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                            </button>
                        </div>
                    </div>
                </div>
            </ModalForm>
        </>
    );
}
