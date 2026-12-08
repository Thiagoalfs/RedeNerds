import { AdminLayout } from '@/components/admin/AdminLayout';
import { DataTable } from '@/components/admin/DataTable';
import {
    createOrdersTableColumns,
    renderOrderStatus,
} from '@/components/admin/ordersTableColumns';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { AdminSharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpRight,
    BarChart3,
    CheckCircle2,
    Clock,
    CreditCard,
    History,
    Plus,
    QrCode,
    Tag,
} from 'lucide-react';
import * as React from 'react';

interface DaySale {
    dia: string;
    label: string;
    data_formatada: string;
    total: number;
    qtd: number;
    is_hoje: boolean;
}

interface OrderRow {
    id: number;
    txid: string | null;
    nick: string;
    destinatario: string | null;
    payer_email: string | null;
    payer_cpf: string | null;
    servidor: string;
    servidor_cor: string;
    tipo_produto: string | null;
    quantidade: number;
    vip_nome: string | null;
    cupom_codigo: string | null;
    desconto_aplicado: number;
    valor: number;
    status: string;
    metodo_pagamento: string | null;
    parcelas: number;
    card_first_six_digits: string | null;
    card_last_four_digits: string | null;
    criado_em: string | null;
    pago_em: string | null;
}

interface DashboardProps {
    kpis: {
        totalFaturamento: number;
        faturamentoMes: number;
        faturamentoMesAnterior: number;
        deltaFaturamento: number | null;
        totalPedidosPagos: number;
        pedidosMes: number;
        pedidosMesAnterior: number;
        deltaPedidos: number | null;
        totalPedidosPendentes: number;
        ticketMedioMes: number;
        metodoPix: { qtd: number; total: number };
        metodoCartao: { qtd: number; total: number };
        percPix: number;
        percCartao: number;
        vendas7Dias: DaySale[];
        totalValor7Dias: number;
        totalQtd7Dias: number;
    };
    ultimosPedidos: OrderRow[];
}

function formatBrl(value: number, fractionDigits = 2): string {
    return value.toLocaleString('pt-BR', {
        minimumFractionDigits: fractionDigits,
        maximumFractionDigits: fractionDigits,
    });
}

function DeltaPill({ delta, emptyLabel }: { delta: number | null; emptyLabel?: string }) {
    if (delta === null) {
        return emptyLabel ? (
            <span className="inline-flex items-center rounded-[5px] bg-[#94a3b8]/10 px-1.5 py-0.5 text-[0.72rem] font-semibold text-[#94a3b8]">
                {emptyLabel}
            </span>
        ) : null;
    }

    if (delta > 0) {
        return (
            <span className="inline-flex items-center gap-0.5 rounded-[5px] bg-[#10b981]/10 px-1.5 py-0.5 text-[0.72rem] font-semibold text-[#10b981]">
                <ArrowUp className="h-3 w-3" />+{delta.toFixed(1)}%
            </span>
        );
    }

    if (delta < 0) {
        return (
            <span className="inline-flex items-center gap-0.5 rounded-[5px] bg-[#ef4444]/10 px-1.5 py-0.5 text-[0.72rem] font-semibold text-[#ef4444]">
                <ArrowDown className="h-3 w-3" />
                {delta.toFixed(1)}%
            </span>
        );
    }

    return (
        <span className="inline-flex items-center rounded-[5px] bg-[#94a3b8]/10 px-1.5 py-0.5 text-[0.72rem] font-semibold text-[#94a3b8]">
            0%
        </span>
    );
}

