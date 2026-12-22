import { cn } from '@/lib/utils';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

interface EmptyStateProps {
    icon?: LucideIcon;
    title: string;
    description?: ReactNode;
    action?: ReactNode;
    className?: string;
}

export function EmptyState({
    icon: Icon,
    title,
    description,
    action,
    className,
}: EmptyStateProps) {
    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center rounded-2xl border border-dashed border-line-strong bg-surface-subtle/70 px-6 py-10 text-center sm:py-12',
                className,
            )}
        >
            {Icon && (
                <span className="mb-4 flex size-12 items-center justify-center rounded-2xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                    <Icon aria-hidden="true" className="size-5.5" />
                </span>
            )}
            <h3 className="font-display text-lg font-semibold text-ink">
                {title}
            </h3>
            {description && (
                <p className="mt-1.5 max-w-md text-sm leading-relaxed text-muted">
                    {description}
                </p>
            )}
            {action && <div className="mt-5">{action}</div>}
        </div>
    );
}
