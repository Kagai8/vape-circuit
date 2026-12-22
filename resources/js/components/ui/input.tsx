import { cn } from '@/lib/utils';
import type { ComponentProps } from 'react';

export function Input({ className, type = 'text', ...props }: ComponentProps<'input'>) {
    return (
        <input
            data-slot="input"
            type={type}
            className={cn(
                'h-11 w-full min-w-0 rounded-xl border border-line bg-surface px-3.5 text-[15px] text-ink shadow-[inset_0_1px_2px_rgba(11,30,53,0.03)] transition-[border-color,box-shadow,background-color] duration-200',
                'placeholder:text-muted/65',
                'hover:border-line-strong',
                'focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12',
                'disabled:cursor-not-allowed disabled:bg-surface-subtle disabled:opacity-65',
                'file:mr-3 file:rounded-full file:border-0 file:bg-electric-50 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-electric-700',
                'aria-invalid:border-danger-500 aria-invalid:focus-visible:ring-danger-500/15',
                className,
            )}
            {...props}
        />
    );
}
