import { AdminLayout } from '@/components/admin/AdminLayout';
import { ServerBadge } from '@/components/admin/ServerBadge';
import { StatusBadge } from '@/components/admin/StatusBadge';
import { UnsavedBar } from '@/components/admin/UnsavedBar';
import { Input } from '@/components/ui/input';
import { useForm } from '@inertiajs/react';
import { Webhook } from 'lucide-react';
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
                <div className="pb-20">
                    <div className="overflow-hidden rounded-[8px] border border-[#1e293b] bg-[#090d16]">
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse text-left text-[0.875rem]">
                                <thead>
                                    <tr className="border-b border-[#1e293b] bg-[#111827]/70">
                                        <th className="px-4 py-2.5 text-[0.72rem] font-semibold tracking-wider text-[#94a3b8] uppercase">
                                            Servidor
                                        </th>
                                        <th className="px-4 py-2.5 text-[0.72rem] font-semibold tracking-wider text-[#94a3b8] uppercase">
                                            Status
                                        </th>
                                        <th className="min-w-[240px] px-4 py-2.5 text-[0.72rem] font-semibold tracking-wider text-[#94a3b8] uppercase">
                                            Webhook de Anúncios
                                        </th>
                                        <th className="min-w-[240px] px-4 py-2.5 text-[0.72rem] font-semibold tracking-wider text-[#94a3b8] uppercase">
                                            Webhook de Atualizações
                                        </th>
                                        <th className="min-w-[180px] px-4 py-2.5 text-[0.72rem] font-semibold tracking-wider text-[#94a3b8] uppercase">
                                            Cargo Discord (ID)
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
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
                                            <tr
                                                key={srv.id}
                                                className="border-b border-[#1e293b] transition-colors last:border-b-0 hover:bg-white/[0.025]"
                                            >
                                                <td className="px-4 py-3 align-top whitespace-nowrap">
                                                    <div className="flex flex-wrap items-center gap-1.5 pt-1">
                                                        <ServerBadge
                                                            name={srv.servername}
                                                            color={srv.themecolor || '#3b82f6'}
                                                        />
                                                        {!srv.enabled && (
                                                            <StatusBadge tone="neutral" label="Oculto" />
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3 align-top whitespace-nowrap">
                                                    <div className="pt-1">
                                                        {hasAn && hasAt ? (
                                                            <StatusBadge tone="success" label="Completos" />
                                                        ) : hasAn || hasAt ? (
                                                            <StatusBadge tone="warning" label="Parcial" />
                                                        ) : (
                                                            <StatusBadge tone="danger" label="Nenhum" />
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3 align-top">
                                                    <Input
                                                        id={`wh-anuncios-${srv.id}`}
                                                        aria-label={`Webhook de Anúncios (${srv.servername})`}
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
                                                </td>
                                                <td className="px-4 py-3 align-top">
                                                    <Input
                                                        id={`wh-atualizacoes-${srv.id}`}
                                                        aria-label={`Webhook de Atualizações (${srv.servername})`}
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
                                                </td>
                                                <td className="px-4 py-3 align-top">
                                                    <Input
                                                        id={`wh-role-${srv.id}`}
                                                        aria-label={`ID do Cargo Discord (${srv.servername})`}
                                                        value={row.discord_role_id}
                                                        onChange={(e) =>
                                                            updateField(idx, 'discord_role_id', e.target.value)
                                                        }
                                                        placeholder="123456789012345678"
                                                        className="h-9 rounded-[8px] border-[#1e293b] bg-[#111827] font-mono text-xs text-[#f8fafc]"
                                                    />
                                                    {getError(idx, 'discord_role_id') && (
                                                        <p className="mt-1 text-xs text-[#ef4444]">
                                                            {getError(idx, 'discord_role_id')}
                                                        </p>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </div>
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
