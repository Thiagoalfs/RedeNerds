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
import { cn } from '@/lib/utils';
import { router, useForm } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Bold,
    Code,
    Eye,
    EyeOff,
    FolderTree,
    Globe,
    Heading2,
    ImagePlus,
    Italic,
    Link as LinkIcon,
    List,
    Pencil,
    Plus,
    Power,
    Trash2,
} from 'lucide-react';
import * as React from 'react';

interface ArtigoRow {
    id: number;
    categoria_id: number;
    categoria_nome: string;
    servidor_id: number | null;
    servidor_nome: string;
    servidor_cor: string;
    titulo: string;
    slug: string;
    conteudo: string;
    autor: string;
    publicado: boolean;
    ordem: number;
    visualizacoes: number;
    criado_em_fmt: string | null;
    _versao_hash: string;
}

interface CategoriaRow {
    id: number;
    servidor_id: number;
    servidor_nome: string;
    nome: string;
    slug: string;
    icone: string;
    ordem: number;
    artigos_count: number;
    _versao_hash: string;
}

interface ServidorOption {
    id: number;
    servername: string;
    themecolor: string;
}

interface WikiIndexProps {
    artigos: ArtigoRow[];
    categorias: CategoriaRow[];
    servidores: ServidorOption[];
    wikiHabilitada: boolean;
    filters: {
        busca: string;
        servidor_id: string;
        categoria_id: string;
        status: string;
    };
}

