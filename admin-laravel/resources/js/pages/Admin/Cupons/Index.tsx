import { AdminLayout } from '@/components/admin/AdminLayout';
import { ConfirmDeleteDialog } from '@/components/admin/ConfirmDeleteDialog';
import { DataTable, DataTableColumn } from '@/components/admin/DataTable';
import { FilterBar } from '@/components/admin/FilterBar';
import { ModalForm } from '@/components/admin/ModalForm';
import { StatusBadge } from '@/components/admin/StatusBadge';
import { ServerBadge } from '@/components/admin/ServerBadge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Power, Server, Tag, Trash2 } from 'lucide-react';
import * as React from 'react';

interface CupomRow {
    id: number;
    codigo: string;
    porcentagem_desconto: number;
    servidor_id: number | null;
    servidor_nome: string;
    servidor_cor: string;
    servidor_enabled: boolean;
    expira_em: string | null;
    expira_em_fmt: string | null;
    expirado: boolean;
    ativo: boolean;
    usos_total: number;
    criado_em_fmt: string | null;
    _versao_hash: string;
}

interface ServidorOption {
    id: number;
    label: string;
    themecolor: string;
    enabled: boolean;
}

interface CuponsIndexProps {
    cupons: CupomRow[];
    servidores: ServidorOption[];
    filters: {
        busca: string;
        status: string;
        servidor_id: string;
    };
}

