import { AdminLayout } from '@/components/admin/AdminLayout';
import { ConfirmDeleteDialog } from '@/components/admin/ConfirmDeleteDialog';
import { DataTable, DataTableColumn } from '@/components/admin/DataTable';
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
import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Layers, Pencil, Plus, Trash2, Users } from 'lucide-react';
import * as React from 'react';

interface MembroRow {
    id: number;
    nick: string;
    cargo: string;
    cargo_cor: string;
    can_manage: boolean;
    _versao_hash: string;
}

interface CargoRow {
    id: number;
    nome: string;
    cor: string;
    ordem: number;
    membros_count: number;
    assignable: boolean;
    _versao_hash: string;
}

interface EquipeIndexProps {
    membros: MembroRow[];
    cargos: CargoRow[];
    canManageCargos: boolean;
}

export default function EquipeIndex({ membros, cargos, canManageCargos }: EquipeIndexProps) {
    const [tab, setTab] = React.useState<'membros' | 'cargos'>('membros');

    const [memberModalOpen, setMemberModalOpen] = React.useState(false);
    const [editingMember, setEditingMember] = React.useState<MembroRow | null>(null);
    const [deletingMember, setDeletingMember] = React.useState<MembroRow | null>(null);

    const [cargoModalOpen, setCargoModalOpen] = React.useState(false);
    const [editingCargo, setEditingCargo] = React.useState<CargoRow | null>(null);
    const [deletingCargo, setDeletingCargo] = React.useState<CargoRow | null>(null);

    const [deleteProcessing, setDeleteProcessing] = React.useState(false);

    const assignableCargos = React.useMemo(
        () => cargos.filter((c) => c.assignable),
        [cargos],
    );

    const memberForm = useForm({
        nick: '',
        cargo: assignableCargos[0]?.nome ?? '',
        _versao_hash: '',
    });

    const cargoForm = useForm({
        nome: '',
        cor: '#27acff',
        ordem: '0',
        _versao_hash: '',
    });

    const openCreateMember = () => {
        setEditingMember(null);
        memberForm.setData({
            nick: '',
            cargo: assignableCargos[0]?.nome ?? '',
            _versao_hash: '',
        });
        memberForm.clearErrors();
        setMemberModalOpen(true);
    };

    const openEditMember = (m: MembroRow) => {
        setEditingMember(m);
        memberForm.setData({
            nick: m.nick,
            cargo: m.cargo,
            _versao_hash: m._versao_hash,
        });
        memberForm.clearErrors();
        setMemberModalOpen(true);
    };

    const submitMember = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const opts = {
            preserveScroll: true,
            onSuccess: () => setMemberModalOpen(false),
        };
        if (editingMember) {
            memberForm.put(route('admin.equipe.update', editingMember.id), opts);
        } else {
            memberForm.post(route('admin.equipe.store'), opts);
        }
    };

    const confirmDeleteMember = () => {
        if (!deletingMember) return;
        setDeleteProcessing(true);
        router.delete(route('admin.equipe.destroy', deletingMember.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleteProcessing(false);
                setDeletingMember(null);
            },
        });
    };

    const openCreateCargo = () => {
        setEditingCargo(null);
        cargoForm.setData({
            nome: '',
            cor: '#27acff',
            ordem: String(cargos.length + 1),
            _versao_hash: '',
        });
        cargoForm.clearErrors();
        setCargoModalOpen(true);
    };

    const openEditCargo = (c: CargoRow) => {
        setEditingCargo(c);
        cargoForm.setData({
            nome: c.nome,
            cor: c.cor,
            ordem: String(c.ordem),
            _versao_hash: c._versao_hash,
        });
        cargoForm.clearErrors();
        setCargoModalOpen(true);
    };

    const submitCargo = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const opts = {
            preserveScroll: true,
            onSuccess: () => setCargoModalOpen(false),
        };
        if (editingCargo) {
            cargoForm.put(route('admin.equipe.cargos.update', editingCargo.id), opts);
        } else {
            cargoForm.post(route('admin.equipe.cargos.store'), opts);
        }
    };

    const reorderCargo = (id: number, direction: 'up' | 'down') => {
        router.post(
            route('admin.equipe.cargos.reorder'),
            { id, direction },
            { preserveScroll: true },
        );
    };

    const confirmDeleteCargo = () => {
        if (!deletingCargo) return;
        setDeleteProcessing(true);
        router.delete(route('admin.equipe.cargos.destroy', deletingCargo.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleteProcessing(false);
                setDeletingCargo(null);
            },
        });
    };

    const memberColumns: DataTableColumn<MembroRow>[] = [
        {
            key: 'nick',
            label: 'Membro',
            render: (m) => (
                <div className="flex items-center gap-2.5">
                    <img
                        src={`https://mc-heads.net/avatar/${encodeURIComponent(m.nick)}`}
                        alt={m.nick}
                        onError={(e) => {
                            e.currentTarget.src = 'https://mc-heads.net/avatar/MHF_Steve';
                        }}
                        className="h-8 w-8 rounded-[6px] border border-[#1e293b] [image-rendering:pixelated]"
                    />
                    <span className="font-semibold text-[#f8fafc]">{m.nick}</span>
                </div>
            ),
        },
        {
            key: 'cargo',
            label: 'Cargo',
            render: (m) => (
                <span
                    className="inline-flex items-center gap-1.5 rounded-[6px] border px-2.5 py-0.5 text-xs font-semibold"
                    style={{
                        backgroundColor: `${m.cargo_cor}20`,
                        color: m.cargo_cor,
                        borderColor: `${m.cargo_cor}55`,
                    }}
                >
                    <span
                        className="h-2 w-2 rounded-full"
                        style={{ backgroundColor: m.cargo_cor }}
                    />
                    {m.cargo}
                </span>
            ),
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (m) =>
                m.can_manage ? (
                    <div className="inline-flex items-center gap-1.5">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => openEditMember(m)}
                            title="Editar membro"
                            aria-label={`Editar membro ${m.nick}`}
                            className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                        >
                            <Pencil className="h-3.5 w-3.5" />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setDeletingMember(m)}
                            title="Remover membro"
                            aria-label={`Remover membro ${m.nick}`}
                            className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                        </Button>
                    </div>
                ) : (
                    <span className="text-xs text-[#64748b]">Protegido</span>
                ),
        },
    ];

    const cargoColumns: DataTableColumn<CargoRow>[] = [
        {
            key: 'ordem',
            label: 'Ordem',
            className: 'w-20 font-mono text-xs text-[#94a3b8]',
            render: (c) => `#${c.ordem}`,
        },
        {
            key: 'nome',
            label: 'Cargo',
            render: (c) => (
                <div className="flex items-center gap-2">
                    <span
                        className="h-3.5 w-3.5 rounded-full border border-white/20"
                        style={{ backgroundColor: c.cor }}
                    />
                    <span className="font-semibold text-[#f8fafc]">{c.nome}</span>
                </div>
            ),
        },
        {
            key: 'cor',
            label: 'Cor',
            className: 'font-mono text-xs text-[#94a3b8]',
            render: (c) => c.cor,
        },
        {
            key: 'membros',
            label: 'Membros',
            className: 'text-xs text-[#94a3b8]',
            render: (c) => `${c.membros_count} ${c.membros_count === 1 ? 'membro' : 'membros'}`,
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (c) => {
                const idx = cargos.findIndex((item) => item.id === c.id);
                return (
                    <div className="inline-flex items-center gap-1.5">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={idx <= 0}
                            onClick={() => reorderCargo(c.id, 'up')}
                            title="Subir na hierarquia"
                            aria-label={`Subir cargo ${c.nome}`}
                            className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                        >
                            <ArrowUp className="h-3.5 w-3.5" />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={idx === cargos.length - 1}
                            onClick={() => reorderCargo(c.id, 'down')}
                            title="Descer na hierarquia"
                            aria-label={`Descer cargo ${c.nome}`}
                            className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                        >
                            <ArrowDown className="h-3.5 w-3.5" />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => openEditCargo(c)}
                            title="Editar cargo"
                            aria-label={`Editar cargo ${c.nome}`}
                            className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                        >
                            <Pencil className="h-3.5 w-3.5" />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setDeletingCargo(c)}
                            title="Excluir cargo"
                            aria-label={`Excluir cargo ${c.nome}`}
                            className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                        </Button>
                    </div>
                );
            },
        },
    ];

    return (
        <AdminLayout
            title="Equipe & Cargos"
            subtitle={`${membros.length} ${membros.length === 1 ? 'membro' : 'membros'} • ${cargos.length} ${cargos.length === 1 ? 'cargo' : 'cargos'}`}
            activeModule="equipe"
            actions={
                <div className="flex items-center gap-2">
                    {canManageCargos && tab === 'cargos' ? (
                        <Button
                            type="button"
                            size="sm"
                            onClick={openCreateCargo}
                            className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                        >
                            <Plus className="h-3.5 w-3.5" />
                            Novo Cargo
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            size="sm"
                            onClick={openCreateMember}
                            disabled={assignableCargos.length === 0}
                            className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                        >
                            <Plus className="h-3.5 w-3.5" />
                            Novo Membro
                        </Button>
                    )}
                </div>
            }
        >
            {canManageCargos && (
                <div className="mb-4 inline-flex rounded-[8px] border border-[#1e293b] bg-[#111827] p-1">
                    <button
                        type="button"
                        onClick={() => setTab('membros')}
                        className={cn(
                            'inline-flex items-center gap-1.5 rounded-[6px] px-3 py-1.5 text-xs font-semibold transition-colors',
                            tab === 'membros'
                                ? 'bg-[#3b82f6] text-white'
                                : 'text-[#94a3b8] hover:text-[#f8fafc]',
                        )}
                    >
                        <Users className="h-3.5 w-3.5" />
                        Membros ({membros.length})
                    </button>
                    <button
                        type="button"
                        onClick={() => setTab('cargos')}
                        className={cn(
                            'inline-flex items-center gap-1.5 rounded-[6px] px-3 py-1.5 text-xs font-semibold transition-colors',
                            tab === 'cargos'
                                ? 'bg-[#3b82f6] text-white'
                                : 'text-[#94a3b8] hover:text-[#f8fafc]',
                        )}
                    >
                        <Layers className="h-3.5 w-3.5" />
                        Gerenciar Cargos ({cargos.length})
                    </button>
                </div>
            )}

            {tab === 'membros' || !canManageCargos ? (
                <DataTable
                    columns={memberColumns}
                    data={membros}
                    rowKey={(row) => row.id}
                    emptyTitle="Nenhum membro cadastrado."
                    emptyDescription='Clique em "Novo Membro" para adicionar à equipe.'
                />
            ) : (
                <DataTable
                    columns={cargoColumns}
                    data={cargos}
                    rowKey={(row) => row.id}
                    emptyTitle="Nenhum cargo cadastrado."
                    emptyDescription='Clique em "Novo Cargo" para definir a hierarquia da equipe.'
                />
            )}

            {/* Member Modal */}
            <ModalForm
                open={memberModalOpen}
                onOpenChange={setMemberModalOpen}
                title={editingMember ? `Editar Membro: ${editingMember.nick}` : 'Novo Membro da Equipe'}
                onSubmit={submitMember}
                processing={memberForm.processing}
                submitLabel={editingMember ? 'Salvar Alterações' : 'Adicionar Membro'}
            >
                <div className="space-y-4">
                    <div>
                        <label htmlFor="equipe-nick" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            Nick (Minecraft)
                        </label>
                        <div className="flex items-center gap-2.5">
                            <img
                                src={`https://mc-heads.net/avatar/${encodeURIComponent(memberForm.data.nick || 'MHF_Steve')}`}
                                alt="Avatar"
                                onError={(e) => {
                                    e.currentTarget.src = 'https://mc-heads.net/avatar/MHF_Steve';
                                }}
                                className="h-9 w-9 shrink-0 rounded-[6px] border border-[#1e293b] [image-rendering:pixelated]"
                            />
                            <Input
                                id="equipe-nick"
                                value={memberForm.data.nick}
                                onChange={(e) => memberForm.setData('nick', e.target.value)}
                                maxLength={16}
                                required
                                placeholder="Ex: Steve"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                            />
                        </div>
                        {memberForm.errors.nick && (
                            <p className="mt-1 text-xs text-[#ef4444]">{memberForm.errors.nick}</p>
                        )}
                    </div>

                    <div>
                        <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Cargo</label>
                        <Select
                            value={memberForm.data.cargo}
                            onValueChange={(val) => memberForm.setData('cargo', val)}
                        >
                            <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                <SelectValue placeholder="Selecione um cargo..." />
                            </SelectTrigger>
                            <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                {assignableCargos.map((c) => (
                                    <SelectItem key={c.id} value={c.nome}>
                                        {c.nome}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {memberForm.errors.cargo && (
                            <p className="mt-1 text-xs text-[#ef4444]">{memberForm.errors.cargo}</p>
                        )}
                    </div>
                </div>
            </ModalForm>

            {/* Cargo Modal */}
            <ModalForm
                open={cargoModalOpen}
                onOpenChange={setCargoModalOpen}
                title={editingCargo ? `Editar Cargo: ${editingCargo.nome}` : 'Novo Cargo da Equipe'}
                onSubmit={submitCargo}
                processing={cargoForm.processing}
                submitLabel={editingCargo ? 'Salvar Cargo' : 'Criar Cargo'}
            >
                <div className="space-y-4">
                    <div>
                        <label htmlFor="cargo-nome" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            Nome do Cargo
                        </label>
                        <Input
                            id="cargo-nome"
                            value={cargoForm.data.nome}
                            onChange={(e) => cargoForm.setData('nome', e.target.value)}
                            maxLength={100}
                            required
                            placeholder="Ex: Coordenador"
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                        />
                        {cargoForm.errors.nome && (
                            <p className="mt-1 text-xs text-[#ef4444]">{cargoForm.errors.nome}</p>
                        )}
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label htmlFor="cargo-cor" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Cor do Cargo (#HEX)
                            </label>
                            <div className="flex items-center gap-2">
                                <input
                                    type="color"
                                    value={cargoForm.data.cor}
                                    onChange={(e) => cargoForm.setData('cor', e.target.value)}
                                    className="h-9 w-11 cursor-pointer rounded-[6px] border border-[#1e293b] bg-[#090d16] p-1"
                                />
                                <Input
                                    id="cargo-cor"
                                    value={cargoForm.data.cor}
                                    onChange={(e) => cargoForm.setData('cor', e.target.value)}
                                    maxLength={20}
                                    className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                                />
                            </div>
                            {cargoForm.errors.cor && (
                                <p className="mt-1 text-xs text-[#ef4444]">{cargoForm.errors.cor}</p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="cargo-ordem" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Ordem
                            </label>
                            <Input
                                id="cargo-ordem"
                                type="number"
                                min={0}
                                value={cargoForm.data.ordem}
                                onChange={(e) => cargoForm.setData('ordem', e.target.value)}
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                            />
                            {cargoForm.errors.ordem && (
                                <p className="mt-1 text-xs text-[#ef4444]">{cargoForm.errors.ordem}</p>
                            )}
                        </div>
                    </div>
                </div>
            </ModalForm>

            <ConfirmDeleteDialog
                open={deletingMember !== null}
                onOpenChange={(open) => {
                    if (!open) setDeletingMember(null);
                }}
                description={`Remover ${deletingMember?.nick ?? ''} da equipe?`}
                processing={deleteProcessing}
                onConfirm={confirmDeleteMember}
            />

            <ConfirmDeleteDialog
                open={deletingCargo !== null}
                onOpenChange={(open) => {
                    if (!open) setDeletingCargo(null);
                }}
                description={`Excluir o cargo ${deletingCargo?.nome ?? ''}? Só é possível excluir cargos sem membros vinculados.`}
                processing={deleteProcessing}
                onConfirm={confirmDeleteCargo}
            />
        </AdminLayout>
    );
}
