import { AdminLayout } from '@/components/admin/AdminLayout';
import { ConfirmDeleteDialog } from '@/components/admin/ConfirmDeleteDialog';
import { DataTable, DataTableColumn } from '@/components/admin/DataTable';
import { FilterBar } from '@/components/admin/FilterBar';
import { ModalForm } from '@/components/admin/ModalForm';
import { StatusBadge } from '@/components/admin/StatusBadge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { router, useForm } from '@inertiajs/react';
import { ExternalLink, Pencil, Plus, Power, Trash2, Upload } from 'lucide-react';
import * as React from 'react';

interface ParceiroRow {
    id: number;
    nome: string;
    foto: string | null;
    youtube: string | null;
    tiktok: string | null;
    instagram: string | null;
    twitch: string | null;
    kick: string | null;
    ativo: boolean;
    criado_em_fmt: string | null;
    _versao_hash: string;
}

interface ParceirosIndexProps {
    parceiros: ParceiroRow[];
    filters: {
        busca: string;
    };
}

const SOCIAL_FIELDS = [
    { key: 'youtube', label: 'YouTube', placeholder: 'https://youtube.com/@Canal' },
    { key: 'tiktok', label: 'TikTok', placeholder: 'https://tiktok.com/@perfil' },
    { key: 'instagram', label: 'Instagram', placeholder: 'https://instagram.com/perfil' },
    { key: 'twitch', label: 'Twitch', placeholder: 'https://twitch.tv/canal' },
    { key: 'kick', label: 'Kick', placeholder: 'https://kick.com/canal' },
] as const;

