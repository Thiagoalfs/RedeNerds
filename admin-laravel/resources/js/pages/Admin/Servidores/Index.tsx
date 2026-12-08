import { AdminLayout } from '@/components/admin/AdminLayout';
import { ConfirmDeleteDialog } from '@/components/admin/ConfirmDeleteDialog';
import { DataTable, DataTableColumn } from '@/components/admin/DataTable';
import { FilterBar } from '@/components/admin/FilterBar';
import { ImageLightboxModal } from '@/components/admin/ImageLightboxModal';
import { ModalForm } from '@/components/admin/ModalForm';
import { StatusBadge } from '@/components/admin/StatusBadge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { router, useForm } from '@inertiajs/react';
import { Image as ImageIcon, Pencil, Plus, Power, Server, Trash2, Upload } from 'lucide-react';
import * as React from 'react';

interface ServidorRow {
    id: number;
    servername: string;
    nome: string;
    title: string;
    icon: string;
    bg_image: string;
    descricao: string;
    features: string[];
    modpackurl: string;
    ip: string;
    themecolor: string;
    enabled: boolean;
    _versao_hash: string;
}

interface ServidoresIndexProps {
    servidores: ServidorRow[];
    filters: { busca: string };
}

function isImagePath(val: string): boolean {
    return val.startsWith('/') || val.startsWith('http://') || val.startsWith('https://');
}

