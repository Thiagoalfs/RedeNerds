import { AdminLayout } from '@/components/admin/AdminLayout';
import { DataTable, DataTableColumn } from '@/components/admin/DataTable';
import { FilterBar } from '@/components/admin/FilterBar';
import { StatusBadge, StatusTone } from '@/components/admin/StatusBadge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { Link, router } from '@inertiajs/react';
import { FileJson } from 'lucide-react';
import * as React from 'react';

interface LogRow {
    id: number;
    usuario_nome: string;
    cargo: string | null;
    acao: string;
    modulo: string;
    alvo_id: number | null;
    descricao: string;
    detalhes: Record<string, unknown> | unknown[] | null;
    ip: string;
    criado_em: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface LogsIndexProps {
    logs: {
        data: LogRow[];
        current_page: number;
        last_page: number;
        total: number;
        links: PaginationLink[];
    };
    filters: {
        busca: string;
        modulo: string;
        acao: string;
        data_inicio: string;
        data_fim: string;
    };
    modulos: Record<string, string>;
    acoes: Record<string, string>;
}

const ACTION_TONES: Record<string, StatusTone> = {
    login: 'success',
    login_falha: 'danger',
    logout: 'neutral',
    criar: 'info',
    editar: 'warning',
    deletar: 'danger',
    toggle: 'info',
    reordenar: 'info',
    reset_senha: 'warning',
    exportar: 'neutral',
    upload: 'info',
};

export default function LogsIndex({ logs, filters, modulos, acoes }: LogsIndexProps) {
    const [formState, setFormState] = React.useState(filters);
    const [detailLog, setDetailLog] = React.useState<LogRow | null>(null);

    React.useEffect(() => {
        setFormState(filters);
    }, [filters]);

    const applyFilters = (next = formState) => {
        const params: Record<string, string> = {};
        if (next.busca.trim()) params.busca = next.busca.trim();
        if (next.modulo) params.modulo = next.modulo;
        if (next.acao) params.acao = next.acao;
        if (next.data_inicio) params.data_inicio = next.data_inicio;
        if (next.data_fim) params.data_fim = next.data_fim;

        router.get(route('admin.logs.index'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const clearFilters = () => {
        const empty = { busca: '', modulo: '', acao: '', data_inicio: '', data_fim: '' };
        setFormState(empty);
        router.get(route('admin.logs.index'), {}, { preserveState: true, preserveScroll: true });
    };

    const hasFilters = Boolean(
        filters.busca || filters.modulo || filters.acao || filters.data_inicio || filters.data_fim,
    );

    const columns: DataTableColumn<LogRow>[] = [
        {
            key: 'criado_em',
            label: 'Data / Hora',
            className: 'font-mono text-xs text-[#94a3b8] whitespace-nowrap',
            render: (log) => log.criado_em || '—',
        },
        {
            key: 'usuario_nome',
            label: 'Conta',
            render: (log) => (
                <div>
                    <div className="text-sm font-semibold text-[#f8fafc]">{log.usuario_nome}</div>
                    {log.cargo && <div className="text-xs text-[#94a3b8]">{log.cargo}</div>}
                </div>
            ),
        },
        {
            key: 'acao',
            label: 'Ação',
            render: (log) => (
                <StatusBadge
                    tone={ACTION_TONES[log.acao] ?? 'neutral'}
                    label={acoes[log.acao] ?? log.acao}
                />
            ),
        },
        {
            key: 'modulo',
            label: 'Módulo',
            className: 'text-xs text-[#94a3b8] whitespace-nowrap',
            render: (log) => modulos[log.modulo] ?? log.modulo,
        },
        {
            key: 'descricao',
            label: 'O que fez',
            render: (log) => (
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm text-[#f8fafc]">{log.descricao}</span>
                    {log.detalhes && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setDetailLog(log)}
                            className="h-6 rounded-[6px] border-[#1e293b] bg-[#111827] px-2 text-[11px] text-[#94a3b8] hover:text-[#f8fafc]"
                        >
                            <FileJson className="h-3 w-3" />
                            Detalhes
                        </Button>
                    )}
                </div>
            ),
        },
        {
            key: 'ip',
            label: 'IP',
            className: 'font-mono text-xs text-[#94a3b8] whitespace-nowrap',
            render: (log) => log.ip,
        },
    ];

    const moduloOptions = [
        { value: '', label: 'Todos' },
        ...Object.entries(modulos).map(([value, label]) => ({ value, label })),
    ];

    const acaoOptions = [
        { value: '', label: 'Todas' },
        ...Object.entries(acoes).map(([value, label]) => ({ value, label })),
    ];

    return (
        <AdminLayout
            title="Logs de Auditoria"
            subtitle="Histórico permanente de logins e alterações no painel administrativo (somente leitura)."
            activeModule="logs"
        >
            <FilterBar
                searchValue={formState.busca}
                searchPlaceholder="Buscar conta, ação ou IP..."
                onSearchChange={(val) => setFormState((s) => ({ ...s, busca: val }))}
                selects={[
                    {
                        name: 'modulo',
                        label: 'Módulo',
                        value: formState.modulo,
                        options: moduloOptions,
                        onChange: (val) => {
                            const next = { ...formState, modulo: val };
                            setFormState(next);
                            applyFilters(next);
                        },
                    },
                    {
                        name: 'acao',
                        label: 'Ação',
                        value: formState.acao,
                        options: acaoOptions,
                        onChange: (val) => {
                            const next = { ...formState, acao: val };
                            setFormState(next);
                            applyFilters(next);
                        },
                    },
                ]}
                dates={[
                    {
                        name: 'data_inicio',
                        label: 'De',
                        value: formState.data_inicio,
                        onChange: (val) => setFormState((s) => ({ ...s, data_inicio: val })),
                    },
                    {
                        name: 'data_fim',
                        label: 'Até',
                        value: formState.data_fim,
                        onChange: (val) => setFormState((s) => ({ ...s, data_fim: val })),
                    },
                ]}
                hasFilters={hasFilters}
                onSubmit={() => applyFilters()}
                onClear={clearFilters}
            />

            <DataTable
                columns={columns}
                data={logs.data}
                rowKey={(row) => row.id}
                emptyTitle="Nenhum registro encontrado."
                footer={
                    logs.last_page > 1 ? (
                        <div className="flex flex-wrap items-center justify-between gap-3 text-xs text-[#94a3b8]">
                            <span>
                                Página {logs.current_page} de {logs.last_page} ({logs.total}{' '}
                                registros)
                            </span>
                            <div className="flex flex-wrap items-center gap-1">
                                {logs.links.map((link, idx) => {
                                    const label = link.label
                                        .replace(/&laquo;\s*/g, '« ')
                                        .replace(/\s*&raquo;/g, ' »');
                                    if (!link.url) {
                                        return (
                                            <span
                                                key={idx}
                                                className="rounded-[6px] border border-[#1e293b] px-2.5 py-1 opacity-40"
                                            >
                                                {label}
                                            </span>
                                        );
                                    }
                                    return (
                                        <Link
                                            key={idx}
                                            href={link.url}
                                            preserveScroll
                                            className={cn(
                                                'rounded-[6px] border px-2.5 py-1 transition-colors',
                                                link.active
                                                    ? 'border-[#3b82f6] bg-[#3b82f6] font-semibold text-white'
                                                    : 'border-[#1e293b] bg-[#111827] text-[#94a3b8] hover:text-[#f8fafc]',
                                            )}
                                        >
                                            {label}
                                        </Link>
                                    );
                                })}
                            </div>
                        </div>
                    ) : undefined
                }
            />

            {/* Details Modal */}
            <Dialog
                open={detailLog !== null}
                onOpenChange={(open) => {
                    if (!open) setDetailLog(null);
                }}
            >
                <DialogContent className="rounded-[8px] border border-[#1e293b] bg-[#111827] p-0 text-[#f8fafc] shadow-none sm:max-w-lg">
                    <DialogHeader className="border-b border-[#1e293b] px-5 py-4">
                        <DialogTitle className="text-base font-bold text-[#f8fafc]">
                            Detalhes do Registro #{detailLog?.id}
                        </DialogTitle>
                    </DialogHeader>

                    {detailLog && (
                        <div className="space-y-3 px-5 py-4">
                            <div className="text-xs text-[#94a3b8]">
                                <strong className="text-[#f8fafc]">{detailLog.usuario_nome}</strong>{' '}
                                • {detailLog.criado_em} •{' '}
                                <span className="font-mono">{detailLog.ip}</span>
                            </div>
                            <p className="text-sm text-[#f8fafc]">{detailLog.descricao}</p>
                            <pre className="max-h-72 overflow-auto rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3 font-mono text-xs whitespace-pre-wrap text-[#f8fafc]">
                                {JSON.stringify(detailLog.detalhes, null, 2)}
                            </pre>
                        </div>
                    )}

                    <DialogFooter className="border-t border-[#1e293b] px-5 py-3">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setDetailLog(null)}
                            className="rounded-[8px] border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                        >
                            Fechar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
