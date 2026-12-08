import { AdminLayout } from '@/components/admin/AdminLayout';
import { ConfirmDeleteDialog } from '@/components/admin/ConfirmDeleteDialog';
import { DataTable, DataTableColumn } from '@/components/admin/DataTable';
import { FilterBar } from '@/components/admin/FilterBar';
import { ImageLightboxModal } from '@/components/admin/ImageLightboxModal';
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
import { Link, router, useForm } from '@inertiajs/react';
import { Image as ImageIcon, Pencil, Plus, Server, Trash2, Upload } from 'lucide-react';
import * as React from 'react';

interface NoticiaRow {
    id: number;
    titulo: string;
    conteudo: string;
    autor: string;
    capa: string | null;
    category: string;
    categoria_envio: string;
    discord_msg_id: string | null;
    servidor_cor: string;
    criado_em_fmt: string | null;
    _versao_hash: string;
}

interface ServidorOption {
    id: number;
    servername: string;
    themecolor: string;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface NoticiasIndexProps {
    noticias: {
        data: NoticiaRow[];
        current_page: number;
        last_page: number;
        total: number;
        links: PaginationLink[];
    };
    servidores: ServidorOption[];
    webhooksPorServidor: Record<string, { Anúncios: boolean; Atualizações: boolean; has_role: boolean }>;
    filters: { busca: string; category: string };
}

export default function NoticiasIndex({
    noticias,
    servidores,
    webhooksPorServidor,
    filters,
}: NoticiasIndexProps) {
    const [filterState, setFilterState] = React.useState(filters);
    const [modalOpen, setModalOpen] = React.useState(false);
    const [editing, setEditing] = React.useState<NoticiaRow | null>(null);
    const [capaPreview, setCapaPreview] = React.useState('');
    const [lightbox, setLightbox] = React.useState<{ src: string; title: string } | null>(null);
    const [deleting, setDeleting] = React.useState<NoticiaRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = React.useState(false);

    const defaultServer = servidores[0]?.servername ?? 'Geral';

    const form = useForm<{
        titulo: string;
        conteudo: string;
        category: string;
        categoria_envio: string;
        capa_upload: File | null;
        remover_capa: boolean;
        enviar_webhook: boolean;
        marcar_everyone: boolean;
        _versao_hash: string;
        _method?: 'put';
    }>({
        titulo: '',
        conteudo: '',
        category: defaultServer,
        categoria_envio: 'Anúncios',
        capa_upload: null,
        remover_capa: false,
        enviar_webhook: false,
        marcar_everyone: false,
        _versao_hash: '',
    });

    React.useEffect(() => {
        setFilterState(filters);
    }, [filters]);

    const applyFilters = (next = filterState) => {
        const params: Record<string, string> = {};
        if (next.busca.trim()) params.busca = next.busca.trim();
        if (next.category) params.category = next.category;
        router.get(route('admin.noticias.index'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const openCreate = () => {
        setEditing(null);
        setCapaPreview('');
        form.setData({
            titulo: '',
            conteudo: '',
            category: defaultServer,
            categoria_envio: 'Anúncios',
            capa_upload: null,
            remover_capa: false,
            enviar_webhook: false,
            marcar_everyone: false,
            _versao_hash: '',
            _method: undefined,
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (n: NoticiaRow) => {
        setEditing(n);
        setCapaPreview(n.capa || '');
        form.setData({
            titulo: n.titulo,
            conteudo: n.conteudo,
            category: n.category || defaultServer,
            categoria_envio: n.categoria_envio || 'Anúncios',
            capa_upload: null,
            remover_capa: false,
            enviar_webhook: Boolean(n.discord_msg_id),
            marcar_everyone: false,
            _versao_hash: n._versao_hash,
            _method: 'put',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const url = editing
            ? route('admin.noticias.update', editing.id)
            : route('admin.noticias.store');
        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setModalOpen(false),
        });
    };

    const hasWebhook = Boolean(
        webhooksPorServidor[form.data.category]?.[
            form.data.categoria_envio as 'Anúncios' | 'Atualizações'
        ],
    );

    const columns: DataTableColumn<NoticiaRow>[] = [
        {
            key: 'servidor',
            label: 'Servidor',
            render: (n) => (
                <ServerBadge name={n.category} color={n.servidor_cor} />
            ),
        },
        {
            key: 'capa',
            label: 'Capa',
            className: 'w-20',
            render: (n) =>
                n.capa ? (
                    <button
                        type="button"
                        onClick={() => setLightbox({ src: n.capa!, title: n.titulo })}
                        className="h-9 w-14 overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#111827]"
                    >
                        <img src={n.capa} alt={n.titulo} className="h-full w-full object-cover" />
                    </button>
                ) : (
                    <span className="text-xs text-[#64748b]">—</span>
                ),
        },
        {
            key: 'titulo',
            label: 'Título',
            render: (n) => (
                <div>
                    <div className="font-semibold text-[#f8fafc]">{n.titulo}</div>
                    {n.discord_msg_id && (
                        <span className="text-[11px] text-[#3b82f6]">Enviado ao Discord</span>
                    )}
                </div>
            ),
        },
        {
            key: 'categoria',
            label: 'Categoria',
            render: (n) => <StatusBadge tone="neutral" label={n.categoria_envio} />,
        },
        {
            key: 'autor',
            label: 'Autor',
            className: 'text-xs text-[#94a3b8]',
            render: (n) => n.autor,
        },
        {
            key: 'data',
            label: 'Data',
            className: 'text-xs text-[#94a3b8] whitespace-nowrap',
            render: (n) => n.criado_em_fmt || '—',
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (n) => (
                <div className="inline-flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => openEdit(n)}
                        aria-label={`Editar novidade ${n.titulo}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Pencil className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setDeleting(n)}
                        aria-label={`Excluir novidade ${n.titulo}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                </div>
            ),
        },
    ];

    const serverOptions = servidores.length > 0
        ? servidores.map((s) => s.servername)
        : ['Geral'];

    return (
        <AdminLayout
            title="Novidades"
            subtitle={`${noticias.total} ${noticias.total === 1 ? 'novidade publicada' : 'novidades publicadas'}`}
            activeModule="noticias"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={openCreate}
                    className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                >
                    <Plus className="h-3.5 w-3.5" />
                    Nova Novidade
                </Button>
            }
        >
            <FilterBar
                searchValue={filterState.busca}
                searchPlaceholder="Buscar por título, autor ou servidor..."
                onSearchChange={(val) => setFilterState((s) => ({ ...s, busca: val }))}
                selects={[
                    {
                        name: 'category',
                        label: 'Servidor',
                        value: filterState.category,
                        options: [
                            { value: '', label: 'Todos' },
                            ...serverOptions.map((s) => ({ value: s, label: s })),
                        ],
                        onChange: (val) => {
                            const next = { ...filterState, category: val };
                            setFilterState(next);
                            applyFilters(next);
                        },
                    },
                ]}
                hasFilters={Boolean(filters.busca || filters.category)}
                onSubmit={() => applyFilters()}
                onClear={() => {
                    const empty = { busca: '', category: '' };
                    setFilterState(empty);
                    applyFilters(empty);
                }}
            />

            <DataTable
                columns={columns}
                data={noticias.data}
                rowKey={(row) => row.id}
                emptyTitle="Nenhuma novidade encontrada."
                emptyDescription='Clique em "Nova Novidade" para publicar uma atualização.'
                footer={
                    noticias.last_page > 1 ? (
                        <div className="flex flex-wrap items-center justify-between gap-3 text-xs text-[#94a3b8]">
                            <span>
                                Página {noticias.current_page} de {noticias.last_page} ({noticias.total} registros)
                            </span>
                            <div className="flex flex-wrap items-center gap-1">
                                {noticias.links.map((link, idx) => {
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

            <ModalForm
                open={modalOpen}
                onOpenChange={setModalOpen}
                title={editing ? `Editar Novidade: ${editing.titulo}` : 'Publicar Novidade'}
                onSubmit={handleSubmit}
                processing={form.processing}
                submitLabel={editing ? 'Salvar Alterações' : 'Publicar Novidade'}
                size="xl"
            >
                <div className="space-y-4">
                    <div>
                        <label htmlFor="news-titulo" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            Título *
                        </label>
                        <Input
                            id="news-titulo"
                            value={form.data.titulo}
                            onChange={(e) => form.setData('titulo', e.target.value)}
                            required
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                        />
                        {form.errors.titulo && (
                            <p className="mt-1 text-xs text-[#ef4444]">{form.errors.titulo}</p>
                        )}
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Servidor</label>
                            <Select
                                value={form.data.category}
                                onValueChange={(val) => form.setData('category', val)}
                            >
                                <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                    {serverOptions.map((srv) => (
                                        <SelectItem key={srv} value={srv}>
                                            {srv}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Categoria de Envio
                            </label>
                            <Select
                                value={form.data.categoria_envio}
                                onValueChange={(val) => form.setData('categoria_envio', val)}
                            >
                                <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                    <SelectItem value="Anúncios">Anúncios</SelectItem>
                                    <SelectItem value="Atualizações">Atualizações</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div>
                        <label htmlFor="news-conteudo" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            Conteúdo *
                        </label>
                        <textarea
                            id="news-conteudo"
                            rows={6}
                            value={form.data.conteudo}
                            onChange={(e) => form.setData('conteudo', e.target.value)}
                            required
                            className="w-full rounded-[8px] border border-[#1e293b] bg-[#090d16] p-2.5 text-sm text-[#f8fafc] focus:border-[#3b82f6] focus:outline-none"
                        />
                        {form.errors.conteudo && (
                            <p className="mt-1 text-xs text-[#ef4444]">{form.errors.conteudo}</p>
                        )}
                    </div>

                    <div className="flex items-center gap-3 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                        <div className="flex h-16 w-28 shrink-0 items-center justify-center overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#111827]">
                            {capaPreview ? (
                                <img src={capaPreview} alt="Capa" className="h-full w-full object-cover" />
                            ) : (
                                <ImageIcon className="h-5 w-5 text-[#64748b]" />
                            )}
                        </div>
                        <div className="space-y-1.5">
                            <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-3 py-1.5 text-xs font-medium text-[#f8fafc] hover:border-[#3b82f6]">
                                <Upload className="h-3.5 w-3.5" />
                                Enviar Capa
                                <input
                                    type="file"
                                    accept="image/*"
                                    className="hidden"
                                    onChange={(e) => {
                                        const file = e.target.files?.[0] ?? null;
                                        form.setData('capa_upload', file);
                                        if (file) {
                                            setCapaPreview(URL.createObjectURL(file));
                                            form.setData('remover_capa', false);
                                        }
                                    }}
                                />
                            </label>
                            {editing?.capa && (
                                <label className="flex cursor-pointer items-center gap-2 text-xs text-[#94a3b8]">
                                    <Checkbox
                                        checked={form.data.remover_capa}
                                        onCheckedChange={(c) => form.setData('remover_capa', c === true)}
                                    />
                                    Remover capa atual
                                </label>
                            )}
                        </div>
                    </div>

                    <div className="space-y-2 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                        <label className="flex cursor-pointer items-center gap-2.5 text-sm text-[#f8fafc]">
                            <Checkbox
                                checked={form.data.enviar_webhook}
                                onCheckedChange={(c) => form.setData('enviar_webhook', c === true)}
                            />
                            <span>
                                {editing?.discord_msg_id
                                    ? 'Atualizar mensagem no Discord via webhook'
                                    : 'Enviar automaticamente ao Discord via webhook'}
                            </span>
                        </label>
                        {!hasWebhook && form.data.enviar_webhook && (
                            <p className="text-xs text-[#f59e0b]">
                                Nenhum webhook configurado para {form.data.category} ({form.data.categoria_envio}).
                            </p>
                        )}
                        {form.data.enviar_webhook && !editing?.discord_msg_id && (
                            <label className="flex cursor-pointer items-center gap-2.5 pl-6 text-xs text-[#94a3b8]">
                                <Checkbox
                                    checked={form.data.marcar_everyone}
                                    onCheckedChange={(c) => form.setData('marcar_everyone', c === true)}
                                />
                                <span>Mencionar cargo do servidor / @everyone</span>
                            </label>
                        )}
                    </div>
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
                description={`Excluir a novidade "${deleting?.titulo ?? ''}"?${deleting?.discord_msg_id ? ' A mensagem no Discord também será removida.' : ''}`}
                processing={deleteProcessing}
                onConfirm={() => {
                    if (!deleting) return;
                    setDeleteProcessing(true);
                    router.delete(route('admin.noticias.destroy', deleting.id), {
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
