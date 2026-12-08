import { cn } from '@/lib/utils';
import { ArrowDown, ArrowUp, ArrowUpDown, Inbox } from 'lucide-react';
import * as React from 'react';

export interface DataTableColumn<T> {
    key: string;
    label: string;
    sortable?: boolean;
    className?: string;
    headerClassName?: string;
    render: (row: T) => React.ReactNode;
}

export interface DataTableProps<T> {
    columns: DataTableColumn<T>[];
    data: T[];
    rowKey: (row: T, index: number) => string | number;
    headerTitle?: React.ReactNode;
    headerRight?: React.ReactNode;
    emptyTitle?: string;
    emptyDescription?: string;
    sortKey?: string | null;
    sortDir?: 'asc' | 'desc';
    onSort?: (key: string) => void;
    onRowClick?: (row: T) => void;
    footer?: React.ReactNode;
    className?: string;
}

export function DataTable<T>({
    columns,
    data,
    rowKey,
    headerTitle,
    headerRight,
    emptyTitle = 'Nenhum registro encontrado.',
    emptyDescription,
    sortKey,
    sortDir = 'asc',
    onSort,
    onRowClick,
    footer,
    className,
}: DataTableProps<T>) {
    return (
        <div
            className={cn(
                'overflow-hidden rounded-[8px] border border-[#1e293b] bg-[#090d16]',
                className,
            )}
        >
            {(headerTitle || headerRight) && (
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#1e293b] px-4 py-3">
                    <div className="flex items-center gap-2 text-sm font-semibold text-[#f8fafc]">
                        {headerTitle}
                    </div>
                    {headerRight && <div className="flex items-center gap-2">{headerRight}</div>}
                </div>
            )}

            <div className="w-full overflow-x-auto">
                <table className="w-full border-collapse text-left text-sm">
                    <thead>
                        <tr className="border-b border-[#1e293b] bg-[#111827]/70 text-xs font-semibold uppercase tracking-wide text-[#94a3b8]">
                            {columns.map((col) => {
                                const isSorted = sortKey === col.key;
                                return (
                                    <th
                                        key={col.key}
                                        className={cn('px-4 py-3 whitespace-nowrap', col.headerClassName)}
                                    >
                                        {col.sortable && onSort ? (
                                            <button
                                                type="button"
                                                onClick={() => onSort(col.key)}
                                                className="inline-flex items-center gap-1.5 text-left font-semibold text-[#94a3b8] transition-colors hover:text-[#f8fafc]"
                                            >
                                                <span>{col.label}</span>
                                                {isSorted ? (
                                                    sortDir === 'asc' ? (
                                                        <ArrowUp className="h-3.5 w-3.5 text-[#3b82f6]" />
                                                    ) : (
                                                        <ArrowDown className="h-3.5 w-3.5 text-[#3b82f6]" />
                                                    )
                                                ) : (
                                                    <ArrowUpDown className="h-3.5 w-3.5 opacity-50" />
                                                )}
                                            </button>
                                        ) : (
                                            col.label
                                        )}
                                    </th>
                                );
                            })}
                        </tr>
                    </thead>

                    <tbody className="divide-y divide-[#1e293b]">
                        {data.length === 0 ? (
                            <tr>
                                <td colSpan={Math.max(1, columns.length)} className="px-4 py-10 text-center">
                                    <div className="flex flex-col items-center justify-center gap-2 text-[#94a3b8]">
                                        <div className="flex h-10 w-10 items-center justify-center rounded-[8px] border border-[#1e293b] bg-[#111827]">
                                            <Inbox className="h-5 w-5" />
                                        </div>
                                        <p className="text-sm font-medium text-[#f8fafc]">{emptyTitle}</p>
                                        {emptyDescription && (
                                            <p className="text-xs text-[#94a3b8]">{emptyDescription}</p>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ) : (
                            data.map((row, idx) => (
                                <tr
                                    key={rowKey(row, idx)}
                                    onClick={onRowClick ? () => onRowClick(row) : undefined}
                                    className={cn(
                                        'transition-colors hover:bg-[#111827]/70',
                                        onRowClick && 'cursor-pointer',
                                    )}
                                >
                                    {columns.map((col) => (
                                        <td key={col.key} className={cn('px-4 py-3 align-middle', col.className)}>
                                            {col.render(row)}
                                        </td>
                                    ))}
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>

            {footer && (
                <div className="border-t border-[#1e293b] px-4 py-3">{footer}</div>
            )}
        </div>
    );
}
