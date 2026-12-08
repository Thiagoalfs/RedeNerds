import { AdminLayout } from '@/components/admin/AdminLayout';
import { ConfirmDeleteDialog } from '@/components/admin/ConfirmDeleteDialog';
import { FilterBar } from '@/components/admin/FilterBar';
import { ImageLightboxModal } from '@/components/admin/ImageLightboxModal';
import { ModalForm } from '@/components/admin/ModalForm';
import { StatusBadge } from '@/components/admin/StatusBadge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Boxes,
    Check,
    Clock,
    Copy,
    Download,
    ExternalLink,
    GitBranch,
    Pencil,
    Plus,
    Power,
    Star,
    Trash2,
    Upload,
} from 'lucide-react';
import * as React from 'react';

interface VersaoRow {
    id: number;
    modpack_id: number;
    versao: string;
    changelog: string;
    tipo_origem: 'upload' | 'url';
    arquivo_path: string | null;
    arquivo_url: string | null;
    nome_arquivo: string;
    tamanho_bytes: number | null;
    sha256: string | null;
    is_latest: boolean;
    ativo: boolean;
    downloads: number;
    criado_por: string | null;
    created_at_fmt: string | null;
}

interface ModpackRow {
    id: number;
    nome: string;
    slug: string;
    descricao: string;
    foto: string | null;
    banner: string | null;
    ativo: boolean;
    downloads_total: number;
    criado_por: string | null;
    versoes_count: number;
    versao_atual: string | null;
    api_url: string;
    download_url: string;
    updated_at_fmt: string | null;
    _versao_hash: string;
    versoes: VersaoRow[];
}

interface ModpacksIndexProps {
    modpacks: ModpackRow[];
    apiListaUrl: string;
    filters: { busca: string; status: string };
}

