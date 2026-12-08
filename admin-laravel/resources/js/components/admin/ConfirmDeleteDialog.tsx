import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Loader2, Trash2 } from 'lucide-react';

export interface ConfirmDeleteDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title?: string;
    description: string;
    confirmLabel?: string;
    cancelLabel?: string;
    processing?: boolean;
    onConfirm: () => void;
}

export function ConfirmDeleteDialog({
    open,
    onOpenChange,
    title = 'Confirmar exclusão',
    description,
    confirmLabel = 'Excluir',
    cancelLabel = 'Cancelar',
    processing = false,
    onConfirm,
}: ConfirmDeleteDialogProps) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-[8px] border border-[#1e293b] bg-[#111827] p-0 text-[#f8fafc] shadow-none sm:max-w-md">
                <DialogHeader className="border-b border-[#1e293b] px-5 py-4">
                    <DialogTitle className="text-base font-semibold text-[#f8fafc]">{title}</DialogTitle>
                    <DialogDescription className="pt-1 text-sm text-[#94a3b8]">{description}</DialogDescription>
                </DialogHeader>

                <DialogFooter className="flex flex-row justify-end gap-2 px-5 py-3.5">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => onOpenChange(false)}
                        disabled={processing}
                        className="rounded-[8px] border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                    >
                        {cancelLabel}
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        size="sm"
                        onClick={onConfirm}
                        disabled={processing}
                        className="rounded-[8px] bg-[#ef4444] text-white hover:bg-[#dc2626]"
                    >
                        {processing ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Trash2 className="h-3.5 w-3.5" />}
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
