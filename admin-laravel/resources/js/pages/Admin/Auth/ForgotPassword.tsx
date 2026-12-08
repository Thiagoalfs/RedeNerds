import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { AdminSharedProps } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Loader2, LogIn, Send, User } from 'lucide-react';
import * as React from 'react';

export default function ForgotPassword() {
    const { flash } = usePage<AdminSharedProps>().props;
    const { data, setData, post, processing, errors } = useForm({
        identificador: '',
    });

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        post(route('admin.password.email'));
    };

    return (
        <>
            <Head title="Esqueci Minha Senha - Painel Administrativo" />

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
                                Esqueci Minha Senha
                            </h1>
                            <p className="text-[0.8rem] text-[#94a3b8]">Painel administrativo</p>
                        </div>
                    </div>

                    {flash?.success ? (
                        <div className="space-y-4">
                            <div
                                role="status"
                                className="flex items-start gap-2 rounded-[6px] border border-[#10b981]/25 bg-[#10b981]/10 px-3.5 py-3 text-[0.82rem] text-[#10b981]"
                            >
                                <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" />
                                <span>{flash.success}</span>
                            </div>

                            <Button
                                asChild
                                className="h-10 w-full rounded-[6px] bg-[#3b82f6] text-[0.86rem] font-semibold text-white hover:bg-[#2563eb]"
                            >
                                <Link href={route('admin.login')}>
                                    <LogIn className="h-4 w-4" />
                                    <span>Voltar para o Login</span>
                                </Link>
                            </Button>
                        </div>
                    ) : (
                        <>
                            {(errors.identificador || flash?.error) && (
                                <div
                                    role="alert"
                                    className="mb-5 flex items-center gap-2 rounded-[6px] border border-[#ef4444]/25 bg-[#ef4444]/10 px-3.5 py-2.5 text-[0.82rem] text-[#ef4444]"
                                >
                                    <AlertCircle className="h-4 w-4 shrink-0" />
                                    <span>{errors.identificador || flash?.error}</span>
                                </div>
                            )}

                            <form onSubmit={handleSubmit} className="space-y-5">
                                <div>
                                    <div className="mb-1.5 flex items-center justify-between gap-2">
                                        <label
                                            htmlFor="identificador"
                                            className="text-[0.78rem] font-medium text-[#94a3b8]"
                                        >
                                            Usuário ou E-Mail da Empresa
                                        </label>
                                        <Link
                                            href={route('admin.login')}
                                            className="shrink-0 text-[0.76rem] text-[#94a3b8] transition-colors hover:text-[#3b82f6]"
                                        >
                                            Voltar ao login
                                        </Link>
                                    </div>
                                    <div className="flex items-center overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#090d16] transition-colors focus-within:border-[#3b82f6] focus-within:bg-[#0c1220]">
                                        <span className="flex h-10 w-9 shrink-0 items-center justify-center text-[#94a3b8]">
                                            <User className="h-4 w-4" />
                                        </span>
                                        <Input
                                            id="identificador"
                                            type="text"
                                            value={data.identificador}
                                            onChange={(e) => setData('identificador', e.target.value)}
                                            placeholder="Seu nick ou e-mail da empresa"
                                            required
                                            autoFocus
                                            className="h-10 border-0 bg-transparent px-2 text-[0.86rem] text-[#f8fafc] placeholder:text-[#64748b] focus-visible:ring-0 focus-visible:ring-offset-0"
                                        />
                                    </div>
                                </div>

                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="h-10 w-full rounded-[6px] bg-[#3b82f6] text-[0.86rem] font-semibold text-white hover:bg-[#2563eb]"
                                >
                                    {processing ? (
                                        <>
                                            <Loader2 className="h-4 w-4 animate-spin" />
                                            <span>Enviando...</span>
                                        </>
                                    ) : (
                                        <>
                                            <Send className="h-4 w-4" />
                                            <span>Enviar Link de Redefinição</span>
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
