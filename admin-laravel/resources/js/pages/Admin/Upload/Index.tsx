import { AdminLayout } from '@/components/admin/AdminLayout';
import { ConfirmDeleteDialog } from '@/components/admin/ConfirmDeleteDialog';
import { DataTable, DataTableColumn } from '@/components/admin/DataTable';
import { FilterBar } from '@/components/admin/FilterBar';
import { ImageLightboxModal } from '@/components/admin/ImageLightboxModal';
import { ModalForm } from '@/components/admin/ModalForm';
import { Button } from '@/components/ui/button';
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
import { Check, CloudUpload, Copy, Image as ImageIcon, Trash2 } from 'lucide-react';
import * as React from 'react';

interface UploadRow {
    id: number | null;
    nome: string;
    pasta: string;
    caminho_publico: string;
    url_completa: string;
    tamanho_bytes: number;
    autor_nome: string;
    criado_em_fmt: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface UploadIndexProps {
    uploads: {
        data: UploadRow[];
        current_page: number;
        last_page: number;
        total: number;
        links: PaginationLink[];
    };
    pastas: string[];
    filters: {
        pasta: string;
        busca: string;
    };
}

function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1).replace('.', ',')} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2).replace('.', ',')} MB`;
}

export default function UploadIndex({ uploads, pastas, filters }: UploadIndexProps) {
    const [filterState, setFilterState] = React.useState(filters);
    const [uploadOpen, setUploadOpen] = React.useState(false);
    const [previewFileUrl, setPreviewFileUrl] = React.useState<string | null>(null);
    const [lightbox, setLightbox] = React.useState<UploadRow | null>(null);
    const [copiedPath, setCopiedPath] = React.useState<string | null>(null);
    const [deleting, setDeleting] = React.useState<UploadRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = React.useState(false);

    const form = useForm<{
        pasta: string;
        nova_pasta: string;
        nome_custom: string;
        imagem: File | null;
    }>({
        pasta: pastas.includes('images') ? 'images' : (pastas[0] ?? 'images'),
        nova_pasta: '',
        nome_custom: '',
        imagem: null,
    });

    React.useEffect(() => {
        setFilterState(filters);
    }, [filters]);

    const applyFilters = (next = filterState) => {
        const params: Record<string, string> = {};
        if (next.pasta) params.pasta = next.pasta;
        if (next.busca.trim()) params.busca = next.busca.trim();

        router.get(route('admin.upload.index'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const clearFilters = () => {
        const empty = { pasta: '', busca: '' };
        setFilterState(empty);
        router.get(route('admin.upload.index'), {}, { preserveState: true, preserveScroll: true });
    };

    const openUpload = () => {
        form.setData({
            pasta: pastas.includes('images') ? 'images' : (pastas[0] ?? 'images'),
            nova_pasta: '',
            nome_custom: '',
            imagem: null,
        });
        form.clearErrors();
        setPreviewFileUrl(null);
        setUploadOpen(true);
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(route('admin.upload.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setUploadOpen(false);
                setPreviewFileUrl(null);
            },
        });
    };

    const handleCopy = async (row: UploadRow) => {
        try {
            await navigator.clipboard.writeText(row.url_completa);
        } catch {
            const ta = document.createElement('textarea');
            ta.value = row.url_completa;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
        }
        setCopiedPath(row.caminho_publico);
        window.setTimeout(() => setCopiedPath((prev) => (prev === row.caminho_publico ? null : prev)), 2000);
    };

    const handleDelete = () => {
        if (!deleting) return;
        setDeleteProcessing(true);
        const finishOpts = {
            preserveScroll: true,
            onFinish: () => {
                setDeleteProcessing(false);
                setDeleting(null);
            },
        };
        if (deleting.id !== null) {
            router.delete(route('admin.upload.destroy', deleting.id), finishOpts);
        } else {
            router.delete(route('admin.upload.destroy-path', { caminho: deleting.caminho_publico }), finishOpts);
        }
    };

    const columns: DataTableColumn<UploadRow>[] = [
        {
            key: 'preview',
            label: 'Preview',
            className: 'w-20',
            render: (u) => (
                <button
                    type="button"
                    onClick={() => setLightbox(u)}
                    title="Ampliar imagem"
                    aria-label={`Ampliar imagem ${u.nome}`}
                    className="group overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#111827] focus:outline-none focus:ring-2 focus:ring-[#3b82f6]"
                >
                    <img
                        src={u.caminho_publico}
                        alt={u.nome}
                        loading="lazy"
                        className="h-10 w-14 cursor-zoom-in object-cover transition-transform group-hover:scale-105"
                    />
                </button>
            ),
        },
        {
            key: 'nome',
            label: 'Arquivo',
            render: (u) => (
                <div className="min-w-0">
                    <div className="truncate font-semibold text-[#f8fafc]">{u.nome}</div>
                    <div className="truncate font-mono text-xs text-[#94a3b8]">
                        {u.caminho_publico} ({formatBytes(u.tamanho_bytes)})
                    </div>
                </div>
            ),
        },
        {
            key: 'pasta',
            label: 'Pasta',
            render: (u) => (
                <span className="inline-flex rounded-[6px] border border-[#1e293b] bg-[#111827] px-2 py-0.5 font-mono text-xs text-[#f8fafc]">
                    assets/{u.pasta}
                </span>
            ),
        },
        {
            key: 'autor',
            label: 'Enviado por',
            className: 'text-xs text-[#94a3b8] whitespace-nowrap',
            render: (u) => u.autor_nome,
        },
        {
            key: 'criado_em',
            label: 'Data',
            className: 'text-xs text-[#94a3b8] whitespace-nowrap',
            render: (u) => u.criado_em_fmt || '—',
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (u) => (
                <div className="inline-flex items-center gap-1.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => handleCopy(u)}
                        title="Copiar URL pública"
                        className="h-8 rounded-[6px] border-[#1e293b] bg-[#111827] px-2.5 text-xs text-[#f8fafc] hover:border-[#3b82f6]"
                    >
                        {copiedPath === u.caminho_publico ? (
                            <>
                                <Check className="h-3.5 w-3.5 text-[#10b981]" />
                                Copiado
                            </>
                        ) : (
                            <>
                                <Copy className="h-3.5 w-3.5" />
                                Copiar URL
                            </>
                        )}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setDeleting(u)}
                        title="Excluir imagem"
                        aria-label={`Excluir imagem ${u.nome}`}
                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                    >
                        <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                </div>
            ),
        },
    ];

    const hasFilters = Boolean(filters.pasta || filters.busca);

    return (
        <AdminLayout
            title="Upload de Imagens"
            subtitle={`${uploads.total} ${uploads.total === 1 ? 'imagem' : 'imagens'} • ${pastas.length} pastas em assets/`}
            activeModule="upload"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={openUpload}
                    className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                >
                    <CloudUpload className="h-3.5 w-3.5" />
                    Enviar Imagem
                </Button>
            }
        >
            <FilterBar
                searchValue={filterState.busca}
                searchPlaceholder="Buscar por nome, caminho ou autor..."
                onSearchChange={(val) => setFilterState((s) => ({ ...s, busca: val }))}
                selects={[
                    {
                        name: 'pasta',
                        label: 'Pasta',
                        value: filterState.pasta,
                        options: [
                            { value: '', label: 'Todas as pastas' },
                            ...pastas.map((p) => ({ value: p, label: `assets/${p}` })),
                        ],
                        onChange: (val) => {
                            const next = { ...filterState, pasta: val };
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
                data={uploads.data}
                rowKey={(row) => row.caminho_publico}
                emptyTitle="Nenhuma imagem encontrada."
                emptyDescription='Clique em "Enviar Imagem" para hospedar um arquivo em assets/.'
                footer={
                    uploads.last_page > 1 ? (
                        <div className="flex flex-wrap items-center justify-between gap-3 text-xs text-[#94a3b8]">
                            <span>
                                Página {uploads.current_page} de {uploads.last_page} ({uploads.total}{' '}
                                registros)
                            </span>
                            <div className="flex flex-wrap items-center gap-1">
                                {uploads.links.map((link, idx) => {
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

            {/* Lightbox Preview */}
            <ImageLightboxModal
                open={lightbox !== null}
                onOpenChange={(open) => {
                    if (!open) setLightbox(null);
                }}
                src={lightbox?.caminho_publico ?? null}
                alt={lightbox?.nome ?? 'Imagem'}
                title={lightbox ? `${lightbox.nome} — ${lightbox.caminho_publico}` : undefined}
            />

            {/* Upload Modal */}
            <ModalForm
                open={uploadOpen}
                onOpenChange={setUploadOpen}
                title="Enviar Nova Imagem"
                onSubmit={handleSubmit}
                processing={form.processing}
                submitDisabled={!form.data.imagem}
                submitLabel="Enviar e Gerar Link"
                size="lg"
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Pasta de Destino (em assets/)
                            </label>
                            <Select
                                value={form.data.pasta}
                                onValueChange={(val) => form.setData('pasta', val)}
                            >
                                <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                    {pastas.map((p) => (
                                        <SelectItem key={p} value={p}>
                                            assets/{p}
                                        </SelectItem>
                                    ))}
                                    <SelectItem value="__nova__">+ Criar nova pasta...</SelectItem>
                                </SelectContent>
                            </Select>
                            {form.errors.pasta && (
                                <p className="mt-1 text-xs text-[#ef4444]">{form.errors.pasta}</p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="upload-nome" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Nome da Imagem (opcional)
                            </label>
                            <Input
                                id="upload-nome"
                                value={form.data.nome_custom}
                                onChange={(e) => form.setData('nome_custom', e.target.value)}
                                maxLength={160}
                                placeholder="Ex: banner-evento"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                            />
                        </div>
                    </div>

                    {form.data.pasta === '__nova__' && (
                        <div>
                            <label htmlFor="upload-nova-pasta" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Nome da Nova Pasta (apenas letras, números, hífen, underline ou /)
                            </label>
                            <Input
                                id="upload-nova-pasta"
                                value={form.data.nova_pasta}
                                onChange={(e) => form.setData('nova_pasta', e.target.value)}
                                placeholder="Ex: banners ou eventos/2026"
                                required
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                            />
                        </div>
                    )}

                    <div className="flex flex-col items-center gap-3 rounded-[8px] border border-dashed border-[#1e293b] bg-[#090d16] p-4 sm:flex-row">
                        <div className="flex h-24 w-40 shrink-0 items-center justify-center overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#111827]">
                            {previewFileUrl ? (
                                <img src={previewFileUrl} alt="Preview" className="h-full w-full object-cover" />
                            ) : (
                                <ImageIcon className="h-6 w-6 text-[#64748b]" />
                            )}
                        </div>
                        <div className="min-w-0 flex-1 space-y-1.5">
                            <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-[6px] bg-[#3b82f6] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#2563eb]">
                                <CloudUpload className="h-3.5 w-3.5" />
                                Escolher Imagem
                                <input
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp,image/gif"
                                    className="hidden"
                                    onChange={(e) => {
                                        const file = e.target.files?.[0] ?? null;
                                        form.setData('imagem', file);
                                        setPreviewFileUrl(file ? URL.createObjectURL(file) : null);
                                    }}
                                />
                            </label>
                            <p className="truncate text-xs text-[#94a3b8]">
                                {form.data.imagem ? form.data.imagem.name : 'JPG, PNG, WEBP ou GIF (máx. 10MB)'}
                            </p>
                            {form.errors.imagem && (
                                <p className="text-xs text-[#ef4444]">{form.errors.imagem}</p>
                            )}
                        </div>
                    </div>
                </div>
            </ModalForm>

            <ConfirmDeleteDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) setDeleting(null);
                }}
                description={`Tem certeza que deseja excluir a imagem ${deleting?.nome ?? ''}? O arquivo físico também será removido.`}
                processing={deleteProcessing}
                onConfirm={handleDelete}
            />
        </AdminLayout>
    );
}