function defaultExpiryInput(): string {
    const dt = new Date(Date.now() + 30 * 24 * 60 * 60 * 1000);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${dt.getFullYear()}-${pad(dt.getMonth() + 1)}-${pad(dt.getDate())}T${pad(dt.getHours())}:${pad(dt.getMinutes())}`;
}

export default function CuponsIndex({ cupons, servidores, filters }: CuponsIndexProps) {
    const [filterState, setFilterState] = React.useState(filters);
    const [modalOpen, setModalOpen] = React.useState(false);
    const [editing, setEditing] = React.useState<CupomRow | null>(null);
    const [deleting, setDeleting] = React.useState<CupomRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = React.useState(false);

    const form = useForm<{
        codigo: string;
        porcentagem: string;
        servidor_id: string;
        expira_em: string;
        ativo: boolean;
        _versao_hash: string;
    }>({
        codigo: '',
        porcentagem: '10',
        servidor_id: '0',
        expira_em: defaultExpiryInput(),
        ativo: true,
        _versao_hash: '',
    });

    React.useEffect(() => {
        setFilterState(filters);
    }, [filters]);

    React.useEffect(() => {
        if (typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('action') === 'novo') {
            openCreate();
        }
    }, []);

    const applyFilters = (next = filterState) => {
        const params: Record<string, string> = {};
        if (next.busca.trim()) params.busca = next.busca.trim();
        if (next.status) params.status = next.status;
        if (next.servidor_id) params.servidor_id = next.servidor_id;

        router.get(route('admin.cupons.index'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const clearFilters = () => {
        const empty = { busca: '', status: '', servidor_id: '' };
        setFilterState(empty);
        router.get(route('admin.cupons.index'), {}, { preserveState: true, preserveScroll: true });
    };

    const openCreate = () => {
        setEditing(null);
        form.setData({
            codigo: '',
            porcentagem: '10',
            servidor_id: '0',
            expira_em: defaultExpiryInput(),
            ativo: true,
            _versao_hash: '',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (cupom: CupomRow) => {
        setEditing(cupom);
        form.setData({
            codigo: cupom.codigo,
            porcentagem: String(cupom.porcentagem_desconto),
            servidor_id: cupom.servidor_id ? String(cupom.servidor_id) : '0',
            expira_em: cupom.expira_em ?? defaultExpiryInput(),
            ativo: cupom.ativo,
            _versao_hash: cupom._versao_hash,
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => setModalOpen(false),
        };

        if (editing) {
            form.put(route('admin.cupons.update', editing.id), options);
        } else {
            form.post(route('admin.cupons.store'), options);
        }
    };

    const handleToggle = (cupom: CupomRow) => {
        router.post(route('admin.cupons.toggle', cupom.id), {}, { preserveScroll: true });
    };

    const handleDelete = () => {
        if (!deleting) return;
        setDeleteProcessing(true);
        router.delete(route('admin.cupons.destroy', deleting.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleteProcessing(false);
                setDeleting(null);
            },
        });
    };

    const hasFilters = Boolean(filters.busca || filters.status || filters.servidor_id);

    const columns: DataTableColumn<CupomRow>[] = [
        {
            key: 'codigo',
            label: 'Código',
            render: (c) => (
                <span className="inline-flex items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-2.5 py-1 font-mono text-xs font-semibold text-[#f8fafc]">
                    <Tag className="h-3.5 w-3.5 text-[#3b82f6]" />
                    {c.codigo}
                </span>
            ),
        },
        {
            key: 'desconto',
            label: 'Desconto',
            render: (c) => (
                <span className="font-mono text-sm font-bold text-[#10b981] tabular-nums">
                    {c.porcentagem_desconto.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 2 })}% OFF
                </span>
            ),
        },
        {
            key: 'servidor',
            label: 'Servidor',
            render: (c) => (
                <ServerBadge name={c.servidor_nome} color={c.servidor_cor} />
            ),
        },
        {
            key: 'expira_em',
            label: 'Validade',
            className: 'text-xs text-[#94a3b8] whitespace-nowrap',
            render: (c) => c.expira_em_fmt || '—',
        },
        {
            key: 'status',
            label: 'Status',
            render: (c) => {
                if (c.expirado) {
                    return <StatusBadge tone="danger" label="Expirado" />;
                }
                if (!c.ativo) {
                    return <StatusBadge tone="neutral" label="Inativo" />;
                }
                if (!c.servidor_enabled) {
                    return <StatusBadge tone="warning" label="Servidor Oculto" />;
                }
                return <StatusBadge tone="success" label="Ativo" />;
            },
        },
        {
            key: 'usos',
            label: 'Usos',
            className: 'font-mono text-xs text-[#94a3b8] whitespace-nowrap',
            render: (c) => `${c.usos_total} ${c.usos_total === 1 ? 'uso' : 'usos'}`,
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (c) => (
                <div className="inline-flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => openEdit(c)}
                        title="Editar cupom"
                        aria-label={`Editar cupom ${c.codigo}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Pencil className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => handleToggle(c)}
                        title={c.ativo ? 'Desativar cupom' : 'Ativar cupom'}
                        aria-label={c.ativo ? `Desativar cupom ${c.codigo}` : `Ativar cupom ${c.codigo}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Power className={c.ativo ? 'h-3.5 w-3.5 text-[#10b981]' : 'h-3.5 w-3.5 text-[#64748b]'} />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setDeleting(c)}
                        title="Excluir cupom"
                        aria-label={`Excluir cupom ${c.codigo}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AdminLayout
            title="Cupons de Desconto"
            subtitle={`${cupons.length} ${cupons.length === 1 ? 'cupom listado' : 'cupons listados'}`}
            activeModule="cupons"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={openCreate}
                    className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                >
                    <Plus className="h-3.5 w-3.5" />
                    Novo Cupom
                </Button>
            }
        >
            <FilterBar
                searchValue={filterState.busca}
                searchPlaceholder="Buscar por código..."
                onSearchChange={(val) => setFilterState((s) => ({ ...s, busca: val }))}
                selects={[
                    {
                        name: 'status',
                        label: 'Status',
                        value: filterState.status,
                        options: [
                            { value: '', label: 'Todos' },
                            { value: 'ativo', label: 'Ativos' },
                            { value: 'inativo', label: 'Inativos' },
                            { value: 'expirado', label: 'Expirados' },
                        ],
                        onChange: (val) => {
                            const next = { ...filterState, status: val };
                            setFilterState(next);
                            applyFilters(next);
                        },
                    },
                    {
                        name: 'servidor_id',
                        label: 'Servidor',
                        value: filterState.servidor_id,
                        options: [
                            { value: '', label: 'Todos' },
                            { value: 'global', label: 'Global (Todos)' },
                            ...servidores.map((s) => ({ value: String(s.id), label: s.label })),
                        ],
                        onChange: (val) => {
                            const next = { ...filterState, servidor_id: val };
                            setFilterState(next);
                            applyFilters(next);
                        },
                    },
                ]}
                hasFilters={hasFilters}
                onSubmit={() => applyFilters()}
                onClear={clearFilters}
            />

            <DataTable
                columns={columns}
                data={cupons}
                rowKey={(row) => row.id}
                emptyTitle="Nenhum cupom encontrado."
                emptyDescription="Crie um cupom para oferecer descontos na loja."
            />

            <ModalForm
                open={modalOpen}
                onOpenChange={setModalOpen}
                title={editing ? `Editar Cupom: ${editing.codigo}` : 'Novo Cupom de Desconto'}
                onSubmit={handleSubmit}
                processing={form.processing}
                submitLabel={editing ? 'Salvar Alterações' : 'Criar Cupom'}
            >
                <div className="space-y-4">
                    <div>
                        <label htmlFor="cupom-codigo" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            Código do Cupom
                        </label>
                        <Input
                            id="cupom-codigo"
                            value={form.data.codigo}
                            onChange={(e) => form.setData('codigo', e.target.value.toUpperCase())}
                            placeholder="Ex: NERD10"
                            maxLength={50}
                            required
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm uppercase text-[#f8fafc]"
                        />
                        {form.errors.codigo && <p className="mt-1 text-xs text-[#ef4444]">{form.errors.codigo}</p>}
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label htmlFor="cupom-porcentagem" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Desconto (%)
                            </label>
                            <Input
                                id="cupom-porcentagem"
                                type="number"
                                step="0.1"
                                min="0.1"
                                max="100"
                                value={form.data.porcentagem}
                                onChange={(e) => form.setData('porcentagem', e.target.value)}
                                required
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                            />
                            {form.errors.porcentagem && (
                                <p className="mt-1 text-xs text-[#ef4444]">{form.errors.porcentagem}</p>
                            )}
                        </div>

                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Servidor Aplicável
                            </label>
                            <Select
                                value={form.data.servidor_id}
                                onValueChange={(val) => form.setData('servidor_id', val)}
                            >
                                <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                    <SelectItem value="0">Global (Todos os Servidores)</SelectItem>
                                    {servidores.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {form.errors.servidor_id && (
                                <p className="mt-1 text-xs text-[#ef4444]">{form.errors.servidor_id}</p>
                            )}
                        </div>
                    </div>

                    <div>
                        <label htmlFor="cupom-expira" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            Data e Hora de Expiração
                        </label>
                        <Input
                            id="cupom-expira"
                            type="datetime-local"
                            value={form.data.expira_em}
                            onChange={(e) => form.setData('expira_em', e.target.value)}
                            required
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                        />
                        {form.errors.expira_em && (
                            <p className="mt-1 text-xs text-[#ef4444]">{form.errors.expira_em}</p>
                        )}
                    </div>

                    <label className="flex cursor-pointer items-center gap-2.5 pt-1 text-sm text-[#f8fafc]">
                        <Checkbox
                            checked={form.data.ativo}
                            onCheckedChange={(checked) => form.setData('ativo', checked === true)}
                        />
                        <span>Cupom ativo (pronto para uso)</span>
                    </label>
                </div>
            </ModalForm>

            <ConfirmDeleteDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) setDeleting(null);
                }}
                description={`Tem certeza que deseja excluir o cupom ${deleting?.codigo ?? ''}? Essa ação não pode ser desfeita.`}
                processing={deleteProcessing}
                onConfirm={handleDelete}
            />
        </AdminLayout>
    );
}
