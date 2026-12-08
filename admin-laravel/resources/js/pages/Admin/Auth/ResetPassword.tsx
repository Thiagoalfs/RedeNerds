import {
    PasswordRulesChecklist,
    allPasswordRulesValid,
} from '@/components/admin/PasswordRules';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Head, Link, useForm } from '@inertiajs/react';
import { AlertCircle, Eye, EyeOff, KeyRound, Loader2, Lock, ShieldCheck } from 'lucide-react';
import * as React from 'react';

interface ResetPasswordProps {
    token: string;
    valid: boolean;
    nick: string | null;
}

export default function ResetPassword({ token, valid, nick }: ResetPasswordProps) {
    const [showPwd, setShowPwd] = React.useState({ nova: false, conf: false });

    const { data, setData, post, processing, errors } = useForm({
        token,
        nova_senha: '',
        nova_senha_confirmation: '',
    });

    const canSubmit = allPasswordRulesValid(data.nova_senha, data.nova_senha_confirmation);

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!canSubmit) return;
        post(route('admin.password.update'));
    };

    const errorMessage = errors.token || errors.nova_senha;

    return (
        <>
            <Head title="Redefinir Senha - Painel Administrativo" />

            <div className="flex min-h-screen w-full flex-col items-center justify-center bg-[#090d16] px-4 py-6 text-[#f8fafc]">
                <main className="w-full max-w-[400px] rounded-[8px] border border-[#1e293b] bg-[#090d16] p-6">
                    <div className="mb-6 flex items-center gap-3">
                        <img
                            src="/assets/images/logo.webp"
                            alt="Rede Nerd"
                            className="h-9 w-9 shrink-0 rounded-[6px] object-contain"
                        />
                        <div>
                            <h1 className="text-[1.15rem] leading-tight font-bold tracking-tight text-[#f8fafc]">
                                Redefinir Senha
                            </h1>
                            <p className="text-[0.8rem] text-[#94a3b8]">Painel administrativo</p>
                        </div>
                    </div>

                    {!valid ? (
                        <div className="space-y-4">
                            <div
                                role="alert"
                                className="flex items-center gap-2 rounded-[6px] border border-[#ef4444]/25 bg-[#ef4444]/10 px-3.5 py-2.5 text-[0.82rem] text-[#ef4444]"
                            >
                                <AlertCircle className="h-4 w-4 shrink-0" />
                                <span>Link de redefinição inválido ou expirado.</span>
                            </div>

                            <Button
                                asChild
                                variant="outline"
                                className="h-10 w-full rounded-[6px] border-[#1e293b] bg-[#111827] text-[0.86rem] text-[#f8fafc] hover:bg-[#1e293b]"
                            >
                                <Link href={route('admin.login')}>Voltar ao Login</Link>
                            </Button>
                        </div>
                    ) : (
                        <>
                            {nick && (
                                <div className="mb-5 flex items-center gap-3 rounded-[6px] border border-[#1e293b] bg-[#111827] px-3 py-2.5">
                                    <img
                                        src={`https://mc-heads.net/avatar/${encodeURIComponent(nick)}`}
                                        alt={nick}
                                        onError={(e) => {
                                            e.currentTarget.src =
                                                'https://mc-heads.net/avatar/MHF_Steve';
                                        }}
                                        className="h-8 w-8 shrink-0 rounded-[6px] border border-[#1e293b] [image-rendering:pixelated]"
                                    />
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-semibold text-[#f8fafc]">
                                            {nick}
                                        </p>
                                        <p className="text-xs text-[#94a3b8]">
                                            Conta vinculada ao painel
                                        </p>
                                    </div>
                                </div>
                            )}

                            {errorMessage && (
                                <div
                                    role="alert"
                                    className="mb-4 flex items-center gap-2 rounded-[6px] border border-[#ef4444]/25 bg-[#ef4444]/10 px-3.5 py-2.5 text-[0.82rem] text-[#ef4444]"
                                >
                                    <AlertCircle className="h-4 w-4 shrink-0" />
                                    <span>{errorMessage}</span>
                                </div>
                            )}

                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div>
                                    <label
                                        htmlFor="nova_senha"
                                        className="mb-1.5 block text-[0.78rem] font-medium text-[#94a3b8]"
                                    >
                                        Nova Senha
                                    </label>
                                    <div className="flex items-center overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#090d16] transition-colors focus-within:border-[#3b82f6] focus-within:bg-[#0c1220]">
                                        <span className="flex h-10 w-9 shrink-0 items-center justify-center text-[#94a3b8]">
                                            <Lock className="h-4 w-4" />
                                        </span>
                                        <Input
                                            id="nova_senha"
                                            type={showPwd.nova ? 'text' : 'password'}
                                            value={data.nova_senha}
                                            onChange={(e) => setData('nova_senha', e.target.value)}
                                            placeholder="Crie uma senha forte"
                                            required
                                            autoComplete="new-password"
                                            className="h-10 border-0 bg-transparent px-2 text-[0.86rem] text-[#f8fafc] placeholder:text-[#64748b] focus-visible:ring-0 focus-visible:ring-offset-0"
                                        />
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setShowPwd((p) => ({ ...p, nova: !p.nova }))
                                            }
                                            className="flex h-10 w-9 shrink-0 items-center justify-center text-[#94a3b8] hover:text-[#f8fafc]"
                                            aria-label="Mostrar ou ocultar nova senha"
                                        >
                                            {showPwd.nova ? (
                                                <EyeOff className="h-4 w-4" />
                                            ) : (
                                                <Eye className="h-4 w-4" />
                                            )}
                                        </button>
                                    </div>
                                </div>

                                <div>
                                    <label
                                        htmlFor="nova_senha_confirmation"
                                        className="mb-1.5 block text-[0.78rem] font-medium text-[#94a3b8]"
                                    >
                                        Confirmar Nova Senha
                                    </label>
                                    <div className="flex items-center overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#090d16] transition-colors focus-within:border-[#3b82f6] focus-within:bg-[#0c1220]">
                                        <span className="flex h-10 w-9 shrink-0 items-center justify-center text-[#94a3b8]">
                                            <ShieldCheck className="h-4 w-4" />
                                        </span>
                                        <Input
                                            id="nova_senha_confirmation"
                                            type={showPwd.conf ? 'text' : 'password'}
                                            value={data.nova_senha_confirmation}
                                            onChange={(e) =>
                                                setData('nova_senha_confirmation', e.target.value)
                                            }
                                            placeholder="Repita a nova senha"
                                            required
                                            autoComplete="new-password"
                                            className="h-10 border-0 bg-transparent px-2 text-[0.86rem] text-[#f8fafc] placeholder:text-[#64748b] focus-visible:ring-0 focus-visible:ring-offset-0"
                                        />
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setShowPwd((p) => ({ ...p, conf: !p.conf }))
                                            }
                                            className="flex h-10 w-9 shrink-0 items-center justify-center text-[#94a3b8] hover:text-[#f8fafc]"
                                            aria-label="Mostrar ou ocultar confirmação de senha"
                                        >
                                            {showPwd.conf ? (
                                                <EyeOff className="h-4 w-4" />
                                            ) : (
                                                <Eye className="h-4 w-4" />
                                            )}
                                        </button>
                                    </div>

                                    <PasswordRulesChecklist
                                        password={data.nova_senha}
                                        confirm={data.nova_senha_confirmation}
                                    />
                                </div>

                                <Button
                                    type="submit"
                                    disabled={processing || !canSubmit}
                                    className="mt-2 h-10 w-full rounded-[6px] bg-[#3b82f6] text-[0.86rem] font-semibold text-white hover:bg-[#2563eb]"
                                >
                                    {processing ? (
                                        <>
                                            <Loader2 className="h-4 w-4 animate-spin" />
                                            <span>Salvando...</span>
                                        </>
                                    ) : (
                                        <>
                                            <KeyRound className="h-4 w-4" />
                                            <span>Salvar Nova Senha</span>
                                        </>
                                    )}
                                </Button>
                            </form>
                        </>
                    )}
                </main>
            </div>
        </>
    );
}