export default function Dashboard({ kpis, ultimosPedidos }: DashboardProps) {
    const { auth } = usePage<AdminSharedProps>().props;
    const nick = auth.user?.nick || auth.user?.usuario || 'Admin';

    const [revenueModalOpen, setRevenueModalOpen] = React.useState(false);
    const [selectedOrder, setSelectedOrder] = React.useState<OrderRow | null>(null);

    const maxDayTotal = React.useMemo(
        () => Math.max(0, ...kpis.vendas7Dias.map((d) => d.total)),
        [kpis.vendas7Dias],
    );

    const columns = React.useMemo(
        () => createOrdersTableColumns<OrderRow>(setSelectedOrder),
        [],
    );

    const headerActions = (
        <>
            <Button
                asChild
                size="sm"
                className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
            >
                <Link href="/admin/noticias?action=novo">
                    <Plus className="h-3.5 w-3.5" />
                    Nova Novidade
                </Link>
            </Button>
            <Button
                asChild
                variant="outline"
                size="sm"
                className="h-8 rounded-[6px] border-[#1e293b] bg-[#111827] px-3 text-xs font-semibold text-[#f8fafc] hover:bg-[#1e293b]"
            >
                <Link href="/admin/cupons?action=novo">
                    <Tag className="h-3.5 w-3.5" />
                    Novo Cupom
                </Link>
            </Button>
        </>
    );

    return (
        <AdminLayout
            title={`Olá, ${nick}`}
            subtitle="Resumo consolidado em tempo real da saúde da Rede Nerd."
            activeModule="dashboard"
            actions={headerActions}
        >
            {/* KPI Grid */}
            <div className="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {/* Card 1: Faturamento */}
                <button
                    type="button"
                    onClick={() => setRevenueModalOpen(true)}
                    title="Clique para ver o gráfico e histórico de faturamento"
                    className="flex flex-col justify-between rounded-[8px] border border-[#1e293b] bg-[#090d16] p-4 text-left transition-colors hover:border-white/20 hover:bg-white/[0.03]"
                >
                    <div className="mb-2 flex items-center justify-between gap-2">
                        <span className="inline-flex items-center gap-1 text-[0.8rem] font-medium text-[#94a3b8]">
                            Faturamento do Mês
                            <ArrowUpRight className="h-3 w-3 opacity-75" />
                        </span>
                        <DeltaPill delta={kpis.deltaFaturamento} emptyLabel="Primeiro mês" />
                    </div>
                    <div>
                        <div className="text-[1.55rem] leading-tight font-bold tracking-tight text-[#10b981] tabular-nums">
                            R$ {formatBrl(kpis.faturamentoMes)}
                        </div>
                        <p className="mt-1.5 text-[0.76rem] text-[#94a3b8]">
                            R$ {formatBrl(kpis.totalFaturamento)} no acumulado total
                        </p>
                    </div>
                </button>

                {/* Card 2: Vendas Aprovadas */}
                <div className="flex flex-col justify-between rounded-[8px] border border-[#1e293b] bg-[#090d16] p-4">
                    <div className="mb-2 flex items-center justify-between gap-2">
                        <span className="text-[0.8rem] font-medium text-[#94a3b8]">
                            Vendas Aprovadas
                        </span>
                        <DeltaPill delta={kpis.deltaPedidos} />
                    </div>
                    <div>
                        <div className="text-[1.55rem] leading-tight font-bold tracking-tight text-[#f8fafc] tabular-nums">
                            {kpis.pedidosMes}{' '}
                            <span className="text-sm font-normal text-[#94a3b8]">neste mês</span>
                        </div>
                        <div className="mt-1.5 text-[0.76rem]">
                            {kpis.totalPedidosPendentes > 0 ? (
                                <Link
                                    href="/admin/pedidos?status=pendente"
                                    className="inline-flex items-center gap-1 font-semibold text-[#f59e0b] hover:underline"
                                >
                                    <Clock className="h-3.5 w-3.5" />
                                    {kpis.totalPedidosPendentes}{' '}
                                    {kpis.totalPedidosPendentes === 1
                                        ? 'pedido pendente'
                                        : 'pedidos pendentes'}
                                </Link>
                            ) : (
                                <span className="inline-flex items-center gap-1 text-[#94a3b8]">
                                    <CheckCircle2 className="h-3.5 w-3.5 text-[#10b981]" />
                                    Nenhum pedido pendente
                                </span>
                            )}
                        </div>
                    </div>
                </div>

                {/* Card 3: Ticket Médio */}
                <div className="flex flex-col justify-between rounded-[8px] border border-[#1e293b] bg-[#090d16] p-4">
                    <div className="mb-2 flex items-center justify-between gap-2">
                        <span className="text-[0.8rem] font-medium text-[#94a3b8]">
                            Ticket Médio
                        </span>
                    </div>
                    <div>
                        <div className="text-[1.55rem] leading-tight font-bold tracking-tight text-[#f8fafc] tabular-nums">
                            R$ {formatBrl(kpis.ticketMedioMes)}
                        </div>
                        <p className="mt-1.5 text-[0.76rem] text-[#94a3b8]">
                            {kpis.totalPedidosPagos} compras confirmadas na história
                        </p>
                    </div>
                </div>

                {/* Card 4: Meios de Pagamento */}
                <div className="flex flex-col justify-between rounded-[8px] border border-[#1e293b] bg-[#090d16] p-4">
                    <div className="mb-2 flex items-center justify-between gap-2">
                        <span className="text-[0.8rem] font-medium text-[#94a3b8]">
                            Meios de Pagamento
                        </span>
                    </div>
                    <div>
                        <div className="text-[1.55rem] leading-tight font-bold tracking-tight text-[#3b82f6] tabular-nums">
                            {kpis.percPix}%{' '}
                            <span className="text-sm font-normal text-[#94a3b8]">PIX</span>
                        </div>
                        <p className="mt-1.5 text-[0.76rem] text-[#94a3b8]">
                            {kpis.metodoPix.qtd} via PIX • {kpis.metodoCartao.qtd} via Cartão (
                            {kpis.percCartao}%)
                        </p>
                    </div>
                </div>
            </div>

            {/* Recent Orders */}
            <DataTable
                columns={columns}
                data={ultimosPedidos}
                rowKey={(row) => row.id}
                emptyTitle="Nenhum pedido registrado ainda."
                headerTitle={
                    <>
                        <History className="h-4 w-4 text-[#94a3b8]" />
                        <span>Últimos Pedidos da Loja</span>
                    </>
                }
                headerRight={
                    <Button
                        asChild
                        size="sm"
                        className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                    >
                        <Link href="/admin/pedidos">Ver todos os pedidos →</Link>
                    </Button>
                }
            />

            {/* Revenue Details Modal */}
            <Dialog open={revenueModalOpen} onOpenChange={setRevenueModalOpen}>
                <DialogContent className="rounded-[8px] border border-[#1e293b] bg-[#111827] p-0 text-[#f8fafc] shadow-none sm:max-w-2xl">
                    <DialogHeader className="border-b border-[#1e293b] px-5 py-4">
                        <DialogTitle className="text-base font-bold text-[#f8fafc]">
                            Detalhes do Faturamento
                        </DialogTitle>
                    </DialogHeader>

                    <div className="space-y-4 px-5 py-4">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                                <span className="mb-1 block text-[11px] font-semibold uppercase text-[#94a3b8]">
                                    Neste Mês
                                </span>
                                <div className="text-lg font-bold text-[#10b981] tabular-nums">
                                    R$ {formatBrl(kpis.faturamentoMes)}
                                </div>
                                {kpis.deltaFaturamento !== null && (
                                    <span
                                        className={cn(
                                            'mt-1 inline-flex items-center gap-1 text-xs font-semibold',
                                            kpis.deltaFaturamento >= 0
                                                ? 'text-[#10b981]'
                                                : 'text-[#ef4444]',
                                        )}
                                    >
                                        {kpis.deltaFaturamento >= 0 ? '+' : ''}
                                        {kpis.deltaFaturamento.toFixed(1)}% vs mês anterior
                                    </span>
                                )}
                            </div>

                            <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                                <span className="mb-1 block text-[11px] font-semibold uppercase text-[#94a3b8]">
                                    Mês Anterior
                                </span>
                                <div className="text-lg font-bold text-[#f8fafc] tabular-nums">
                                    R$ {formatBrl(kpis.faturamentoMesAnterior)}
                                </div>
                                <span className="text-xs text-[#94a3b8]">
                                    {kpis.pedidosMesAnterior} pedidos aprovados
                                </span>
                            </div>

                            <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                                <span className="mb-1 block text-[11px] font-semibold uppercase text-[#94a3b8]">
                                    Acumulado Histórico
                                </span>
                                <div className="text-lg font-bold text-[#f8fafc] tabular-nums">
                                    R$ {formatBrl(kpis.totalFaturamento)}
                                </div>
                                <span className="text-xs text-[#94a3b8]">
                                    {kpis.totalPedidosPagos} pedidos totais
                                </span>
                            </div>
                        </div>

                        <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16] p-4">
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2 text-sm font-bold text-[#f8fafc]">
                                    <BarChart3 className="h-4 w-4 text-[#3b82f6]" />
                                    <span>Evolução nos Últimos 7 Dias</span>
                                </div>
                                <span className="text-xs text-[#94a3b8]">
                                    Total no período:{' '}
                                    <strong className="text-[#f8fafc]">
                                        R$ {formatBrl(kpis.totalValor7Dias)}
                                    </strong>{' '}
                                    ({kpis.totalQtd7Dias}{' '}
                                    {kpis.totalQtd7Dias === 1 ? 'venda' : 'vendas'})
                                </span>
                            </div>

                            <div className="grid grid-cols-7 items-end gap-2 pt-2">
                                {kpis.vendas7Dias.map((day) => {
                                    const heightPct =
                                        maxDayTotal > 0
                                            ? Math.max(6, Math.round((day.total / maxDayTotal) * 100))
                                            : 6;

                                    return (
                                        <div
                                            key={day.dia}
                                            title={`${day.label} (${day.data_formatada}): R$ ${formatBrl(day.total)} em ${day.qtd} pedidos`}
                                            className="flex flex-col items-center gap-1.5"
                                        >
                                            <span className="text-[11px] font-medium text-[#94a3b8] tabular-nums">
                                                {day.total > 0
                                                    ? `R$ ${formatBrl(day.total, 0)}`
                                                    : '0'}
                                            </span>
                                            <div className="flex h-32 w-full items-end justify-center rounded-[6px] bg-[#111827] p-1">
                                                <div
                                                    className={cn(
                                                        'w-full rounded-[4px] transition-all',
                                                        day.is_hoje
                                                            ? 'bg-[#3b82f6]'
                                                            : 'bg-[#3b82f6]/45',
                                                    )}
                                                    style={{ height: `${heightPct}%` }}
                                                />
                                            </div>
                                            <span
                                                className={cn(
                                                    'text-xs',
                                                    day.is_hoje
                                                        ? 'font-bold text-[#3b82f6]'
                                                        : 'text-[#94a3b8]',
                                                )}
                                            >
                                                {day.label}
                                            </span>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </div>

                    <DialogFooter className="border-t border-[#1e293b] px-5 py-3">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setRevenueModalOpen(false)}
                            className="rounded-[8px] border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                        >
                            Fechar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Order Details Modal */}
            <Dialog
                open={selectedOrder !== null}
                onOpenChange={(open) => {
                    if (!open) setSelectedOrder(null);
                }}
            >
                <DialogContent className="rounded-[8px] border border-[#1e293b] bg-[#111827] p-0 text-[#f8fafc] shadow-none sm:max-w-lg">
                    <DialogHeader className="border-b border-[#1e293b] px-5 py-4">
                        <DialogTitle className="text-base font-bold text-[#f8fafc]">
                            Detalhes do Pedido
                        </DialogTitle>
                    </DialogHeader>

                    {selectedOrder && (
                        <div>
                            <div className="flex items-center gap-3 border-b border-[#1e293b] bg-[#090d16] px-5 py-3.5">
                                <img
                                    src={`https://mc-heads.net/avatar/${encodeURIComponent(selectedOrder.nick)}`}
                                    alt={selectedOrder.nick}
                                    onError={(e) => {
                                        e.currentTarget.src =
                                            'https://mc-heads.net/avatar/MHF_Steve';
                                    }}
                                    className="h-12 w-12 rounded-[8px] border border-[#1e293b] [image-rendering:pixelated]"
                                />
                                <div>
                                    <div className="text-base font-bold text-[#f8fafc]">
                                        {selectedOrder.nick}
                                    </div>
                                    <div className="font-mono text-xs text-[#94a3b8]">
                                        ID do Pedido: #{selectedOrder.id}
                                    </div>
                                </div>
                            </div>

                            <dl className="divide-y divide-[#1e293b] text-sm">
                                <div className="flex items-center justify-between px-5 py-2.5">
                                    <dt className="text-[#94a3b8]">Status</dt>
                                    <dd>{renderOrderStatus(selectedOrder.status)}</dd>
                                </div>
                                {selectedOrder.destinatario && (
                                    <div className="flex items-center justify-between px-5 py-2.5">
                                        <dt className="text-[#94a3b8]">Presente para</dt>
                                        <dd className="font-mono text-xs text-[#f59e0b]">
                                            {selectedOrder.destinatario}
                                        </dd>
                                    </div>
                                )}
                                <div className="flex items-center justify-between gap-4 px-5 py-2.5">
                                    <dt className="text-[#94a3b8]">TXID / Transação</dt>
                                    <dd className="truncate font-mono text-xs text-[#f8fafc]">
                                        {selectedOrder.txid || '—'}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between px-5 py-2.5">
                                    <dt className="text-[#94a3b8]">Servidor</dt>
                                    <dd className="font-semibold text-[#f8fafc]">
                                        {selectedOrder.servidor}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between px-5 py-2.5">
                                    <dt className="text-[#94a3b8]">Produto</dt>
                                    <dd className="font-mono text-xs text-[#f8fafc]">
                                        {selectedOrder.tipo_produto === 'chave' &&
                                        selectedOrder.quantidade > 1
                                            ? `${selectedOrder.quantidade}x `
                                            : ''}
                                        {selectedOrder.vip_nome || 'Produto'}
                                    </dd>
                                </div>
                                {selectedOrder.payer_email && (
                                    <div className="flex items-center justify-between px-5 py-2.5">
                                        <dt className="text-[#94a3b8]">E-mail Pagador</dt>
                                        <dd className="text-xs text-[#f8fafc]">
                                            {selectedOrder.payer_email}
                                        </dd>
                                    </div>
                                )}
                                {selectedOrder.card_first_six_digits && (
                                    <div className="flex items-center justify-between px-5 py-2.5">
                                        <dt className="text-[#94a3b8]">Cartão</dt>
                                        <dd className="font-mono text-xs text-[#f8fafc]">
                                            {selectedOrder.card_first_six_digits}••••••
                                            {selectedOrder.card_last_four_digits}
                                        </dd>
                                    </div>
                                )}
                                {selectedOrder.cupom_codigo && (
                                    <div className="flex items-center justify-between px-5 py-2.5">
                                        <dt className="text-[#94a3b8]">Cupom Aplicado</dt>
                                        <dd className="text-xs text-[#f8fafc]">
                                            {selectedOrder.cupom_codigo} (-R${' '}
                                            {formatBrl(selectedOrder.desconto_aplicado)})
                                        </dd>
                                    </div>
                                )}
                                <div className="flex items-center justify-between px-5 py-2.5">
                                    <dt className="text-[#94a3b8]">Valor Pago</dt>
                                    <dd className="font-bold text-[#10b981] tabular-nums">
                                        R$ {formatBrl(selectedOrder.valor)}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between px-5 py-2.5">
                                    <dt className="text-[#94a3b8]">Criado em</dt>
                                    <dd className="text-xs text-[#94a3b8]">
                                        {selectedOrder.criado_em || '—'}
                                    </dd>
                                </div>
                                {selectedOrder.pago_em && (
                                    <div className="flex items-center justify-between px-5 py-2.5">
                                        <dt className="text-[#94a3b8]">Pago em</dt>
                                        <dd className="text-xs text-[#94a3b8]">
                                            {selectedOrder.pago_em}
                                        </dd>
                                    </div>
                                )}
                            </dl>
                        </div>
                    )}

                    <DialogFooter className="border-t border-[#1e293b] px-5 py-3">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setSelectedOrder(null)}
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
