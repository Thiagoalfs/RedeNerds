import { Button } from '@/components/ui/button';
import {
    Bold,
    Code,
    Heading2,
    ImagePlus,
    Italic,
    Link as LinkIcon,
    List,
} from 'lucide-react';
import * as React from 'react';

interface MarkdownToolbarProps {
    textareaRef: React.RefObject<HTMLTextAreaElement | null>;
    value: string;
    onChange: (next: string) => void;
    uploadUrl?: string;
}

export function MarkdownToolbar({
    textareaRef,
    value,
    onChange,
    uploadUrl,
}: MarkdownToolbarProps) {
    const [uploading, setUploading] = React.useState(false);
    const [uploadError, setUploadError] = React.useState<string | null>(null);

    const insertMarkdown = (before: string, after = '') => {
        const el = textareaRef.current;
        if (!el) {
            onChange(value + before + after);
            return;
        }
        const start = el.selectionStart ?? value.length;
        const end = el.selectionEnd ?? value.length;
        const selected = value.slice(start, end);
        const next = value.slice(0, start) + before + selected + after + value.slice(end);
        onChange(next);
        window.requestAnimationFrame(() => {
            el.focus();
            const pos = start + before.length + selected.length;
            el.setSelectionRange(pos, pos);
        });
    };

    const handleInlineUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file || !uploadUrl) return;
        setUploadError(null);
        setUploading(true);
        try {
            const fd = new FormData();
            fd.append('imagem', file);
            const xsrf = document.cookie
                .split('; ')
                .find((r) => r.startsWith('XSRF-TOKEN='))
                ?.split('=')[1];
            const csrf =
                document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
            const headers: Record<string, string> = {
                Accept: 'application/json',
                ...(xsrf
                    ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) }
                    : csrf
                      ? { 'X-CSRF-TOKEN': csrf }
                      : {}),
            };
            const res = await fetch(uploadUrl, {
                method: 'POST',
                headers,
                body: fd,
            });
            let json: {
                success?: boolean;
                url?: string;
                erro?: string;
                error?: string;
                message?: string;
            } | null = null;
            try {
                json = await res.json();
            } catch {
                json = null;
            }
            if (!res.ok || !json?.success || !json?.url) {
                setUploadError(
                    json?.erro ||
                        json?.message ||
                        json?.error ||
                        `Falha ao enviar imagem (HTTP ${res.status}).`,
                );
                return;
            }
            insertMarkdown(`\n![${file.name}](${json.url})\n`);
        } catch (err) {
            setUploadError(
                err instanceof Error && err.message
                    ? err.message
                    : 'Erro de rede ao enviar imagem.',
            );
        } finally {
            setUploading(false);
            e.target.value = '';
        }
    };

    return (
        <div className="flex flex-col items-end gap-1">
            <div className="flex flex-wrap items-center gap-1">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    title="Título (H2)"
                    onClick={() => insertMarkdown('## ')}
                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                >
                    <Heading2 className="h-3.5 w-3.5" />
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    title="Negrito"
                    onClick={() => insertMarkdown('**', '**')}
                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                >
                    <Bold className="h-3.5 w-3.5" />
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    title="Itálico"
                    onClick={() => insertMarkdown('*', '*')}
                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                >
                    <Italic className="h-3.5 w-3.5" />
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    title="Lista"
                    onClick={() => insertMarkdown('\n- ')}
                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                >
                    <List className="h-3.5 w-3.5" />
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    title="Código"
                    onClick={() => insertMarkdown('`', '`')}
                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                >
                    <Code className="h-3.5 w-3.5" />
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    title="Link"
                    onClick={() => insertMarkdown('[texto](', ')')}
                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                >
                    <LinkIcon className="h-3.5 w-3.5" />
                </Button>
                {uploadUrl && (
                    <label className="inline-flex h-7 cursor-pointer items-center gap-1 rounded-[6px] border border-[#1e293b] bg-[#090d16] px-2 text-xs text-[#3b82f6] hover:border-[#3b82f6]">
                        <ImagePlus className="h-3.5 w-3.5" />
                        {uploading ? 'Enviando...' : 'Imagem'}
                        <input
                            type="file"
                            accept="image/*"
                            className="hidden"
                            onChange={handleInlineUpload}
                        />
                    </label>
                )}
            </div>
            {uploadError && (
                <p role="alert" className="text-xs text-[#ef4444]">
                    {uploadError}
                </p>
            )}
        </div>
    );
}
