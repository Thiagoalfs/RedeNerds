import { cn } from '@/lib/utils';
import * as React from 'react';

export type StatusTone = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

const TONE_CLASSES: Record<StatusTone, string> = {
    success: 'border-[#10b981]/30 bg-[#10b981]/10 text-[#10b981]',
    warning: 'border-[#f59e0b]/30 bg-[#f59e0b]/10 text-[#f59e0b]',
    danger: 'border-[#ef4444]/30 bg-[#ef4444]/10 text-[#ef4444]',
    info: 'border-[#3b82f6]/30 bg-[#3b82f6]/10 text-[#3b82f6]',
    neutral: 'border-[#1e293b] bg-[#090d16] text-[#94a3b8]',
};

export interface StatusBadgeProps {
    tone?: StatusTone;
    active?: boolean;
    label?: string;
    icon?: React.ReactNode;
    className?: string;
}

export function StatusBadge({ tone, active, label, icon, className }: StatusBadgeProps) {
    const resolvedTone: StatusTone = tone ?? (active === true ? 'success' : active === false ? 'danger' : 'neutral');
    const resolvedLabel = label ?? (active === true ? 'Ativo' : active === false ? 'Inativo' : '');

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-[6px] border px-2 py-0.5 text-xs font-semibold whitespace-nowrap',
                TONE_CLASSES[resolvedTone],
                className,
            )}
        >
            {icon}
            {resolvedLabel}
        </span>
    );
}
