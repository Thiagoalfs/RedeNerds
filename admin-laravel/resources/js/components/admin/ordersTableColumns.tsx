import { DataTableColumn } from '@/components/admin/DataTable';
import { ServerBadge } from '@/components/admin/ServerBadge';
import { StatusBadge } from '@/components/admin/StatusBadge';
import { Button } from '@/components/ui/button';
import {
    CreditCard,
    Crown,
    Eye,
    Gift,
    KeyRound,
    QrCode,
    Tag,
} from 'lucide-react';

export interface BaseOrderTableRow {
    id: number;
    txid: string | null;
    nick: string;
    destinatario: string | null;
    servidor?: string;
    servidor_nome?: string;
    servidor_cor: string;
    tipo_produto: string | null;
    quantidade: number;
    vip_nome: string | null;
    metodo_pagamento: string | null;
    parcelas: number;
    valor: number;
    cupom_codigo: string | null;
    status: string;
    criado_em?: string | null;
    criado_em_fmt?: string | null;
}

export function formatOrderBrl(val: number): string {
    return val.toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

export function renderOrderStatus(status: string) {
    const norm = (status || 'pendente').toLowerCase();
    if (norm === 'pago' || norm === 'approved') {
        return <StatusBadge tone="success" label="Aprovado" />;
    }
    if (norm === 'pendente' || norm === 'pending') {
        return <StatusBadge tone="warning" label="Pendente" />;
    }
    if (norm === 'expirado' || norm === 'cancelado') {
        return (
            <StatusBadge
                tone="neutral"
                label={norm === 'expirado' ? 'Expirado' : 'Cancelado'}
            />
        );
    }
    return (
        <StatusBadge
            tone="danger"
            label={norm.charAt(0).toUpperCase() + norm.slice(1)}
        />
    );
}

export function createOrdersTableColumns<T extends BaseOrderTableRow>(
    onSelect: (order: T) => void,
): DataTableColumn<T>[] {
    return [
        {
            key: 'servidor',
            label: 'Servidor',
            render: (p) => (
                <ServerBadge
                    name={p.servidor_nome || p.servidor || 'Geral'}
                    color={p.servidor_cor}
                />
            ),
        },
        {
            key: 'nick',
            label: 'Jogador',
            render: (p) => (
                <div className="flex items-center gap-2.5">
                    <img
                        src={`https://mc-heads.net/avatar/${encodeURIComponent(p.nick)}`}
                        alt={p.nick}
                        onError={(e) => {
                            e.currentTarget.src = 'https://mc-heads.net/avatar/MHF_Steve';
                        }}
                        className="h-8 w-8 shrink-0 rounded-[6px] border border-[#1e293b] [image-rendering:pixelated]"
                    />
                    <div className="min-w-0">
                        <div className="font-semibold text-[#f8fafc]">{p.nick}</div>
                        {p.destinatario && (
                            <span className="my-0.5 inline-flex items-center gap-1 rounded-[4px] border border-[#f59e0b]/30 bg-[#f59e0b]/10 px-1.5 py-0.5 text-[11px] font-medium text-[#f59e0b]">
                                <Gift className="h-3 w-3" /> Para: {p.destinatario}
                            </span>
                        )}
                        {p.txid && (
                            <div className="truncate font-mono text-[11px] text-[#94a3b8]">
                                {p.txid.length > 18 ? `${p.txid.slice(0, 18)}...` : p.txid}
                            </div>
                        )}
                    </div>
                </div>
            ),
        },
        {
            key: 'produto',
            label: 'Produto',
            render: (p) => {
                const isChave = p.tipo_produto === 'chave';
                const prefix = isChave && p.quantidade > 1 ? `${p.quantidade}x ` : '';
                return (
                    <span className="inline-flex items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-2 py-0.5 font-mono text-xs text-[#f8fafc]">
                        {isChave ? (
                            <KeyRound className="h-3 w-3 text-[#f59e0b]" />
                        ) : (
                            <Crown className="h-3 w-3 text-[#f59e0b]" />
                        )}
                        {prefix}
                        {p.vip_nome || (isChave ? 'Chaves' : 'VIP')}
                    </span>
                );
            },
        },
        {
            key: 'metodo',
            label: 'Método',
            render: (p) =>
                p.metodo_pagamento === 'cartao' ? (
                    <span className="inline-flex items-center gap-1 rounded-[6px] border border-[#3b82f6]/30 bg-[#3b82f6]/10 px-2 py-0.5 text-xs font-semibold text-[#3b82f6]">
                        <CreditCard className="h-3 w-3" /> Cartão ({p.parcelas || 1}x)
                    </span>
                ) : (
                    <span className="inline-flex items-center gap-1 rounded-[6px] border border-[#10b981]/30 bg-[#10b981]/10 px-2 py-0.5 text-xs font-semibold text-[#10b981]">
                        <QrCode className="h-3 w-3" /> PIX
                    </span>
                ),
        },
        {
            key: 'valor',
            label: 'Valor Pago',
            render: (p) => (
                <span className="font-semibold text-[#f8fafc] tabular-nums">
                    R$ {formatOrderBrl(p.valor)}
                </span>
            ),
        },
        {
            key: 'cupom',
            label: 'Cupom',
            render: (p) =>
                p.cupom_codigo ? (
                    <span className="inline-flex items-center gap-1 rounded-[6px] border border-[#1e293b] bg-[#111827] px-2 py-0.5 text-xs text-[#f8fafc]">
                        <Tag className="h-3 w-3 text-[#3b82f6]" />
                        {p.cupom_codigo}
                    </span>
                ) : (
                    <span className="text-[#94a3b8]">—</span>
                ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (p) => renderOrderStatus(p.status),
        },
        {
            key: 'criado_em',
            label: 'Data',
            className: 'text-xs text-[#94a3b8] whitespace-nowrap',
            render: (p) => p.criado_em_fmt || p.criado_em || '—',
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right',
            render: (p) => (
                <Button
                    type="button"
                    size="sm"
                    onClick={() => onSelect(p)}
                    title="Ver detalhes do pedido"
                    aria-label={`Ver detalhes do pedido #${p.id}`}
                    className="h-8 w-8 rounded-[6px] bg-[#3b82f6] p-0 text-white hover:bg-[#2563eb]"
                >
                    <Eye className="h-3.5 w-3.5" />
                </Button>
            ),
        },
    ];
}
