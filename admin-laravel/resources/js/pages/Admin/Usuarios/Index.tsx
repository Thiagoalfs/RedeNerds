import { AdminLayout } from '@/components/admin/AdminLayout';
import { ConfirmDeleteDialog } from '@/components/admin/ConfirmDeleteDialog';
import { DataTable, DataTableColumn } from '@/components/admin/DataTable';
import { ModalForm } from '@/components/admin/ModalForm';
import {
    PasswordRulesChecklist,
    allPasswordRulesValid,
} from '@/components/admin/PasswordRules';
import { StatusBadge } from '@/components/admin/StatusBadge';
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
import {
    AlertTriangle,
    Eye,
    EyeOff,
    Lock,
    Mail,
    Pencil,
    Plus,
    Send,
    Trash2,
} from 'lucide-react';
import * as React from 'react';

interface UsuarioRow {
    id: number;
    equipe_id: number | null;
    usuario: string;
    nick: string;
    email: string | null;
    email_recuperacao: string | null;
    email_recuperacao_masked: string;
    admin: boolean;
    cargo: string | null;
    cargo_cor: string;
    eh_proprio: boolean;
    pode_editar: boolean;
    pode_deletar: boolean;
    _versao_hash: string;
}

interface MembroDisponivel {
    id: number;
    nick: string;
    cargo: string;
}

interface UsuariosIndexProps {
    usuarios: UsuarioRow[];
    membrosDisponiveis: MembroDisponivel[];
    emailsDirectAdmin: string[];
    emailsOrfaos: string[];
    directAdminConfigured: boolean;
    directAdminError: string | null;
    emailDomain: string;
}

