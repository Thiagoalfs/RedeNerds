import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { Search, X } from 'lucide-react';
import * as React from 'react';

const ALL_VALUE = '__all__';

export interface FilterSelectOption {
    value: string;
    label: string;
}

export interface FilterSelectConfig {
    name: string;
    label: string;
    value: string;
    options: FilterSelectOption[];
    onChange: (value: string) => void;
    className?: string;
}

export interface FilterDateConfig {
    name: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
}

export interface FilterBarProps {
    searchValue?: string;
    searchPlaceholder?: string;
    onSearchChange?: (value: string) => void;
    selects?: FilterSelectConfig[];
    dates?: FilterDateConfig[];
    hasFilters?: boolean;
    onClear?: () => void;
    onSubmit?: (e: React.FormEvent<HTMLFormElement>) => void;
    actions?: React.ReactNode;
    className?: string;
}

export function FilterBar({
    searchValue,
    searchPlaceholder = 'Buscar...',
    onSearchChange,
    selects = [],
    dates = [],
    hasFilters = false,
    onClear,
    onSubmit,
    actions,
    className,
}: FilterBarProps) {
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                onSubmit?.(e);
            }}
            className={cn(
                'mb-4 flex flex-wrap items-end gap-3 rounded-[8px] border border-[#1e293b] bg-[#111827]/70 p-3',
                className,
            )}
        >
            {onSearchChange !== undefined && (
                <div className="min-w-[200px] flex-1">
                    <label className="mb-1 block text-xs font-medium text-[#94a3b8]">Buscar</label>
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-[#94a3b8]" />
                        <Input
                            type="text"
                            value={searchValue ?? ''}
                            onChange={(e) => onSearchChange(e.target.value)}
                            placeholder={searchPlaceholder}
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] pl-8 text-sm text-[#f8fafc] placeholder:text-[#64748b] focus-visible:ring-[#3b82f6]"
                        />
                    </div>
                </div>
            )}

            {selects.map((sel) => {
                const current = sel.value === '' ? ALL_VALUE : sel.value;
                return (
                    <div key={sel.name} className={cn('min-w-[150px]', sel.className)}>
                        <label className="mb-1 block text-xs font-medium text-[#94a3b8]">
                            {sel.label}
                        </label>
                        <Select
                            value={current}
                            onValueChange={(val) => sel.onChange(val === ALL_VALUE ? '' : val)}
                        >
                            <SelectTrigger className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc] focus:ring-[#3b82f6]">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent className="rounded-[8px] border-[#1e293b] bg-[#111827] text-[#f8fafc] shadow-none">
                                {sel.options.map((opt) => {
                                    const itemVal = opt.value === '' ? ALL_VALUE : opt.value;
                                    return (
                                        <SelectItem key={itemVal} value={itemVal}>
                                            {opt.label}
                                        </SelectItem>
                                    );
                                })}
                            </SelectContent>
                        </Select>
                    </div>
                );
            })}

            {dates.map((d) => (
                <div key={d.name} className="w-[150px]">
                    <label className="mb-1 block text-xs font-medium text-[#94a3b8]">{d.label}</label>
                    <Input
                        type="date"
                        value={d.value}
                        onChange={(e) => d.onChange(e.target.value)}
                        className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-sm text-[#f8fafc] focus-visible:ring-[#3b82f6]"
                    />
                </div>
            ))}

            {(onSubmit || (hasFilters && onClear) || actions) && (
                <div className="flex items-center gap-2">
                    {onSubmit && (
                        <Button
                            type="submit"
                            size="sm"
                            className="h-9 rounded-[8px] bg-[#3b82f6] text-white hover:bg-[#2563eb]"
                        >
                            Filtrar
                        </Button>
                    )}
                    {hasFilters && onClear && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={onClear}
                            className="h-9 rounded-[8px] border-[#1e293b] bg-[#090d16] text-[#94a3b8] hover:bg-[#1e293b] hover:text-[#f8fafc]"
                        >
                            <X className="h-3.5 w-3.5" />
                            Limpar
                        </Button>
                    )}
                    {actions}
                </div>
            )}
        </form>
    );
}
