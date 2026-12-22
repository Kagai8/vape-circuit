import { cn } from '@/lib/utils';
import type { ComponentProps } from 'react';

export function Textarea({ className, ...props }: ComponentProps<'textarea'>) {
    return (
        <textarea
            data-slot="textarea"
            className={cn(
                'min-h-30 w-full rounded-xl border border-line bg-surface px-3.5 py-3 text-[15px] leading-relaxed text-ink shadow-[inset_0_1px_2px_rgba(11,30,53,0.03)] transition-[border-color,box-shadow] duration-200',
                'placeholder:text-muted/65',
                'hover:border-line-strong',
                'focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12',
                'disabled:cursor-not-allowed disabled:bg-surface-subtle disabled:opacity-65',
                'aria-invalid:border-danger-500 aria-invalid:focus-visible:ring-danger-500/15',
                className,
            )}
            {...props}
        />
    );
}
