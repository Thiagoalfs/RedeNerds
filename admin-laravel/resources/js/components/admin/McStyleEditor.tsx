import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { ArrowLeftRight, Eraser, RotateCcw, Sparkles } from 'lucide-react';
import * as React from 'react';

const LEGACY_COLORS: Record<string, string> = {
    '0': '#000000',
    '1': '#0000AA',
    '2': '#00AA00',
    '3': '#00AAAA',
    '4': '#AA0000',
    '5': '#AA00AA',
    '6': '#FFAA00',
    '7': '#AAAAAA',
    '8': '#555555',
    '9': '#5555FF',
    a: '#55FF55',
    b: '#55FFFF',
    c: '#FF5555',
    d: '#FF55FF',
    e: '#FFFF55',
    f: '#FFFFFF',
};

const PRESET_COLORS = [
    '#FF5555',
    '#FFAA00',
    '#FFFF55',
    '#55FF55',
    '#55FFFF',
    '#3B82F6',
    '#A855F7',
    '#FF55FF',
    '#FFFFFF',
];

export function renderMinecraftString(raw: string): React.ReactNode[] {
    if (!raw) return [];
    let currentColor = '';
    let isBold = false;
    let isItalic = false;
    let isUnderline = false;
    let isStrikethrough = false;

    const nodes: React.ReactNode[] = [];
    let buffer = '';
    let keyIdx = 0;

    const flush = () => {
        if (!buffer) return;
        const style: React.CSSProperties = {};
        if (currentColor) style.color = currentColor;
        if (isBold) style.fontWeight = 800;
        if (isItalic) style.fontStyle = 'italic';
        if (isUnderline && isStrikethrough) style.textDecoration = 'underline line-through';
        else if (isUnderline) style.textDecoration = 'underline';
        else if (isStrikethrough) style.textDecoration = 'line-through';

        nodes.push(
            <span key={keyIdx++} style={style}>
                {buffer}
            </span>,
        );
        buffer = '';
    };

    let i = 0;
    while (i < raw.length) {
        if (raw.slice(i, i + 2) === '&#' && i + 8 <= raw.length && /^[0-9A-Fa-f]{6}$/.test(raw.slice(i + 2, i + 8))) {
            flush();
            currentColor = '#' + raw.slice(i + 2, i + 8);
            isBold = isItalic = isUnderline = isStrikethrough = false;
            i += 8;
            continue;
        }
        if (raw[i] === '#' && i + 7 <= raw.length && /^[0-9A-Fa-f]{6}$/.test(raw.slice(i + 1, i + 7))) {
            flush();
            currentColor = '#' + raw.slice(i + 1, i + 7);
            isBold = isItalic = isUnderline = isStrikethrough = false;
            i += 7;
            continue;
        }
        if ((raw[i] === '&' || raw[i] === '§') && (raw[i + 1] === 'x' || raw[i + 1] === 'X')) {
            let bungeeHex = '';
            let k = i + 2;
            for (let step = 0; step < 6; step++) {
                if (k + 1 < raw.length && (raw[k] === '&' || raw[k] === '§') && /^[0-9A-Fa-f]$/.test(raw[k + 1])) {
                    bungeeHex += raw[k + 1];
                    k += 2;
                } else {
                    break;
                }
            }
            if (bungeeHex.length === 6) {
                flush();
                currentColor = '#' + bungeeHex;
                isBold = isItalic = isUnderline = isStrikethrough = false;
                i = k;
                continue;
            }
        }
        if ((raw[i] === '&' || raw[i] === '§') && i + 1 < raw.length) {
            const code = raw[i + 1].toLowerCase();
            if (LEGACY_COLORS[code] !== undefined) {
                flush();
                currentColor = LEGACY_COLORS[code];
                isBold = isItalic = isUnderline = isStrikethrough = false;
                i += 2;
                continue;
            }
            if (code === 'l') { flush(); isBold = true; i += 2; continue; }
            if (code === 'o') { flush(); isItalic = true; i += 2; continue; }
            if (code === 'n') { flush(); isUnderline = true; i += 2; continue; }
            if (code === 'm') { flush(); isStrikethrough = true; i += 2; continue; }
            if (code === 'r') {
                flush();
                currentColor = '';
                isBold = isItalic = isUnderline = isStrikethrough = false;
                i += 2;
                continue;
            }
        }
        buffer += raw[i];
        i++;
    }
    flush();

    return nodes;
}

