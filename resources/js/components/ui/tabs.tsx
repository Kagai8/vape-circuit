import { cn } from '@/lib/utils';
import * as TabsPrimitive from '@radix-ui/react-tabs';
import type { ComponentProps } from 'react';

export const Tabs = TabsPrimitive.Root;

export function TabsList({
    className,
    ...props
}: ComponentProps<typeof TabsPrimitive.List>) {
    return (
        <TabsPrimitive.List
            data-slot="tabs-list"
            className={cn(
                'inline-flex w-fit max-w-full items-center gap-1 overflow-x-auto rounded-full bg-surface-muted p-1 text-muted',
                className,
            )}
            {...props}
        />
    );
}

export function TabsTrigger({
    className,
    ...props
}: ComponentProps<typeof TabsPrimitive.Trigger>) {
    return (
        <TabsPrimitive.Trigger
            data-slot="tabs-trigger"
            className={cn(
                'inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-full px-4 text-sm font-semibold whitespace-nowrap text-muted transition-[background-color,color,box-shadow] duration-200',
                'hover:text-ink',
                'focus-visible:ring-2 focus-visible:ring-electric-500/40 focus-visible:outline-none',
                'data-[state=active]:bg-surface data-[state=active]:text-ink data-[state=active]:shadow-sm',
                'disabled:pointer-events-none disabled:opacity-50',
                '[&_svg]:size-4 [&_svg]:shrink-0',
                className,
            )}
            {...props}
        />
    );
}

export function TabsContent({
    className,
    ...props
}: ComponentProps<typeof TabsPrimitive.Content>) {
    return (
        <TabsPrimitive.Content
            data-slot="tabs-content"
            className={cn('mt-4 focus-visible:outline-none', className)}
            {...props}
        />
    );
}
