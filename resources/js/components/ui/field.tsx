import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import type { ReactNode } from 'react';

interface FieldProps {
    label?: ReactNode;
    htmlFor?: string;
    hint?: ReactNode;
    error?: string | null;
    required?: boolean;
    optional?: boolean;
    className?: string;
    children: ReactNode;
}

export function Field({
    label,
    htmlFor,
    hint,
    error,
    required,
    optional,
    className,
    children,
}: FieldProps) {
    const hintId = htmlFor ? `${htmlFor}-hint` : undefined;
    const errorId = htmlFor ? `${htmlFor}-error` : undefined;

    return (
        <div
            data-slot="field"
            className={cn('grid content-start gap-2', className)}
        >
            {(label || optional) && (
                <div className="flex min-h-4 items-center justify-between gap-2">
                    {label ? (
                        <Label htmlFor={htmlFor}>
                            {label}
                            {required && (
                                <span
                                    className="ml-0.5 text-electric-600"
                                    aria-hidden="true"
                                >
                                    *
                                </span>
                            )}
                        </Label>
                    ) : (
                        <span />
                    )}
                    {optional && (
                        <span className="shrink-0 text-xs leading-none font-medium text-muted">
                            Optional
                        </span>
                    )}
                </div>
            )}
            {children}
            {error ? (
                <p
                    id={errorId}
                    role="alert"
                    className="text-[13px] leading-snug font-medium text-danger-600"
                >
                    {error}
                </p>
            ) : hint ? (
                <p
                    id={hintId}
                    className="text-[13px] leading-snug text-muted"
                >
                    {hint}
                </p>
            ) : null}
        </div>
    );
}

export function describedBy(
    id: string,
    error?: string | null,
    hint?: ReactNode,
): string | undefined {
    if (error) {
        return `${id}-error`;
    }

    if (hint) {
        return `${id}-hint`;
    }

    return undefined;
}
