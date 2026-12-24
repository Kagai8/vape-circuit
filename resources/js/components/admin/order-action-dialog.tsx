import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { router } from '@inertiajs/react';
import { AlertTriangle, Banknote, MapPin, Truck } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { toast } from 'sonner';

export interface AdminOrderActionRow {
    order_number: string;
    url: string;
    customer_name: string;
    customer_email: string;
    customer_phone: string;
    is_guest: boolean;
    status: string;
    status_label: string;
    delivery_method: string;
    is_pickup: boolean;
    payment_method_label: string;
    total: number;
    total_label: string;
    delivery_fee_label: string;
    items_count: number;
    placed_at_label: string | null;
    delivery: {
        pickup: string;
        destination: string;
        fee_label: string;
        eta_label: string | null;
        provider_label: string | null;
        notes: string | null;
    };
    payment: {
        status: string;
        status_label: string;
        reference: string;
        method: string | null;
        provider_label: string;
    } | null;
    actions: {
        status_url: string;
        cancel_url: string;
        refund_url: string;
        targets: Array<{ value: string; label: string }>;
        can_cancel: boolean;
        restock_choice_required: boolean;
        can_refund: boolean;
        refundable_amount: number;
        refundable_amount_label: string;
        has_captured_payment: boolean;
    };
}

export type OrderActionType = 'status' | 'cancel' | 'refund';

interface OrderActionDialogProps {
    open: boolean;
    order: AdminOrderActionRow | null;
    action: OrderActionType;
    target?: string;
    onOpenChange: (open: boolean) => void;
}

const targetCopy: Record<
    string,
    { title: string; confirm: string; description: string }
> = {
    processing: {
        title: 'Start preparing this order',
        description: 'The customer will be told their order is being packed.',
        confirm: 'Mark as preparing',
    },
    dispatched: {
        title: 'Dispatch this order',
        description:
            'Confirm the pickup point, destination and price before sending it out.',
        confirm: 'Confirm dispatch',
    },
    delivered: {
        title: 'Mark as delivered',
        description:
            'Confirm this order reached the customer or was collected.',
        confirm: 'Confirm delivery',
    },
    paid: {
        title: 'Mark payment as received',
        description:
            'Use this after confirming the money arrived outside the online flow.',
        confirm: 'Mark as paid',
    },
};

