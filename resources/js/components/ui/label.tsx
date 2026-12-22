import { cn } from '@/lib/utils';
import * as LabelPrimitive from '@radix-ui/react-label';
import type { ComponentProps } from 'react';

export function Label({
    className,
    ...props
}: ComponentProps<typeof LabelPrimitive.Root>) {
    return (
        <LabelPrimitive.Root
            data-slot="label"
            className={cn(
                'text-[13px] leading-none font-semibold text-ink-soft select-none',
                'peer-disabled:cursor-not-allowed peer-disabled:opacity-60',
                className,
            )}
            {...props}
        />
    );
}
