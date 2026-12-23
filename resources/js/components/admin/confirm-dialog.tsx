import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { AlertTriangle } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface ConfirmOptions {
    title: string;
    description?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    tone?: 'danger' | 'default';
}

interface PendingConfirm extends ConfirmOptions {
    resolve: (confirmed: boolean) => void;
}

type Listener = (pending: PendingConfirm) => void;

let listener: Listener | null = null;

export function confirmAction(options: ConfirmOptions): Promise<boolean> {
    return new Promise((resolve) => {
        if (!listener) {
            resolve(false);

            return;
        }

        listener({ ...options, resolve });
    });
}

export function ConfirmDialogHost() {
    const [pending, setPending] = useState<PendingConfirm | null>(null);

    useEffect(() => {
        listener = (next) => setPending(next);

        return () => {
            listener = null;
        };
    }, []);

    const settle = (confirmed: boolean) => {
        pending?.resolve(confirmed);
        setPending(null);
    };

    const tone = pending?.tone ?? 'danger';

    return (
        <Dialog open={pending !== null} onOpenChange={(open) => !open && settle(false)}>
            <DialogContent className="max-w-md">
                {pending && (
                    <>
                        <div className="flex items-start gap-3.5">
                            {tone === 'danger' && (
                                <span className="mt-0.5 inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-danger-50 text-danger-600">
                                    <AlertTriangle
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                </span>
                            )}
                            <div className="grid grid-cols-1 gap-1.5">
                                <DialogHeader>
                                    <DialogTitle>{pending.title}</DialogTitle>
                                    {pending.description && (
                                        <DialogDescription>
                                            {pending.description}
                                        </DialogDescription>
                                    )}
                                </DialogHeader>
                            </div>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => settle(false)}
                            >
                                {pending.cancelLabel ?? 'Cancel'}
                            </Button>
                            <Button
                                type="button"
                                variant={tone === 'danger' ? 'danger' : 'primary'}
                                onClick={() => settle(true)}
                            >
                                {pending.confirmLabel ?? 'Confirm'}
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
