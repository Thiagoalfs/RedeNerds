import { Button } from '@/components/ui/button';
import { Loader2 } from 'lucide-react';

export interface UnsavedBarProps {
    dirty: boolean;
    processing?: boolean;
    onSave: () => void;
    onDiscard: () => void;
    message?: string;
}

export function UnsavedBar({
    dirty,
    processing = false,
    onSave,
    onDiscard,
    message = 'Você possui alterações não salvas.',
}: UnsavedBarProps) {
    if (!dirty) {
        return null;
    }

    return (
        <div
            role="status"
            aria-live="polite"
            className="fixed inset-x-4 bottom-4 z-40 mx-auto flex max-w-2xl flex-wrap items-center justify-between gap-3 rounded-[8px] border border-[#1e293b] bg-[#111827] px-4 py-3 text-[#f8fafc]"
        >
            <div className="flex flex-col">
                <span className="text-sm font-semibold text-[#f8fafc]">Alterações não salvas</span>
                <span className="text-xs text-[#94a3b8]">{message}</span>
            </div>

            <div className="flex items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={onDiscard}
                    disabled={processing}
                    className="rounded-[8px] border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                >
                    Descartar alterações
                </Button>
                <Button
                    type="button"
                    size="sm"
                    onClick={onSave}
                    disabled={processing}
                    className="rounded-[8px] bg-[#3b82f6] font-semibold text-white hover:bg-[#2563eb]"
                >
                    {processing && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                    Salvar
                </Button>
            </div>
        </div>
    );
}
