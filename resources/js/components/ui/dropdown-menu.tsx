import { cn } from '@/lib/utils';
import * as DropdownMenuPrimitive from '@radix-ui/react-dropdown-menu';
import type { ComponentProps } from 'react';

export const DropdownMenu = DropdownMenuPrimitive.Root;
export const DropdownMenuTrigger = DropdownMenuPrimitive.Trigger;
export const DropdownMenuGroup = DropdownMenuPrimitive.Group;
export const DropdownMenuPortal = DropdownMenuPrimitive.Portal;

export function DropdownMenuContent({
    className,
    sideOffset = 8,
    align = 'end',
    ...props
}: ComponentProps<typeof DropdownMenuPrimitive.Content>) {
    return (
        <DropdownMenuPrimitive.Portal>
            <DropdownMenuPrimitive.Content
                data-slot="dropdown-menu-content"
                sideOffset={sideOffset}
                align={align}
                className={cn(
                    'z-50 min-w-52 origin-(--radix-dropdown-menu-content-transform-origin) overflow-hidden rounded-xl border border-line bg-surface p-1.5 text-ink shadow-pop data-[state=open]:animate-menu-in',
                    className,
                )}
                {...props}
            />
        </DropdownMenuPrimitive.Portal>
    );
}

export function DropdownMenuItem({
    className,
    inset,
    ...props
}: ComponentProps<typeof DropdownMenuPrimitive.Item> & { inset?: boolean }) {
    return (
        <DropdownMenuPrimitive.Item
            data-slot="dropdown-menu-item"
            className={cn(
                'relative flex cursor-pointer items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-ink-soft outline-none select-none transition-colors',
                'focus:bg-surface-muted focus:text-ink data-[highlighted]:bg-surface-muted data-[highlighted]:text-ink',
                'data-[disabled]:pointer-events-none data-[disabled]:opacity-50',
                '[&_svg]:size-4 [&_svg]:shrink-0 [&_svg]:text-muted',
                inset && 'pl-9',
                className,
            )}
            {...props}
        />
    );
}

export function DropdownMenuLabel({
    className,
    ...props
}: ComponentProps<typeof DropdownMenuPrimitive.Label>) {
    return (
        <DropdownMenuPrimitive.Label
            data-slot="dropdown-menu-label"
            className={cn('px-3 py-1.5 text-xs font-semibold text-muted', className)}
            {...props}
        />
    );
}

export function DropdownMenuSeparator({
    className,
    ...props
}: ComponentProps<typeof DropdownMenuPrimitive.Separator>) {
    return (
        <DropdownMenuPrimitive.Separator
            data-slot="dropdown-menu-separator"
            className={cn('-mx-1 my-1.5 h-px bg-line', className)}
            {...props}
        />
    );
}

export function DropdownMenuShortcut({
    className,
    ...props
}: ComponentProps<'span'>) {
    return (
        <span
            data-slot="dropdown-menu-shortcut"
            className={cn('ml-auto font-mono text-[11px] tracking-widest text-muted', className)}
            {...props}
        />
    );
}
