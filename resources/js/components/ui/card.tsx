import { cn } from '@/lib/utils';
import type { ComponentProps } from 'react';

export function Card({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div
            data-slot="card"
            className={cn(
                'flex flex-col rounded-2xl border border-line bg-surface text-ink shadow-card',
                className,
            )}
            {...props}
        />
    );
}

export function CardHeader({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-header"
            className={cn('grid gap-1.5 p-5 sm:p-6', className)}
            {...props}
        />
    );
}

export function CardTitle({ className, ...props }: ComponentProps<'h3'>) {
    return (
        <h3
            data-slot="card-title"
            className={cn('text-lg leading-tight font-semibold', className)}
            {...props}
        />
    );
}

export function CardDescription({
    className,
    ...props
}: ComponentProps<'p'>) {
    return (
        <p
            data-slot="card-description"
            className={cn('text-sm leading-relaxed text-muted', className)}
            {...props}
        />
    );
}

export function CardContent({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-content"
            className={cn('px-5 pb-5 sm:px-6 sm:pb-6', className)}
            {...props}
        />
    );
}

export function CardFooter({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-footer"
            className={cn(
                'flex flex-wrap items-center gap-3 border-t border-line px-5 py-4 sm:px-6',
                className,
            )}
            {...props}
        />
    );
}
