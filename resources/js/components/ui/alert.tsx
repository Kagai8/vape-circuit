import { cn } from '@/lib/utils';
import { cva, type VariantProps } from 'class-variance-authority';
import {
    CircleAlert,
    CircleCheck,
    Info,
    TriangleAlert,
    type LucideIcon,
} from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';

const alertVariants = cva(
    'relative flex gap-3 rounded-xl border px-4 py-3.5 text-sm leading-relaxed',
    {
        variants: {
            variant: {
                info: 'border-electric-100 bg-electric-50/70 text-navy-800',
                success: 'border-success-100 bg-success-50 text-success-700',
                warning: 'border-warning-100 bg-warning-50 text-warning-700',
                danger: 'border-danger-100 bg-danger-50 text-danger-700',
            },
        },
        defaultVariants: {
            variant: 'info',
        },
    },
);

const defaultIcons: Record<
    NonNullable<VariantProps<typeof alertVariants>['variant']>,
    LucideIcon
> = {
    info: Info,
    success: CircleCheck,
    warning: TriangleAlert,
    danger: CircleAlert,
};

const iconTone: Record<
    NonNullable<VariantProps<typeof alertVariants>['variant']>,
    string
> = {
    info: 'text-electric-600',
    success: 'text-success-600',
    warning: 'text-warning-600',
    danger: 'text-danger-600',
};

export interface AlertProps
    extends Omit<ComponentProps<'div'>, 'title'>,
        VariantProps<typeof alertVariants> {
    title?: ReactNode;
    icon?: LucideIcon | null;
}

export function Alert({
    className,
    variant = 'info',
    title,
    icon,
    children,
    ...props
}: AlertProps) {
    const resolvedVariant = variant ?? 'info';
    const Icon = icon === undefined ? defaultIcons[resolvedVariant] : icon;

    return (
        <div
            role={resolvedVariant === 'danger' ? 'alert' : 'status'}
            data-slot="alert"
            className={cn(alertVariants({ variant }), className)}
            {...props}
        >
            {Icon && (
                <Icon
                    aria-hidden="true"
                    className={cn(
                        'mt-0.5 size-4.5 shrink-0',
                        iconTone[resolvedVariant],
                    )}
                />
            )}
            <div className="min-w-0 flex-1">
                {title && (
                    <p className="font-semibold text-current">{title}</p>
                )}
                {children && (
                    <div className={cn(title && 'mt-0.5', 'opacity-90')}>
                        {children}
                    </div>
                )}
            </div>
        </div>
    );
}
