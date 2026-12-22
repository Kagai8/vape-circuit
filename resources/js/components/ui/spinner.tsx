import { cn } from '@/lib/utils';
import { LoaderCircle } from 'lucide-react';
import type { ComponentProps } from 'react';

export function Spinner({
    className,
    ...props
}: Omit<ComponentProps<typeof LoaderCircle>, 'children'>) {
    return (
        <LoaderCircle
            aria-hidden="true"
            className={cn('size-4 animate-spin', className)}
            {...props}
        />
    );
}
