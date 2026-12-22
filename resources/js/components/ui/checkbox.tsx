import { cn } from '@/lib/utils';
import * as CheckboxPrimitive from '@radix-ui/react-checkbox';
import { Check } from 'lucide-react';
import type { ComponentProps } from 'react';

export function Checkbox({
    className,
    ...props
}: ComponentProps<typeof CheckboxPrimitive.Root>) {
    return (
        <CheckboxPrimitive.Root
            data-slot="checkbox"
            className={cn(
                'peer size-5 shrink-0 rounded-md border border-line-strong bg-surface text-white transition-[background-color,border-color,box-shadow] duration-150',
                'hover:border-electric-500/70',
                'focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/18 focus-visible:outline-none',
                'data-[state=checked]:border-electric-500 data-[state=checked]:bg-electric-500',
                'disabled:cursor-not-allowed disabled:opacity-50',
                'aria-invalid:border-danger-500 aria-invalid:ring-danger-500/15',
                className,
            )}
            {...props}
        >
            <CheckboxPrimitive.Indicator className="flex items-center justify-center text-current">
                <Check className="size-3.5" strokeWidth={3} />
            </CheckboxPrimitive.Indicator>
        </CheckboxPrimitive.Root>
    );
}
