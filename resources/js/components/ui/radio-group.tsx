import { cn } from '@/lib/utils';
import * as RadioGroupPrimitive from '@radix-ui/react-radio-group';
import { Circle } from 'lucide-react';
import type { ComponentProps } from 'react';

export function RadioGroup({
    className,
    ...props
}: ComponentProps<typeof RadioGroupPrimitive.Root>) {
    return (
        <RadioGroupPrimitive.Root
            data-slot="radio-group"
            className={cn('grid gap-2.5', className)}
            {...props}
        />
    );
}

export function RadioGroupItem({
    className,
    ...props
}: ComponentProps<typeof RadioGroupPrimitive.Item>) {
    return (
        <RadioGroupPrimitive.Item
            data-slot="radio-group-item"
            className={cn(
                'size-5 shrink-0 rounded-full border border-line-strong bg-surface text-electric-500 transition-[border-color,box-shadow,background-color] duration-150',
                'hover:border-electric-500/70',
                'focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/18 focus-visible:outline-none',
                'data-[state=checked]:border-electric-500',
                'disabled:cursor-not-allowed disabled:opacity-50',
                'aria-invalid:border-danger-500 aria-invalid:ring-danger-500/15',
                className,
            )}
            {...props}
        >
            <RadioGroupPrimitive.Indicator className="flex items-center justify-center">
                <Circle className="size-2.5 fill-current text-current" />
            </RadioGroupPrimitive.Indicator>
        </RadioGroupPrimitive.Item>
    );
}
