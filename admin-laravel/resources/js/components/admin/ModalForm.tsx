import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { Loader2 } from 'lucide-react';
import * as React from 'react';

const SIZE_CLASSES: Record<'sm' | 'md' | 'lg' | 'xl', string> = {
    sm: 'sm:max-w-sm',
    md: 'sm:max-w-lg',
    lg: 'sm:max-w-2xl',
    xl: 'sm:max-w-4xl',
};

export interface ModalFormProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    onSubmit: (e: React.FormEvent<HTMLFormElement>) => void;
    processing?: boolean;
    submitDisabled?: boolean;
    submitLabel?: string;
    cancelLabel?: string;
    size?: 'sm' | 'md' | 'lg' | 'xl';
    footerExtra?: React.ReactNode;
    children: React.ReactNode;
}

export function ModalForm({
    open,
    onOpenChange,
    title,
    description,
    onSubmit,
    processing = false,
    submitDisabled = false,
    submitLabel = 'Salvar',
    cancelLabel = 'Cancelar',
    size = 'md',
    footerExtra,
    children,
}: ModalFormProps) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className={cn(
                    'rounded-[8px] border border-[#1e293b] bg-[#111827] p-0 text-[#f8fafc] shadow-none',
                    SIZE_CLASSES[size],
                )}
            >
                <form onSubmit={onSubmit} className="flex flex-col">
                    <DialogHeader className="border-b border-[#1e293b] px-5 py-4">
                        <DialogTitle className="text-base font-semibold text-[#f8fafc]">{title}</DialogTitle>
                        {description && (
                            <DialogDescription className="text-xs text-[#94a3b8]">{description}</DialogDescription>
                        )}
                    </DialogHeader>

                    <div className="max-h-[75vh] overflow-y-auto px-5 py-4">{children}</div>

                    <DialogFooter className="flex flex-row items-center justify-between gap-2 border-t border-[#1e293b] px-5 py-3.5 sm:justify-between">
                        <div>{footerExtra}</div>
                        <div className="flex items-center gap-2">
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
                                type="submit"
                                size="sm"
                                disabled={processing || submitDisabled}
                                className="rounded-[8px] bg-[#3b82f6] text-white hover:bg-[#2563eb]"
                            >
                                {processing && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                                {submitLabel}
                            </Button>
                        </div>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
