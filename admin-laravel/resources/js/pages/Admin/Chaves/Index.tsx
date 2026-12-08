import { AdminLayout } from '@/components/admin/AdminLayout';
import { BenefitsEditor } from '@/components/admin/BenefitsEditor';
import { ConfirmDeleteDialog } from '@/components/admin/ConfirmDeleteDialog';
import { DataTable, DataTableColumn } from '@/components/admin/DataTable';
import { FilterBar } from '@/components/admin/FilterBar';
import { ImageLightboxModal } from '@/components/admin/ImageLightboxModal';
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
import { cn } from '@/lib/utils';
import { router, useForm } from '@inertiajs/react';
import { FolderKanban, KeyRound, Pencil, Plus, Power, Server, Star, Trash2, Upload } from 'lucide-react';
import * as React from 'react';

interface ChaveRow {
    id: number;
    servidor_id: number;
    servidor_nome: string;
    servidor_cor: string;
    servidor_enabled: boolean;
    categoria_id: number | null;
    categoria_nome: string | null;
    nome: string;
    imagem: string | null;
    packageId: string;
    preco: number;
    destaque: boolean;
    permite_multiplo: boolean;
    ativo: boolean;
    cor1: string;
    cor2: string;
    cor_tipo: 'colorwheel' | 'string';
    cor_string: string;
    vantagens: string[];
    _versao_hash: string;
}

interface CategoriaRow {
    id: number;
    nome: string;
    slug: string;
    icone: string;
    ordem: number;
    ativo: boolean;
    chaves_count: number;
    _versao_hash: string;
}

interface ServidorOption {
    id: number;
    servername: string;
    themecolor: string;
    enabled: boolean;
}

interface ChavesIndexProps {
    chaves: ChaveRow[];
    categorias: CategoriaRow[];
    servidores: ServidorOption[];
    filters: { servidor_id: string; categoria_id: string; busca: string };
}

