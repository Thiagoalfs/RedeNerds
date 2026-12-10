import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Link, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    Eye,
    EyeOff,
    Loader2,
    Lock,
    Mail,
    Users,
} from 'lucide-react';
import * as React from 'react';

export interface ConnectMailboxCardProps {
    userEmail: string;
    connectionError: string | null;
}

export function ConnectMailboxCard({
    userEmail,
    connectionError,
}: ConnectMailboxCardProps) {
    const [showPassword, setShowPassword] = React.useState(false);

    const form = useForm({
        senha: '',
    });

    const trimmedEmail = (userEmail ?? '').trim();
    const errorMessage =
        form.errors.senha ||
        (form.errors as Record<string, string | undefined>).email ||
        connectionError;

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!trimmedEmail || !form.data.senha) return;
        form.post('/admin/email/conectar', {
            preserveScroll: true,
        });
    };

    return (
        <div className="flex min-h-[calc(100dvh-60px)] w-full items-center justify-center bg-[#090d16] p-4 sm:p-6">
            <div className="w-full max-w-md rounded-[12px] border border-[#1e293b] bg-[#111827] p-6 shadow-xl">
                <div className="mb-6 flex items-center gap-3.5">
                    <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-[10px] border border-[#3b82f6]/30 bg-[#3b82f6]/15 text-[#3b82f6]">
                        <Mail className="h-5 w-5" />
                    </div>
                    <div className="min-w-0">
                        <h2 className="text-base font-semibold text-[#f8fafc]">
                            Conectar Webmail
                        </h2>
                        <p className="text-xs text-[#94a3b8]">
                            Acesse sua caixa de entrada corporativa diretamente no painel.
                        </p>
                    </div>
                </div>

                {!trimmedEmail ? (
                    <div className="space-y-4">
                        <div className="flex items-start gap-3 rounded-[8px] border border-amber-500/30 bg-amber-500/10 p-3.5 text-xs text-amber-200">
                            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-amber-400" />
                            <div className="space-y-1">
                                <p className="font-semibold text-amber-100">
                                    Nenhum e-mail vinculado à sua conta
                                </p>
                                <p className="leading-relaxed text-amber-200/85">
                                    Para acessar o webmail, vincule um endereço de e-mail ao seu
                                    usuário na página de Usuários do painel.
                                </p>
                            </div>
                        </div>

                        <Button
                            asChild
                            className="w-full rounded-[8px] bg-[#3b82f6] text-white hover:bg-[#2563eb]"
                        >
                            <Link href="/admin/usuarios">
                                <Users className="h-4 w-4" />
                                Ir para Usuários
                            </Link>
                        </Button>
                    </div>
                ) : (
                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div>
                            <label className="mb-1.5 block text-xs font-medium text-[#94a3b8]">
                                Conta de E-mail
                            </label>
                            <div className="flex h-9 items-center gap-2.5 rounded-[8px] border border-[#1e293b] bg-[#090d16]/80 px-3 text-sm text-[#f8fafc]">
                                <Mail className="h-4 w-4 shrink-0 text-[#3b82f6]" />
                                <span className="truncate font-mono text-xs sm:text-sm">
                                    {trimmedEmail}
                                </span>
                            </div>
                        </div>

                        {errorMessage && (
                            <div className="flex items-start gap-2.5 rounded-[8px] border border-[#ef4444]/35 bg-[#ef4444]/10 p-3 text-xs text-red-200">
                                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-[#ef4444]" />
                                <span className="leading-relaxed">{errorMessage}</span>
                            </div>
                        )}

                        <div>
                            <label
                                htmlFor="webmail-password"
                                className="mb-1.5 block text-xs font-medium text-[#94a3b8]"
                            >
                                Senha do E-mail
                            </label>
                            <div className="relative">
                                <Lock className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-[#94a3b8]" />
                                <Input
                                    id="webmail-password"
                                    type={showPassword ? 'text' : 'password'}
                                    value={form.data.senha}
                                    onChange={(e) => form.setData('senha', e.target.value)}
                                    placeholder="Digite a senha da sua conta de e-mail"
                                    autoComplete="current-password"
                                    autoFocus
                                    required
                                    className="h-10 rounded-[8px] border-[#1e293b] bg-[#090d16] pr-10 pl-9 text-sm text-[#f8fafc] placeholder:text-[#64748b]"
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword((prev) => !prev)}
                                    aria-label={
                                        showPassword ? 'Ocultar senha' : 'Mostrar senha'
                                    }
                                    className="absolute top-1/2 right-2.5 -translate-y-1/2 rounded p-1 text-[#94a3b8] transition-colors hover:text-[#f8fafc]"
                                >
                                    {showPassword ? (
                                        <EyeOff className="h-4 w-4" />
                                    ) : (
                                        <Eye className="h-4 w-4" />
                                    )}
                                </button>
                            </div>
                        </div>

                        <Button
                            type="submit"
                            disabled={form.processing || !form.data.senha}
                            className="h-10 w-full rounded-[8px] bg-[#3b82f6] font-medium text-white hover:bg-[#2563eb]"
                        >
                            {form.processing && <Loader2 className="h-4 w-4 animate-spin" />}
                            Conectar caixa de e-mail
                        </Button>
                    </form>
                )}
            </div>
        </div>
    );
}
