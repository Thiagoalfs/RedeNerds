import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Check, Gift, GripVertical, Info, Lock, Plus, Trash2 } from 'lucide-react';
import * as React from 'react';

export interface FixedBenefitItem {
    id: string;
    content: React.ReactNode;
    title?: string;
    showInfoIcon?: boolean;
}

interface BenefitsEditorProps {
    label: string;
    addLabel: string;
    placeholder: string;
    items: string[];
    onChange: (next: string[]) => void;
    fixedItems?: FixedBenefitItem[];
    reorderable?: boolean;
    iconType?: 'check' | 'gift';
    helperText?: string;
}

export function BenefitsEditor({
    label,
    addLabel,
    placeholder,
    items,
    onChange,
    fixedItems = [],
    reorderable = false,
    iconType = 'check',
    helperText,
}: BenefitsEditorProps) {
    const [dragIndex, setDragIndex] = React.useState<number | null>(null);
    const [overIndex, setOverIndex] = React.useState<number | null>(null);

    const updateItem = (idx: number, val: string) => {
        onChange(items.map((item, i) => (i === idx ? val : item)));
    };

    const addItem = () => {
        onChange([...items, '']);
    };

    const removeItem = (idx: number) => {
        if (items.length <= 1) {
            onChange(['']);
            return;
        }
        onChange(items.filter((_, i) => i !== idx));
    };

    const handleDrop = (targetIdx: number) => {
        if (dragIndex === null || dragIndex === targetIdx) {
            setDragIndex(null);
            setOverIndex(null);
            return;
        }
        const next = [...items];
        const [moved] = next.splice(dragIndex, 1);
        next.splice(targetIdx, 0, moved);
        onChange(next);
        setDragIndex(null);
        setOverIndex(null);
    };

    return (
        <div className="space-y-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <span className="text-xs font-medium text-[#94a3b8]">
                        {label}
                        {reorderable && (
                            <span className="ml-1.5 text-[11px] font-normal text-[#64748b]">
                                (arraste para reordenar)
                            </span>
                        )}
                    </span>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={addItem}
                    className="h-7 rounded-[6px] border-[#1e293b] bg-[#111827] px-2.5 text-xs text-[#f8fafc] hover:border-[#3b82f6]"
                >
                    <Plus className="h-3.5 w-3.5" />
                    {addLabel}
                </Button>
            </div>

            {fixedItems.length > 0 && (
                <div className="space-y-1.5">
                    {fixedItems.map((fixed) => (
                        <div
                            key={fixed.id}
                            title={fixed.title ?? 'Benefício fixo automático (exibido automaticamente na loja)'}
                            className="flex h-9 items-center gap-2 rounded-[6px] border border-[#1e293b] bg-[#090d16]/70 px-2.5 text-xs text-[#94a3b8]"
                        >
                            <Lock className="h-3.5 w-3.5 shrink-0 text-[#64748b]" />
                            {fixed.showInfoIcon && (
                                <Info className="h-3.5 w-3.5 shrink-0 text-[#3b82f6]" />
                            )}
                            <div className="min-w-0 flex-1 truncate">{fixed.content}</div>
                            <span className="shrink-0 rounded-[4px] border border-[#1e293b] bg-[#111827] px-1.5 py-0.5 text-[10px] text-[#64748b]">
                                Fixo na loja
                            </span>
                        </div>
                    ))}
                </div>
            )}

            <div className="space-y-2">
                {items.map((item, idx) => (
                    <div
                        key={idx}
                        draggable={reorderable}
                        onDragStart={() => reorderable && setDragIndex(idx)}
                        onDragOver={(e) => {
                            if (!reorderable) return;
                            e.preventDefault();
                            if (overIndex !== idx) setOverIndex(idx);
                        }}
                        onDragLeave={() => reorderable && setOverIndex(null)}
                        onDrop={(e) => {
                            if (!reorderable) return;
                            e.preventDefault();
                            handleDrop(idx);
                        }}
                        onDragEnd={() => {
                            setDragIndex(null);
                            setOverIndex(null);
                        }}
                        className={`flex items-center gap-1.5 rounded-[6px] transition-opacity ${
                            dragIndex === idx ? 'opacity-45' : ''
                        } ${overIndex === idx && dragIndex !== idx ? 'ring-1 ring-[#3b82f6]' : ''}`}
                    >
                        {reorderable && (
                            <span
                                title="Arrastar para reordenar"
                                className="flex h-9 w-8 shrink-0 cursor-grab items-center justify-center rounded-[6px] border border-[#1e293b] bg-[#111827] text-[#64748b] hover:text-[#3b82f6] active:cursor-grabbing"
                            >
                                <GripVertical className="h-3.5 w-3.5" />
                            </span>
                        )}
                        <span className="flex h-9 w-8 shrink-0 items-center justify-center rounded-[6px] border border-[#1e293b] bg-[#111827]">
                            {iconType === 'gift' ? (
                                <Gift className="h-3.5 w-3.5 text-[#f59e0b]" />
                            ) : (
                                <Check className="h-3.5 w-3.5 text-[#10b981]" />
                            )}
                        </span>
                        <Input
                            value={item}
                            onChange={(e) => updateItem(idx, e.target.value)}
                            placeholder={placeholder}
                            className="h-9 flex-1 rounded-[6px] border-[#1e293b] bg-[#090d16] text-xs text-[#f8fafc]"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => removeItem(idx)}
                            title="Remover linha"
                            className="h-9 w-9 shrink-0 rounded-[6px] border-[#1e293b] bg-[#111827] p-0 text-[#ef4444] hover:bg-[#ef4444]/15"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                        </Button>
                    </div>
                ))}
            </div>

            {helperText && (
                <p className="text-[11px] text-[#64748b]">{helperText}</p>
            )}
        </div>
    );
}