export default function ParceirosIndex({ parceiros, filters }: ParceirosIndexProps) {
    const [busca, setBusca] = React.useState(filters.busca);
    const [modalOpen, setModalOpen] = React.useState(false);
    const [editing, setEditing] = React.useState<ParceiroRow | null>(null);
    const [previewUrl, setPreviewUrl] = React.useState<string>('/assets/images/logo.webp');
    const [deleting, setDeleting] = React.useState<ParceiroRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = React.useState(false);

    const form = useForm<{
        nome: string;
        youtube: string;
        tiktok: string;
        instagram: string;
        twitch: string;
        kick: string;
        foto_url: string;
        foto_upload: File | null;
        remover_foto: boolean;
        ativo: boolean;
        _versao_hash: string;
        _method?: 'put';
    }>({
        nome: '',
        youtube: '',
        tiktok: '',
        instagram: '',
        twitch: '',
        kick: '',
        foto_url: '',
        foto_upload: null,
        remover_foto: false,
        ativo: true,
        _versao_hash: '',
    });

    React.useEffect(() => {
        setBusca(filters.busca);
    }, [filters.busca]);

    const applyFilters = (nextBusca = busca) => {
        const params: Record<string, string> = {};
        if (nextBusca.trim()) params.busca = nextBusca.trim();
        router.get(route('admin.parceiros.index'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const openCreate = () => {
        setEditing(null);
        setPreviewUrl('/assets/images/logo.webp');
        form.setData({
            nome: '',
            youtube: '',
            tiktok: '',
            instagram: '',
            twitch: '',
            kick: '',
            foto_url: '',
            foto_upload: null,
            remover_foto: false,
            ativo: true,
            _versao_hash: '',
            _method: undefined,
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (p: ParceiroRow) => {
        setEditing(p);
        setPreviewUrl(p.foto || '/assets/images/logo.webp');
        form.setData({
            nome: p.nome,
            youtube: p.youtube ?? '',
            tiktok: p.tiktok ?? '',
            instagram: p.instagram ?? '',
            twitch: p.twitch ?? '',
            kick: p.kick ?? '',
            foto_url: '',
            foto_upload: null,
            remover_foto: false,
            ativo: p.ativo,
            _versao_hash: p._versao_hash,
            _method: 'put',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;
        form.setData('foto_upload', file);
        if (file) {
            setPreviewUrl(URL.createObjectURL(file));
            form.setData('remover_foto', false);
        }
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const url = editing ? route('admin.parceiros.update', editing.id) : route('admin.parceiros.store');
        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setModalOpen(false),
        });
    };

    const handleToggle = (p: ParceiroRow) => {
        router.post(route('admin.parceiros.toggle', p.id), {}, { preserveScroll: true });
    };

    const handleDelete = () => {
        if (!deleting) return;
        setDeleteProcessing(true);
        router.delete(route('admin.parceiros.destroy', deleting.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleteProcessing(false);
                setDeleting(null);
            },
        });
    };

    const columns: DataTableColumn<ParceiroRow>[] = [
        {
            key: 'foto',
            label: 'Foto',
            className: 'w-16',
            render: (p) => (
                <img
                    src={p.foto || '/assets/images/logo.webp'}
                    alt={p.nome}
                    onError={(e) => {
                        e.currentTarget.src = '/assets/images/logo.webp';
                    }}
                    className="h-10 w-10 rounded-full border border-[#1e293b] object-cover"
                />
            ),
        },
        {
            key: 'nome',
            label: 'Parceiro',
            render: (p) => (
                <div>
                    <div className="font-semibold text-[#f8fafc]">{p.nome}</div>
                    {p.criado_em_fmt && (
                        <div className="text-xs text-[#94a3b8]">Cadastrado em {p.criado_em_fmt}</div>
                    )}
                </div>
            ),
        },
        {
            key: 'redes',
            label: 'Redes Sociais',
            render: (p) => {
                const links = SOCIAL_FIELDS.filter((s) => Boolean(p[s.key]));
                if (links.length === 0) {
                    return <span className="text-xs italic text-[#94a3b8]">Nenhuma rede configurada</span>;
                }
                return (
                    <div className="flex flex-wrap items-center gap-1.5">
                        {links.map((s) => (
                            <a
                                key={s.key}
                                href={p[s.key] ?? '#'}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1 rounded-full border border-[#1e293b] bg-[#111827] px-2.5 py-0.5 text-xs text-[#f8fafc] transition-colors hover:border-[#3b82f6] hover:text-[#3b82f6]"
                            >
                                {s.label}
                                <ExternalLink className="h-2.5 w-2.5" />
                            </a>
                        ))}
                    </div>
                );
            },
        },
        {
            key: 'status',
            label: 'Status',
            render: (p) => <StatusBadge active={p.ativo} />,
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (p) => (
                <div className="inline-flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => openEdit(p)}
                        title="Editar parceiro"
                        aria-label={`Editar parceiro ${p.nome}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Pencil className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => handleToggle(p)}
                        title={p.ativo ? 'Desativar parceiro' : 'Ativar parceiro'}
                        aria-label={p.ativo ? `Desativar parceiro ${p.nome}` : `Ativar parceiro ${p.nome}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                    >
                        <Power className={p.ativo ? 'h-3.5 w-3.5 text-[#10b981]' : 'h-3.5 w-3.5 text-[#64748b]'} />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setDeleting(p)}
                        title="Excluir parceiro"
                        aria-label={`Excluir parceiro ${p.nome}`}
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
            title="Parceiros"
            subtitle={`${parceiros.length} ${parceiros.length === 1 ? 'parceiro cadastrado' : 'parceiros cadastrados'}`}
            activeModule="parceiros"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={openCreate}
                    className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                >
                    <Plus className="h-3.5 w-3.5" />
                    Novo Parceiro
                </Button>
            }
        >
            <FilterBar
                searchValue={busca}
                searchPlaceholder="Buscar por nome do parceiro..."
                onSearchChange={setBusca}
                hasFilters={Boolean(filters.busca)}
                onSubmit={() => applyFilters()}
                onClear={() => {
                    setBusca('');
                    applyFilters('');
                }}
            />

            <DataTable
                columns={columns}
                data={parceiros}
                rowKey={(row) => row.id}
                emptyTitle="Nenhum parceiro encontrado."
                emptyDescription='Clique em "Novo Parceiro" para cadastrar um criador.'
            />

            <ModalForm
                open={modalOpen}
                onOpenChange={setModalOpen}
                title={editing ? `Editar Parceiro: ${editing.nome}` : 'Novo Parceiro'}
                onSubmit={handleSubmit}
                processing={form.processing}
                submitLabel={editing ? 'Salvar Alterações' : 'Cadastrar Parceiro'}
                size="lg"
            >
                <div className="space-y-4">
                    <div>
                        <label htmlFor="parceiro-nome" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            Nome do Criador / Parceiro
                        </label>
                        <Input
                            id="parceiro-nome"
                            value={form.data.nome}
                            onChange={(e) => form.setData('nome', e.target.value)}
                            maxLength={100}
                            required
                            placeholder="Ex: Danrique"
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                        />
                        {form.errors.nome && <p className="mt-1 text-xs text-[#ef4444]">{form.errors.nome}</p>}
                    </div>

                    <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div className="flex flex-col items-center gap-3 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-4 text-center">
                            <img
                                src={previewUrl}
                                alt="Prévia"
                                onError={(e) => {
                                    e.currentTarget.src = '/assets/images/logo.webp';
                                }}
                                className="h-20 w-20 rounded-full border border-[#1e293b] object-cover"
                            />
                            <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-3 py-1.5 text-xs font-medium text-[#f8fafc] hover:border-[#3b82f6]">
                                <Upload className="h-3.5 w-3.5" />
                                Enviar Foto
                                <input
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp,image/gif"
                                    className="hidden"
                                    onChange={handleFileChange}
                                />
                            </label>
                            {form.data.foto_upload && (
                                <span className="max-w-full truncate text-[11px] text-[#94a3b8]">
                                    {form.data.foto_upload.name}
                                </span>
                            )}
                            {form.errors.foto_upload && (
                                <p className="text-xs text-[#ef4444]">{form.errors.foto_upload}</p>
                            )}
                            {editing?.foto && (
                                <label className="flex cursor-pointer items-center gap-2 text-xs text-[#94a3b8]">
                                    <Checkbox
                                        checked={form.data.remover_foto}
                                        onCheckedChange={(checked) =>
                                            form.setData('remover_foto', checked === true)
                                        }
                                    />
                                    Remover foto atual
                                </label>
                            )}
                        </div>

                        <div className="space-y-3 md:col-span-2">
                            {SOCIAL_FIELDS.map((s) => (
                                <div key={s.key}>
                                    <label
                                        htmlFor={`parceiro-${s.key}`}
                                        className="mb-1 block text-xs font-medium text-[#94a3b8]"
                                    >
                                        {s.label}
                                    </label>
                                    <Input
                                        id={`parceiro-${s.key}`}
                                        value={form.data[s.key]}
                                        onChange={(e) => form.setData(s.key, e.target.value)}
                                        placeholder={s.placeholder}
                                        className="h-8 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-xs text-[#f8fafc]"
                                    />
                                    {form.errors[s.key] && (
                                        <p className="mt-1 text-xs text-[#ef4444]">{form.errors[s.key]}</p>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>

                    <label className="flex cursor-pointer items-center gap-2.5 pt-1 text-sm text-[#f8fafc]">
                        <Checkbox
                            checked={form.data.ativo}
                            onCheckedChange={(checked) => form.setData('ativo', checked === true)}
                        />
                        <span>Parceiro ativo (exibir publicamente no site)</span>
                    </label>
                </div>
            </ModalForm>

            <ConfirmDeleteDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) setDeleting(null);
                }}
                description={`Tem certeza que deseja excluir o parceiro ${deleting?.nome ?? ''}?`}
                processing={deleteProcessing}
                onConfirm={handleDelete}
            />
        </AdminLayout>
    );
}