export default function ChavesIndex({
    chaves,
    categorias,
    servidores,
    filters,
}: ChavesIndexProps) {
    const [tab, setTab] = React.useState<'chaves' | 'categorias'>('chaves');
    const [filterState, setFilterState] = React.useState(filters);
    const [modalOpen, setModalOpen] = React.useState(false);
    const [editing, setEditing] = React.useState<ChaveRow | null>(null);
    const [imgPreview, setImgPreview] = React.useState('');
    const [lightbox, setLightbox] = React.useState<{ src: string; title: string } | null>(null);
    const [deleting, setDeleting] = React.useState<ChaveRow | null>(null);

    const [catModal, setCatModal] = React.useState(false);
    const [editingCat, setEditingCat] = React.useState<CategoriaRow | null>(null);
    const [deletingCat, setDeletingCat] = React.useState<CategoriaRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = React.useState(false);

    const form = useForm<{
        servidor_id: string;
        categoria_id: string;
        nome: string;
        packageId: string;
        preco: string;
        destaque: boolean;
        permite_multiplo: boolean;
        ativo: boolean;
        cor_tipo: 'colorwheel' | 'string';
        cor1: string;
        cor2: string;
        cor_string: string;
        vantagens: string[];
        imagem_upload: File | null;
        remover_imagem: boolean;
        _versao_hash: string;
        _method?: 'put';
    }>({
        servidor_id: servidores[0] ? String(servidores[0].id) : '',
        categoria_id: '0',
        nome: '',
        packageId: '',
        preco: '9.90',
        destaque: false,
        permite_multiplo: true,
        ativo: true,
        cor_tipo: 'colorwheel',
        cor1: '#FFD700',
        cor2: '#FFA500',
        cor_string: '',
        vantagens: ['Abertura na Caixa Mítica do Spawn'],
        imagem_upload: null,
        remover_imagem: false,
        _versao_hash: '',
    });

    const catForm = useForm<{
        nome: string;
        slug: string;
        icone: string;
        ordem: string;
        ativo: boolean;
        _versao_hash: string;
    }>({
        nome: '',
        slug: '',
        icone: 'fa-solid fa-box-open',
        ordem: '0',
        ativo: true,
        _versao_hash: '',
    });

    React.useEffect(() => {
        setFilterState(filters);
    }, [filters]);

    const applyFilters = (next = filterState) => {
        const params: Record<string, string> = {};
        if (next.servidor_id) params.servidor_id = next.servidor_id;
        if (next.categoria_id) params.categoria_id = next.categoria_id;
        if (next.busca.trim()) params.busca = next.busca.trim();
        router.get(route('admin.chaves.index'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const openCreate = () => {
        setEditing(null);
        setImgPreview('');
        form.setData({
            servidor_id: servidores[0] ? String(servidores[0].id) : '',
            categoria_id: '0',
            nome: '',
            packageId: '',
            preco: '9.90',
            destaque: false,
            permite_multiplo: true,
            ativo: true,
            cor_tipo: 'colorwheel',
            cor1: '#FFD700',
            cor2: '#FFA500',
            cor_string: '',
            vantagens: ['Abertura na Caixa Mítica do Spawn'],
            imagem_upload: null,
            remover_imagem: false,
            _versao_hash: '',
            _method: undefined,
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (c: ChaveRow) => {
        setEditing(c);
        setImgPreview(c.imagem || '');
        form.setData({
            servidor_id: String(c.servidor_id),
            categoria_id: c.categoria_id ? String(c.categoria_id) : '0',
            nome: c.nome,
            packageId: c.packageId,
            preco: String(c.preco),
            destaque: c.destaque,
            permite_multiplo: c.permite_multiplo,
            ativo: c.ativo,
            cor_tipo: c.cor_tipo,
            cor1: c.cor1,
            cor2: c.cor2,
            cor_string: c.cor_string,
            vantagens: c.vantagens && c.vantagens.length > 0 ? c.vantagens : [''],
            imagem_upload: null,
            remover_imagem: false,
            _versao_hash: c._versao_hash,
            _method: 'put',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openCreateCat = () => {
        setEditingCat(null);
        catForm.setData({
            nome: '',
            slug: '',
            icone: 'fa-solid fa-box-open',
            ordem: '0',
            ativo: true,
            _versao_hash: '',
        });
        catForm.clearErrors();
        setCatModal(true);
    };

    const openEditCat = (cat: CategoriaRow) => {
        setEditingCat(cat);
        catForm.setData({
            nome: cat.nome,
            slug: cat.slug,
            icone: cat.icone,
            ordem: String(cat.ordem),
            ativo: cat.ativo,
            _versao_hash: cat._versao_hash,
        });
        catForm.clearErrors();
        setCatModal(true);
    };

    const handleMcStyleChange = (patch: Partial<McStyleValue>) => {
        form.setData((prev) => ({ ...prev, ...patch }));
    };

    const columns: DataTableColumn<ChaveRow>[] = [
        {
            key: 'imagem',
            label: 'Img',
            className: 'w-14',
            render: (c) =>
                c.imagem ? (
                    <button
                        type="button"
                        onClick={() => setLightbox({ src: c.imagem!, title: c.nome })}
                        className="h-9 w-9 overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#111827]"
                    >
                        <img src={c.imagem} alt={c.nome} className="h-full w-full object-cover" />
                    </button>
                ) : (
                    <div className="flex h-9 w-9 items-center justify-center rounded-[6px] border border-[#1e293b] bg-[#111827] text-[#64748b]">
                        <KeyRound className="h-4 w-4" />
                    </div>
                ),
        },
        {
            key: 'nome',
            label: 'Pacote',
            render: (c) => (
                <div>
                    <div className="flex items-center gap-1.5 font-semibold text-[#f8fafc]">
                        <span>
                            {c.cor_tipo === 'string' && c.cor_string
                                ? renderMinecraftString(c.cor_string)
                                : c.nome}
                        </span>
                        {c.destaque && <Star className="h-3.5 w-3.5 fill-[#f59e0b] text-[#f59e0b]" />}
                    </div>
                    <div className="font-mono text-xs text-[#94a3b8]">{c.packageId}</div>
                </div>
            ),
        },
        {
            key: 'servidor',
            label: 'Servidor',
            render: (c) => (
                <ServerBadge
                    name={c.servidor_nome}
                    color={c.servidor_cor}
                    fallbackColor="#F59E0B"
                />
            ),
        },
        {
            key: 'categoria',
            label: 'Categoria',
            render: (c) => (
                <StatusBadge tone="neutral" label={c.categoria_nome || 'Sem categoria'} />
            ),
        },
        {
            key: 'preco',
            label: 'Preço',
            className: 'font-mono text-sm font-bold text-[#10b981]',
            render: (c) => c.preco.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }),
        },
        {
            key: 'status',
            label: 'Status',
            render: (c) => <StatusBadge active={c.ativo && c.servidor_enabled} />,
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
                        aria-label={`Editar pacote ${c.nome}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Pencil className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.post(route('admin.chaves.toggle', c.id), {}, { preserveScroll: true })
                        }
                        aria-label={`Alternar status de ${c.nome}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Power className={c.ativo ? 'h-3.5 w-3.5 text-[#10b981]' : 'h-3.5 w-3.5 text-[#64748b]'} />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setDeleting(c)}
                        aria-label={`Excluir pacote ${c.nome}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                </div>
            ),
        },
    ];

    const catColumns: DataTableColumn<CategoriaRow>[] = [
        {
            key: 'nome',
            label: 'Categoria',
            render: (cat) => (
                <div>
                    <div className="font-semibold text-[#f8fafc]">{cat.nome}</div>
                    <div className="font-mono text-xs text-[#94a3b8]">{cat.icone}</div>
                </div>
            ),
        },
        {
            key: 'slug',
            label: 'Slug',
            className: 'font-mono text-xs text-[#94a3b8]',
            render: (cat) => cat.slug,
        },
        {
            key: 'ordem',
            label: 'Ordem',
            className: 'font-mono text-xs text-[#94a3b8]',
            render: (cat) => cat.ordem,
        },
        {
            key: 'chaves',
            label: 'Pacotes',
            render: (cat) => <StatusBadge tone="neutral" label={`${cat.chaves_count} pacotes`} />,
        },
        {
            key: 'status',
            label: 'Status',
            render: (cat) => <StatusBadge active={cat.ativo} />,
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (cat) => (
                <div className="inline-flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => openEditCat(cat)}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Pencil className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setDeletingCat(cat)}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                </div>
            ),
        },
    ];

    const chavesAtivas = React.useMemo(() => chaves.filter((c) => c.ativo), [chaves]);
    const chavesInativas = React.useMemo(() => chaves.filter((c) => !c.ativo), [chaves]);

    return (
        <AdminLayout
            title="Chaves & Caixas"
            subtitle={`${chaves.length} pacote(s) • ${categorias.length} categoria(s)`}
            activeModule="chaves"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={tab === 'chaves' ? openCreate : openCreateCat}
                    className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                >
                    <Plus className="h-3.5 w-3.5" />
                    {tab === 'chaves' ? 'Novo Pacote' : 'Nova Categoria'}
                </Button>
            }
        >
            <div className="mb-4 flex items-center gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant={tab === 'chaves' ? 'default' : 'outline'}
                    onClick={() => setTab('chaves')}
                    className={cn(
                        'h-8 rounded-[6px] text-xs',
                        tab === 'chaves'
                            ? 'bg-[#3b82f6] text-white'
                            : 'border-[#1e293b] bg-[#111827] text-[#94a3b8]',
                    )}
                >
                    <KeyRound className="h-3.5 w-3.5" />
                    Pacotes ({chaves.length})
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant={tab === 'categorias' ? 'default' : 'outline'}
                    onClick={() => setTab('categorias')}
                    className={cn(
                        'h-8 rounded-[6px] text-xs',
                        tab === 'categorias'
                            ? 'bg-[#3b82f6] text-white'
                            : 'border-[#1e293b] bg-[#111827] text-[#94a3b8]',
                    )}
                >
                    <FolderKanban className="h-3.5 w-3.5" />
                    Categorias ({categorias.length})
                </Button>
            </div>

            {tab === 'chaves' ? (
                <>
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
                                    ...servidores.map((s) => ({ value: String(s.id), label: s.servername })),
                                ],
                                onChange: (val) => {
                                    const next = { ...filterState, servidor_id: val };
                                    setFilterState(next);
                                    applyFilters(next);
                                },
                            },
                            {
                                name: 'categoria_id',
                                label: 'Categoria',
                                value: filterState.categoria_id,
                                options: [
                                    { value: '', label: 'Todas' },
                                    { value: 'sem_categoria', label: 'Sem categoria' },
                                    ...categorias.map((c) => ({ value: String(c.id), label: c.nome })),
                                ],
                                onChange: (val) => {
                                    const next = { ...filterState, categoria_id: val };
                                    setFilterState(next);
                                    applyFilters(next);
                                },
                            },
                        ]}
                        hasFilters={Boolean(filters.busca || filters.servidor_id || filters.categoria_id)}
                        onSubmit={() => applyFilters()}
                        onClear={() => {
                            const empty = { servidor_id: '', categoria_id: '', busca: '' };
                            setFilterState(empty);
                            applyFilters(empty);
                        }}
                    />

                    <div className="space-y-6">
                        <DataTable
                            headerTitle={`Pacotes Ativos (${chavesAtivas.length})`}
                            columns={columns}
                            data={chavesAtivas}
                            rowKey={(row) => row.id}
                            emptyTitle="Nenhum pacote ativo."
                        />

                        {chavesInativas.length > 0 && (
                            <DataTable
                                headerTitle={`Pacotes Inativos / Ocultos (${chavesInativas.length})`}
                                columns={columns}
                                data={chavesInativas}
                                rowKey={(row) => row.id}
                            />
                        )}
                    </div>
                </>
            ) : (
                <DataTable
                    columns={catColumns}
                    data={categorias}
                    rowKey={(row) => row.id}
                    emptyTitle="Nenhuma categoria cadastrada."
                />
            )}

            {/* Create/Edit Chave Modal */}
            <ModalForm
                open={modalOpen}
                onOpenChange={setModalOpen}
                title={editing ? `Editar Pacote: ${editing.nome}` : 'Novo Pacote de Chave / Caixa'}
                onSubmit={(e) => {
                    e.preventDefault();
                    const url = editing
                        ? route('admin.chaves.update', editing.id)
                        : route('admin.chaves.store');
                    form.post(url, {
                        forceFormData: true,
                        preserveScroll: true,
                        onSuccess: () => setModalOpen(false),
                    });
                }}
                processing={form.processing}
                submitLabel={editing ? 'Salvar Alterações' : 'Cadastrar Pacote'}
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
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Servidor *</label>
                            <Select
                                value={form.data.servidor_id}
                                onValueChange={(val) => form.setData('servidor_id', val)}
                            >
                                <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                    {servidores.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.servername}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Categoria</label>
                            <Select
                                value={form.data.categoria_id}
                                onValueChange={(val) => form.setData('categoria_id', val)}
                            >
                                <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                    <SelectItem value="0">Sem categoria</SelectItem>
                                    {categorias.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.nome}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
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
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Package ID (auto se vazio)
                            </label>
                            <Input
                                value={form.data.packageId}
                                onChange={(e) => form.setData('packageId', e.target.value)}
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-xs text-[#f8fafc]"
                            />
                        </div>
                    </div>

                    <McStyleEditor
                        kind="chave"
                        previewName={form.data.nome}
                        value={{
                            cor_tipo: form.data.cor_tipo,
                            cor1: form.data.cor1,
                            cor2: form.data.cor2,
                            cor_string: form.data.cor_string,
                        }}
                        onChange={handleMcStyleChange}
                    />

                    <BenefitsEditor
                        label="Itens / Benefícios do Pacote"
                        addLabel="Adicionar Item"
                        placeholder="Ex: Espada Lendária de Fogo (descrição opcional)"
                        items={form.data.vantagens}
                        onChange={(next) => form.setData('vantagens', next)}
                        iconType="gift"
                        helperText="Dica: use (texto) no final de um item para exibir o ícone (i) na loja, e [TAG] para destacar com a cor do pacote."
                    />

                    <div className="flex flex-wrap items-center justify-between gap-4 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                        <div className="flex items-center gap-3">
                            {imgPreview && (
                                <img
                                    src={imgPreview}
                                    alt="Preview"
                                    className="h-12 w-12 rounded-[6px] border border-[#1e293b] object-cover"
                                />
                            )}
                            <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-3 py-1.5 text-xs text-[#f8fafc] hover:border-[#3b82f6]">
                                <Upload className="h-3.5 w-3.5" />
                                Enviar Imagem
                                <input
                                    type="file"
                                    accept="image/*"
                                    className="hidden"
                                    onChange={(e) => {
                                        const file = e.target.files?.[0] ?? null;
                                        form.setData('imagem_upload', file);
                                        if (file) {
                                            setImgPreview(URL.createObjectURL(file));
                                            form.setData('remover_imagem', false);
                                        }
                                    }}
                                />
                            </label>
                        </div>

                        <div className="flex flex-wrap items-center gap-4">
                            <label className="flex cursor-pointer items-center gap-2 text-xs text-[#f8fafc]">
                                <Checkbox
                                    checked={form.data.permite_multiplo}
                                    onCheckedChange={(c) => form.setData('permite_multiplo', c === true)}
                                />
                                <span>Permite múltiplas unidades</span>
                            </label>
                            <label className="flex cursor-pointer items-center gap-2 text-xs text-[#f8fafc]">
                                <Checkbox
                                    checked={form.data.destaque}
                                    onCheckedChange={(c) => form.setData('destaque', c === true)}
                                />
                                <span>Destaque</span>
                            </label>
                            <label className="flex cursor-pointer items-center gap-2 text-xs text-[#f8fafc]">
                                <Checkbox
                                    checked={form.data.ativo}
                                    onCheckedChange={(c) => form.setData('ativo', c === true)}
                                />
                                <span>Ativo</span>
                            </label>
                        </div>
                    </div>
                </div>
            </ModalForm>

            {/* Category Modal */}
            <ModalForm
                open={catModal}
                onOpenChange={setCatModal}
                title={editingCat ? `Editar Categoria: ${editingCat.nome}` : 'Nova Categoria de Pacotes'}
                onSubmit={(e) => {
                    e.preventDefault();
                    const opts = { preserveScroll: true, onSuccess: () => setCatModal(false) };
                    if (editingCat) {
                        catForm.put(route('admin.chaves.categorias.update', editingCat.id), opts);
                    } else {
                        catForm.post(route('admin.chaves.categorias.store'), opts);
                    }
                }}
                processing={catForm.processing}
            >
                <div className="space-y-3">
                    <div>
                        <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Nome *</label>
                        <Input
                            value={catForm.data.nome}
                            onChange={(e) => catForm.setData('nome', e.target.value)}
                            required
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                        />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Ícone (FontAwesome)</label>
                            <Input
                                value={catForm.data.icone}
                                onChange={(e) => catForm.setData('icone', e.target.value)}
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-xs text-[#f8fafc]"
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Ordem</label>
                            <Input
                                type="number"
                                min="0"
                                value={catForm.data.ordem}
                                onChange={(e) => catForm.setData('ordem', e.target.value)}
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                            />
                        </div>
                    </div>
                    <label className="flex cursor-pointer items-center gap-2 text-sm text-[#f8fafc]">
                        <Checkbox
                            checked={catForm.data.ativo}
                            onCheckedChange={(c) => catForm.setData('ativo', c === true)}
                        />
                        <span>Categoria ativa</span>
                    </label>
                </div>
            </ModalForm>

            <ImageLightboxModal
                open={lightbox !== null}
                onOpenChange={(open) => {
                    if (!open) setLightbox(null);
                }}
                src={lightbox?.src ?? null}
                title={lightbox?.title}
            />

            <ConfirmDeleteDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) setDeleting(null);
                }}
                description={`Excluir o pacote "${deleting?.nome ?? ''}"?`}
                processing={deleteProcessing}
                onConfirm={() => {
                    if (!deleting) return;
                    setDeleteProcessing(true);
                    router.delete(route('admin.chaves.destroy', deleting.id), {
                        preserveScroll: true,
                        onFinish: () => {
                            setDeleteProcessing(false);
                            setDeleting(null);
                        },
                    });
                }}
            />

            <ConfirmDeleteDialog
                open={deletingCat !== null}
                onOpenChange={(open) => {
                    if (!open) setDeletingCat(null);
                }}
                description={`Excluir a categoria "${deletingCat?.nome ?? ''}"? Os pacotes vinculados ficarão sem categoria.`}
                processing={deleteProcessing}
                onConfirm={() => {
                    if (!deletingCat) return;
                    setDeleteProcessing(true);
                    router.delete(route('admin.chaves.categorias.destroy', deletingCat.id), {
                        preserveScroll: true,
                        onFinish: () => {
                            setDeleteProcessing(false);
                            setDeletingCat(null);
                        },
                    });
                }}
            />
        </AdminLayout>
    );
}
