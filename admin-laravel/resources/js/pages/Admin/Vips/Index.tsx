import { AdminLayout } from '@/components/admin/AdminLayout';
import { BenefitsEditor, FixedBenefitItem } from '@/components/admin/BenefitsEditor';
import { ConfirmDeleteDialog } from '@/components/admin/ConfirmDeleteDialog';
import { DataTable, DataTableColumn } from '@/components/admin/DataTable';
import { FilterBar } from '@/components/admin/FilterBar';
import { McStyleEditor, McStyleValue, renderMinecraftString } from '@/components/admin/McStyleEditor';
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
import { Pencil, Plus, Power, Server, Star, Trash2, Upload } from 'lucide-react';
import * as React from 'react';

interface VipRow {
    id: number;
    servidor_id: number | null;
    servidor_nome: string;
    servidor_cor: string;
    servidor_enabled: boolean;
    nome: string;
    packageId: string;
    preco: number;
    duracao_dias: number;
    destaque: boolean;
    ativo: boolean;
    cor1: string;
    cor2: string;
    cor_tipo: 'colorwheel' | 'string';
    cor_string: string;
    imagem_kit: string | null;
    vantagens: string[];
    _versao_hash: string;
}

interface ServidorOption {
    id: number;
    servername: string;
    themecolor: string;
    enabled: boolean;
}

interface VipsIndexProps {
    vips: VipRow[];
    servidores: ServidorOption[];
    filters: { servidor_id: string; busca: string };
}