export default function ServidoresIndex({ servidores, filters }: ServidoresIndexProps) {
    const [busca, setBusca] = React.useState(filters.busca);
    const [modalOpen, setModalOpen] = React.useState(false);
    const [editing, setEditing] = React.useState<ServidorRow | null>(null);
    const [iconPreview, setIconPreview] = React.useState<string>('/assets/images/logo.webp');
    const [bgPreview, setBgPreview] = React.useState<string>('');
    const [lightbox, setLightbox] = React.useState<{ src: string; title: string } | null>(null);
    const [deleting, setDeleting] = React.useState<ServidorRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = React.useState(false);

    const form = useForm<{
        servername: string;
        nome: string;
        title: string;
        ip: string;
        descricao: string;
        features: string;
        modpackurl: string;
        themecolor: string;
        icon: string;
        icon_upload: File | null;
        remover_icon: boolean;
        bg_image: string;
        bg_upload: File | null;
        remover_bg: boolean;
        enabled: boolean;
        _versao_hash: string;
        _method?: 'put';
    }>({
        servername: '',
        nome: '',
        title: '',
        ip: '',
        descricao: '',
        features: '',
        modpackurl: '',
        themecolor: '#B971DA',
        icon: '',
        icon_upload: null,
        remover_icon: false,
        bg_image: '',
        bg_upload: null,
        remover_bg: false,
        enabled: true,
        _versao_hash: '',
    });

    React.useEffect(() => {
        setBusca(filters.busca);
    }, [filters.busca]);

    const applyFilters = (nextBusca = busca) => {
        const params: Record<string, string> = {};
        if (nextBusca.trim()) params.busca = nextBusca.trim();
        router.get(route('admin.servidores.index'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const openCreate = () => {
        setEditing(null);
        setIconPreview('/assets/images/logo.webp');
        setBgPreview('');
        form.setData({
            servername: '',
            nome: '',
            title: '',
            ip: '',
            descricao: '',
            features: '',
            modpackurl: '',
            themecolor: '#B971DA',
            icon: '',
            icon_upload: null,
            remover_icon: false,
            bg_image: '',
            bg_upload: null,
            remover_bg: false,
            enabled: true,
            _versao_hash: '',
            _method: undefined,
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (s: ServidorRow) => {
        setEditing(s);
        setIconPreview(isImagePath(s.icon) ? s.icon : '/assets/images/logo.webp');
        setBgPreview(s.bg_image || '');
        form.setData({
            servername: s.servername,
            nome: s.nome,
            title: s.title,
            ip: s.ip,
            descricao: s.descricao,
            features: (s.features || []).join('\n'),
            modpackurl: s.modpackurl,
            themecolor: s.themecolor || '#B971DA',
            icon: s.icon,
            icon_upload: null,
            remover_icon: false,
            bg_image: s.bg_image,
            bg_upload: null,
            remover_bg: false,
            enabled: s.enabled,
            _versao_hash: s._versao_hash,
            _method: 'put',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const url = editing
            ? route('admin.servidores.update', editing.id)
            : route('admin.servidores.store');

        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setModalOpen(false),
        });
    };

    const handleToggle = (s: ServidorRow) => {
        router.post(route('admin.servidores.toggle', s.id), {}, { preserveScroll: true });
    };

    const handleDelete = () => {
        if (!deleting) return;
        setDeleteProcessing(true);
        router.delete(route('admin.servidores.destroy', deleting.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleteProcessing(false);
                setDeleting(null);
            },
        });
    };

    const columns: DataTableColumn<ServidorRow>[] = [
        {
            key: 'preview',
            label: 'Mídia',
            className: 'w-28',
            render: (s) => (
                <div className="flex items-center gap-2">
                    <button
                        type="button"
                        onClick={() =>
                            isImagePath(s.icon) &&
                            setLightbox({ src: s.icon, title: `Ícone — ${s.servername}` })
                        }
                        className="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#111827]"
                    >
                        {isImagePath(s.icon) ? (
                            <img src={s.icon} alt={s.servername} className="h-full w-full object-cover" />
                        ) : (
                            <Server className="h-4 w-4" style={{ color: s.themecolor }} />
                        )}
                    </button>
                    {s.bg_image && (
                        <button
                            type="button"
                            onClick={() => setLightbox({ src: s.bg_image, title: `Fundo — ${s.servername}` })}
                            title="Ampliar imagem de fundo"
                            className="h-9 w-12 shrink-0 overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#111827]"
                        >
                            <img src={s.bg_image} alt="Fundo" className="h-full w-full object-cover" />
                        </button>
                    )}
                </div>
            ),
        },
        {
            key: 'servername',
            label: 'Servidor',
            render: (s) => (
                <div>
                    <div className="font-semibold text-[#f8fafc]">{s.servername}</div>
                    <div className="font-mono text-xs text-[#94a3b8]">{s.nome || '—'}</div>
                </div>
            ),
        },
        {
            key: 'ip',
            label: 'IP de Conexão',
            className: 'font-mono text-xs text-[#94a3b8]',
            render: (s) => s.ip || '—',
        },
        {
            key: 'themecolor',
            label: 'Tema',
            render: (s) => (
                <span className="inline-flex items-center gap-2 rounded-[6px] border border-[#1e293b] bg-[#111827] px-2 py-1 font-mono text-xs text-[#f8fafc]">
                    <span
                        className="h-3.5 w-3.5 rounded-[4px] border border-white/20"
                        style={{ backgroundColor: s.themecolor }}
                    />
                    {s.themecolor}
                </span>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (s) => (
                <StatusBadge
                    tone={s.enabled ? 'success' : 'neutral'}
                    label={s.enabled ? 'Visível' : 'Oculto'}
                />
            ),
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (s) => (
                <div className="inline-flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => openEdit(s)}
                        aria-label={`Editar servidor ${s.servername}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Pencil className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => handleToggle(s)}
                        title={s.enabled ? 'Ocultar servidor' : 'Tornar visível'}
                        aria-label={`Alternar visibilidade de ${s.servername}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Power className={s.enabled ? 'h-3.5 w-3.5 text-[#10b981]' : 'h-3.5 w-3.5 text-[#64748b]'} />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setDeleting(s)}
                        aria-label={`Excluir servidor ${s.servername}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                </div>
            ),
        },
    ];

    const servidoresAtivos = React.useMemo(() => servidores.filter((s) => s.enabled), [servidores]);
    const servidoresInativos = React.useMemo(() => servidores.filter((s) => !s.enabled), [servidores]);

    return (
        <AdminLayout
            title="Servidores"
            subtitle={`${servidores.length} ${servidores.length === 1 ? 'servidor cadastrado' : 'servidores cadastrados'}`}
            activeModule="servidores"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={openCreate}
                    className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                >
                    <Plus className="h-3.5 w-3.5" />
                    Novo Servidor
                </Button>
            }
        >
            <FilterBar
                searchValue={busca}
                searchPlaceholder="Buscar por nome, slug ou IP..."
                onSearchChange={setBusca}
                hasFilters={Boolean(filters.busca)}
                onSubmit={() => applyFilters()}
                onClear={() => {
                    setBusca('');
                    applyFilters('');
                }}
            />

            <div className="space-y-6">
                <DataTable
                    headerTitle={`Servidores Ativos (${servidoresAtivos.length})`}
                    columns={columns}
                    data={servidoresAtivos}
                    rowKey={(row) => row.id}
                    emptyTitle="Nenhum servidor ativo."
                    emptyDescription='Clique em "Novo Servidor" para adicionar um servidor da rede.'
                />

                {servidoresInativos.length > 0 && (
                    <DataTable
                        headerTitle={`Servidores Inativos / Ocultos (${servidoresInativos.length})`}
                        columns={columns}
                        data={servidoresInativos}
                        rowKey={(row) => row.id}
                    />
                )}
            </div>

            <ModalForm
                open={modalOpen}
                onOpenChange={setModalOpen}
                title={editing ? `Editar Servidor: ${editing.servername}` : 'Novo Servidor'}
                onSubmit={handleSubmit}
                processing={form.processing}
                submitLabel={editing ? 'Salvar Alterações' : 'Cadastrar Servidor'}
                size="xl"
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label htmlFor="srv-servername" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Nome do Servidor *
                            </label>
                            <Input
                                id="srv-servername"
                                value={form.data.servername}
                                onChange={(e) => form.setData('servername', e.target.value)}
                                placeholder="Ex: Cobblemon"
                                required
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                            />
                            {form.errors.servername && (
                                <p className="mt-1 text-xs text-[#ef4444]">{form.errors.servername}</p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="srv-nome" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Slug (opcional)
                            </label>
                            <Input
                                id="srv-nome"
                                value={form.data.nome}
                                onChange={(e) => form.setData('nome', e.target.value)}
                                placeholder="cobblemon"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                            />
                        </div>
                        <div>
                            <label htmlFor="srv-ip" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                IP de Conexão *
                            </label>
                            <Input
                                id="srv-ip"
                                value={form.data.ip}
                                onChange={(e) => form.setData('ip', e.target.value)}
                                placeholder="jogar.redenerds.com.br"
                                required
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                            />
                            {form.errors.ip && <p className="mt-1 text-xs text-[#ef4444]">{form.errors.ip}</p>}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div className="sm:col-span-2">
                            <label htmlFor="srv-modpack" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                URL do Modpack (opcional)
                            </label>
                            <Input
                                id="srv-modpack"
                                value={form.data.modpackurl}
                                onChange={(e) => form.setData('modpackurl', e.target.value)}
                                placeholder="https://redenerds.com.br/modpacks/..."
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-xs text-[#f8fafc]"
                            />
                            {form.errors.modpackurl && (
                                <p className="mt-1 text-xs text-[#ef4444]">{form.errors.modpackurl}</p>
                            )}
                        </div>
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Cor do Tema
                            </label>
                            <div className="flex items-center gap-2">
                                <input
                                    type="color"
                                    value={/^#[0-9A-Fa-f]{6}$/.test(form.data.themecolor) ? form.data.themecolor : '#B971DA'}
                                    onChange={(e) => form.setData('themecolor', e.target.value.toUpperCase())}
                                    className="h-9 w-11 cursor-pointer rounded-[6px] border border-[#1e293b] bg-[#090d16] p-0.5"
                                />
                                <Input
                                    value={form.data.themecolor}
                                    onChange={(e) => form.setData('themecolor', e.target.value)}
                                    className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-xs uppercase text-[#f8fafc]"
                                />
                            </div>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label htmlFor="srv-desc" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Descrição *
                            </label>
                            <textarea
                                id="srv-desc"
                                rows={4}
                                value={form.data.descricao}
                                onChange={(e) => form.setData('descricao', e.target.value)}
                                required
                                className="w-full rounded-[8px] border border-[#1e293b] bg-[#090d16] p-2.5 text-sm text-[#f8fafc] focus:border-[#3b82f6] focus:outline-none"
                            />
                            {form.errors.descricao && (
                                <p className="mt-1 text-xs text-[#ef4444]">{form.errors.descricao}</p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="srv-features" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Destaques / Features (1 por linha)
                            </label>
                            <textarea
                                id="srv-features"
                                rows={4}
                                value={form.data.features}
                                onChange={(e) => form.setData('features', e.target.value)}
                                placeholder="Economia balanceada&#10;Eventos semanais"
                                className="w-full rounded-[8px] border-[#1e293b] bg-[#090d16] p-2.5 text-sm text-[#f8fafc] focus:border-[#3b82f6] focus:outline-none"
                            />
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="flex items-center gap-3 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                            <img
                                src={iconPreview}
                                alt="Ícone"
                                className="h-14 w-14 shrink-0 rounded-[6px] border border-[#1e293b] object-cover"
                            />
                            <div className="min-w-0 flex-1 space-y-1.5">
                                <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-2.5 py-1 text-xs font-medium text-[#f8fafc] hover:border-[#3b82f6]">
                                    <Upload className="h-3.5 w-3.5" />
                                    Enviar Ícone
                                    <input
                                        type="file"
                                        accept="image/*"
                                        className="hidden"
                                        onChange={(e) => {
                                            const file = e.target.files?.[0] ?? null;
                                            form.setData('icon_upload', file);
                                            if (file) {
                                                setIconPreview(URL.createObjectURL(file));
                                                form.setData('remover_icon', false);
                                            }
                                        }}
                                    />
                                </label>
                                <Input
                                    value={form.data.icon}
                                    onChange={(e) => form.setData('icon', e.target.value)}
                                    placeholder="Ou classe fa-solid fa-server / URL"
                                    className="h-8 rounded-[6px] border-[#1e293b] bg-[#111827] font-mono text-xs text-[#f8fafc]"
                                />
                            </div>
                        </div>

                        <div className="flex items-center gap-3 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                            <div className="flex h-14 w-20 shrink-0 items-center justify-center overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#111827]">
                                {bgPreview ? (
                                    <img src={bgPreview} alt="Fundo" className="h-full w-full object-cover" />
                                ) : (
                                    <ImageIcon className="h-5 w-5 text-[#64748b]" />
                                )}
                            </div>
                            <div className="min-w-0 flex-1 space-y-1.5">
                                <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-2.5 py-1 text-xs font-medium text-[#f8fafc] hover:border-[#3b82f6]">
                                    <Upload className="h-3.5 w-3.5" />
                                    Enviar Fundo
                                    <input
                                        type="file"
                                        accept="image/*"
                                        className="hidden"
                                        onChange={(e) => {
                                            const file = e.target.files?.[0] ?? null;
                                            form.setData('bg_upload', file);
                                            if (file) {
                                                setBgPreview(URL.createObjectURL(file));
                                                form.setData('remover_bg', false);
                                            }
                                        }}
                                    />
                                </label>
                                {editing?.bg_image && (
                                    <label className="flex cursor-pointer items-center gap-2 text-xs text-[#94a3b8]">
                                        <Checkbox
                                            checked={form.data.remover_bg}
                                            onCheckedChange={(c) => form.setData('remover_bg', c === true)}
                                        />
                                        Remover imagem de fundo
                                    </label>
                                )}
                            </div>
                        </div>
                    </div>

                    <label className="flex cursor-pointer items-center gap-2.5 text-sm text-[#f8fafc]">
                        <Checkbox
                            checked={form.data.enabled}
                            onCheckedChange={(c) => form.setData('enabled', c === true)}
                        />
                        <span>Servidor visível no site e loja</span>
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
                description={`Tem certeza que deseja excluir o servidor ${deleting?.servername ?? ''}?`}
                processing={deleteProcessing}
                onConfirm={handleDelete}
            />
        </AdminLayout>
    );
}
