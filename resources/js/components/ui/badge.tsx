import { cn } from '@/lib/utils';
import { cva, type VariantProps } from 'class-variance-authority';
import type { ComponentProps } from 'react';

export const badgeVariants = cva(
    'inline-flex w-fit shrink-0 items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11.5px] leading-5 font-semibold whitespace-nowrap [&_svg]:size-3',
    {
        variants: {
            variant: {
                brand: 'bg-electric-50 text-electric-700 ring-1 ring-electric-100 ring-inset',
                navy: 'bg-navy-900 text-white',
                soft: 'bg-surface-muted text-ink-soft',
                outline: 'border border-line-strong bg-surface text-ink-soft',
                success: 'bg-success-50 text-success-700 ring-1 ring-success-100 ring-inset',
                warning: 'bg-warning-50 text-warning-700 ring-1 ring-warning-100 ring-inset',
                danger: 'bg-danger-50 text-danger-700 ring-1 ring-danger-100 ring-inset',
            },
        },
        defaultVariants: {
            variant: 'brand',
        },
    },
);

export interface BadgeProps
    extends ComponentProps<'span'>,
        VariantProps<typeof badgeVariants> {}

export function Badge({ className, variant, ...props }: BadgeProps) {
    return (
        <span
            data-slot="badge"
            className={cn(badgeVariants({ variant }), className)}
            {...props}
        />
    );
}