export default function VipsIndex({ vips, servidores, filters }: VipsIndexProps) {
    const [filterState, setFilterState] = React.useState(filters);
    const [modalOpen, setModalOpen] = React.useState(false);
    const [editing, setEditing] = React.useState<VipRow | null>(null);
    const [kitPreview, setKitPreview] = React.useState('');
    const [deleting, setDeleting] = React.useState<VipRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = React.useState(false);

    const form = useForm<{
        servidor_id: string;
        nome: string;
        packageId: string;
        preco: string;
        duracao_dias: string;
        destaque: boolean;
        ativo: boolean;
        cor_tipo: 'colorwheel' | 'string';
        cor1: string;
        cor2: string;
        cor_string: string;
        vantagens: string[];
        imagem_kit_upload: File | null;
        remover_imagem_kit: boolean;
        _versao_hash: string;
        _method?: 'put';
    }>({
        servidor_id: '0',
        nome: '',
        packageId: '',
        preco: '29.90',
        duracao_dias: '30',
        destaque: false,
        ativo: true,
        cor_tipo: 'colorwheel',
        cor1: '#ffffff',
        cor2: '#ffffff',
        cor_string: '',
        vantagens: [''],
        imagem_kit_upload: null,
        remover_imagem_kit: false,
        _versao_hash: '',
    });

    React.useEffect(() => {
        setFilterState(filters);
    }, [filters]);

    const applyFilters = (next = filterState) => {
        const params: Record<string, string> = {};
        if (next.servidor_id) params.servidor_id = next.servidor_id;
        if (next.busca.trim()) params.busca = next.busca.trim();
        router.get(route('admin.vips.index'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const openCreate = () => {
        setEditing(null);
        setKitPreview('');
        form.setData({
            servidor_id: servidores[0] ? String(servidores[0].id) : '0',
            nome: '',
            packageId: '',
            preco: '29.90',
            duracao_dias: '30',
            destaque: false,
            ativo: true,
            cor_tipo: 'colorwheel',
            cor1: '#ffffff',
            cor2: '#ffffff',
            cor_string: '',
            vantagens: [''],
            imagem_kit_upload: null,
            remover_imagem_kit: false,
            _versao_hash: '',
            _method: undefined,
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (v: VipRow) => {
        setEditing(v);
        setKitPreview(v.imagem_kit || '');
        form.setData({
            servidor_id: v.servidor_id ? String(v.servidor_id) : '0',
            nome: v.nome,
            packageId: v.packageId,
            preco: String(v.preco),
            duracao_dias: String(v.duracao_dias),
            destaque: v.destaque,
            ativo: v.ativo,
            cor_tipo: v.cor_tipo,
            cor1: v.cor1,
            cor2: v.cor2,
            cor_string: v.cor_string,
            vantagens: v.vantagens && v.vantagens.length > 0 ? v.vantagens : [''],
            imagem_kit_upload: null,
            remover_imagem_kit: false,
            _versao_hash: v._versao_hash,
            _method: 'put',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const url = editing ? route('admin.vips.update', editing.id) : route('admin.vips.store');
        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setModalOpen(false),
        });
    };

    const handleMcStyleChange = (patch: Partial<McStyleValue>) => {
        form.setData((prev) => ({ ...prev, ...patch }));
    };

    const fixedVipBenefits = React.useMemo<FixedBenefitItem[]>(() => {
        const rawNome = form.data.nome || '';
        const tagNomeLimpo = rawNome.replace(/^\s*vip\s*/i, '').replace(/\s+/g, '') || 'VIP';
        const kitNomeLimpo = rawNome.trim().replace(/^vip\s+/i, '').trim();
        const isGradient =
            form.data.cor_tipo === 'colorwheel' &&
            form.data.cor1.toLowerCase() !== form.data.cor2.toLowerCase();

        const tagPreview =
            form.data.cor_tipo === 'string' && form.data.cor_string.trim() ? (
                <span className="font-bold">
                    {renderMinecraftString(form.data.cor_string)}
                </span>
            ) : (
                <span
                    className="font-extrabold"
                    style={
                        isGradient
                            ? {
                                  backgroundImage: `linear-gradient(135deg, ${form.data.cor1}, ${form.data.cor2})`,
                                  WebkitBackgroundClip: 'text',
                                  WebkitTextFillColor: 'transparent',
                              }
                            : { color: form.data.cor1 || '#ffffff' }
                    }
                >
                    [{tagNomeLimpo}]
                </span>
            );

        return [
            {
                id: 'tag-tablist',
                title: 'Gerado automaticamente na loja a partir do nome e estilo do VIP',
                content: (
                    <span className="text-[#cbd5e1]">
                        TAG {tagPreview} na tablist
                    </span>
                ),
            },
            {
                id: 'kit-fixo',
                showInfoIcon: true,
                title: 'Benefício fixo automático (exibe o ícone (i) com a imagem do kit na loja)',
                content: (
                    <span className="text-[#cbd5e1]">
                        Kit Diario, Semanal e Mensal{kitNomeLimpo ? ` ${kitNomeLimpo}` : ''}
                    </span>
                ),
            },
        ];
    }, [form.data.nome, form.data.cor_tipo, form.data.cor1, form.data.cor2, form.data.cor_string]);

    const columns: DataTableColumn<VipRow>[] = [
        {
            key: 'nome',
            label: 'Pacote VIP',
            render: (v) => (
                <div>
                    <div className="flex items-center gap-2 font-semibold text-[#f8fafc]">
                        <span>
                            {v.cor_tipo === 'string' && v.cor_string
                                ? renderMinecraftString(v.cor_string)
                                : v.nome}
                        </span>
                        {v.destaque && <Star className="h-3.5 w-3.5 fill-[#f59e0b] text-[#f59e0b]" />}
                    </div>
                    <div className="font-mono text-xs text-[#94a3b8]">{v.packageId}</div>
                </div>
            ),
        },
        {
            key: 'servidor',
            label: 'Servidor',
            render: (v) => (
                <ServerBadge
                    name={v.servidor_nome}
                    color={v.servidor_cor}
                    fallbackColor="#B971DA"
                />
            ),
        },
        {
            key: 'preco',
            label: 'Preço',
            className: 'font-mono text-sm font-bold text-[#10b981]',
            render: (v) => v.preco.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }),
        },
        {
            key: 'duracao',
            label: 'Duração',
            className: 'font-mono text-xs text-[#94a3b8]',
            render: (v) => (v.duracao_dias > 0 ? `${v.duracao_dias} dias` : 'Permanente'),
        },
        {
            key: 'status',
            label: 'Status',
            render: (v) => {
                if (!v.ativo) return <StatusBadge tone="neutral" label="Inativo" />;
                if (!v.servidor_enabled) return <StatusBadge tone="warning" label="Servidor Oculto" />;
                return <StatusBadge tone="success" label="Ativo" />;
            },
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (v) => (
                <div className="inline-flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => openEdit(v)}
                        aria-label={`Editar VIP ${v.nome}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Pencil className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.post(route('admin.vips.toggle', v.id), {}, { preserveScroll: true })
                        }
                        aria-label={`Alternar status de ${v.nome}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Power className={v.ativo ? 'h-3.5 w-3.5 text-[#10b981]' : 'h-3.5 w-3.5 text-[#64748b]'} />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setDeleting(v)}
                        aria-label={`Excluir VIP ${v.nome}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                </div>
            ),
        },
    ];

    const vipsAtivos = vips.filter((v) => v.ativo && v.servidor_enabled);
    const vipsInativos = vips.filter((v) => !v.ativo || !v.servidor_enabled);

    return (
        <AdminLayout
            title="Pacotes VIP"
            subtitle={`${vips.length} pacote(s) • ${vipsAtivos.length} ativo(s) • ${vipsInativos.length} inativo(s)/oculto(s)`}
            activeModule="vips"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={openCreate}
                    className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                >
                    <Plus className="h-3.5 w-3.5" />
                    Novo VIP
                </Button>
            }
        >
            <FilterBar
                searchValue={filterState.busca}
                searchPlaceholder="Buscar por nome ou packageId..."
                onSearchChange={(val) => setFilterState((s) => ({ ...s, busca: val }))}
                selects={[
                    {
                        name: 'servidor_id',
                        label: 'Servidor',
                        value: filterState.servidor_id,
                        options: [
                            { value: '', label: 'Todos' },
                            { value: 'global', label: 'Global (Todos)' },
                            ...servidores.map((s) => ({ value: String(s.id), label: s.servername })),
                        ],
                        onChange: (val) => {
                            const next = { ...filterState, servidor_id: val };
                            setFilterState(next);
                            applyFilters(next);
                        },
                    },
                ]}
                hasFilters={Boolean(filters.busca || filters.servidor_id)}
                onSubmit={() => applyFilters()}
                onClear={() => {
                    const empty = { servidor_id: '', busca: '' };
                    setFilterState(empty);
                    applyFilters(empty);
                }}
            />

            <div className="space-y-6">
                <DataTable
                    headerTitle={`VIPs Ativos (${vipsAtivos.length})`}
                    columns={columns}
                    data={vipsAtivos}
                    rowKey={(row) => row.id}
                    emptyTitle="Nenhum VIP ativo."
                />

                {vipsInativos.length > 0 && (
                    <DataTable
                        headerTitle={`VIPs Inativos / Ocultos (${vipsInativos.length})`}
                        columns={columns}
                        data={vipsInativos}
                        rowKey={(row) => row.id}
                    />
                )}
            </div>

            <ModalForm
                open={modalOpen}
                onOpenChange={setModalOpen}
                title={editing ? `Editar VIP: ${editing.nome}` : 'Novo Pacote VIP'}
                onSubmit={handleSubmit}
                processing={form.processing}
                submitLabel={editing ? 'Salvar Alterações' : 'Cadastrar VIP'}
                size="xl"
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Nome *</label>
                            <Input
                                value={form.data.nome}
                                onChange={(e) => form.setData('nome', e.target.value)}
                                required
                                placeholder="Ex: VIP Nerd"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                            />
                            {form.errors.nome && <p className="mt-1 text-xs text-[#ef4444]">{form.errors.nome}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Servidor</label>
                            <Select
                                value={form.data.servidor_id}
                                onValueChange={(val) => form.setData('servidor_id', val)}
                            >
                                <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                    <SelectItem value="0">Global (Todos)</SelectItem>
                                    {servidores.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.servername}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Package ID (auto se vazio)
                            </label>
                            <Input
                                value={form.data.packageId}
                                onChange={(e) => form.setData('packageId', e.target.value)}
                                placeholder="vip_nerd_xxxx"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-xs text-[#f8fafc]"
                            />
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Preço (R$) *</label>
                            <Input
                                type="number"
                                step="0.01"
                                min="0.01"
                                value={form.data.preco}
                                onChange={(e) => form.setData('preco', e.target.value)}
                                required
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                            />
                            {form.errors.preco && <p className="mt-1 text-xs text-[#ef4444]">{form.errors.preco}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Duração (dias, 0 = permanente)
                            </label>
                            <Input
                                type="number"
                                min="0"
                                value={form.data.duracao_dias}
                                onChange={(e) => form.setData('duracao_dias', e.target.value)}
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                            />
                        </div>
                    </div>

                    <div>
                        <label className="mb-1.5 block text-xs font-medium text-[#94a3b8]">
                            Estilo da Tag no Minecraft
                        </label>
                        <McStyleEditor
                            kind="vip"
                            previewName={form.data.nome}
                            value={{
                                cor_tipo: form.data.cor_tipo,
                                cor1: form.data.cor1,
                                cor2: form.data.cor2,
                                cor_string: form.data.cor_string,
                            }}
                            onChange={handleMcStyleChange}
                        />
                    </div>

                    <BenefitsEditor
                        label="Benefícios do VIP"
                        addLabel="Adicionar Benefício"
                        placeholder="Ex: Acesso antecipado ao servidor (descrição opcional)"
                        items={form.data.vantagens}
                        onChange={(next) => form.setData('vantagens', next)}
                        fixedItems={fixedVipBenefits}
                        reorderable
                        helperText="Dica: use (texto) no final de um benefício para exibir o ícone (i) na loja, e [TAG] para destacar com a cor do VIP."
                    />

                    <div className="flex flex-wrap items-center justify-between gap-4 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                        <div className="flex items-center gap-3">
                            {kitPreview && (
                                <img
                                    src={kitPreview}
                                    alt="Kit"
                                    className="h-12 w-12 rounded-[6px] border border-[#1e293b] object-cover"
                                />
                            )}
                            <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-3 py-1.5 text-xs text-[#f8fafc] hover:border-[#3b82f6]">
                                <Upload className="h-3.5 w-3.5" />
                                Imagem do Kit
                                <input
                                    type="file"
                                    accept="image/*"
                                    className="hidden"
                                    onChange={(e) => {
                                        const file = e.target.files?.[0] ?? null;
                                        form.setData('imagem_kit_upload', file);
                                        if (file) {
                                            setKitPreview(URL.createObjectURL(file));
                                            form.setData('remover_imagem_kit', false);
                                        }
                                    }}
                                />
                            </label>
                        </div>

                        <div className="flex flex-wrap items-center gap-4">
                            <label className="flex cursor-pointer items-center gap-2 text-xs text-[#f8fafc]">
                                <Checkbox
                                    checked={form.data.destaque}
                                    onCheckedChange={(c) => form.setData('destaque', c === true)}
                                />
                                <span>Destaque na loja</span>
                            </label>
                            <label className="flex cursor-pointer items-center gap-2 text-xs text-[#f8fafc]">
                                <Checkbox
                                    checked={form.data.ativo}
                                    onCheckedChange={(c) => form.setData('ativo', c === true)}
                                />
                                <span>Pacote ativo</span>
                            </label>
                        </div>
                    </div>
                </div>
            </ModalForm>

            <ConfirmDeleteDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) setDeleting(null);
                }}
                description={`Excluir o pacote VIP "${deleting?.nome ?? ''}"?`}
                processing={deleteProcessing}
                onConfirm={() => {
                    if (!deleting) return;
                    setDeleteProcessing(true);
                    router.delete(route('admin.vips.destroy', deleting.id), {
                        preserveScroll: true,
                        onFinish: () => {
                            setDeleteProcessing(false);
                            setDeleting(null);
                        },
                    });
                }}
            />
        </AdminLayout>
    );
}