function formatBytes(bytes: number | null): string {
    if (!bytes) return '—';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export default function ModpacksIndex({ modpacks, apiListaUrl, filters }: ModpacksIndexProps) {
    const [filterState, setFilterState] = React.useState(filters);
    const [copiedApi, setCopiedApi] = React.useState(false);
    const [modalOpen, setModalOpen] = React.useState(false);
    const [editing, setEditing] = React.useState<ModpackRow | null>(null);
    const [fotoPreview, setFotoPreview] = React.useState('/assets/images/logo.webp');
    const [bannerPreview, setBannerPreview] = React.useState('');
    const [lightbox, setLightbox] = React.useState<{ src: string; title: string } | null>(null);
    const [deleting, setDeleting] = React.useState<ModpackRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = React.useState(false);

    // Versions modal state
    const [versionsModpackId, setVersionsModpackId] = React.useState<number | null>(null);
    const [editingVersao, setEditingVersao] = React.useState<VersaoRow | null>(null);
    const [deletingVersao, setDeletingVersao] = React.useState<VersaoRow | null>(null);

    const activeModpack = React.useMemo(
        () => modpacks.find((m) => m.id === versionsModpackId) ?? null,
        [modpacks, versionsModpackId],
    );

    const form = useForm<{
        nome: string;
        slug: string;
        descricao: string;
        foto_upload: File | null;
        remover_foto: boolean;
        banner_upload: File | null;
        remover_banner: boolean;
        ativo: boolean;
        _versao_hash: string;
        _method?: 'put';
    }>({
        nome: '',
        slug: '',
        descricao: '',
        foto_upload: null,
        remover_foto: false,
        banner_upload: null,
        remover_banner: false,
        ativo: true,
        _versao_hash: '',
    });

    const versaoForm = useForm<{
        versao: string;
        changelog: string;
        tipo_origem: 'upload' | 'url';
        arquivo: File | null;
        arquivo_url: string;
        is_latest: boolean;
        ativo: boolean;
    }>({
        versao: '',
        changelog: '',
        tipo_origem: 'upload',
        arquivo: null,
        arquivo_url: '',
        is_latest: true,
        ativo: true,
    });

    const editVersaoForm = useForm<{
        changelog: string;
        arquivo_url: string;
        ativo: boolean;
    }>({
        changelog: '',
        arquivo_url: '',
        ativo: true,
    });

    React.useEffect(() => {
        setFilterState(filters);
    }, [filters]);

    const applyFilters = (next = filterState) => {
        const params: Record<string, string> = {};
        if (next.busca.trim()) params.busca = next.busca.trim();
        if (next.status) params.status = next.status;
        router.get(route('admin.modpacks.index'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const copyApiLista = async () => {
        try {
            await navigator.clipboard.writeText(apiListaUrl);
        } catch {
            // ignore
        }
        setCopiedApi(true);
        window.setTimeout(() => setCopiedApi(false), 2000);
    };

    const openCreate = () => {
        setEditing(null);
        setFotoPreview('/assets/images/logo.webp');
        setBannerPreview('');
        form.setData({
            nome: '',
            slug: '',
            descricao: '',
            foto_upload: null,
            remover_foto: false,
            banner_upload: null,
            remover_banner: false,
            ativo: true,
            _versao_hash: '',
            _method: undefined,
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (m: ModpackRow) => {
        setEditing(m);
        setFotoPreview(m.foto || '/assets/images/logo.webp');
        setBannerPreview(m.banner || '');
        form.setData({
            nome: m.nome,
            slug: m.slug,
            descricao: m.descricao,
            foto_upload: null,
            remover_foto: false,
            banner_upload: null,
            remover_banner: false,
            ativo: m.ativo,
            _versao_hash: m._versao_hash,
            _method: 'put',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const url = editing
            ? route('admin.modpacks.update', editing.id)
            : route('admin.modpacks.store');

        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setModalOpen(false),
        });
    };

    const handleCreateVersao = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!activeModpack) return;
        versaoForm.post(route('admin.modpacks.versoes.store', activeModpack.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                versaoForm.reset();
                versaoForm.setData({
                    versao: '',
                    changelog: '',
                    tipo_origem: 'upload',
                    arquivo: null,
                    arquivo_url: '',
                    is_latest: true,
                    ativo: true,
                });
            },
        });
    };

    const handleUpdateVersao = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!editingVersao) return;
        editVersaoForm.put(route('admin.modpacks.versoes.update', editingVersao.id), {
            preserveScroll: true,
            onSuccess: () => setEditingVersao(null),
        });
    };

    const [selectedModpackId, setSelectedModpackId] = React.useState<number | null>(() => {
        if (typeof window === 'undefined') return null;
        const idParam = new URLSearchParams(window.location.search).get('id');
        const parsed = idParam ? Number.parseInt(idParam, 10) : NaN;
        return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
    });
    const [copiedKey, setCopiedKey] = React.useState<string | null>(null);

    const selectedModpack = React.useMemo(
        () => (selectedModpackId ? modpacks.find((m) => m.id === selectedModpackId) ?? null : null),
        [modpacks, selectedModpackId],
    );

    const openDetail = (id: number | null) => {
        setSelectedModpackId(id);
        if (typeof window !== 'undefined') {
            const url = new URL(window.location.href);
            if (id) url.searchParams.set('id', String(id));
            else url.searchParams.delete('id');
            window.history.replaceState({}, '', url.toString());
        }
    };

    const copyText = (key: string, text: string) => {
        navigator.clipboard?.writeText(text).catch(() => {});
        setCopiedKey(key);
        window.setTimeout(() => setCopiedKey((cur) => (cur === key ? null : cur)), 1800);
    };

    return (
        <AdminLayout
            title={selectedModpack ? selectedModpack.nome : 'Modpacks'}
            subtitle={
                selectedModpack
                    ? `/${selectedModpack.slug} • ${selectedModpack.versoes_count} ${selectedModpack.versoes_count === 1 ? 'versão' : 'versões'}`
                    : `${modpacks.length} ${modpacks.length === 1 ? 'modpack encontrado' : 'modpacks encontrados'} • Distribuição e controle de versões via API pública`
            }
            activeModule="modpacks"
            actions={
                selectedModpack ? (
                    <>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => openDetail(null)}
                            className="h-8 whitespace-nowrap rounded-[6px] border-[#1e293b] bg-[#111827] px-3 text-xs text-[#f8fafc] hover:border-[#3b82f6]"
                        >
                            <ArrowLeft className="h-3.5 w-3.5" />
                            Voltar para Modpacks
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => {
                                versaoForm.clearErrors();
                                setVersionsModpackId(selectedModpack.id);
                            }}
                            className="h-8 whitespace-nowrap rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                        >
                            <Plus className="h-3.5 w-3.5" />
                            Nova Versão
                        </Button>
                    </>
                ) : (
                    <>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={copyApiLista}
                            className="h-8 whitespace-nowrap rounded-[6px] border-[#1e293b] bg-[#111827] px-3 text-xs text-[#f8fafc] hover:border-[#3b82f6]"
                        >
                            {copiedApi ? (
                                <Check className="h-3.5 w-3.5 text-[#10b981]" />
                            ) : (
                                <Copy className="h-3.5 w-3.5" />
                            )}
                            API Pública (Lista)
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            onClick={openCreate}
                            className="h-8 whitespace-nowrap rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                        >
                            <Plus className="h-3.5 w-3.5" />
                            Novo Modpack
                        </Button>
                    </>
                )
            }
        >
            {selectedModpack ? (
                <div className="space-y-4">
                    {/* Modpack Detail Header Card */}
                    <div className="overflow-hidden rounded-[8px] border border-[#1e293b] bg-[#090d16]">
                        {selectedModpack.banner && (
                            <div className="h-40 w-full overflow-hidden border-b border-[#1e293b] bg-[#111827]">
                                <img
                                    src={selectedModpack.banner}
                                    alt={`Banner de ${selectedModpack.nome}`}
                                    className="h-full w-full object-cover"
                                />
                            </div>
                        )}
                        <div className="p-4 sm:p-5">
                            <div className="flex flex-col gap-4 md:flex-row md:items-start">
                                <button
                                    type="button"
                                    onClick={() =>
                                        selectedModpack.foto &&
                                        setLightbox({
                                            src: selectedModpack.foto,
                                            title: selectedModpack.nome,
                                        })
                                    }
                                    className="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-[8px] border border-[#1e293b] bg-[#111827]"
                                >
                                    {selectedModpack.foto ? (
                                        <img
                                            src={selectedModpack.foto}
                                            alt={selectedModpack.nome}
                                            className="h-full w-full object-cover"
                                        />
                                    ) : (
                                        <div className="flex flex-col items-center gap-1 text-[#64748b]">
                                            <Boxes className="h-7 w-7" />
                                            <span className="text-[11px]">Sem foto</span>
                                        </div>
                                    )}
                                </button>

                                <div className="min-w-0 flex-1 space-y-3">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h2 className="text-lg font-bold text-[#f8fafc]">
                                                    {selectedModpack.nome}
                                                </h2>
                                                <StatusBadge active={selectedModpack.ativo} />
                                                {selectedModpack.versao_atual ? (
                                                    <StatusBadge
                                                        tone="info"
                                                        label={`v${selectedModpack.versao_atual}`}
                                                    />
                                                ) : (
                                                    <StatusBadge tone="neutral" label="Sem versões" />
                                                )}
                                            </div>
                                            <div className="mt-1 font-mono text-xs text-[#94a3b8]">
                                                /{selectedModpack.slug}
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => openEdit(selectedModpack)}
                                                className="h-8 rounded-[6px] border-[#1e293b] bg-[#111827] px-2.5 text-xs text-[#f8fafc] hover:border-[#3b82f6]"
                                            >
                                                <Pencil className="h-3.5 w-3.5" />
                                                Editar
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    router.post(
                                                        route('admin.modpacks.toggle', selectedModpack.id),
                                                        {},
                                                        { preserveScroll: true },
                                                    )
                                                }
                                                className="h-8 rounded-[6px] border-[#1e293b] bg-[#111827] px-2.5 text-xs text-[#f8fafc] hover:border-[#3b82f6]"
                                            >
                                                <Power
                                                    className={
                                                        selectedModpack.ativo
                                                            ? 'h-3.5 w-3.5 text-[#10b981]'
                                                            : 'h-3.5 w-3.5 text-[#64748b]'
                                                    }
                                                />
                                                {selectedModpack.ativo ? 'Desativar' : 'Ativar'}
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => setDeleting(selectedModpack)}
                                                className="h-8 rounded-[6px] border-[#1e293b] bg-[#111827] px-2.5 text-xs text-[#ef4444] hover:bg-[#ef4444]/15"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                                Excluir
                                            </Button>
                                        </div>
                                    </div>

                                    {selectedModpack.descricao && (
                                        <p className="text-sm text-[#94a3b8]">{selectedModpack.descricao}</p>
                                    )}

                                    <div className="flex flex-wrap items-center gap-4 text-xs text-[#94a3b8]">
                                        <span className="inline-flex items-center gap-1.5">
                                            <GitBranch className="h-3.5 w-3.5 text-[#3b82f6]" />
                                            {selectedModpack.versoes_count}{' '}
                                            {selectedModpack.versoes_count === 1 ? 'versão' : 'versões'}
                                        </span>
                                        <span className="inline-flex items-center gap-1.5">
                                            <Download className="h-3.5 w-3.5 text-[#10b981]" />
                                            {selectedModpack.downloads_total.toLocaleString('pt-BR')} downloads
                                        </span>
                                        <span className="inline-flex items-center gap-1.5">
                                            <Clock className="h-3.5 w-3.5" />
                                            Atualizado em {selectedModpack.updated_at_fmt || '—'}
                                        </span>
                                    </div>

                                    <div className="grid grid-cols-1 gap-2 pt-1 sm:grid-cols-2">
                                        <div className="flex items-center justify-between gap-2 rounded-[6px] border border-[#1e293b] bg-[#111827] px-3 py-2 text-xs">
                                            <div className="min-w-0">
                                                <div className="text-[10px] font-semibold uppercase tracking-wide text-[#94a3b8]">
                                                    API do Modpack
                                                </div>
                                                <div className="truncate font-mono text-[#f8fafc]">
                                                    {selectedModpack.api_url}
                                                </div>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => copyText('api', selectedModpack.api_url)}
                                                    className="h-7 w-7 p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                                                >
                                                    {copiedKey === 'api' ? (
                                                        <Check className="h-3.5 w-3.5 text-[#10b981]" />
                                                    ) : (
                                                        <Copy className="h-3.5 w-3.5" />
                                                    )}
                                                </Button>
                                                <a
                                                    href={selectedModpack.api_url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="inline-flex h-7 w-7 items-center justify-center rounded text-[#94a3b8] hover:text-[#f8fafc]"
                                                >
                                                    <ExternalLink className="h-3.5 w-3.5" />
                                                </a>
                                            </div>
                                        </div>

                                        <div className="flex items-center justify-between gap-2 rounded-[6px] border border-[#1e293b] bg-[#111827] px-3 py-2 text-xs">
                                            <div className="min-w-0">
                                                <div className="text-[10px] font-semibold uppercase tracking-wide text-[#94a3b8]">
                                                    Download (Última Versão)
                                                </div>
                                                <div className="truncate font-mono text-[#f8fafc]">
                                                    {selectedModpack.download_url}
                                                </div>
                                            </div>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => copyText('dl', selectedModpack.download_url)}
                                                className="h-7 w-7 shrink-0 p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                                            >
                                                {copiedKey === 'dl' ? (
                                                    <Check className="h-3.5 w-3.5 text-[#10b981]" />
                                                ) : (
                                                    <Copy className="h-3.5 w-3.5" />
                                                )}
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Versions Table Card */}
                    <div className="overflow-hidden rounded-[8px] border border-[#1e293b] bg-[#090d16]">
                        <div className="flex items-center justify-between gap-2 border-b border-[#1e293b] px-4 py-3">
                            <h3 className="text-sm font-bold text-[#f8fafc]">
                                Versões ({selectedModpack.versoes.length})
                            </h3>
                            <Button
                                type="button"
                                size="sm"
                                onClick={() => {
                                    versaoForm.clearErrors();
                                    setVersionsModpackId(selectedModpack.id);
                                }}
                                className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Nova Versão
                            </Button>
                        </div>

                        {selectedModpack.versoes.length === 0 ? (
                            <div className="px-4 py-10 text-center">
                                <p className="text-sm font-medium text-[#f8fafc]">Nenhuma versão publicada</p>
                                <p className="mt-1 text-xs text-[#94a3b8]">
                                    Clique em &quot;Nova Versão&quot; para enviar um arquivo .zip ou vincular uma URL.
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y divide-[#1e293b]">
                                {selectedModpack.versoes.map((v) => (
                                    <div
                                        key={v.id}
                                        className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-mono font-bold text-[#f8fafc]">
                                                    v{v.versao}
                                                </span>
                                                {v.is_latest && <StatusBadge tone="info" label="Atual" />}
                                                <StatusBadge active={v.ativo} />
                                                <span className="text-xs text-[#94a3b8]">
                                                    {v.nome_arquivo} • {formatBytes(v.tamanho_bytes)} •{' '}
                                                    {v.downloads.toLocaleString('pt-BR')} downloads
                                                </span>
                                            </div>
                                            {v.changelog && (
                                                <p className="mt-1 text-xs text-[#94a3b8]">{v.changelog}</p>
                                            )}
                                            <div className="mt-1 font-mono text-[11px] text-[#64748b]">
                                                {v.created_at_fmt || '—'}
                                                {v.sha256 ? ` • SHA256: ${v.sha256.slice(0, 16)}...` : ''}
                                            </div>
                                        </div>

                                        <div className="flex shrink-0 items-center gap-1.5">
                                            {!v.is_latest && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        router.post(
                                                            route('admin.modpacks.versoes.atual', v.id),
                                                            {},
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                    title="Definir como versão atual"
                                                    className="h-8 rounded-[6px] border-[#1e293b] bg-[#111827] px-2.5 text-xs text-[#f59e0b] hover:border-[#f59e0b]"
                                                >
                                                    <Star className="h-3.5 w-3.5" />
                                                    Atual
                                                </Button>
                                            )}
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => {
                                                    setVersionsModpackId(selectedModpack.id);
                                                    setEditingVersao(v);
                                                    editVersaoForm.setData({
                                                        changelog: v.changelog,
                                                        arquivo_url: v.arquivo_url || '',
                                                        ativo: v.ativo,
                                                    });
                                                }}
                                                className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                                            >
                                                <Pencil className="h-3.5 w-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => setDeletingVersao(v)}
                                                className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            ) : (
                <>
                    <FilterBar
                        searchValue={filterState.busca}
                        searchPlaceholder="Buscar modpack por nome ou slug..."
                        onSearchChange={(val) => setFilterState((s) => ({ ...s, busca: val }))}
                        selects={[
                            {
                                name: 'status',
                                label: 'Status',
                                value: filterState.status,
                                options: [
                                    { value: '', label: 'Todos' },
                                    { value: 'ativo', label: 'Somente Ativos' },
                                    { value: 'inativo', label: 'Somente Inativos' },
                                ],
                                onChange: (val) => {
                                    const next = { ...filterState, status: val };
                                    setFilterState(next);
                                    applyFilters(next);
                                },
                            },
                        ]}
                        hasFilters={Boolean(filters.busca || filters.status)}
                        onSubmit={() => applyFilters()}
                        onClear={() => {
                            const empty = { busca: '', status: '' };
                            setFilterState(empty);
                            applyFilters(empty);
                        }}
                    />

                    {modpacks.length === 0 ? (
                        <div className="rounded-[8px] border border-[#1e293b] bg-[#090d16] px-6 py-12 text-center">
                            <Boxes className="mx-auto mb-3 h-8 w-8 text-[#64748b]" />
                            <h3 className="text-sm font-semibold text-[#f8fafc]">
                                Nenhum modpack encontrado
                            </h3>
                            <p className="mt-1 text-xs text-[#94a3b8]">
                                Clique em &quot;Novo Modpack&quot; para gerenciar versões e links públicos de download.
                            </p>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {modpacks.map((m) => (
                                <article
                                    key={m.id}
                                    className="group flex flex-col overflow-hidden rounded-[8px] border border-[#1e293b] bg-[#090d16] transition-colors hover:border-[#3b82f6]/60"
                                >
                                    <button
                                        type="button"
                                        onClick={() => openDetail(m.id)}
                                        className="flex flex-1 cursor-pointer flex-col text-left"
                                    >
                                        <div className="relative aspect-[16/9] w-full overflow-hidden border-b border-[#1e293b] bg-[#111827]">
                                            {m.foto ? (
                                                <img
                                                    src={m.foto}
                                                    alt={m.nome}
                                                    loading="lazy"
                                                    className="h-full w-full object-cover transition-transform duration-200 group-hover:scale-[1.02]"
                                                />
                                            ) : (
                                                <div className="flex h-full w-full flex-col items-center justify-center gap-1.5 text-[#64748b]">
                                                    <Boxes className="h-8 w-8" />
                                                    <span className="text-xs">Sem foto</span>
                                                </div>
                                            )}

                                            <div className="absolute top-2.5 right-2.5 left-2.5 flex items-center justify-between gap-2">
                                                <span className="rounded-[6px] border border-white/10 bg-[#090d16]/85 px-2 py-0.5 font-mono text-[11px] font-semibold text-[#f8fafc] backdrop-blur-xs">
                                                    {m.versao_atual ? `v${m.versao_atual}` : 'Sem versões'}
                                                </span>
                                                <StatusBadge active={m.ativo} />
                                            </div>
                                        </div>

                                        <div className="flex flex-1 flex-col p-4">
                                            <h3 className="truncate text-base font-bold text-[#f8fafc] group-hover:text-[#3b82f6]">
                                                {m.nome}
                                            </h3>
                                            <code className="mt-0.5 text-xs text-[#94a3b8]">{m.slug}</code>
                                            {m.descricao && (
                                                <p className="mt-2 line-clamp-2 text-xs text-[#94a3b8]">
                                                    {m.descricao}
                                                </p>
                                            )}

                                            <div className="mt-auto flex flex-wrap items-center gap-3 pt-3 text-[11px] text-[#94a3b8]">
                                                <span className="inline-flex items-center gap-1">
                                                    <GitBranch className="h-3 w-3 text-[#3b82f6]" />
                                                    {m.versoes_count}{' '}
                                                    {m.versoes_count === 1 ? 'versão' : 'versões'}
                                                </span>
                                                <span className="inline-flex items-center gap-1">
                                                    <Download className="h-3 w-3 text-[#10b981]" />
                                                    {m.downloads_total.toLocaleString('pt-BR')}
                                                </span>
                                                {m.updated_at_fmt && (
                                                    <span className="ml-auto inline-flex items-center gap-1">
                                                        <Clock className="h-3 w-3" />
                                                        {m.updated_at_fmt}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </button>

                                    <div className="flex items-center justify-between gap-2 border-t border-[#1e293b] bg-[#111827]/50 px-3 py-2">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => copyText(`api-${m.id}`, m.api_url)}
                                            className="h-7 px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                                        >
                                            {copiedKey === `api-${m.id}` ? (
                                                <Check className="h-3.5 w-3.5 text-[#10b981]" />
                                            ) : (
                                                <Copy className="h-3.5 w-3.5" />
                                            )}
                                            API
                                        </Button>

                                        <div className="flex items-center gap-1">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => openEdit(m)}
                                                aria-label={`Editar modpack ${m.nome}`}
                                                className="h-7 w-7 p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                                            >
                                                <Pencil className="h-3.5 w-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    router.post(
                                                        route('admin.modpacks.toggle', m.id),
                                                        {},
                                                        { preserveScroll: true },
                                                    )
                                                }
                                                aria-label={`Alternar status de ${m.nome}`}
                                                className="h-7 w-7 p-0"
                                            >
                                                <Power
                                                    className={
                                                        m.ativo
                                                            ? 'h-3.5 w-3.5 text-[#10b981]'
                                                            : 'h-3.5 w-3.5 text-[#64748b]'
                                                    }
                                                />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setDeleting(m)}
                                                aria-label={`Excluir modpack ${m.nome}`}
                                                className="h-7 w-7 p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </>
            )}

            {/* Create/Edit Modpack Modal */}
            <ModalForm
                open={modalOpen}
                onOpenChange={setModalOpen}
                title={editing ? `Editar Modpack: ${editing.nome}` : 'Novo Modpack'}
                onSubmit={handleSubmit}
                processing={form.processing}
                submitLabel={editing ? 'Salvar Alterações' : 'Criar Modpack'}
                size="lg"
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label htmlFor="mp-nome" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Nome *
                            </label>
                            <Input
                                id="mp-nome"
                                value={form.data.nome}
                                onChange={(e) => form.setData('nome', e.target.value)}
                                required
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                            />
                            {form.errors.nome && <p className="mt-1 text-xs text-[#ef4444]">{form.errors.nome}</p>}
                        </div>
                        <div>
                            <label htmlFor="mp-slug" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Slug (opcional)
                            </label>
                            <Input
                                id="mp-slug"
                                value={form.data.slug}
                                onChange={(e) => form.setData('slug', e.target.value)}
                                placeholder="gerado-automaticamente"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                            />
                            {form.errors.slug && <p className="mt-1 text-xs text-[#ef4444]">{form.errors.slug}</p>}
                        </div>
                    </div>

                    <div>
                        <label htmlFor="mp-desc" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            Descrição
                        </label>
                        <textarea
                            id="mp-desc"
                            rows={3}
                            value={form.data.descricao}
                            onChange={(e) => form.setData('descricao', e.target.value)}
                            className="w-full rounded-[8px] border border-[#1e293b] bg-[#090d16] p-2.5 text-sm text-[#f8fafc] focus:border-[#3b82f6] focus:outline-none"
                        />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="flex items-center gap-3 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                            <img
                                src={fotoPreview}
                                alt="Foto"
                                className="h-14 w-14 shrink-0 rounded-[6px] border border-[#1e293b] object-cover"
                            />
                            <div className="space-y-1.5">
                                <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-2.5 py-1 text-xs text-[#f8fafc] hover:border-[#3b82f6]">
                                    <Upload className="h-3.5 w-3.5" />
                                    Capa (Foto)
                                    <input
                                        type="file"
                                        accept="image/*"
                                        className="hidden"
                                        onChange={(e) => {
                                            const file = e.target.files?.[0] ?? null;
                                            form.setData('foto_upload', file);
                                            if (file) {
                                                setFotoPreview(URL.createObjectURL(file));
                                                form.setData('remover_foto', false);
                                            }
                                        }}
                                    />
                                </label>
                                {editing?.foto && (
                                    <label className="flex cursor-pointer items-center gap-2 text-xs text-[#94a3b8]">
                                        <Checkbox
                                            checked={form.data.remover_foto}
                                            onCheckedChange={(c) => form.setData('remover_foto', c === true)}
                                        />
                                        Remover capa
                                    </label>
                                )}
                            </div>
                        </div>

                        <div className="flex items-center gap-3 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
                            <div className="flex h-14 w-20 shrink-0 items-center justify-center overflow-hidden rounded-[6px] border border-[#1e293b] bg-[#111827]">
                                {bannerPreview ? (
                                    <img src={bannerPreview} alt="Banner" className="h-full w-full object-cover" />
                                ) : (
                                    <Boxes className="h-5 w-5 text-[#64748b]" />
                                )}
                            </div>
                            <div className="space-y-1.5">
                                <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-[6px] border border-[#1e293b] bg-[#111827] px-2.5 py-1 text-xs text-[#f8fafc] hover:border-[#3b82f6]">
                                    <Upload className="h-3.5 w-3.5" />
                                    Banner
                                    <input
                                        type="file"
                                        accept="image/*"
                                        className="hidden"
                                        onChange={(e) => {
                                            const file = e.target.files?.[0] ?? null;
                                            form.setData('banner_upload', file);
                                            if (file) {
                                                setBannerPreview(URL.createObjectURL(file));
                                                form.setData('remover_banner', false);
                                            }
                                        }}
                                    />
                                </label>
                                {editing?.banner && (
                                    <label className="flex cursor-pointer items-center gap-2 text-xs text-[#94a3b8]">
                                        <Checkbox
                                            checked={form.data.remover_banner}
                                            onCheckedChange={(c) => form.setData('remover_banner', c === true)}
                                        />
                                        Remover banner
                                    </label>
                                )}
                            </div>
                        </div>
                    </div>

                    <label className="flex cursor-pointer items-center gap-2.5 text-sm text-[#f8fafc]">
                        <Checkbox
                            checked={form.data.ativo}
                            onCheckedChange={(c) => form.setData('ativo', c === true)}
                        />
                        <span>Modpack ativo na API pública</span>
                    </label>
                </div>
            </ModalForm>

            {/* Versions Management Dialog */}
            <Dialog
                open={activeModpack !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setVersionsModpackId(null);
                        setEditingVersao(null);
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto rounded-[8px] border border-[#1e293b] bg-[#111827] p-0 text-[#f8fafc] shadow-none sm:max-w-4xl">
                    <DialogHeader className="border-b border-[#1e293b] px-5 py-4">
                        <DialogTitle className="text-base font-bold text-[#f8fafc]">
                            Versões — {activeModpack?.nome}
                        </DialogTitle>
                    </DialogHeader>

                    {activeModpack && (
                        <div className="space-y-5 p-5">
                            {/* New Version Form */}
                            <form
                                onSubmit={handleCreateVersao}
                                className="space-y-3 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-4"
                            >
                                <div className="text-xs font-semibold uppercase tracking-wide text-[#94a3b8]">
                                    Publicar Nova Versão
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <div>
                                        <label className="mb-1 block text-xs text-[#94a3b8]">Versão *</label>
                                        <Input
                                            value={versaoForm.data.versao}
                                            onChange={(e) => versaoForm.setData('versao', e.target.value)}
                                            placeholder="Ex: 1.2.0"
                                            required
                                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#111827] font-mono text-sm text-[#f8fafc]"
                                        />
                                        {versaoForm.errors.versao && (
                                            <p className="mt-1 text-xs text-[#ef4444]">{versaoForm.errors.versao}</p>
                                        )}
                                    </div>
                                    <div>
                                        <label className="mb-1 block text-xs text-[#94a3b8]">Origem</label>
                                        <Select
                                            value={versaoForm.data.tipo_origem}
                                            onValueChange={(val: 'upload' | 'url') =>
                                                versaoForm.setData('tipo_origem', val)
                                            }
                                        >
                                            <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#111827] text-sm text-[#f8fafc]">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                                <SelectItem value="upload">Upload (.zip)</SelectItem>
                                                <SelectItem value="url">URL Externa</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div>
                                        <label className="mb-1 block text-xs text-[#94a3b8]">
                                            {versaoForm.data.tipo_origem === 'upload' ? 'Arquivo .zip *' : 'URL Externa *'}
                                        </label>
                                        {versaoForm.data.tipo_origem === 'upload' ? (
                                            <label className="flex h-9 cursor-pointer items-center gap-2 truncate rounded-[8px] border border-[#1e293b] bg-[#111827] px-3 text-xs text-[#f8fafc] hover:border-[#3b82f6]">
                                                <Upload className="h-3.5 w-3.5 shrink-0" />
                                                <span className="truncate">
                                                    {versaoForm.data.arquivo
                                                        ? versaoForm.data.arquivo.name
                                                        : 'Selecionar .zip'}
                                                </span>
                                                <input
                                                    type="file"
                                                    accept=".zip,application/zip"
                                                    className="hidden"
                                                    onChange={(e) =>
                                                        versaoForm.setData('arquivo', e.target.files?.[0] ?? null)
                                                    }
                                                />
                                            </label>
                                        ) : (
                                            <Input
                                                value={versaoForm.data.arquivo_url}
                                                onChange={(e) => versaoForm.setData('arquivo_url', e.target.value)}
                                                placeholder="https://..."
                                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#111827] font-mono text-xs text-[#f8fafc]"
                                            />
                                        )}
                                        {versaoForm.errors.arquivo && (
                                            <p className="mt-1 text-xs text-[#ef4444]">{versaoForm.errors.arquivo}</p>
                                        )}
                                        {versaoForm.errors.arquivo_url && (
                                            <p className="mt-1 text-xs text-[#ef4444]">{versaoForm.errors.arquivo_url}</p>
                                        )}
                                    </div>
                                </div>

                                <textarea
                                    rows={2}
                                    value={versaoForm.data.changelog}
                                    onChange={(e) => versaoForm.setData('changelog', e.target.value)}
                                    placeholder="Changelog da versão (opcional)..."
                                    className="w-full rounded-[8px] border border-[#1e293b] bg-[#111827] p-2 text-xs text-[#f8fafc] focus:border-[#3b82f6] focus:outline-none"
                                />

                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <label className="flex cursor-pointer items-center gap-2 text-xs text-[#f8fafc]">
                                        <Checkbox
                                            checked={versaoForm.data.is_latest}
                                            onCheckedChange={(c) => versaoForm.setData('is_latest', c === true)}
                                        />
                                        <span>Definir como versão atual</span>
                                    </label>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={versaoForm.processing}
                                        className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                                    >
                                        <Plus className="h-3.5 w-3.5" />
                                        Publicar Versão
                                    </Button>
                                </div>
                            </form>

                            {/* Versions Table */}
                            <div className="overflow-hidden rounded-[8px] border border-[#1e293b] bg-[#090d16]">
                                <table className="w-full text-left text-xs">
                                    <thead>
                                        <tr className="border-b border-[#1e293b] bg-[#111827]/70 uppercase text-[#94a3b8]">
                                            <th className="px-3 py-2.5">Versão</th>
                                            <th className="px-3 py-2.5">Arquivo</th>
                                            <th className="px-3 py-2.5">Tamanho</th>
                                            <th className="px-3 py-2.5">Status</th>
                                            <th className="px-3 py-2.5 text-right">Ações</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-[#1e293b]">
                                        {activeModpack.versoes.length === 0 ? (
                                            <tr>
                                                <td colSpan={5} className="px-3 py-6 text-center text-[#94a3b8]">
                                                    Nenhuma versão publicada ainda.
                                                </td>
                                            </tr>
                                        ) : (
                                            activeModpack.versoes.map((v) => (
                                                <tr key={v.id}>
                                                    <td className="px-3 py-2.5 font-mono font-semibold text-[#f8fafc]">
                                                        v{v.versao}{' '}
                                                        {v.is_latest && (
                                                            <StatusBadge tone="info" label="Atual" className="ml-1" />
                                                        )}
                                                    </td>
                                                    <td className="max-w-[200px] truncate px-3 py-2.5 font-mono text-[#94a3b8]">
                                                        {v.nome_arquivo}
                                                    </td>
                                                    <td className="px-3 py-2.5 font-mono text-[#94a3b8]">
                                                        {formatBytes(v.tamanho_bytes)}
                                                    </td>
                                                    <td className="px-3 py-2.5">
                                                        <StatusBadge active={v.ativo} />
                                                    </td>
                                                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                        <div className="inline-flex items-center gap-1">
                                                            {!v.is_latest && (
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() =>
                                                                        router.post(
                                                                            route('admin.modpacks.versoes.promover', v.id),
                                                                            {},
                                                                            { preserveScroll: true },
                                                                        )
                                                                    }
                                                                    title="Promover para versão atual"
                                                                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#111827] px-2 text-[11px] text-[#f59e0b] hover:border-[#f59e0b]"
                                                                >
                                                                    <Star className="h-3 w-3" />
                                                                    Atual
                                                                </Button>
                                                            )}
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => {
                                                                    setEditingVersao(v);
                                                                    editVersaoForm.setData({
                                                                        changelog: v.changelog,
                                                                        arquivo_url: v.arquivo_url ?? '',
                                                                        ativo: v.ativo,
                                                                    });
                                                                }}
                                                                className="h-7 w-7 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                                                            >
                                                                <Pencil className="h-3 w-3" />
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => setDeletingVersao(v)}
                                                                className="h-7 w-7 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                                                            >
                                                                <Trash2 className="h-3 w-3" />
                                                            </Button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Edit Version Modal */}
            <ModalForm
                open={editingVersao !== null}
                onOpenChange={(open) => {
                    if (!open) setEditingVersao(null);
                }}
                title={`Editar Versão v${editingVersao?.versao ?? ''}`}
                onSubmit={handleUpdateVersao}
                processing={editVersaoForm.processing}
            >
                <div className="space-y-3">
                    {editingVersao?.tipo_origem === 'url' && (
                        <div>
                            <label className="mb-1 block text-xs text-[#94a3b8]">URL Externa</label>
                            <Input
                                value={editVersaoForm.data.arquivo_url}
                                onChange={(e) => editVersaoForm.setData('arquivo_url', e.target.value)}
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-xs text-[#f8fafc]"
                            />
                        </div>
                    )}
                    <div>
                        <label className="mb-1 block text-xs text-[#94a3b8]">Changelog</label>
                        <textarea
                            rows={4}
                            value={editVersaoForm.data.changelog}
                            onChange={(e) => editVersaoForm.setData('changelog', e.target.value)}
                            className="w-full rounded-[8px] border border-[#1e293b] bg-[#090d16] p-2.5 text-sm text-[#f8fafc]"
                        />
                    </div>
                    <label className="flex cursor-pointer items-center gap-2 text-sm text-[#f8fafc]">
                        <Checkbox
                            checked={editVersaoForm.data.ativo}
                            onCheckedChange={(c) => editVersaoForm.setData('ativo', c === true)}
                        />
                        <span>Versão ativa</span>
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
                description={`Excluir o modpack ${deleting?.nome ?? ''} e todas as suas versões?`}
                processing={deleteProcessing}
                onConfirm={() => {
                    if (!deleting) return;
                    setDeleteProcessing(true);
                    router.delete(route('admin.modpacks.destroy', deleting.id), {
                        preserveScroll: true,
                        onFinish: () => {
                            setDeleteProcessing(false);
                            setDeleting(null);
                        },
                    });
                }}
            />

            <ConfirmDeleteDialog
                open={deletingVersao !== null}
                onOpenChange={(open) => {
                    if (!open) setDeletingVersao(null);
                }}
                description={`Remover a versão v${deletingVersao?.versao ?? ''}?`}
                processing={deleteProcessing}
                onConfirm={() => {
                    if (!deletingVersao) return;
                    setDeleteProcessing(true);
                    router.delete(route('admin.modpacks.versoes.destroy', deletingVersao.id), {
                        preserveScroll: true,
                        onFinish: () => {
                            setDeleteProcessing(false);
                            setDeletingVersao(null);
                        },
                    });
                }}
            />
        </AdminLayout>
    );
}
