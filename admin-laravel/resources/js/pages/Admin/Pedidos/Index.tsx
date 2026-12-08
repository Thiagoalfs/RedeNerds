import { AdminLayout } from '@/components/admin/AdminLayout';
import { DataTable } from '@/components/admin/DataTable';
import { FilterBar } from '@/components/admin/FilterBar';
import { createOrdersTableColumns } from '@/components/admin/ordersTableColumns';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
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
import { Link, router } from '@inertiajs/react';
import { Download, FileSpreadsheet, Loader2 } from 'lucide-react';
import * as React from 'react';

interface PedidoRow {
    id: number;
    txid: string | null;
    mp_payment_id: string | null;
    nick: string;
    destinatario: string | null;
    payer_email: string | null;
    payer_cpf: string | null;
    pais_ip: string | null;
    tipo_conta: string;
    servidor_id: number | null;
    servidor_nome: string;
    servidor_cor: string;
    tipo_produto: string;
    quantidade: number;
    vip_nome: string | null;
    cupom_codigo: string | null;
    valor: number;
    valor_original: number;
    desconto_aplicado: number;
    valor_total: number;
    status: string;
    status_detail: string | null;
    metodo_pagamento: string;
    parcelas: number;
    card_first_six_digits: string | null;
    card_last_four_digits: string | null;
    card_payment_method_id: string | null;
    entregue: boolean;
    criado_em_fmt: string | null;
    pago_em_fmt: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PedidosIndexProps {
    pedidos: {
        data: PedidoRow[];
        current_page: number;
        last_page: number;
        total: number;
        links: PaginationLink[];
    };
    stats: {
        total: number;
        receita: number;
        pendentes: number;
    };
    servidores: Array<{ id: number; servername: string }>;
    filters: {
        busca: string;
        status: string;
        servidor: string;
        metodo: string;
        data_inicio: string;
        data_fim: string;
    };
}

function formatBrl(val: number): string {
    return val.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export default function PedidosIndex({
    pedidos,
    stats,
    servidores,
    filters,
}: PedidosIndexProps) {
    const [filterState, setFilterState] = React.useState(filters);
    const [detail, setDetail] = React.useState<PedidoRow | null>(null);
    const [exportOpen, setExportOpen] = React.useState(false);

    const todayStr = React.useMemo(() => new Date().toISOString().slice(0, 10), []);
    const monthStartStr = React.useMemo(() => `${todayStr.slice(0, 7)}-01`, [todayStr]);

    const [exportState, setExportState] = React.useState({
        data_inicio: filters.data_inicio || monthStartStr,
        data_fim: filters.data_fim || todayStr,
        todo_periodo: false,
        apenas_aprovados: true,
        servidor: filters.servidor || '',
        status: filters.status || '',
    });
    const [exportEstimate, setExportEstimate] = React.useState<{
        loading: boolean;
        total: number | null;
    }>({ loading: false, total: null });
    const [exportDownloading, setExportDownloading] = React.useState(false);

    React.useEffect(() => {
        setFilterState(filters);
    }, [filters]);

    const buildExportParams = React.useCallback((): Record<string, string> => {
        const params: Record<string, string> = {};
        if (exportState.todo_periodo) {
            params.todo_periodo = '1';
        } else {
            if (exportState.data_inicio) params.data_inicio = exportState.data_inicio;
            if (exportState.data_fim) params.data_fim = exportState.data_fim;
        }
        if (exportState.apenas_aprovados) {
            params.apenas_aprovados = '1';
        } else if (exportState.status) {
            params.status = exportState.status;
        }
        if (exportState.servidor) params.servidor = exportState.servidor;
        if (filters.metodo) params.metodo = filters.metodo;
        if (filters.busca) params.busca = filters.busca;
        return params;
    }, [exportState, filters.busca, filters.metodo]);

    React.useEffect(() => {
        if (!exportOpen) return;
        const controller = new AbortController();
        setExportEstimate({ loading: true, total: null });
        const url = route('admin.pedidos.exportar', { ...buildExportParams(), contar: '1' });
        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((data) => {
                if (data && data.ok) {
                    setExportEstimate({ loading: false, total: Number(data.total ?? 0) });
                } else {
                    setExportEstimate({ loading: false, total: null });
                }
            })
            .catch(() => {
                if (!controller.signal.aborted) {
                    setExportEstimate({ loading: false, total: null });
                }
            });
        return () => controller.abort();
    }, [exportOpen, buildExportParams]);

    const openExportModal = () => {
        setExportDownloading(false);
        setExportState({
            data_inicio: filters.data_inicio || monthStartStr,
            data_fim: filters.data_fim || todayStr,
            todo_periodo: false,
            apenas_aprovados: filters.status ? filters.status === 'pago' : true,
            servidor: filters.servidor || '',
            status: filters.status || '',
        });
        setExportOpen(true);
    };

    const handleDownloadCsv = (e: React.FormEvent) => {
        e.preventDefault();
        setExportDownloading(true);
        window.location.href = route('admin.pedidos.exportar', buildExportParams());
        window.setTimeout(() => {
            setExportDownloading(false);
        }, 2000);
    };

    const buildParams = (next = filterState): Record<string, string> => {
        const params: Record<string, string> = {};
        if (next.busca.trim()) params.busca = next.busca.trim();
        if (next.status) params.status = next.status;
        if (next.servidor) params.servidor = next.servidor;
        if (next.metodo) params.metodo = next.metodo;
        if (next.data_inicio) params.data_inicio = next.data_inicio;
        if (next.data_fim) params.data_fim = next.data_fim;
        return params;
    };

    const applyFilters = (next = filterState) => {
        router.get(route('admin.pedidos.index'), buildParams(next), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const clearFilters = () => {
        const empty = {
            busca: '',
            status: '',
            servidor: '',
            metodo: '',
            data_inicio: '',
            data_fim: '',
        };
        setFilterState(empty);
        router.get(route('admin.pedidos.index'), {}, { preserveState: true, preserveScroll: true });
    };

    const columns = React.useMemo(
        () => createOrdersTableColumns<PedidoRow>(setDetail),
        [],
    );

    const hasFilters = Boolean(
        filters.busca ||
            filters.status ||
            filters.servidor ||
            filters.metodo ||
            filters.data_inicio ||
            filters.data_fim,
    );

    return (
        <AdminLayout
            title="Pedidos & Vendas"
            subtitle={`${stats.total} pedido(s) • Receita aprovada: ${formatBrl(stats.receita)} • ${stats.pendentes} pendente(s)`}
            activeModule="pedidos"
            actions={
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={openExportModal}
                    className="h-8 rounded-[6px] border-[#1e293b] bg-[#111827] px-3 text-xs font-semibold text-[#f8fafc] hover:border-[#3b82f6]"
                >
                    <Download className="h-3.5 w-3.5 text-[#10b981]" />
                    Exportar CSV
                </Button>
            }
        >
            <FilterBar
                searchValue={filterState.busca}
                searchPlaceholder="Nick, destinatário, TXID, e-mail ou produto..."
                onSearchChange={(val) => setFilterState((s) => ({ ...s, busca: val }))}
                selects={[
                    {
                        name: 'status',
                        label: 'Status',
                        value: filterState.status,
                        options: [
                            { value: '', label: 'Todos' },
                            { value: 'pago', label: 'Pago' },
                            { value: 'pendente', label: 'Pendente' },
                            { value: 'cancelado', label: 'Cancelado' },
                            { value: 'recusado', label: 'Recusado' },
                            { value: 'expirado', label: 'Expirado' },
                        ],
                        onChange: (val) => {
                            const next = { ...filterState, status: val };
                            setFilterState(next);
                            applyFilters(next);
                        },
                    },
                    {
                        name: 'servidor',
                        label: 'Servidor',
                        value: filterState.servidor,
                        options: [
                            { value: '', label: 'Todos' },
                            ...servidores.map((s) => ({ value: String(s.id), label: s.servername })),
                        ],
                        onChange: (val) => {
                            const next = { ...filterState, servidor: val };
                            setFilterState(next);
                            applyFilters(next);
                        },
                    },
                    {
                        name: 'metodo',
                        label: 'Método',
                        value: filterState.metodo,
                        options: [
                            { value: '', label: 'Todos' },
                            { value: 'pix', label: 'PIX' },
                            { value: 'cartao', label: 'Cartão' },
                        ],
                        onChange: (val) => {
                            const next = { ...filterState, metodo: val };
                            setFilterState(next);
                            applyFilters(next);
                        },
                    },
                ]}
                dates={[
                    {
                        name: 'data_inicio',
                        label: 'De',
                        value: filterState.data_inicio,
                        onChange: (val) => setFilterState((s) => ({ ...s, data_inicio: val })),
                    },
                    {
                        name: 'data_fim',
                        label: 'Até',
                        value: filterState.data_fim,
                        onChange: (val) => setFilterState((s) => ({ ...s, data_fim: val })),
                    },
                ]}
                hasFilters={hasFilters}
                onSubmit={() => applyFilters()}
                onClear={clearFilters}
            />

            <DataTable
                columns={columns}
                data={pedidos.data}
                rowKey={(row) => row.id}
                emptyTitle="Nenhum pedido encontrado."
                footer={
                    pedidos.last_page > 1 ? (
                        <div className="flex flex-wrap items-center justify-between gap-3 text-xs text-[#94a3b8]">
                            <span>
                                Página {pedidos.current_page} de {pedidos.last_page} ({pedidos.total} pedidos)
                            </span>
                            <div className="flex flex-wrap items-center gap-1">
                                {pedidos.links.map((link, idx) => {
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

            {/* Export CSV Modal */}
            <Dialog open={exportOpen} onOpenChange={setExportOpen}>
                <DialogContent className="rounded-[8px] border border-[#1e293b] bg-[#111827] p-0 text-[#f8fafc] shadow-none sm:max-w-lg">
                    <form onSubmit={handleDownloadCsv}>
                        <DialogHeader className="border-b border-[#1e293b] px-5 py-4">
                            <DialogTitle className="text-base font-bold text-[#f8fafc]">
                                Exportar Pedidos (.CSV)
                            </DialogTitle>
                        </DialogHeader>

                        <div className="space-y-4 px-5 py-4">
                            <p className="text-xs text-[#94a3b8]">
                                Selecione o período desejado ou marque para exportar todo o histórico de pedidos para Excel (.csv).
                            </p>

                            {/* Estimativa Dinâmica */}
                            <div className="flex items-center justify-between gap-3 rounded-[8px] border border-[#1e293b] bg-[#090d16] px-3.5 py-2.5">
                                <div className="flex items-center gap-2.5">
                                    <FileSpreadsheet className="h-5 w-5 shrink-0 text-[#3b82f6]" />
                                    <div>
                                        <div className="text-xs font-semibold text-[#f8fafc]">
                                            {exportEstimate.loading
                                                ? 'Calculando estimativa...'
                                                : exportEstimate.total === 0
                                                  ? 'Nenhum pedido encontrado para esses filtros'
                                                  : exportEstimate.total !== null
                                                    ? `${exportEstimate.total} ${exportEstimate.total === 1 ? 'pedido será exportado' : 'pedidos serão exportados'}`
                                                    : 'Pronto para exportar'}
                                        </div>
                                        <div className="text-[11px] text-[#94a3b8]">
                                            Compatível com Microsoft Excel e Google Sheets
                                        </div>
                                    </div>
                                </div>
                                <span className="inline-flex shrink-0 items-center rounded-[6px] bg-[#3b82f6]/15 px-2.5 py-1 font-mono text-xs font-semibold text-[#3b82f6]">
                                    {exportEstimate.loading ? (
                                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                    ) : (
                                        `${exportEstimate.total ?? '—'} ${exportEstimate.total === 1 ? 'pedido' : 'pedidos'}`
                                    )}
                                </span>
                            </div>

                            {exportDownloading && (
                                <div className="flex items-center gap-2 rounded-[6px] border border-[#10b981]/30 bg-[#10b981]/10 px-3 py-2 text-xs text-[#10b981]">
                                    <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                    Preparando o arquivo... O download começará em instantes.
                                </div>
                            )}

                            {/* Datas */}
                            <div
                                className={cn(
                                    'grid grid-cols-1 gap-3 sm:grid-cols-2',
                                    exportState.todo_periodo && 'pointer-events-none opacity-50',
                                )}
                            >
                                <div>
                                    <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                        De (Data Inicial)
                                    </label>
                                    <Input
                                        type="date"
                                        value={exportState.data_inicio}
                                        disabled={exportState.todo_periodo}
                                        onChange={(e) =>
                                            setExportState((s) => ({ ...s, data_inicio: e.target.value }))
                                        }
                                        className="h-9 rounded-[6px] border-[#1e293b] bg-[#090d16] text-xs text-[#f8fafc]"
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                        Até (Data Final)
                                    </label>
                                    <Input
                                        type="date"
                                        value={exportState.data_fim}
                                        disabled={exportState.todo_periodo}
                                        onChange={(e) =>
                                            setExportState((s) => ({ ...s, data_fim: e.target.value }))
                                        }
                                        className="h-9 rounded-[6px] border-[#1e293b] bg-[#090d16] text-xs text-[#f8fafc]"
                                    />
                                </div>
                            </div>

                            {/* Checkboxes */}
                            <div className="space-y-2.5">
                                <label className="flex cursor-pointer items-start gap-2.5 rounded-[6px] border border-[#1e293b] bg-[#090d16] p-2.5">
                                    <Checkbox
                                        checked={exportState.todo_periodo}
                                        onCheckedChange={(v) =>
                                            setExportState((s) => ({ ...s, todo_periodo: Boolean(v) }))
                                        }
                                        className="mt-0.5"
                                    />
                                    <div>
                                        <div className="text-xs font-semibold text-[#f8fafc]">Todo o período</div>
                                        <div className="text-[11px] text-[#94a3b8]">
                                            Ao marcar, todos os registros de pedidos serão exportados.
                                        </div>
                                    </div>
                                </label>

                                <label className="flex cursor-pointer items-start gap-2.5 rounded-[6px] border border-[#1e293b] bg-[#090d16] p-2.5">
                                    <Checkbox
                                        checked={exportState.apenas_aprovados}
                                        onCheckedChange={(v) =>
                                            setExportState((s) => ({ ...s, apenas_aprovados: Boolean(v) }))
                                        }
                                        className="mt-0.5"
                                    />
                                    <div>
                                        <div className="text-xs font-semibold text-[#f8fafc]">Apenas aprovados</div>
                                        <div className="text-[11px] text-[#94a3b8]">
                                            Exporta somente os pedidos confirmados e pagos com sucesso.
                                        </div>
                                    </div>
                                </label>
                            </div>

                            {/* Filtros adicionais */}
                            <div className="border-t border-[#1e293b] pt-3">
                                <div className="mb-2 text-xs font-semibold text-[#94a3b8]">
                                    Filtros Adicionais (Opcional)
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label className="mb-1 block text-xs text-[#94a3b8]">Servidor</label>
                                        <Select
                                            value={exportState.servidor || '__all__'}
                                            onValueChange={(v) =>
                                                setExportState((s) => ({
                                                    ...s,
                                                    servidor: v === '__all__' ? '' : v,
                                                }))
                                            }
                                        >
                                            <SelectTrigger className="h-9 rounded-[6px] border-[#1e293b] bg-[#090d16] text-xs text-[#f8fafc]">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                                <SelectItem value="__all__">Todos os Servidores</SelectItem>
                                                {servidores.map((s) => (
                                                    <SelectItem key={s.id} value={String(s.id)}>
                                                        {s.servername}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className={cn(exportState.apenas_aprovados && 'opacity-50')}>
                                        <label className="mb-1 block text-xs text-[#94a3b8]">Status</label>
                                        <Select
                                            value={exportState.apenas_aprovados ? 'pago' : exportState.status || '__all__'}
                                            disabled={exportState.apenas_aprovados}
                                            onValueChange={(v) =>
                                                setExportState((s) => ({
                                                    ...s,
                                                    status: v === '__all__' ? '' : v,
                                                }))
                                            }
                                        >
                                            <SelectTrigger className="h-9 rounded-[6px] border-[#1e293b] bg-[#090d16] text-xs text-[#f8fafc]">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                                <SelectItem value="__all__">Todos os Status</SelectItem>
                                                <SelectItem value="pago">Aprovados</SelectItem>
                                                <SelectItem value="pendente">Pendentes</SelectItem>
                                                <SelectItem value="recusado">Recusados / Cancelados</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <DialogFooter className="border-t border-[#1e293b] px-5 py-3">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setExportOpen(false)}
                                className="h-8 rounded-[6px] border-[#1e293b] bg-[#090d16] px-3 text-xs text-[#f8fafc]"
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={exportEstimate.loading || exportEstimate.total === 0}
                                className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                            >
                                <Download className="h-3.5 w-3.5" />
                                Baixar .CSV
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Order Details Floating Dialog */}
            <Dialog
                open={detail !== null}
                onOpenChange={(open) => {
                    if (!open) setDetail(null);
                }}
            >
                <DialogContent className="rounded-[8px] border border-[#1e293b] bg-[#111827] p-0 text-[#f8fafc] shadow-none sm:max-w-xl">
                    <DialogHeader className="border-b border-[#1e293b] px-5 py-4">
                        <DialogTitle className="text-base font-bold text-[#f8fafc]">
                            Detalhes do Pedido #{detail?.id}
                        </DialogTitle>
                    </DialogHeader>

                    {detail && (
                        <div className="grid grid-cols-1 gap-3 px-5 py-4 text-xs sm:grid-cols-2">
                            <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                                <div className="mb-1 text-[#94a3b8]">Comprador</div>
                                <div className="font-semibold text-[#f8fafc]">{detail.nick}</div>
                                {detail.destinatario && (
                                    <div className="mt-1 text-[#f59e0b]">
                                        Presente para: <strong>{detail.destinatario}</strong>
                                    </div>
                                )}
                                <div className="mt-1 text-[#94a3b8]">Conta: {detail.tipo_conta}</div>
                                {detail.payer_email && (
                                    <div className="mt-1 truncate text-[#94a3b8]">{detail.payer_email}</div>
                                )}
                            </div>

                            <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                                <div className="mb-1 text-[#94a3b8]">Produto & Servidor</div>
                                <div className="font-semibold text-[#f8fafc]">
                                    {detail.vip_nome || '—'} (x{detail.quantidade})
                                </div>
                                <div className="mt-1 text-[#94a3b8]">
                                    Servidor: <strong className="text-[#f8fafc]">{detail.servidor_nome}</strong>
                                </div>
                                <div className="mt-1 text-[#94a3b8]">
                                    Entrega:{' '}
                                    <strong className={detail.entregue ? 'text-[#10b981]' : 'text-[#f59e0b]'}>
                                        {detail.entregue ? 'Entregue no jogo' : 'Não entregue'}
                                    </strong>
                                </div>
                            </div>

                            <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                                <div className="mb-1 text-[#94a3b8]">Valores & Cupom</div>
                                <div className="text-[#94a3b8]">
                                    Original: <span className="font-mono text-[#f8fafc]">{formatBrl(detail.valor_original)}</span>
                                </div>
                                {detail.desconto_aplicado > 0 && (
                                    <div className="text-[#f59e0b]">
                                        Desconto: -{formatBrl(detail.desconto_aplicado)}{' '}
                                        {detail.cupom_codigo && `(${detail.cupom_codigo})`}
                                    </div>
                                )}
                                <div className="mt-1 text-sm font-bold text-[#10b981]">
                                    Pago: {formatBrl(detail.valor)}
                                </div>
                            </div>

                            <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                                <div className="mb-1 text-[#94a3b8]">Pagamento</div>
                                <div className="font-semibold uppercase text-[#f8fafc]">
                                    {detail.metodo_pagamento} ({detail.parcelas}x)
                                </div>
                                {detail.txid && (
                                    <div className="mt-1 truncate font-mono text-[11px] text-[#94a3b8]">
                                        TXID: {detail.txid}
                                    </div>
                                )}
                                {detail.mp_payment_id && (
                                    <div className="mt-0.5 truncate font-mono text-[11px] text-[#94a3b8]">
                                        MP ID: {detail.mp_payment_id}
                                    </div>
                                )}
                                <div className="mt-1 text-[#94a3b8]">
                                    Criado: {detail.criado_em_fmt || '—'}
                                    {detail.pago_em_fmt && ` • Pago: ${detail.pago_em_fmt}`}
                                </div>
                            </div>
                        </div>
                    )}

                    <DialogFooter className="border-t border-[#1e293b] px-5 py-3">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setDetail(null)}
                            className="rounded-[8px] border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:text-[#f8fafc]"
                        >
                            Fechar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
