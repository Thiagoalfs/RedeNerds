import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export interface ImageLightboxModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    src: string | null;
    alt?: string;
    title?: string;
}

export function ImageLightboxModal({
    open,
    onOpenChange,
    src,
    alt = 'Visualização de imagem',
    title,
}: ImageLightboxModalProps) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[92vh] max-w-[92vw] flex-col rounded-[8px] border border-[#1e293b] bg-[#090d16] p-0 text-[#f8fafc] shadow-none sm:max-w-[90vw]">
                <DialogHeader className="border-b border-[#1e293b] px-4 py-3">
                    <DialogTitle className="truncate pr-8 text-sm font-semibold text-[#f8fafc]">
                        {title || alt}
                    </DialogTitle>
                </DialogHeader>
                <div className="flex flex-1 items-center justify-center overflow-auto p-4">
                    {src && (
                        <img
                            src={src}
                            alt={alt}
                            className="max-h-[78vh] max-w-full rounded-[8px] border border-[#1e293b] object-contain"
                        />
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