export default function WikiIndex({
    artigos,
    categorias,
    servidores,
    wikiHabilitada,
    filters,
}: WikiIndexProps) {
    const [tab, setTab] = React.useState<'artigos' | 'categorias'>('artigos');
    const [filterState, setFilterState] = React.useState(filters);
    const [catServidorFiltro, setCatServidorFiltro] = React.useState<string>(
        servidores[0] ? String(servidores[0].id) : '',
    );

    const [artigoModal, setArtigoModal] = React.useState(false);
    const [editingArtigo, setEditingArtigo] = React.useState<ArtigoRow | null>(null);
    const [deletingArtigo, setDeletingArtigo] = React.useState<ArtigoRow | null>(null);

    const [catModal, setCatModal] = React.useState(false);
    const [editingCat, setEditingCat] = React.useState<CategoriaRow | null>(null);
    const [deletingCat, setDeletingCat] = React.useState<CategoriaRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = React.useState(false);
    const [uploadingInline, setUploadingInline] = React.useState(false);

    const textareaRef = React.useRef<HTMLTextAreaElement | null>(null);

    const artigoForm = useForm<{
        categoria_id: string;
        titulo: string;
        slug: string;
        conteudo: string;
        publicado: boolean;
        ordem: string;
        _versao_hash: string;
    }>({
        categoria_id: categorias[0] ? String(categorias[0].id) : '',
        titulo: '',
        slug: '',
        conteudo: '',
        publicado: true,
        ordem: '0',
        _versao_hash: '',
    });

    const catForm = useForm<{
        servidor_id: string;
        nome: string;
        icone: string;
        ordem: string;
        _versao_hash: string;
    }>({
        servidor_id: servidores[0] ? String(servidores[0].id) : '',
        nome: '',
        icone: 'fa-solid fa-folder',
        ordem: '0',
        _versao_hash: '',
    });

    React.useEffect(() => {
        setFilterState(filters);
    }, [filters]);

    const applyFilters = (next = filterState) => {
        const params: Record<string, string> = {};
        if (next.busca.trim()) params.busca = next.busca.trim();
        if (next.servidor_id) params.servidor_id = next.servidor_id;
        if (next.categoria_id) params.categoria_id = next.categoria_id;
        if (next.status) params.status = next.status;
        router.get(route('admin.wiki.index'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const insertMarkdown = (before: string, after = '') => {
        const el = textareaRef.current;
        const current = artigoForm.data.conteudo;
        if (!el) {
            artigoForm.setData('conteudo', current + before + after);
            return;
        }
        const start = el.selectionStart ?? current.length;
        const end = el.selectionEnd ?? current.length;
        const selected = current.slice(start, end);
        const nextVal = current.slice(0, start) + before + selected + after + current.slice(end);
        artigoForm.setData('conteudo', nextVal);
    };

    const handleInlineImageUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;
        setUploadingInline(true);
        try {
            const fd = new FormData();
            fd.append('imagem', file);
            const xsrf = document.cookie
                .split('; ')
                .find((row) => row.startsWith('XSRF-TOKEN='))
                ?.split('=')[1];
            const res = await fetch(route('admin.wiki.upload-image'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}),
                },
                body: fd,
            });
            const json = await res.json();
            if (json?.success && json?.url) {
                insertMarkdown(`\n![${file.name}](${json.url})\n`);
            }
        } finally {
            setUploadingInline(false);
            e.target.value = '';
        }
    };

    const openCreateArtigo = () => {
        setEditingArtigo(null);
        artigoForm.setData({
            categoria_id: categorias[0] ? String(categorias[0].id) : '',
            titulo: '',
            slug: '',
            conteudo: '',
            publicado: true,
            ordem: '0',
            _versao_hash: '',
        });
        artigoForm.clearErrors();
        setArtigoModal(true);
    };

    const openEditArtigo = (a: ArtigoRow) => {
        setEditingArtigo(a);
        artigoForm.setData({
            categoria_id: String(a.categoria_id),
            titulo: a.titulo,
            slug: a.slug,
            conteudo: a.conteudo,
            publicado: a.publicado,
            ordem: String(a.ordem),
            _versao_hash: a._versao_hash,
        });
        artigoForm.clearErrors();
        setArtigoModal(true);
    };

    const openCreateCat = () => {
        setEditingCat(null);
        catForm.setData({
            servidor_id: catServidorFiltro || (servidores[0] ? String(servidores[0].id) : ''),
            nome: '',
            icone: 'fa-solid fa-folder',
            ordem: '0',
            _versao_hash: '',
        });
        catForm.clearErrors();
        setCatModal(true);
    };

    const openEditCat = (c: CategoriaRow) => {
        setEditingCat(c);
        catForm.setData({
            servidor_id: String(c.servidor_id),
            nome: c.nome,
            icone: c.icone,
            ordem: String(c.ordem),
            _versao_hash: c._versao_hash,
        });
        catForm.clearErrors();
        setCatModal(true);
    };

    const filteredCategories = React.useMemo(() => {
        if (!catServidorFiltro) return categorias;
        return categorias.filter((c) => String(c.servidor_id) === catServidorFiltro);
    }, [categorias, catServidorFiltro]);

    const artigoColumns: DataTableColumn<ArtigoRow>[] = [
        {
            key: 'titulo',
            label: 'Artigo',
            render: (a) => (
                <div>
                    <div className="font-semibold text-[#f8fafc]">{a.titulo}</div>
                    <div className="font-mono text-xs text-[#94a3b8]">/{a.slug}</div>
                </div>
            ),
        },
        {
            key: 'servidor',
            label: 'Servidor',
            render: (a) => (
                <ServerBadge
                    name={a.servidor_nome}
                    color={a.servidor_cor}
                    showIcon={false}
                />
            ),
        },
        {
            key: 'categoria',
            label: 'Categoria',
            render: (a) => <StatusBadge tone="neutral" label={a.categoria_nome} />,
        },
        {
            key: 'views',
            label: 'Views',
            className: 'font-mono text-xs text-[#94a3b8]',
            render: (a) => a.visualizacoes,
        },
        {
            key: 'status',
            label: 'Status',
            render: (a) => (
                <StatusBadge
                    tone={a.publicado ? 'success' : 'neutral'}
                    label={a.publicado ? 'Publicado' : 'Oculto'}
                />
            ),
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (a) => (
                <div className="inline-flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => openEditArtigo(a)}
                        aria-label={`Editar artigo ${a.titulo}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Pencil className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.post(route('admin.wiki.toggle', a.id), {}, { preserveScroll: true })
                        }
                        aria-label={`Alternar publicação de ${a.titulo}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Power className={a.publicado ? 'h-3.5 w-3.5 text-[#10b981]' : 'h-3.5 w-3.5 text-[#64748b]'} />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setDeletingArtigo(a)}
                        aria-label={`Excluir artigo ${a.titulo}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                </div>
            ),
        },
    ];

    const categoriaColumns: DataTableColumn<CategoriaRow>[] = [
        {
            key: 'nome',
            label: 'Categoria',
            render: (c) => (
                <div>
                    <div className="font-semibold text-[#f8fafc]">{c.nome}</div>
                    <div className="font-mono text-xs text-[#94a3b8]">{c.icone}</div>
                </div>
            ),
        },
        {
            key: 'slug',
            label: 'Slug',
            className: 'font-mono text-xs text-[#94a3b8]',
            render: (c) => c.slug,
        },
        {
            key: 'ordem',
            label: 'Ordem',
            className: 'font-mono text-xs text-[#94a3b8]',
            render: (c) => c.ordem,
        },
        {
            key: 'artigos',
            label: 'Artigos',
            render: (c) => <StatusBadge tone="neutral" label={`${c.artigos_count} artigos`} />,
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (c) => (
                <div className="inline-flex items-center gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.post(
                                route('admin.wiki.categorias.reorder'),
                                { id: c.id, direction: 'up' },
                                { preserveScroll: true },
                            )
                        }
                        title="Mover para cima"
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <ArrowUp className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.post(
                                route('admin.wiki.categorias.reorder'),
                                { id: c.id, direction: 'down' },
                                { preserveScroll: true },
                            )
                        }
                        title="Mover para baixo"
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <ArrowDown className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => openEditCat(c)}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Pencil className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={c.artigos_count > 0}
                        onClick={() => setDeletingCat(c)}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15 disabled:opacity-40"
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AdminLayout
            title="Wiki & Tutoriais"
            subtitle={`${artigos.length} artigos • ${categorias.length} categorias`}
            activeModule="wiki"
            actions={
                <>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.post(route('admin.wiki.toggle-geral'), {}, { preserveScroll: true })
                        }
                        className={cn(
                            'h-8 rounded-[6px] border-[#1e293b] bg-[#111827] px-3 text-xs font-semibold',
                            wikiHabilitada ? 'text-[#10b981]' : 'text-[#ef4444]',
                        )}
                    >
                        {wikiHabilitada ? <Globe className="h-3.5 w-3.5" /> : <EyeOff className="h-3.5 w-3.5" />}
                        Wiki: {wikiHabilitada ? 'Ativa' : 'Oculta'}
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        onClick={tab === 'artigos' ? openCreateArtigo : openCreateCat}
                        className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                    >
                        <Plus className="h-3.5 w-3.5" />
                        {tab === 'artigos' ? 'Novo Artigo' : 'Nova Categoria'}
                    </Button>
                </>
            }
        >
            {/* Sub-tabs */}
            <div className="mb-4 flex items-center gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant={tab === 'artigos' ? 'default' : 'outline'}
                    onClick={() => setTab('artigos')}
                    className={cn(
                        'h-8 rounded-[6px] text-xs',
                        tab === 'artigos'
                            ? 'bg-[#3b82f6] text-white'
                            : 'border-[#1e293b] bg-[#111827] text-[#94a3b8]',
                    )}
                >
                    <Eye className="h-3.5 w-3.5" />
                    Artigos ({artigos.length})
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
                    <FolderTree className="h-3.5 w-3.5" />
                    Categorias ({categorias.length})
                </Button>
            </div>

            {tab === 'artigos' ? (
                <>
                    <FilterBar
                        searchValue={filterState.busca}
                        searchPlaceholder="Buscar por título, slug ou autor..."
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
                                    const next = { ...filterState, servidor_id: val, categoria_id: '' };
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
                                    ...categorias
                                        .filter(
                                            (c) =>
                                                !filterState.servidor_id ||
                                                String(c.servidor_id) === filterState.servidor_id,
                                        )
                                        .map((c) => ({
                                            value: String(c.id),
                                            label: `${c.servidor_nome} — ${c.nome}`,
                                        })),
                                ],
                                onChange: (val) => {
                                    const next = { ...filterState, categoria_id: val };
                                    setFilterState(next);
                                    applyFilters(next);
                                },
                            },
                            {
                                name: 'status',
                                label: 'Status',
                                value: filterState.status,
                                options: [
                                    { value: '', label: 'Todos' },
                                    { value: 'publicado', label: 'Publicados' },
                                    { value: 'oculto', label: 'Ocultos' },
                                ],
                                onChange: (val) => {
                                    const next = { ...filterState, status: val };
                                    setFilterState(next);
                                    applyFilters(next);
                                },
                            },
                        ]}
                        hasFilters={Boolean(
                            filters.busca || filters.servidor_id || filters.categoria_id || filters.status,
                        )}
                        onSubmit={() => applyFilters()}
                        onClear={() => {
                            const empty = { busca: '', servidor_id: '', categoria_id: '', status: '' };
                            setFilterState(empty);
                            applyFilters(empty);
                        }}
                    />

                    <DataTable
                        columns={artigoColumns}
                        data={artigos}
                        rowKey={(row) => row.id}
                        emptyTitle="Nenhum artigo encontrado."
                    />
                </>
            ) : (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center gap-3 rounded-[8px] border border-[#1e293b] bg-[#111827]/70 p-3">
                        <span className="text-xs font-medium text-[#94a3b8]">Servidor:</span>
                        <Select value={catServidorFiltro} onValueChange={setCatServidorFiltro}>
                            <SelectTrigger className="h-9 w-64 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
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

                    <DataTable
                        columns={categoriaColumns}
                        data={filteredCategories}
                        rowKey={(row) => row.id}
                        emptyTitle="Nenhuma categoria para este servidor."
                    />
                </div>
            )}

            {/* Article Modal with Markdown Toolbar */}
            <ModalForm
                open={artigoModal}
                onOpenChange={setArtigoModal}
                title={editingArtigo ? `Editar Artigo: ${editingArtigo.titulo}` : 'Novo Artigo da Wiki'}
                onSubmit={(e) => {
                    e.preventDefault();
                    const opts = { preserveScroll: true, onSuccess: () => setArtigoModal(false) };
                    if (editingArtigo) {
                        artigoForm.put(route('admin.wiki.update', editingArtigo.id), opts);
                    } else {
                        artigoForm.post(route('admin.wiki.store'), opts);
                    }
                }}
                processing={artigoForm.processing}
                submitLabel={editingArtigo ? 'Salvar Alterações' : 'Publicar Artigo'}
                size="xl"
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div className="sm:col-span-2">
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Título *</label>
                            <Input
                                value={artigoForm.data.titulo}
                                onChange={(e) => artigoForm.setData('titulo', e.target.value)}
                                required
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                            />
                            {artigoForm.errors.titulo && (
                                <p className="mt-1 text-xs text-[#ef4444]">{artigoForm.errors.titulo}</p>
                            )}
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Categoria *</label>
                            <Select
                                value={artigoForm.data.categoria_id}
                                onValueChange={(val) => artigoForm.setData('categoria_id', val)}
                            >
                                <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                    {categorias.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.servidor_nome} — {c.nome}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div>
                        <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                            <label className="text-xs font-medium text-[#94a3b8]">Conteúdo (Markdown) *</label>
                            <div className="flex flex-wrap items-center gap-1">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => insertMarkdown('## ')}
                                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                                >
                                    <Heading2 className="h-3.5 w-3.5" />
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => insertMarkdown('**', '**')}
                                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                                >
                                    <Bold className="h-3.5 w-3.5" />
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => insertMarkdown('*', '*')}
                                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                                >
                                    <Italic className="h-3.5 w-3.5" />
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => insertMarkdown('\n- ')}
                                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                                >
                                    <List className="h-3.5 w-3.5" />
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => insertMarkdown('`', '`')}
                                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                                >
                                    <Code className="h-3.5 w-3.5" />
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => insertMarkdown('[texto](', ')')}
                                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                                >
                                    <LinkIcon className="h-3.5 w-3.5" />
                                </Button>
                                <label className="inline-flex h-7 cursor-pointer items-center gap-1 rounded-[6px] border border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#3b82f6] hover:border-[#3b82f6]">
                                    <ImagePlus className="h-3.5 w-3.5" />
                                    {uploadingInline ? 'Enviando...' : 'Imagem'}
                                    <input
                                        type="file"
                                        accept="image/*"
                                        className="hidden"
                                        onChange={handleInlineImageUpload}
                                    />
                                </label>
                            </div>
                        </div>
                        <textarea
                            ref={textareaRef}
                            rows={10}
                            value={artigoForm.data.conteudo}
                            onChange={(e) => artigoForm.setData('conteudo', e.target.value)}
                            required
                            className="w-full rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3 font-mono text-xs text-[#f8fafc] focus:border-[#3b82f6] focus:outline-none"
                        />
                    </div>

                    <label className="flex cursor-pointer items-center gap-2.5 text-sm text-[#f8fafc]">
                        <Checkbox
                            checked={artigoForm.data.publicado}
                            onCheckedChange={(c) => artigoForm.setData('publicado', c === true)}
                        />
                        <span>Artigo publicado na Wiki</span>
                    </label>
                </div>
            </ModalForm>

            {/* Category Modal */}
            <ModalForm
                open={catModal}
                onOpenChange={setCatModal}
                title={editingCat ? `Editar Categoria: ${editingCat.nome}` : 'Nova Categoria da Wiki'}
                onSubmit={(e) => {
                    e.preventDefault();
                    const opts = { preserveScroll: true, onSuccess: () => setCatModal(false) };
                    if (editingCat) {
                        catForm.put(route('admin.wiki.categorias.update', editingCat.id), opts);
                    } else {
                        catForm.post(route('admin.wiki.categorias.store'), opts);
                    }
                }}
                processing={catForm.processing}
            >
                <div className="space-y-3">
                    {!editingCat && (
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Servidor</label>
                            <Select
                                value={catForm.data.servidor_id}
                                onValueChange={(val) => catForm.setData('servidor_id', val)}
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
                    )}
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
                </div>
            </ModalForm>

            <ConfirmDeleteDialog
                open={deletingArtigo !== null}
                onOpenChange={(open) => {
                    if (!open) setDeletingArtigo(null);
                }}
                description={`Excluir o artigo "${deletingArtigo?.titulo ?? ''}"?`}
                processing={deleteProcessing}
                onConfirm={() => {
                    if (!deletingArtigo) return;
                    setDeleteProcessing(true);
                    router.delete(route('admin.wiki.destroy', deletingArtigo.id), {
                        preserveScroll: true,
                        onFinish: () => {
                            setDeleteProcessing(false);
                            setDeletingArtigo(null);
                        },
                    });
                }}
            />

            <ConfirmDeleteDialog
                open={deletingCat !== null}
                onOpenChange={(open) => {
                    if (!open) setDeletingCat(null);
                }}
                description={`Excluir a categoria "${deletingCat?.nome ?? ''}"?`}
                processing={deleteProcessing}
                onConfirm={() => {
                    if (!deletingCat) return;
                    setDeleteProcessing(true);
                    router.delete(route('admin.wiki.categorias.destroy', deletingCat.id), {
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
