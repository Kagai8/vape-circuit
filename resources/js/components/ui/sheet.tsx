import { cn } from '@/lib/utils';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { cva, type VariantProps } from 'class-variance-authority';
import { X } from 'lucide-react';
import type { ComponentProps } from 'react';

export const Sheet = DialogPrimitive.Root;
export const SheetTrigger = DialogPrimitive.Trigger;
export const SheetClose = DialogPrimitive.Close;

const sheetVariants = cva(
    'fixed z-50 flex flex-col gap-5 overflow-y-auto border-line bg-surface p-5 text-ink shadow-pop focus-visible:outline-none sm:p-6',
    {
        variants: {
            side: {
                right: 'inset-y-0 right-0 h-full w-[min(26rem,92vw)] border-l data-[state=open]:animate-slide-in-right',
                left: 'inset-y-0 left-0 h-full w-[min(24rem,88vw)] border-r data-[state=open]:animate-slide-in-left',
                bottom: 'inset-x-0 bottom-0 max-h-[86dvh] rounded-t-3xl border-t data-[state=open]:animate-slide-in-up',
            },
        },
        defaultVariants: {
            side: 'right',
        },
    },
);

export function SheetContent({
    className,
    children,
    side = 'right',
    showCloseButton = true,
    ...props
}: ComponentProps<typeof DialogPrimitive.Content> &
    VariantProps<typeof sheetVariants> & { showCloseButton?: boolean }) {
    return (
        <DialogPrimitive.Portal>
            <DialogPrimitive.Overlay
                data-slot="sheet-overlay"
                className="fixed inset-0 z-50 bg-navy-950/45 backdrop-blur-[3px] data-[state=open]:animate-fade-in"
            />
            <DialogPrimitive.Content
                data-slot="sheet-content"
                className={cn(sheetVariants({ side }), className)}
                {...props}
            >
                {children}
                {showCloseButton && (
                    <DialogPrimitive.Close className="absolute top-4 right-4 inline-flex size-9 items-center justify-center rounded-full text-muted transition-colors hover:bg-surface-muted hover:text-ink focus-visible:ring-2 focus-visible:ring-electric-500/40 focus-visible:ring-offset-2 focus-visible:ring-offset-surface focus-visible:outline-none">
                        <X aria-hidden="true" className="size-4.5" />
                        <span className="sr-only">Close</span>
                    </DialogPrimitive.Close>
                )}
            </DialogPrimitive.Content>
        </DialogPrimitive.Portal>
    );
}

export function SheetHeader({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div
            data-slot="sheet-header"
            className={cn('grid gap-1.5 pr-10', className)}
            {...props}
        />
    );
}

export function SheetFooter({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div
            data-slot="sheet-footer"
            className={cn('mt-auto flex flex-col gap-2 sm:flex-row sm:justify-end', className)}
            {...props}
        />
    );
}

export function SheetTitle({
    className,
    ...props
}: ComponentProps<typeof DialogPrimitive.Title>) {
    return (
        <DialogPrimitive.Title
            data-slot="sheet-title"
            className={cn('font-display text-xl font-semibold tracking-tight', className)}
            {...props}
        />
    );
}

export function SheetDescription({
    className,
    ...props
}: ComponentProps<typeof DialogPrimitive.Description>) {
    return (
        <DialogPrimitive.Description
            data-slot="sheet-description"
            className={cn('text-sm leading-relaxed text-muted', className)}
            {...props}
        />
    );
}
