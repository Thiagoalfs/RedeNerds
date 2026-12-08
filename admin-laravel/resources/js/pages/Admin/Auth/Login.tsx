import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { AdminSharedProps } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Eye,
    EyeOff,
    Loader2,
    Lock,
    LogIn,
    User,
} from 'lucide-react';
import * as React from 'react';

export default function Login() {
    const { flash } = usePage<AdminSharedProps>().props;
    const [showPassword, setShowPassword] = React.useState(false);

    const { data, setData, post, processing, errors } = useForm({
        usuario: '',
        senha: '',
    });

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        post(route('admin.login.store'));
    };

    const errorMessage = errors.usuario || errors.senha || flash?.error;

    return (
        <>
            <Head title="Login - Painel Administrativo" />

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
                                Rede Nerd
                            </h1>
                            <p className="text-[0.8rem] text-[#94a3b8]">Painel administrativo</p>
                        </div>
                    </div>

                    {flash?.success && (
                        <div
                            role="status"
                            className="mb-5 flex items-start gap-2 rounded-[6px] border border-[#10b981]/25 bg-[#10b981]/10 px-3.5 py-2.5 text-[0.82rem] text-[#10b981]"
                        >
                            <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>{flash.success}</span>
                        </div>
                    )}

                    {errorMessage && (
                        <div
                            role="alert"
                            className="mb-5 flex items-center gap-2 rounded-[6px] border border-[#ef4444]/25 bg-[#ef4444]/10 px-3.5 py-2.5 text-[0.82rem] text-[#ef4444]"
                        >
                            <AlertCircle className="h-4 w-4 shrink-0" />
                            <span>{errorMessage}</span>
                        </div>
                    )}

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div>
                            <label
                                htmlFor="usuario"
                                className="mb-1.5 block text-[0.78rem] font-medium text-[#94a3b8]"
                            >
                                Usuário ou E-Mail
                            </label>
                            <div className="flex items-center overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#090d16] transition-colors focus-within:border-[#3b82f6] focus-within:bg-[#0c1220]">
                                <span className="flex h-10 w-9 shrink-0 items-center justify-center text-[#94a3b8]">
                                    <User className="h-4 w-4" />
                                </span>
                                <Input
                                    id="usuario"
                                    type="text"
                                    value={data.usuario}
                                    onChange={(e) => setData('usuario', e.target.value)}
                                    placeholder="Seu nick ou e-mail da empresa"
                                    required
                                    autoFocus
                                    autoComplete="username"
                                    autoCapitalize="none"
                                    autoCorrect="off"
                                    spellCheck={false}
                                    className="h-10 border-0 bg-transparent px-2 text-[0.86rem] text-[#f8fafc] placeholder:text-[#64748b] focus-visible:ring-0 focus-visible:ring-offset-0"
                                />
                            </div>
                        </div>

                        <div>
                            <div className="mb-1.5 flex items-center justify-between">
                                <label
                                    htmlFor="senha"
                                    className="text-[0.78rem] font-medium text-[#94a3b8]"
                                >
                                    Senha
                                </label>
                                <Link
                                    href={route('admin.password.request')}
                                    className="text-[0.76rem] text-[#94a3b8] transition-colors hover:text-[#3b82f6]"
                                >
                                    Esqueci minha senha
                                </Link>
                            </div>
                            <div className="flex items-center overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#090d16] transition-colors focus-within:border-[#3b82f6] focus-within:bg-[#0c1220]">
                                <span className="flex h-10 w-9 shrink-0 items-center justify-center text-[#94a3b8]">
                                    <Lock className="h-4 w-4" />
                                </span>
                                <Input
                                    id="senha"
                                    type={showPassword ? 'text' : 'password'}
                                    value={data.senha}
                                    onChange={(e) => setData('senha', e.target.value)}
                                    placeholder="Sua chave de acesso"
                                    required
                                    autoComplete="current-password"
                                    className="h-10 border-0 bg-transparent px-2 text-[0.86rem] text-[#f8fafc] placeholder:text-[#64748b] focus-visible:ring-0 focus-visible:ring-offset-0"
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword((prev) => !prev)}
                                    title="Mostrar ou ocultar senha"
                                    aria-label="Mostrar ou ocultar senha"
                                    className="flex h-10 w-9 shrink-0 items-center justify-center text-[#94a3b8] transition-colors hover:text-[#f8fafc]"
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
                            disabled={processing}
                            className="mt-2 h-10 w-full rounded-[6px] bg-[#3b82f6] text-[0.86rem] font-semibold text-white hover:bg-[#2563eb]"
                        >
                            {processing ? (
                                <>
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                    <span>Autenticando...</span>
                                </>
                            ) : (
                                <>
                                    <LogIn className="h-4 w-4" />
                                    <span>Entrar no Painel</span>
                                </>
                            )}
                        </Button>
                    </form>
                </main>
            </div>
        </>
    );
}
