import { cn } from '@/lib/utils';
import type { ComponentProps } from 'react';

export function Table({ className, ...props }: ComponentProps<'table'>) {
    return (
        <div data-slot="table-container" className="relative w-full overflow-x-auto">
            <table
                data-slot="table"
                className={cn('w-full caption-bottom text-sm', className)}
                {...props}
            />
        </div>
    );
}

export function TableHeader({ className, ...props }: ComponentProps<'thead'>) {
    return (
        <thead
            data-slot="table-header"
            className={cn('[&_tr]:border-b [&_tr]:border-line', className)}
            {...props}
        />
    );
}

export function TableBody({ className, ...props }: ComponentProps<'tbody'>) {
    return (
        <tbody
            data-slot="table-body"
            className={cn('[&_tr:last-child]:border-0', className)}
            {...props}
        />
    );
}

export function TableFooter({ className, ...props }: ComponentProps<'tfoot'>) {
    return (
        <tfoot
            data-slot="table-footer"
            className={cn(
                'border-t border-line bg-surface-subtle/70 font-medium [&>tr]:last:border-b-0',
                className,
            )}
            {...props}
        />
    );
}

export function TableRow({ className, ...props }: ComponentProps<'tr'>) {
    return (
        <tr
            data-slot="table-row"
            className={cn(
                'border-b border-line/80 transition-colors hover:bg-surface-subtle/70 data-[state=selected]:bg-electric-50/60',
                className,
            )}
            {...props}
        />
    );
}

export function TableHead({ className, ...props }: ComponentProps<'th'>) {
    return (
        <th
            data-slot="table-head"
            className={cn(
                'h-11 px-4 text-left align-middle font-mono text-[10.5px] font-semibold tracking-[0.1em] whitespace-nowrap text-muted uppercase',
                className,
            )}
            {...props}
        />
    );
}

export function TableCell({ className, ...props }: ComponentProps<'td'>) {
    return (
        <td
            data-slot="table-cell"
            className={cn('px-4 py-3 align-middle text-ink-soft', className)}
            {...props}
        />
    );
}

export function TableCaption({
    className,
    ...props
}: ComponentProps<'caption'>) {
    return (
        <caption
            data-slot="table-caption"
            className={cn('mt-4 text-sm text-muted', className)}
            {...props}
        />
    );
}