export default function UsuariosIndex({
    usuarios,
    membrosDisponiveis,
    emailsOrfaos,
    directAdminConfigured,
    directAdminError,
    emailDomain,
}: UsuariosIndexProps) {
    const [modalOpen, setModalOpen] = React.useState(false);
    const [editing, setEditing] = React.useState<UsuarioRow | null>(null);
    const [showOwnRec, setShowOwnRec] = React.useState<Record<number, boolean>>({});
    const [showSenha, setShowSenha] = React.useState(false);
    const [deleting, setDeleting] = React.useState<UsuarioRow | null>(null);
    const [deleteProcessing, setDeleteProcessing] = React.useState(false);

    const form = useForm<{
        equipe_id: string;
        usuario: string;
        email: string;
        email_recuperacao: string;
        senha: string;
        admin: boolean;
        vincular_existente: boolean;
        _versao_hash: string;
    }>({
        equipe_id: '',
        usuario: '',
        email: '',
        email_recuperacao: '',
        senha: '',
        admin: true,
        vincular_existente: false,
        _versao_hash: '',
    });

    const openCreate = (presetEmail = '') => {
        const first = membrosDisponiveis[0];
        setEditing(null);
        setShowSenha(false);
        form.setData({
            equipe_id: first ? String(first.id) : '',
            usuario: first?.nick ?? '',
            email: presetEmail || (first ? `${first.nick.toLowerCase()}@${emailDomain}` : ''),
            email_recuperacao: '',
            senha: '',
            admin: true,
            vincular_existente: Boolean(presetEmail),
            _versao_hash: '',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (u: UsuarioRow) => {
        setEditing(u);
        setShowSenha(false);
        form.setData({
            equipe_id: u.equipe_id ? String(u.equipe_id) : '',
            usuario: u.usuario,
            email: u.email ?? '',
            email_recuperacao: u.eh_proprio ? (u.email_recuperacao ?? '') : '',
            senha: '',
            admin: u.admin,
            vincular_existente: false,
            _versao_hash: u._versao_hash,
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const opts = {
            preserveScroll: true,
            onSuccess: () => setModalOpen(false),
        };
        if (editing) {
            form.put(route('admin.usuarios.update', editing.id), opts);
        } else {
            form.post(route('admin.usuarios.store'), opts);
        }
    };

    const handleEnviarReset = (u: UsuarioRow) => {
        router.post(route('admin.usuarios.enviar-reset', u.id), {}, { preserveScroll: true });
    };

    const handleDelete = () => {
        if (!deleting) return;
        setDeleteProcessing(true);
        router.delete(route('admin.usuarios.destroy', deleting.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleteProcessing(false);
                setDeleting(null);
            },
        });
    };

    const passwordInvalid =
        (!editing && !allPasswordRulesValid(form.data.senha)) ||
        (Boolean(editing) && form.data.senha !== '' && !allPasswordRulesValid(form.data.senha));

    const columns: DataTableColumn<UsuarioRow>[] = [
        {
            key: 'usuario',
            label: 'Usuário',
            render: (u) => (
                <div className="flex items-center gap-2.5">
                    <img
                        src={`https://mc-heads.net/avatar/${encodeURIComponent(u.nick)}`}
                        alt={u.nick}
                        onError={(e) => {
                            e.currentTarget.src = 'https://mc-heads.net/avatar/MHF_Steve';
                        }}
                        className="h-8 w-8 rounded-[6px] border border-[#1e293b] [image-rendering:pixelated]"
                    />
                    <div className="flex flex-wrap items-center gap-1.5">
                        <span className="font-semibold text-[#f8fafc]">{u.nick}</span>
                        {u.eh_proprio && <StatusBadge tone="info" label="Você" />}
                        {!u.admin && <StatusBadge tone="neutral" label="Desativado" />}
                    </div>
                </div>
            ),
        },
        {
            key: 'email',
            label: 'E-Mail Corporativo / Recuperação',
            render: (u) => (
                <div className="space-y-0.5">
                    <div className="font-mono text-xs text-[#f8fafc]">{u.email || '—'}</div>
                    {u.email_recuperacao_masked && (
                        <div className="flex items-center gap-1.5 font-mono text-[11px] text-[#94a3b8]">
                            <span>
                                Rec:{' '}
                                {u.eh_proprio && showOwnRec[u.id]
                                    ? u.email_recuperacao
                                    : u.email_recuperacao_masked}
                            </span>
                            {u.eh_proprio && u.email_recuperacao && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        setShowOwnRec((prev) => ({
                                            ...prev,
                                            [u.id]: !prev[u.id],
                                        }))
                                    }
                                    className="text-[#94a3b8] hover:text-[#f8fafc]"
                                    aria-label="Mostrar e-mail de recuperação"
                                >
                                    {showOwnRec[u.id] ? (
                                        <EyeOff className="h-3 w-3" />
                                    ) : (
                                        <Eye className="h-3 w-3" />
                                    )}
                                </button>
                            )}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'cargo',
            label: 'Cargo',
            render: (u) =>
                u.cargo ? (
                    <span
                        className="inline-flex items-center rounded-[6px] border px-2.5 py-0.5 text-xs font-semibold"
                        style={{
                            backgroundColor: `${u.cargo_cor}20`,
                            color: u.cargo_cor,
                            borderColor: `${u.cargo_cor}55`,
                        }}
                    >
                        {u.cargo}
                    </span>
                ) : (
                    <StatusBadge tone="neutral" label="Sem vínculo" />
                ),
        },
        {
            key: 'acoes',
            label: 'Ações',
            headerClassName: 'text-right',
            className: 'text-right whitespace-nowrap',
            render: (u) => {
                if (!u.pode_editar && !u.pode_deletar) {
                    return (
                        <span className="inline-flex items-center gap-1 text-xs text-[#64748b]">
                            <Lock className="h-3.5 w-3.5" />
                            Protegido
                        </span>
                    );
                }

                return (
                    <div className="inline-flex items-center gap-1.5">
                        {u.pode_editar && (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => openEdit(u)}
                                    title="Editar usuário"
                                    aria-label={`Editar usuário ${u.nick}`}
                                    className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#94a3b8] hover:text-[#f8fafc]"
                                >
                                    <Pencil className="h-3.5 w-3.5" />
                                </Button>
                                {(u.email || u.email_recuperacao_masked) && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => handleEnviarReset(u)}
                                        title="Enviar e-mail de redefinição de senha"
                                        aria-label={`Enviar redefinição de senha para ${u.nick}`}
                                        className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#3b82f6] hover:bg-[#3b82f6]/15"
                                    >
                                        <Send className="h-3.5 w-3.5" />
                                    </Button>
                                )}
                            </>
                        )}
                        {u.pode_deletar && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setDeleting(u)}
                                title="Excluir usuário"
                                aria-label={`Excluir usuário ${u.nick}`}
                                className="h-8 w-8 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                            >
                                <Trash2 className="h-3.5 w-3.5" />
                            </Button>
                        )}
                    </div>
                );
            },
        },
    ];

    return (
        <AdminLayout
            title="Usuários do Painel"
            subtitle="Contas vinculadas à equipe e integração de e-mails DirectAdmin."
            activeModule="usuarios"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={() => openCreate()}
                    className="h-8 rounded-[6px] bg-[#3b82f6] px-3 text-xs font-semibold text-white hover:bg-[#2563eb]"
                >
                    <Plus className="h-3.5 w-3.5" />
                    Novo Usuário
                </Button>
            }
        >
            <DataTable
                columns={columns}
                data={usuarios}
                rowKey={(row) => row.id}
                emptyTitle="Nenhum usuário cadastrado."
            />

            {/* DirectAdmin Mailboxes / Orphan Emails */}
            <div className="mt-6 rounded-[8px] border border-[#1e293b] bg-[#090d16]">
                <div className="flex items-center justify-between border-b border-[#1e293b] px-4 py-3">
                    <div className="flex items-center gap-2 text-sm font-semibold text-[#f8fafc]">
                        <Mail className="h-4 w-4 text-[#3b82f6]" />
                        <span>Caixas de E-Mail Órfãs (DirectAdmin)</span>
                    </div>
                    {!directAdminConfigured && (
                        <StatusBadge tone="neutral" label="DirectAdmin não configurado" />
                    )}
                </div>

                {directAdminError ? (
                    <div className="flex items-center gap-2 px-4 py-4 text-xs text-[#f59e0b]">
                        <AlertTriangle className="h-4 w-4 shrink-0" />
                        <span>
                            Não foi possível listar as caixas de e-mail do servidor ({directAdminError}).
                        </span>
                    </div>
                ) : emailsOrfaos.length === 0 ? (
                    <div className="px-4 py-5 text-center text-xs text-[#94a3b8]">
                        {directAdminConfigured
                            ? 'Nenhum e-mail órfão encontrado no servidor.'
                            : 'Integração DirectAdmin desativada neste ambiente.'}
                    </div>
                ) : (
                    <div className="divide-y divide-[#1e293b]">
                        {emailsOrfaos.map((em) => (
                            <div
                                key={em}
                                className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"
                            >
                                <span className="font-mono text-xs text-[#f8fafc]">{em}</span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={membrosDisponiveis.length === 0}
                                    onClick={() => openCreate(em)}
                                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#111827] px-2.5 text-xs text-[#f8fafc]"
                                >
                                    Vincular Usuário
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            <ModalForm
                open={modalOpen}
                onOpenChange={setModalOpen}
                title={editing ? `Editar Usuário: ${editing.nick}` : 'Novo Usuário do Painel'}
                onSubmit={handleSubmit}
                processing={form.processing}
                submitDisabled={passwordInvalid}
                submitLabel={editing ? 'Salvar Alterações' : 'Criar Conta'}
            >
                <div className="space-y-4">
                    {!editing && (
                        <div>
                            <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                                Membro da Equipe
                            </label>
                            <Select
                                value={form.data.equipe_id || '__manual__'}
                                onValueChange={(val) => {
                                    if (val === '__manual__') {
                                        form.setData('equipe_id', '');
                                        return;
                                    }
                                    const member = membrosDisponiveis.find(
                                        (m) => String(m.id) === val,
                                    );
                                    form.setData((prev) => ({
                                        ...prev,
                                        equipe_id: val,
                                        usuario: member?.nick ?? prev.usuario,
                                        email:
                                            prev.email ||
                                            (member
                                                ? `${member.nick.toLowerCase()}@${emailDomain}`
                                                : ''),
                                    }));
                                }}
                            >
                                <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]">
                                    <SelectValue placeholder="Selecione um membro..." />
                                </SelectTrigger>
                                <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc]">
                                    {membrosDisponiveis.map((m) => (
                                        <SelectItem key={m.id} value={String(m.id)}>
                                            {m.nick} ({m.cargo})
                                        </SelectItem>
                                    ))}
                                    <SelectItem value="__manual__">Informar usuário manualmente</SelectItem>
                                </SelectContent>
                            </Select>
                            {form.errors.equipe_id && (
                                <p className="mt-1 text-xs text-[#ef4444]">
                                    {form.errors.equipe_id}
                                </p>
                            )}
                        </div>
                    )}

                    <div>
                        <label htmlFor="usr-usuario" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            Nome de Usuário
                        </label>
                        <Input
                            id="usr-usuario"
                            value={form.data.usuario}
                            onChange={(e) => form.setData('usuario', e.target.value)}
                            required={!form.data.equipe_id}
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                        />
                        {form.errors.usuario && (
                            <p className="mt-1 text-xs text-[#ef4444]">{form.errors.usuario}</p>
                        )}
                    </div>

                    <div>
                        <label htmlFor="usr-email" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            E-Mail Corporativo
                        </label>
                        <Input
                            id="usr-email"
                            type="email"
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                            placeholder={`nick@${emailDomain}`}
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] font-mono text-sm text-[#f8fafc]"
                        />
                        {form.errors.email && (
                            <p className="mt-1 text-xs text-[#ef4444]">{form.errors.email}</p>
                        )}
                    </div>

                    <div>
                        <label htmlFor="usr-email-rec" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            E-Mail de Recuperação (opcional)
                        </label>
                        <Input
                            id="usr-email-rec"
                            type="email"
                            value={form.data.email_recuperacao}
                            onChange={(e) => form.setData('email_recuperacao', e.target.value)}
                            placeholder={
                                editing && !editing.eh_proprio
                                    ? editing.email_recuperacao_masked || 'Deixe em branco para manter'
                                    : 'pessoal@gmail.com'
                            }
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc]"
                        />
                        {form.errors.email_recuperacao && (
                            <p className="mt-1 text-xs text-[#ef4444]">
                                {form.errors.email_recuperacao}
                            </p>
                        )}
                    </div>

                    <div>
                        <label htmlFor="usr-senha" className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            {editing ? 'Nova Senha (deixe vazio para manter)' : 'Senha'}
                        </label>
                        <div className="relative">
                            <Input
                                id="usr-senha"
                                type={showSenha ? 'text' : 'password'}
                                value={form.data.senha}
                                onChange={(e) => form.setData('senha', e.target.value)}
                                required={!editing}
                                autoComplete="new-password"
                                placeholder="Mín. 8 caracteres, 1 número e 1 especial"
                                className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] pr-9 text-sm text-[#f8fafc]"
                            />
                            <button
                                type="button"
                                onClick={() => setShowSenha((s) => !s)}
                                className="absolute top-1/2 right-2.5 -translate-y-1/2 text-[#94a3b8] hover:text-[#f8fafc]"
                                aria-label="Mostrar ou ocultar senha"
                            >
                                {showSenha ? (
                                    <EyeOff className="h-4 w-4" />
                                ) : (
                                    <Eye className="h-4 w-4" />
                                )}
                            </button>
                        </div>
                        {form.errors.senha && (
                            <p className="mt-1 text-xs text-[#ef4444]">{form.errors.senha}</p>
                        )}
                        {(!editing || form.data.senha !== '') && (
                            <PasswordRulesChecklist password={form.data.senha} />
                        )}
                    </div>

                    <label className="flex cursor-pointer items-center gap-2.5 pt-1 text-sm text-[#f8fafc]">
                        <Checkbox
                            checked={form.data.admin}
                            onCheckedChange={(checked) => form.setData('admin', checked === true)}
                        />
                        <span>Acesso administrativo ativo</span>
                    </label>
                </div>
            </ModalForm>

            <ConfirmDeleteDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) setDeleting(null);
                }}
                description={`Excluir a conta administrativa de ${deleting?.nick ?? ''}?`}
                processing={deleteProcessing}
                onConfirm={handleDelete}
            />
        </AdminLayout>
    );
}