export function OrderActionDialog({
    open,
    order,
    action,
    target,
    onOpenChange,
}: OrderActionDialogProps) {
    const [note, setNote] = useState('');
    const [courierName, setCourierName] = useState('');
    const [courierType, setCourierType] = useState('');
    const [courierCost, setCourierCost] = useState('');
    const [trackingReference, setTrackingReference] = useState('');
    const [deliveredTo, setDeliveredTo] = useState('');
    const [restock, setRestock] = useState(true);
    const [amount, setAmount] = useState('');
    const [reference, setReference] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    useEffect(() => {
        if (!open || !order) {
            return;
        }

        setNote('');
        setCourierName('');
        setCourierType('');
        setCourierCost('');
        setTrackingReference('');
        setDeliveredTo('');
        setRestock(true);
        setAmount(String(order.actions.refundable_amount || ''));
        setReference('');
        setProcessing(false);
        setErrors({});
    }, [open, order, action, target]);

    if (!order) {
        return null;
    }

    const isPickup = order.is_pickup;
    const targetLabel =
        order.actions.targets.find((item) => item.value === target)?.label ??
        target ??
        '';
    const copy = targetCopy[target ?? ''] ?? {
        title: action === 'cancel' ? 'Cancel this order' : 'Issue a refund',
        description: '',
        confirm: targetLabel || 'Confirm',
    };

    const close = () => {
        if (!processing) {
            onOpenChange(false);
        }
    };

    const showError = (all: Record<string, string>) => {
        setErrors(all);
        const first = Object.values(all)[0];
        if (first) {
            toast.error(first);
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        setProcessing(true);

        if (action === 'status') {
            router.patch(
                order.actions.status_url,
                {
                    status: target,
                    note: note.trim() || null,
                    courier_name: courierName.trim() || null,
                    courier_type: courierType || null,
                    courier_cost:
                        courierCost.trim() !== '' ? Number(courierCost) : null,
                    tracking_reference: trackingReference.trim() || null,
                    delivered_to: deliveredTo.trim() || null,
                },
                {
                    preserveScroll: true,
                    onSuccess: () => onOpenChange(false),
                    onError: showError,
                    onFinish: () => setProcessing(false),
                },
            );

            return;
        }

        if (action === 'cancel') {
            router.post(
                order.actions.cancel_url,
                {
                    note: note.trim() || null,
                    restock: order.actions.restock_choice_required
                        ? restock
                        : true,
                },
                {
                    preserveScroll: true,
                    onSuccess: () => onOpenChange(false),
                    onError: showError,
                    onFinish: () => setProcessing(false),
                },
            );

            return;
        }

        router.post(
            order.actions.refund_url,
            {
                amount: Number(amount),
                reference: reference.trim(),
                note: note.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
                onError: showError,
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && close()}>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <p className="font-mono text-[11px] tracking-wider text-muted uppercase">
                        {order.order_number}
                    </p>
                    <DialogTitle>
                        {action === 'status'
                            ? copy.title
                            : action === 'cancel'
                              ? 'Cancel this order?'
                              : 'Record a refund'}
                    </DialogTitle>
                    <DialogDescription>
                        {action === 'status'
                            ? copy.description
                            : action === 'cancel'
                              ? 'Cancelling stops fulfilment and tells the customer. You can cancel without a refund if money still needs to be returned.'
                              : 'Record the refund once you have sent the money back. It updates the payment status and audit trail.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid grid-cols-1 gap-4">
                    <div className="grid grid-cols-1 gap-3 rounded-xl border border-line bg-surface-subtle p-3.5 text-sm">
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <p className="font-semibold text-ink">
                                    {order.customer_name}
                                </p>
                                <p className="truncate text-xs text-muted">
                                    {order.customer_phone} ·{' '}
                                    {order.customer_email}
                                </p>
                            </div>
                            <span className="shrink-0 rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-ink">
                                {order.total_label}
                            </span>
                        </div>
                        <div className="grid grid-cols-1 gap-3 border-t border-line pt-3 sm:grid-cols-2">
                            <div className="flex items-start gap-2">
                                <MapPin
                                    aria-hidden="true"
                                    className="mt-0.5 size-4 shrink-0 text-electric-600"
                                />
                                <div className="min-w-0">
                                    <p className="text-[11px] font-semibold tracking-wide text-muted uppercase">
                                        {isPickup ? 'Collect from' : 'Pickup'}
                                    </p>
                                    <p className="text-[13px] text-ink">
                                        {order.delivery.pickup || '—'}
                                    </p>
                                </div>
                            </div>
                            <div className="flex items-start gap-2">
                                <Truck
                                    aria-hidden="true"
                                    className="mt-0.5 size-4 shrink-0 text-electric-600"
                                />
                                <div className="min-w-0">
                                    <p className="text-[11px] font-semibold tracking-wide text-muted uppercase">
                                        {isPickup
                                            ? 'Customer collects'
                                            : 'Deliver to'}
                                    </p>
                                    <p className="text-[13px] text-ink">
                                        {isPickup
                                            ? 'Store pickup'
                                            : order.delivery.destination || '—'}
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line pt-3 text-xs text-muted">
                            <span className="inline-flex items-center gap-1.5">
                                <Banknote
                                    aria-hidden="true"
                                    className="size-3.5"
                                />
                                {isPickup
                                    ? 'No delivery fee'
                                    : `Delivery ${order.delivery.fee_label}`}
                            </span>
                            <span>Payment: {order.payment_method_label}</span>
                            {order.delivery.eta_label && (
                                <span>ETA {order.delivery.eta_label}</span>
                            )}
                            {order.delivery.provider_label && (
                                <span>{order.delivery.provider_label}</span>
                            )}
                        </div>
                        {order.delivery.notes && (
                            <p className="border-t border-line pt-2 text-xs text-muted">
                                Note: {order.delivery.notes}
                            </p>
                        )}
                    </div>

                    {action === 'status' && target === 'dispatched' && (
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <Field
                                label="Courier type (optional)"
                                htmlFor="modal-courier-type"
                                error={errors.courier_type}
                            >
                                <select
                                    id="modal-courier-type"
                                    value={courierType}
                                    onChange={(event) =>
                                        setCourierType(event.target.value)
                                    }
                                    className="h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none"
                                >
                                    <option value="">
                                        Select courier type…
                                    </option>
                                    <option value="own_driver">
                                        Own driver
                                    </option>
                                    <option value="external">
                                        External courier
                                    </option>
                                </select>
                            </Field>
                            <Field
                                label="Courier cost (KSh, optional)"
                                htmlFor="modal-courier-cost"
                                error={errors.courier_cost}
                                hint="Internal only — customers never see this cost."
                            >
                                <Input
                                    id="modal-courier-cost"
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    inputMode="decimal"
                                    value={courierCost}
                                    onChange={(event) =>
                                        setCourierCost(event.target.value)
                                    }
                                    placeholder="e.g. 250"
                                />
                            </Field>
                            <Field
                                label="Courier / rider (optional)"
                                htmlFor="modal-courier"
                                error={errors.courier_name}
                            >
                                <Input
                                    id="modal-courier"
                                    value={courierName}
                                    onChange={(event) =>
                                        setCourierName(event.target.value)
                                    }
                                    placeholder={
                                        courierType === 'own_driver'
                                            ? 'Own rider name'
                                            : 'e.g. Bolt, Uber, Wells Fargo'
                                    }
                                />
                            </Field>
                            <Field
                                label="Tracking reference (optional)"
                                htmlFor="modal-tracking"
                                error={errors.tracking_reference}
                            >
                                <Input
                                    id="modal-tracking"
                                    value={trackingReference}
                                    onChange={(event) =>
                                        setTrackingReference(event.target.value)
                                    }
                                    placeholder="Rider or parcel ref"
                                />
                            </Field>
                        </div>
                    )}

                    {action === 'status' && target === 'delivered' && (
                        <Field
                            label="Received by (optional)"
                            htmlFor="modal-delivered-to"
                        >
                            <Input
                                id="modal-delivered-to"
                                value={deliveredTo}
                                onChange={(event) =>
                                    setDeliveredTo(event.target.value)
                                }
                                placeholder="Customer name or store team"
                            />
                        </Field>
                    )}

                    {action === 'cancel' &&
                        order.actions.restock_choice_required && (
                            <label className="flex items-start gap-2.5 rounded-xl border border-line bg-surface-subtle p-3 text-sm">
                                <Checkbox
                                    checked={restock}
                                    onCheckedChange={(checked) =>
                                        setRestock(checked === true)
                                    }
                                />
                                <span>
                                    <strong className="block font-semibold text-ink">
                                        Return items to stock
                                    </strong>
                                    <span className="text-xs text-muted">
                                        Uncheck if the items are damaged or no
                                        longer sellable.
                                    </span>
                                </span>
                            </label>
                        )}

                    {action === 'refund' && (
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <Field
                                label="Refund amount (KSh)"
                                htmlFor="modal-refund-amount"
                                error={errors.amount}
                                hint={`Refundable up to ${order.actions.refundable_amount_label}`}
                            >
                                <Input
                                    id="modal-refund-amount"
                                    type="number"
                                    min={1}
                                    max={order.actions.refundable_amount}
                                    value={amount}
                                    onChange={(event) =>
                                        setAmount(event.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Refund reference"
                                htmlFor="modal-refund-reference"
                                error={errors.reference}
                            >
                                <Input
                                    id="modal-refund-reference"
                                    value={reference}
                                    onChange={(event) =>
                                        setReference(event.target.value)
                                    }
                                    placeholder="M-Pesa / Paystack refund ID"
                                />
                            </Field>
                        </div>
                    )}

                    {action === 'cancel' &&
                        order.actions.has_captured_payment && (
                            <p className="border-warning-200 flex items-start gap-2 rounded-xl border bg-warning-50 p-3 text-xs text-warning-700">
                                <AlertTriangle
                                    aria-hidden="true"
                                    className="mt-0.5 size-4 shrink-0"
                                />
                                This order has captured payment. After
                                cancelling, use Refund to record the money sent
                                back.
                            </p>
                        )}

                    {action !== 'refund' && (
                        <Field
                            label={
                                action === 'cancel'
                                    ? 'Reason (optional)'
                                    : 'Note (optional)'
                            }
                            htmlFor="modal-note"
                            error={errors.note}
                        >
                            <Textarea
                                id="modal-note"
                                rows={2}
                                value={note}
                                onChange={(event) =>
                                    setNote(event.target.value)
                                }
                                placeholder={
                                    action === 'cancel'
                                        ? 'Why is this order being cancelled?'
                                        : 'Anything the team or customer should know?'
                                }
                            />
                        </Field>
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={close}
                            disabled={processing}
                        >
                            Keep as is
                        </Button>
                        <Button
                            type="submit"
                            variant={action === 'cancel' ? 'danger' : 'primary'}
                            disabled={processing}
                        >
                            {processing
                                ? 'Saving…'
                                : action === 'status'
                                  ? copy.confirm
                                  : action === 'cancel'
                                    ? 'Cancel order'
                                    : 'Record refund'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
