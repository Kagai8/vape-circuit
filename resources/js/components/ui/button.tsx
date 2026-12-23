import { cn } from '@/lib/utils';
import { Slot } from '@radix-ui/react-slot';
import { cva, type VariantProps } from 'class-variance-authority';
import type { ComponentProps } from 'react';

export const buttonVariants = cva(
    [
        'inline-flex shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-full font-semibold select-none',
        'transition-[background-color,border-color,color,box-shadow,transform] duration-200 ease-out',
        'active:translate-y-px disabled:pointer-events-none disabled:opacity-50',
        '[&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0',
        'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-electric-500/45 focus-visible:ring-offset-2 focus-visible:ring-offset-surface',
    ],
    {
        variants: {
            variant: {
                primary:
                    'bg-electric-500 text-white shadow-glow hover:bg-electric-600',
                secondary: 'bg-navy-900 text-white hover:bg-navy-800',
                outline:
                    'border border-line-strong bg-surface text-ink hover:border-navy-900/35 hover:bg-surface-subtle',
                ghost: 'text-ink-soft hover:bg-surface-muted hover:text-ink',
                subtle:
                    'bg-electric-50 text-electric-700 hover:bg-electric-100',
                danger: 'bg-danger-600 text-white hover:bg-danger-700',
                link: 'h-auto rounded-none px-0 text-electric-600 underline-offset-4 hover:underline active:translate-y-0',
            },
            size: {
                xs: 'h-8 px-3 text-xs',
                sm: 'h-9 px-4 text-[13px]',
                md: 'h-11 px-5 text-sm',
                lg: 'h-13 px-7 text-[15px]',
                icon: 'size-10 p-0',
                'icon-sm': 'size-9 p-0',
            },
        },
        defaultVariants: {
            variant: 'primary',
            size: 'md',
        },
    },
);

export interface ButtonProps
    extends ComponentProps<'button'>,
        VariantProps<typeof buttonVariants> {
    asChild?: boolean;
}

export function Button({
    className,
    variant,
    size,
    asChild = false,
    ...props
}: ButtonProps) {
    const Comp = asChild ? Slot : 'button';

    return (
        <Comp
            data-slot="button"
            className={cn(buttonVariants({ variant, size }), className)}
            {...props}
        />
    );
}