export interface McStyleValue {
    cor_tipo: 'colorwheel' | 'string';
    cor1: string;
    cor2: string;
    cor_string: string;
}

export interface McStyleEditorProps {
    value: McStyleValue;
    previewName: string;
    kind?: 'vip' | 'chave';
    onChange: (patch: Partial<McStyleValue>) => void;
}

export function McStyleEditor({
    value,
    previewName,
    kind = 'vip',
    onChange,
}: McStyleEditorProps) {
    const def1 = kind === 'vip' ? '#ffffff' : '#FFD700';
    const def2 = kind === 'vip' ? '#ffffff' : '#FFA500';
    const cor1 = value.cor1 || def1;
    const cor2 = value.cor2 || def2;
    const isString = value.cor_tipo === 'string';

    const renderPreview = () => {
        if (isString) {
            const trimmed = (value.cor_string || '').trim();
            if (!trimmed) {
                return <span className="text-xs italic text-[#94a3b8]">Sem cor definida</span>;
            }
            const parsed = renderMinecraftString(trimmed);
            if (kind === 'vip') {
                const hasBrackets = trimmed.includes('[') || trimmed.includes(']');
                return hasBrackets ? (
                    parsed
                ) : (
                    <>
                        <span className="font-normal text-[#94a3b8]">[</span>
                        {parsed}
                        <span className="font-normal text-[#94a3b8]">]</span>
                    </>
                );
            }
            return parsed;
        }

        const hasGrad =
            cor1.toLowerCase() !== cor2.toLowerCase() &&
            (cor1.toLowerCase() !== '#ffffff' || cor2.toLowerCase() !== '#ffffff');

        const textStyle: React.CSSProperties = hasGrad
            ? {
                  backgroundImage: `linear-gradient(135deg, ${cor1}, ${cor2})`,
                  WebkitBackgroundClip: 'text',
                  WebkitTextFillColor: 'transparent',
                  fontWeight: 800,
              }
            : { color: cor1, fontWeight: 800 };

        if (kind === 'vip') {
            const clean = previewName.replace(/^vip\s*/i, '').trim() || 'TAG';
            return (
                <>
                    <span className="font-normal text-[#94a3b8]">[</span>
                    <span style={textStyle}>{clean.toUpperCase()}</span>
                    <span className="font-normal text-[#94a3b8]">]</span>
                </>
            );
        }

        return <span style={textStyle}>{previewName.trim() || 'PACOTE'}</span>;
    };

    return (
        <div className="space-y-3 rounded-[8px] border border-[#1e293b] bg-[#090d16] p-3">
            {/* Preview Box */}
            <div className="relative flex min-h-[56px] items-center justify-center rounded-[8px] border border-[#1e293b] bg-[#111827] px-4 py-3 font-mono text-base">
                <span className="absolute top-1.5 right-2 rounded-[6px] border border-[#1e293b] bg-[#090d16] px-2 py-0.5 text-[10px] font-semibold uppercase text-[#94a3b8]">
                    {isString ? 'String' : 'Degradê'}
                </span>
                <div className="tracking-wide">{renderPreview()}</div>
            </div>

            {/* Mode Switch */}
            <div className="grid grid-cols-2 gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant={!isString ? 'default' : 'outline'}
                    onClick={() => onChange({ cor_tipo: 'colorwheel' })}
                    className={cn(
                        'h-8 rounded-[8px] text-xs',
                        !isString
                            ? 'bg-[#3b82f6] text-white hover:bg-[#2563eb]'
                            : 'border-[#1e293b] bg-[#111827] text-[#94a3b8] hover:text-[#f8fafc]',
                    )}
                >
                    Cor / Degradê
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant={isString ? 'default' : 'outline'}
                    onClick={() => onChange({ cor_tipo: 'string' })}
                    className={cn(
                        'h-8 rounded-[8px] text-xs',
                        isString
                            ? 'bg-[#3b82f6] text-white hover:bg-[#2563eb]'
                            : 'border-[#1e293b] bg-[#111827] text-[#94a3b8] hover:text-[#f8fafc]',
                    )}
                >
                    String Minecraft (& / &#HEX)
                </Button>
            </div>

            {!isString ? (
                <div className="space-y-2.5">
                    <div
                        className="h-3 w-full rounded-[6px] border border-[#1e293b]"
                        style={{ background: `linear-gradient(90deg, ${cor1}, ${cor2})` }}
                    />
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        {(['cor1', 'cor2'] as const).map((slot, idx) => {
                            const hex = slot === 'cor1' ? cor1 : cor2;
                            return (
                                <div key={slot} className="space-y-1">
                                    <label className="block text-xs text-[#94a3b8]">
                                        {idx === 0 ? 'Cor Inicial' : 'Cor Final'}
                                    </label>
                                    <div className="flex items-center gap-2">
                                        <input
                                            type="color"
                                            value={/^#[0-9A-Fa-f]{6}$/.test(hex) ? hex : def1}
                                            onChange={(e) => onChange({ [slot]: e.target.value.toUpperCase() })}
                                            className="h-8 w-10 cursor-pointer rounded-[6px] border border-[#1e293b] bg-[#111827] p-0.5"
                                        />
                                        <Input
                                            type="text"
                                            value={hex}
                                            onChange={(e) => onChange({ [slot]: e.target.value })}
                                            className="h-8 rounded-[8px] border-[#1e293b] bg-[#111827] font-mono text-xs uppercase text-[#f8fafc]"
                                        />
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap items-center gap-1">
                            {PRESET_COLORS.map((hex) => (
                                <button
                                    key={hex}
                                    type="button"
                                    title={hex}
                                    onClick={() => onChange({ cor1: hex })}
                                    className="h-5 w-5 rounded-[4px] border border-[#1e293b]"
                                    style={{ backgroundColor: hex }}
                                />
                            ))}
                        </div>
                        <div className="flex items-center gap-1.5">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => onChange({ cor1: cor2, cor2: cor1 })}
                                className="h-7 rounded-[6px] border-[#1e293b] bg-[#111827] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                            >
                                <ArrowLeftRight className="h-3 w-3" />
                                Inverter
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => onChange({ cor1: def1, cor2: def2 })}
                                className="h-7 rounded-[6px] border-[#1e293b] bg-[#111827] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                            >
                                <RotateCcw className="h-3 w-3" />
                                Resetar
                            </Button>
                        </div>
                    </div>
                </div>
            ) : (
                <div className="space-y-2">
                    <Input
                        type="text"
                        value={value.cor_string}
                        onChange={(e) => onChange({ cor_string: e.target.value })}
                        placeholder="Ex: &#FFAA00&lVIP &fou &b&lCOMANDANTE"
                        className="h-9 rounded-[8px] border-[#1e293b] bg-[#111827] font-mono text-xs text-[#f8fafc]"
                    />
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-[11px] text-[#94a3b8]">
                            Aceita códigos <code>&amp;</code>, <code>&#amp;RRGGBB</code>, <code>#RRGGBB</code> e <code>&amp;x</code>.
                        </span>
                        <div className="flex items-center gap-1.5">
                            {kind === 'vip' && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        onChange({
                                            cor_string:
                                                '#FFE082&lC&#FFD76B&lO&#FFCE54&lM&#FFC53D&lA&#FFBC26&lN&#FFB30F&lD&#FFAA00&lA&#FFA000&lN&#FF9700&lT&#FF8E00&lE&#FF8E00',
                                        })
                                    }
                                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#111827] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                                >
                                    <Sparkles className="h-3 w-3" />
                                    Exemplo
                                </Button>
                            )}
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => onChange({ cor_string: '' })}
                                className="h-7 rounded-[6px] border-[#1e293b] bg-[#111827] px-2 text-xs text-[#94a3b8] hover:text-[#f8fafc]"
                            >
                                <Eraser className="h-3 w-3" />
                                Limpar
                            </Button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
