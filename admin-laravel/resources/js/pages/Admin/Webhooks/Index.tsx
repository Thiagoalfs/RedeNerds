import { AdminLayout } from '@/components/admin/AdminLayout';
import { StatusBadge } from '@/components/admin/StatusBadge';
import { UnsavedBar } from '@/components/admin/UnsavedBar';
import { Input } from '@/components/ui/input';
import { useForm } from '@inertiajs/react';
import { Server, Webhook } from 'lucide-react';
import * as React from 'react';

interface WebhookServerRow {
    id: number;
    servername: string;
    nome: string;
    icon: string | null;
    themecolor: string;
    enabled: boolean;
    discord_role_id: string;
    webhook_anuncios: string;
    webhook_atualizacoes: string;
}

interface WebhooksIndexProps {
    servidores: WebhookServerRow[];
}

type ServerPayload = {
    servidor_id: number;
    webhook_anuncios: string;
    webhook_atualizacoes: string;
    discord_role_id: string;
};

export default function WebhooksIndex({ servidores }: WebhooksIndexProps) {
    const initialServers = React.useMemo<ServerPayload[]>(
        () =>
            servidores.map((s) => ({
                servidor_id: s.id,
                webhook_anuncios: s.webhook_anuncios,
                webhook_atualizacoes: s.webhook_atualizacoes,
                discord_role_id: s.discord_role_id,
            })),
        [servidores],
    );

    const form = useForm<{ servers: ServerPayload[] }>({
        servers: initialServers,
    });

    React.useEffect(() => {
        form.setDefaults({ servers: initialServers });
        form.setData('servers', initialServers);
    }, [initialServers]);

    const updateField = (index: number, field: keyof Omit<ServerPayload, 'servidor_id'>, value: string) => {
        const next = form.data.servers.map((item, i) =>
            i === index ? { ...item, [field]: value } : item,
        );
        form.setData('servers', next);
    };

    const handleSave = () => {
        form.put(route('admin.webhooks.update'), {
            preserveScroll: true,
        });
    };

    const handleDiscard = () => {
        form.reset();
        form.clearErrors();
    };

    const completedCount = form.data.servers.filter(
        (s) => s.webhook_anuncios.trim() !== '' && s.webhook_atualizacoes.trim() !== '',
    ).length;

    const getError = (idx: number, field: string): string | undefined =>
        (form.errors as Record<string, string | undefined>)[`servers.${idx}.${field}`];

    return (
        <AdminLayout
            title="Webhooks do Discord"
            subtitle={`${servidores.length} servidores • ${completedCount} completos`}
            activeModule="webhooks"
        >
            {servidores.length === 0 ? (
                <div className="flex flex-col items-center justify-center rounded-[8px] border border-[#1e293b] bg-[#090d16] px-6 py-12 text-center">
                    <Webhook className="mb-2 h-8 w-8 text-[#94a3b8]" />
                    <p className="text-sm font-medium text-[#f8fafc]">Nenhum servidor cadastrado.</p>
                </div>
            ) : (
                <div className="space-y-4 pb-20">
                    {servidores.map((srv, idx) => {
                        const row = form.data.servers[idx] ?? {
                            servidor_id: srv.id,
                            webhook_anuncios: '',
                            webhook_atualizacoes: '',
                            discord_role_id: '',
                        };
                        const hasAn = row.webhook_anuncios.trim() !== '';
                        const hasAt = row.webhook_atualizacoes.trim() !== '';

                        return (
                            <div
                                key={srv.id}
                                className="rounded-[8px] border border-[#1e293b] bg-[#090d16] p-4"
                            >
                                <div className="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-[#1e293b] pb-3">
                                    <div className="flex items-center gap-2.5">
                                        <span
                                            className="inline-flex h-8 w-8 items-center justify-center rounded-[6px] text-white"
                                            style={{ backgroundColor: srv.themecolor || '#3b82f6' }}
                                        >
                                            <Server className="h-4 w-4" />
                                        </span>
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <h2 className="text-sm font-bold text-[#f8fafc]">
                                                    {srv.servername}
                                                </h2>
                                                {!srv.enabled && (
                                                    <StatusBadge tone="neutral" label="Oculto" />
                                                )}
                                            </div>
                                            <p className="text-xs text-[#94a3b8]">
                                                Canais de Anúncios e Atualizações no Discord
                                            </p>
                                        </div>
                                    </div>

                                    {hasAn && hasAt ? (
                                        <StatusBadge tone="success" label="Ambos configurados" />
                                    ) : hasAn || hasAt ? (
                                        <StatusBadge tone="warning" label="Configuração parcial" />
                                    ) : (
                                        <StatusBadge tone="danger" label="Nenhum vinculado" />
                                    )}
                                </div>

                                <div className="grid grid-cols-1 gap-3 lg:grid-cols-3">
                                    <div>
                                        <label
                                            htmlFor={`wh-anuncios-${srv.id}`}
                                            className="mb-1 block text-xs font-medium text-[#94a3b8]"
                                        >
                                            Webhook de Anúncios
                                        </label>
                                        <Input
                                            id={`wh-anuncios-${srv.id}`}
                                            type="url"
                                            value={row.webhook_anuncios}
                                            onChange={(e) =>
                                                updateField(idx, 'webhook_anuncios', e.target.value)
                                            }
                                            placeholder="https://discord.com/api/webhooks/..."
                                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#111827] font-mono text-xs text-[#f8fafc]"
                                        />
                                        {getError(idx, 'webhook_anuncios') && (
                                            <p className="mt-1 text-xs text-[#ef4444]">
                                                {getError(idx, 'webhook_anuncios')}
                                            </p>
                                        )}
                                    </div>

                                    <div>
                                        <label
                                            htmlFor={`wh-atualizacoes-${srv.id}`}
                                            className="mb-1 block text-xs font-medium text-[#94a3b8]"
                                        >
                                            Webhook de Atualizações
                                        </label>
                                        <Input
                                            id={`wh-atualizacoes-${srv.id}`}
                                            type="url"
                                            value={row.webhook_atualizacoes}
                                            onChange={(e) =>
                                                updateField(idx, 'webhook_atualizacoes', e.target.value)
                                            }
                                            placeholder="https://discord.com/api/webhooks/..."
                                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#111827] font-mono text-xs text-[#f8fafc]"
                                        />
                                        {getError(idx, 'webhook_atualizacoes') && (
                                            <p className="mt-1 text-xs text-[#ef4444]">
                                                {getError(idx, 'webhook_atualizacoes')}
                                            </p>
                                        )}
                                    </div>

                                    <div>
                                        <label
                                            htmlFor={`wh-role-${srv.id}`}
                                            className="mb-1 block text-xs font-medium text-[#94a3b8]"
                                        >
                                            ID do Cargo Discord (Menção)
                                        </label>
                                        <Input
                                            id={`wh-role-${srv.id}`}
                                            value={row.discord_role_id}
                                            onChange={(e) =>
                                                updateField(idx, 'discord_role_id', e.target.value)
                                            }
                                            placeholder="Ex: 123456789012345678 (opcional)"
                                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#111827] font-mono text-xs text-[#f8fafc]"
                                        />
                                        {getError(idx, 'discord_role_id') && (
                                            <p className="mt-1 text-xs text-[#ef4444]">
                                                {getError(idx, 'discord_role_id')}
                                            </p>
                                        )}
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}

            <UnsavedBar
                dirty={form.isDirty}
                processing={form.processing}
                onSave={handleSave}
                onDiscard={handleDiscard}
            />
        </AdminLayout>
    );
}
