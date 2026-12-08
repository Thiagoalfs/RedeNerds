import { Server } from 'lucide-react';

export function getContrastTextColor(hex?: string | null): '#090d16' | '#ffffff' {
    if (!hex) return '#ffffff';
    let clean = hex.trim().replace(/^#/, '');
    if (clean.length === 3) {
        clean = clean
            .split('')
            .map((c) => c + c)
            .join('');
    }
    if (!/^[0-9a-fA-F]{6}$/.test(clean)) return '#ffffff';

    const r = parseInt(clean.slice(0, 2), 16);
    const g = parseInt(clean.slice(2, 4), 16);
    const b = parseInt(clean.slice(4, 6), 16);
    const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;

    return luminance > 0.6 ? '#090d16' : '#ffffff';
}

interface ServerBadgeProps {
    name: string;
    color?: string | null;
    fallbackColor?: string;
    showIcon?: boolean;
}

export function ServerBadge({
    name,
    color,
    fallbackColor = '#64748b',
    showIcon = true,
}: ServerBadgeProps) {
    const bg = color || fallbackColor;
    const textColor = getContrastTextColor(bg);

    return (
        <span
            className="inline-flex items-center gap-1 rounded-[6px] px-2 py-0.5 text-xs font-semibold"
            style={{ backgroundColor: bg, color: textColor }}
        >
            {showIcon && <Server className="h-3 w-3 shrink-0" />}
            {name}
        </span>
    );
}
