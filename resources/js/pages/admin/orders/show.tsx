import { Alert } from '@/components/ui/alert';
import { Badge, type BadgeProps } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin-layout';
import { Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Ban,
    CircleDollarSign,
    Clock3,
    History,
    MapPin,
    MessageSquareText,
    ReceiptText,
    RotateCcw,
    Truck,
    UserRound,
    Webhook,
} from 'lucide-react';
import { useEffect, type FormEvent, type ReactNode } from 'react';

interface AdminOrderItem {
    id: number;
    product_name: string;
    variant_name: string | null;
    sku: string;
    quantity: number;
    unit_price_label: string;
    line_total_label: string;
}

interface AdminOrderPaymentSummary {
    status: string;
    status_label: string;
    reference: string;
    method: string | null;
    provider_label: string;
    amount_label: string;
    refunded_amount_label: string | null;
    refundable_amount: number;
    refundable_amount_label: string;
    gateway_response: string | null;
}

interface AdminOrderPayment {
    id: number;
    provider_label: string;
    reference: string;
    amount_label: string;
    refunded_amount_label: string | null;
    status: string;
    status_label: string;
    method: string | null;
    channel: string | null;
    provider_transaction_id: string | null;
    gateway_response: string | null;
    failure_reason: string | null;
    review_reason: string | null;
    paid_at_label: string | null;
    created_at_label: string | null;
    refunded_at_label: string | null;
    refund_reference: string | null;
    refund_note: string | null;
    refunded_by_name: string | null;
}

interface AdminOrderWebhook {
    id: number;
    provider_label: string;
    event_id: string;
    event_type: string;
    reference: string | null;
    status: string;
    note: string | null;
    received_at_label: string | null;
    processed_at_label: string | null;
}

interface AdminOrderNote {
    id: number;
    body: string;
    user_name: string | null;
    created_at_label: string | null;
}

interface AdminOrderHistoryEntry {
    id: number;
    from_label: string | null;
    to_label: string;
    reason: string | null;
    reason_label: string | null;
    note: string | null;
    source: string;
    user_name: string | null;
    created_at_label: string | null;
}

interface AdminOrderAddress {
    name?: string;
    phone?: string;
    line1?: string;
    line2?: string | null;
    area?: string | null;
    city?: string;
    postal_code?: string | null;
    formatted?: string;
}

interface AdminOrderPickup {
    name?: string;
    phone?: string;
    address?: string;
    city?: string;
}

interface AdminOrderDetail {
    order_number: string;
    status: string;
    status_label: string;
    customer: {
        name: string;
        email: string;
        phone: string;
        is_guest: boolean;
    };
    address: AdminOrderAddress | null;
    notes: string | null;
    placed_at_label: string | null;
    paid_at_label: string | null;
    dispatched_at_label: string | null;
    delivered_at_label: string | null;
    stock_reserved_until: string | null;
    stock_reserved_until_label: string | null;
    stock_released_label: string | null;
    stock_confirmed_label: string | null;
    cancelled_at_label: string | null;
    refunded_at_label: string | null;
    fulfilment: {
        courier_name: string | null;
        tracking_reference: string | null;
        delivered_to: string | null;
    };
    items: AdminOrderItem[];
    subtotal_label: string;
    delivery_fee_label: string;
    total_label: string;
    delivery: {
        provider_label: string | null;
        eta_label: string | null;
        quote_id: string | null;
        fee_label: string;
        expires_at_label: string | null;
        pickup: AdminOrderPickup | null;
    };
    payment: AdminOrderPaymentSummary | null;
    payments: AdminOrderPayment[];
    webhooks: AdminOrderWebhook[];
    internal_notes: AdminOrderNote[];
    history: AdminOrderHistoryEntry[];
}

interface OrderShowProps {
    order: AdminOrderDetail;
    actions: {
        manual_targets: Array<{ value: string; label: string }>;
        can_cancel: boolean;
        restock_choice_required: boolean;
        has_captured_payment: boolean;
        can_refund: boolean;
        refundable_amount: number;
        refundable_amount_label: string;
    };
}

const orderBadge: Record<string, BadgeProps['variant']> = {
    pending_payment: 'brand',
    paid: 'success',
    processing: 'brand',
    dispatched: 'warning',
    delivered: 'success',
    payment_review: 'warning',
    expired: 'soft',
    cancelled: 'danger',
    refunded: 'navy',
};

const paymentBadge: Record<string, BadgeProps['variant']> = {
    pending: 'brand',
    successful: 'success',
    failed: 'danger',
    needs_review: 'warning',
    partially_refunded: 'warning',
    refunded: 'navy',
};

const webhookBadge: Record<string, BadgeProps['variant']> = {
    received: 'brand',
    processed: 'success',
    duplicate: 'soft',
    flagged: 'warning',
    ignored: 'soft',
    failed: 'danger',
};

const webhookLabel: Record<string, string> = {
    received: 'Received',
    processed: 'Processed',
    duplicate: 'Duplicate',
    flagged: 'Flagged',
    ignored: 'Ignored',
    failed: 'Failed',
};

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none';

function firstError(errors: Partial<Record<string, string>>): string | null {
    return Object.values(errors).find(Boolean) ?? null;
}

function MetaItem({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="font-mono text-[10px] font-semibold tracking-[0.14em] text-muted uppercase">
                {label}
            </dt>
            <dd className="mt-1 text-[13.5px] break-words text-ink">
                {children}
            </dd>
        </div>
    );
}

export default function OrderShow({ order, actions }: OrderShowProps) {
    const manualTargets = actions.manual_targets;

    const statusForm = useForm({
        status: manualTargets[0]?.value ?? '',
        note: '',
        courier_name: '',
        tracking_reference: '',
        delivered_to: '',
        restock: true,
    });
    const cancelForm = useForm({ note: '', restock: true });
    const noteForm = useForm({ body: '' });
    const refundForm = useForm({
        amount:
            actions.refundable_amount > 0
                ? String(actions.refundable_amount)
                : '',
        reference: '',
        note: '',
    });

    const targetSignature = manualTargets
        .map((target) => target.value)
        .join(',');

    useEffect(() => {
        if (manualTargets.length === 0) {
            return;
        }

        if (
            !manualTargets.some(
                (target) => target.value === statusForm.data.status,
            )
        ) {
            statusForm.setData('status', manualTargets[0].value);
        }
        // Only resync when the allowed targets change after a server round-trip.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [targetSignature]);

    useEffect(() => {
        if (actions.refundable_amount > 0) {
            refundForm.setData('amount', String(actions.refundable_amount));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [actions.refundable_amount]);

    const submitStatus = (event: FormEvent) => {
        event.preventDefault();
        statusForm.patch(`/admin/orders/${order.order_number}/status`, {
            preserveScroll: true,
            onSuccess: () =>
                statusForm.reset(
                    'note',
                    'courier_name',
                    'tracking_reference',
                    'delivered_to',
                ),
        });
    };

    const submitCancel = (event: FormEvent) => {
        event.preventDefault();
        cancelForm.post(`/admin/orders/${order.order_number}/cancel`, {
            preserveScroll: true,
            onSuccess: () => cancelForm.reset(),
        });
    };

    const submitNote = (event: FormEvent) => {
        event.preventDefault();
        noteForm.post(`/admin/orders/${order.order_number}/notes`, {
            preserveScroll: true,
            onSuccess: () => noteForm.reset('body'),
        });
    };

    const submitRefund = (event: FormEvent) => {
        event.preventDefault();
        refundForm.post(`/admin/orders/${order.order_number}/refund`, {
            preserveScroll: true,
            onSuccess: () => refundForm.reset('reference', 'note'),
        });
    };

    const statusError = firstError(statusForm.errors);
    const cancelError = firstError(cancelForm.errors);
    const noteError = firstError(noteForm.errors);
    const refundError = firstError(refundForm.errors);

    const address = order.address ?? {};
    const pickup = order.delivery.pickup;
    const addressLines = [
        address.line1,
        address.line2,
        address.area,
        address.city,
        address.postal_code,
    ].filter((line): line is string => Boolean(line && line.trim() !== ''));
    const selectedTarget = statusForm.data.status;

    const timeline: Array<{ label: string; value: string | null }> = [
        { label: 'Placed', value: order.placed_at_label },
        { label: 'Paid', value: order.paid_at_label },
        { label: 'Dispatched', value: order.dispatched_at_label },
        { label: 'Delivered', value: order.delivered_at_label },
        {
            label: 'Reserved until',
            value: order.stock_reserved_until_label,
        },
        { label: 'Stock confirmed', value: order.stock_confirmed_label },
        { label: 'Stock released', value: order.stock_released_label },
        { label: 'Cancelled', value: order.cancelled_at_label },
        { label: 'Refunded', value: order.refunded_at_label },
    ].filter((entry) => entry.value !== null);

    return (
        <>
            <AdminLayout
                title={`Order ${order.order_number}`}
                description={`Placed by ${order.customer.name} · ${order.customer.email} · ${order.customer.phone}`}
                active="orders"
            >
                <div className="grid gap-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Link
                            href="/admin/orders"
                            className="inline-flex items-center gap-1.5 text-sm font-semibold text-ink-soft transition-colors hover:text-electric-600"
                        >
                            <ArrowLeft aria-hidden="true" className="size-4" />
                            All orders
                        </Link>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge
                                variant={orderBadge[order.status] ?? 'soft'}
                                className="px-3 py-1 text-xs"
                            >
                                {order.status_label}
                            </Badge>
                            {order.placed_at_label && (
                                <span className="inline-flex items-center gap-1.5 font-mono text-[11.5px] text-muted">
                                    <Clock3
                                        aria-hidden="true"
                                        className="size-3.5"
                                    />
                                    {order.placed_at_label}
                                </span>
                            )}
                        </div>
                    </div>

                    <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_21rem]">
                        <div className="grid min-w-0 gap-5">
                            <Card className="overflow-hidden">
                                <CardHeader className="border-b border-line">
                                    <div className="flex items-center gap-2.5">
                                        <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                            <ReceiptText
                                                aria-hidden="true"
                                                className="size-4.5"
                                            />
                                        </span>
                                        <div>
                                            <CardTitle className="text-base">
                                                Items & totals
                                            </CardTitle>
                                            <CardDescription>
                                                {order.items.length}{' '}
                                                {order.items.length === 1
                                                    ? 'line'
                                                    : 'lines'}{' '}
                                                on this order
                                            </CardDescription>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent className="grid gap-1 px-0 pb-0 sm:px-0">
                                    <ul className="divide-y divide-line">
                                        {order.items.map((item) => (
                                            <li
                                                key={item.id}
                                                className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1.5 px-5 py-3.5 sm:px-6"
                                            >
                                                <div className="min-w-0 flex-1 basis-52">
                                                    <p className="text-sm font-semibold text-ink">
                                                        {item.product_name}
                                                    </p>
                                                    <p className="mt-0.5 text-[12.5px] text-muted">
                                                        {item.variant_name ??
                                                            'Standard'}
                                                        <span className="mx-1.5 text-line-strong">
                                                            ·
                                                        </span>
                                                        <span className="font-mono text-[11.5px]">
                                                            {item.sku}
                                                        </span>
                                                    </p>
                                                    <p className="mt-1 font-mono text-[11.5px] text-muted">
                                                        Qty {item.quantity} ×{' '}
                                                        {item.unit_price_label}
                                                    </p>
                                                </div>
                                                <p className="text-sm font-semibold whitespace-nowrap text-ink">
                                                    {item.line_total_label}
                                                </p>
                                            </li>
                                        ))}
                                    </ul>

                                    <dl className="grid gap-2 border-t border-line bg-surface-subtle/60 px-5 py-4 text-sm sm:px-6">
                                        <div className="flex items-center justify-between gap-4">
                                            <dt className="text-muted">
                                                Subtotal
                                            </dt>
                                            <dd className="text-ink">
                                                {order.subtotal_label}
                                            </dd>
                                        </div>
                                        <div className="flex items-center justify-between gap-4">
                                            <dt className="text-muted">
                                                Delivery
                                                {order.delivery
                                                    .provider_label && (
                                                    <span className="ml-1.5 text-[12px]">
                                                        (
                                                        {
                                                            order.delivery
                                                                .provider_label
                                                        }
                                                        {order.delivery
                                                            .eta_label
                                                            ? ` · ${order.delivery.eta_label}`
                                                            : ''}
                                                        )
                                                    </span>
                                                )}
                                            </dt>
                                            <dd className="text-ink">
                                                {order.delivery_fee_label}
                                            </dd>
                                        </div>
                                        <div className="flex items-center justify-between gap-4 border-t border-line pt-2.5">
                                            <dt className="font-semibold text-ink">
                                                Total
                                            </dt>
                                            <dd className="font-display text-lg font-bold text-ink">
                                                {order.total_label}
                                            </dd>
                                        </div>
                                    </dl>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="flex items-center gap-2.5">
                                            <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                                <CircleDollarSign
                                                    aria-hidden="true"
                                                    className="size-4.5"
                                                />
                                            </span>
                                            <div>
                                                <CardTitle className="text-base">
                                                    Payments
                                                </CardTitle>
                                                <CardDescription>
                                                    Every payment attempt and
                                                    refund on this order.
                                                </CardDescription>
                                            </div>
                                        </div>
                                        {order.payment && (
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant={
                                                        paymentBadge[
                                                            order.payment.status
                                                        ] ?? 'soft'
                                                    }
                                                >
                                                    {order.payment.status_label}
                                                </Badge>
                                                <span className="font-mono text-[11.5px] text-muted">
                                                    {order.payment.reference}
                                                </span>
                                            </div>
                                        )}
                                    </div>
                                </CardHeader>
                                <CardContent className="grid gap-4">
                                    {order.payments.length === 0 ? (
                                        <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-5 text-center text-sm text-muted">
                                            No payment has been started for this
                                            order yet.
                                        </p>
                                    ) : (
                                        <ul className="grid gap-3">
                                            {order.payments.map((payment) => (
                                                <li
                                                    key={payment.id}
                                                    className="rounded-xl border border-line bg-surface px-4 py-3.5"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <Badge
                                                                variant={
                                                                    paymentBadge[
                                                                        payment
                                                                            .status
                                                                    ] ?? 'soft'
                                                                }
                                                            >
                                                                {
                                                                    payment.status_label
                                                                }
                                                            </Badge>
                                                            <span className="font-mono text-[12px] font-semibold text-ink">
                                                                {
                                                                    payment.reference
                                                                }
                                                            </span>
                                                        </div>
                                                        <span className="text-sm font-semibold text-ink">
                                                            {
                                                                payment.amount_label
                                                            }
                                                        </span>
                                                    </div>

                                                    <dl className="mt-3 grid gap-3 sm:grid-cols-2">
                                                        <MetaItem label="Provider">
                                                            {
                                                                payment.provider_label
                                                            }
                                                        </MetaItem>
                                                        <MetaItem label="Method">
                                                            {payment.method ??
                                                                'Unknown method'}
                                                            {payment.channel
                                                                ? ` · ${payment.channel}`
                                                                : ''}
                                                        </MetaItem>
                                                        <MetaItem label="Created">
                                                            {payment.created_at_label ??
                                                                '—'}
                                                        </MetaItem>
                                                        <MetaItem label="Paid">
                                                            {payment.paid_at_label ??
                                                                '—'}
                                                        </MetaItem>
                                                        {payment.provider_transaction_id && (
                                                            <MetaItem label="Provider transaction">
                                                                <span className="font-mono text-[12px]">
                                                                    {
                                                                        payment.provider_transaction_id
                                                                    }
                                                                </span>
                                                            </MetaItem>
                                                        )}
                                                        {payment.refunded_amount_label && (
                                                            <MetaItem label="Refunded">
                                                                {
                                                                    payment.refunded_amount_label
                                                                }
                                                                {payment.refunded_at_label
                                                                    ? ` · ${payment.refunded_at_label}`
                                                                    : ''}
                                                            </MetaItem>
                                                        )}
                                                    </dl>

                                                    {payment.gateway_response && (
                                                        <p className="mt-3 rounded-lg border border-line bg-surface-subtle px-3 py-2 text-[12.5px] leading-relaxed text-ink-soft">
                                                            {payment.review_reason
                                                                ? 'Review note: '
                                                                : payment.failure_reason
                                                                  ? 'Failure reason: '
                                                                  : 'Gateway response: '}
                                                            {
                                                                payment.gateway_response
                                                            }
                                                        </p>
                                                    )}

                                                    {payment.refund_reference && (
                                                        <p className="mt-2 rounded-lg border border-electric-100 bg-electric-50/60 px-3 py-2 text-[12.5px] leading-relaxed text-navy-800">
                                                            Refund{' '}
                                                            <span className="font-mono font-semibold">
                                                                {
                                                                    payment.refund_reference
                                                                }
                                                            </span>
                                                            {payment.refunded_by_name
                                                                ? ` · recorded by ${payment.refunded_by_name}`
                                                                : ''}
                                                            {payment.refund_note
                                                                ? ` — ${payment.refund_note}`
                                                                : ''}
                                                        </p>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <div className="flex items-center gap-2.5">
                                        <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                            <Webhook
                                                aria-hidden="true"
                                                className="size-4.5"
                                            />
                                        </span>
                                        <div>
                                            <CardTitle className="text-base">
                                                Webhook records
                                            </CardTitle>
                                            <CardDescription>
                                                Provider events matched to this
                                                order’s payment references.
                                            </CardDescription>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    {order.webhooks.length === 0 ? (
                                        <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-5 text-center text-sm text-muted">
                                            No webhook events have been recorded
                                            for this order.
                                        </p>
                                    ) : (
                                        <ul className="grid gap-3">
                                            {order.webhooks.map((event) => (
                                                <li
                                                    key={event.id}
                                                    className="rounded-xl border border-line bg-surface px-4 py-3.5"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <Badge
                                                                variant={
                                                                    webhookBadge[
                                                                        event
                                                                            .status
                                                                    ] ?? 'soft'
                                                                }
                                                            >
                                                                {webhookLabel[
                                                                    event.status
                                                                ] ??
                                                                    event.status}
                                                            </Badge>
                                                            <span className="font-mono text-[12px] font-semibold text-ink">
                                                                {
                                                                    event.event_type
                                                                }
                                                            </span>
                                                        </div>
                                                        <span className="font-mono text-[11px] text-muted">
                                                            {
                                                                event.provider_label
                                                            }
                                                        </span>
                                                    </div>
                                                    <dl className="mt-3 grid gap-3 sm:grid-cols-2">
                                                        <MetaItem label="Event ID">
                                                            <span className="font-mono text-[12px] break-all">
                                                                {
                                                                    event.event_id
                                                                }
                                                            </span>
                                                        </MetaItem>
                                                        <MetaItem label="Reference">
                                                            <span className="font-mono text-[12px] break-all">
                                                                {event.reference ??
                                                                    '—'}
                                                            </span>
                                                        </MetaItem>
                                                        <MetaItem label="Received">
                                                            {event.received_at_label ??
                                                                '—'}
                                                        </MetaItem>
                                                        <MetaItem label="Processed">
                                                            {event.processed_at_label ??
                                                                '—'}
                                                        </MetaItem>
                                                    </dl>
                                                    {event.note && (
                                                        <p className="mt-3 rounded-lg border border-line bg-surface-subtle px-3 py-2 text-[12.5px] leading-relaxed text-ink-soft">
                                                            {event.note}
                                                        </p>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <div className="flex items-center gap-2.5">
                                        <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                            <MessageSquareText
                                                aria-hidden="true"
                                                className="size-4.5"
                                            />
                                        </span>
                                        <div>
                                            <CardTitle className="text-base">
                                                Internal notes
                                            </CardTitle>
                                            <CardDescription>
                                                Private notes for the team —
                                                never shown to customers or
                                                included in emails.
                                            </CardDescription>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent className="grid gap-4">
                                    <form
                                        onSubmit={submitNote}
                                        className="grid gap-2.5"
                                    >
                                        <Label htmlFor="internal-note">
                                            Add a note
                                        </Label>
                                        <Textarea
                                            id="internal-note"
                                            value={noteForm.data.body}
                                            onChange={(event) =>
                                                noteForm.setData(
                                                    'body',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="e.g. Customer called to confirm delivery directions"
                                            maxLength={2000}
                                            aria-invalid={
                                                Boolean(noteForm.errors.body) ||
                                                undefined
                                            }
                                            className="min-h-20"
                                        />
                                        {noteError && (
                                            <Alert variant="danger">
                                                {noteError}
                                            </Alert>
                                        )}
                                        <div className="flex justify-end">
                                            <Button
                                                type="submit"
                                                size="sm"
                                                variant="secondary"
                                                disabled={noteForm.processing}
                                            >
                                                <MessageSquareText aria-hidden="true" />
                                                {noteForm.processing
                                                    ? 'Saving…'
                                                    : 'Save note'}
                                            </Button>
                                        </div>
                                    </form>

                                    {order.internal_notes.length === 0 ? (
                                        <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-4 text-center text-[13px] text-muted">
                                            No internal notes yet.
                                        </p>
                                    ) : (
                                        <ul className="grid gap-2.5">
                                            {order.internal_notes.map(
                                                (note) => (
                                                    <li
                                                        key={note.id}
                                                        className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3"
                                                    >
                                                        <p className="text-[13.5px] leading-relaxed whitespace-pre-line text-ink">
                                                            {note.body}
                                                        </p>
                                                        <p className="mt-1.5 font-mono text-[11px] text-muted">
                                                            {note.user_name ??
                                                                'System'}
                                                            {' · '}
                                                            {note.created_at_label ??
                                                                '—'}
                                                        </p>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <div className="flex items-center gap-2.5">
                                        <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                            <History
                                                aria-hidden="true"
                                                className="size-4.5"
                                            />
                                        </span>
                                        <div>
                                            <CardTitle className="text-base">
                                                Status history
                                            </CardTitle>
                                            <CardDescription>
                                                Every transition, who made it
                                                and why.
                                            </CardDescription>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    {order.history.length === 0 ? (
                                        <p className="text-sm text-muted">
                                            No status history has been recorded
                                            yet.
                                        </p>
                                    ) : (
                                        <ol className="relative grid gap-4 border-l border-line pl-5">
                                            {order.history.map((entry) => (
                                                <li
                                                    key={entry.id}
                                                    className="relative"
                                                >
                                                    <span
                                                        aria-hidden="true"
                                                        className="absolute top-1.5 -left-[1.72rem] size-2.5 rounded-full border-2 border-surface bg-electric-500"
                                                    />
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <p className="text-sm font-semibold text-ink">
                                                            {entry.from_label ? (
                                                                <>
                                                                    {
                                                                        entry.from_label
                                                                    }{' '}
                                                                    <ArrowRight
                                                                        aria-hidden="true"
                                                                        className="inline size-3.5 text-muted"
                                                                    />{' '}
                                                                    {
                                                                        entry.to_label
                                                                    }
                                                                </>
                                                            ) : (
                                                                entry.to_label
                                                            )}
                                                        </p>
                                                        {entry.reason_label && (
                                                            <Badge variant="soft">
                                                                {
                                                                    entry.reason_label
                                                                }
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    {entry.note && (
                                                        <p className="mt-1 text-[13px] leading-relaxed text-ink-soft">
                                                            {entry.note}
                                                        </p>
                                                    )}
                                                    <p className="mt-1 font-mono text-[11px] text-muted">
                                                        {entry.created_at_label}
                                                        {' · '}
                                                        <span className="capitalize">
                                                            {entry.source}
                                                        </span>
                                                        {entry.user_name
                                                            ? ` · ${entry.user_name}`
                                                            : ''}
                                                    </p>
                                                </li>
                                            ))}
                                        </ol>
                                    )}
                                </CardContent>
                            </Card>
                        </div>

                        <div className="grid min-w-0 gap-5">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Actions
                                    </CardTitle>
                                    <CardDescription>
                                        Manual status updates, cancellations and
                                        refund records.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid gap-6">
                                    <section className="grid gap-3">
                                        <div>
                                            <h3 className="text-sm font-semibold text-ink">
                                                Update status
                                            </h3>
                                            <p className="mt-1 text-[12.5px] leading-relaxed text-muted">
                                                Only transitions allowed by the
                                                order state machine are offered.
                                            </p>
                                        </div>
                                        {manualTargets.length === 0 ? (
                                            <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle/60 px-3.5 py-3 text-[12.5px] text-muted">
                                                No manual status changes are
                                                available for this order.
                                            </p>
                                        ) : (
                                            <form
                                                onSubmit={submitStatus}
                                                className="grid gap-3"
                                            >
                                                <div className="grid gap-1.5">
                                                    <Label htmlFor="status-target">
                                                        New status
                                                    </Label>
                                                    <select
                                                        id="status-target"
                                                        value={
                                                            statusForm.data
                                                                .status
                                                        }
                                                        onChange={(event) =>
                                                            statusForm.setData(
                                                                'status',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className={selectClass}
                                                    >
                                                        {manualTargets.map(
                                                            (target) => (
                                                                <option
                                                                    key={
                                                                        target.value
                                                                    }
                                                                    value={
                                                                        target.value
                                                                    }
                                                                >
                                                                    {
                                                                        target.label
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    {statusForm.errors
                                                        .status && (
                                                        <p className="text-xs font-medium text-danger-700">
                                                            {
                                                                statusForm
                                                                    .errors
                                                                    .status
                                                            }
                                                        </p>
                                                    )}
                                                </div>

                                                {selectedTarget ===
                                                    'dispatched' && (
                                                    <div className="grid gap-3 rounded-xl border border-line bg-surface-subtle/60 p-3">
                                                        <p className="text-[12px] leading-relaxed text-muted">
                                                            Courier details are
                                                            included in the
                                                            dispatch email and
                                                            the customer’s
                                                            order page.
                                                        </p>
                                                        <div className="grid gap-1.5">
                                                            <Label htmlFor="courier-name">
                                                                Courier name
                                                                (optional)
                                                            </Label>
                                                            <Input
                                                                id="courier-name"
                                                                value={
                                                                    statusForm
                                                                        .data
                                                                        .courier_name
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    statusForm.setData(
                                                                        'courier_name',
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                                maxLength={120}
                                                                placeholder="e.g. Bolt, Uber, Wells Fargo"
                                                            />
                                                            {statusForm.errors
                                                                .courier_name && (
                                                                <p className="text-xs font-medium text-danger-700">
                                                                    {
                                                                        statusForm
                                                                            .errors
                                                                            .courier_name
                                                                    }
                                                                </p>
                                                            )}
                                                        </div>
                                                        <div className="grid gap-1.5">
                                                            <Label htmlFor="tracking-reference">
                                                                Tracking
                                                                reference
                                                                (optional)
                                                            </Label>
                                                            <Input
                                                                id="tracking-reference"
                                                                value={
                                                                    statusForm
                                                                        .data
                                                                        .tracking_reference
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    statusForm.setData(
                                                                        'tracking_reference',
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    )
                                                                }
                                                                maxLength={120}
                                                                placeholder="e.g. Rider or waybill reference"
                                                            />
                                                            {statusForm.errors
                                                                .tracking_reference && (
                                                                <p className="text-xs font-medium text-danger-700">
                                                                    {
                                                                        statusForm
                                                                            .errors
                                                                            .tracking_reference
                                                                    }
                                                                </p>
                                                            )}
                                                        </div>
                                                    </div>
                                                )}

                                                {selectedTarget ===
                                                    'delivered' && (
                                                    <div className="grid gap-1.5">
                                                        <Label htmlFor="delivered-to">
                                                            Received by
                                                            (optional)
                                                        </Label>
                                                        <Input
                                                            id="delivered-to"
                                                            value={
                                                                statusForm.data
                                                                    .delivered_to
                                                            }
                                                            onChange={(event) =>
                                                                statusForm.setData(
                                                                    'delivered_to',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            maxLength={120}
                                                            placeholder={`Defaults to ${order.customer.name}`}
                                                        />
                                                        {statusForm.errors
                                                            .delivered_to && (
                                                            <p className="text-xs font-medium text-danger-700">
                                                                {
                                                                    statusForm
                                                                        .errors
                                                                        .delivered_to
                                                                }
                                                            </p>
                                                        )}
                                                    </div>
                                                )}

                                                {selectedTarget ===
                                                    'cancelled' &&
                                                    actions.restock_choice_required && (
                                                        <label
                                                            htmlFor="status-restock"
                                                            className="flex items-start gap-3 rounded-xl border border-line bg-surface-subtle/60 p-3"
                                                        >
                                                            <Checkbox
                                                                id="status-restock"
                                                                checked={
                                                                    statusForm
                                                                        .data
                                                                        .restock
                                                                }
                                                                onCheckedChange={(
                                                                    checked,
                                                                ) =>
                                                                    statusForm.setData(
                                                                        'restock',
                                                                        checked ===
                                                                            true,
                                                                    )
                                                                }
                                                                className="mt-0.5"
                                                            />
                                                            <span className="min-w-0">
                                                                <span className="block text-[13px] font-semibold text-ink">
                                                                    Restock items
                                                                </span>
                                                                <span className="mt-0.5 block text-[12px] leading-relaxed text-muted">
                                                                    Return all
                                                                    reserved
                                                                    units to
                                                                    inventory.
                                                                    Turn off if
                                                                    the items
                                                                    were already
                                                                    handed over
                                                                    or are
                                                                    unsellable.
                                                                </span>
                                                            </span>
                                                        </label>
                                                    )}

                                                {selectedTarget ===
                                                    'cancelled' &&
                                                    !actions.restock_choice_required && (
                                                    <p className="rounded-xl border border-line bg-surface-subtle/60 px-3 py-2.5 text-[12px] leading-relaxed text-muted">
                                                        Reserved stock is
                                                        restored automatically
                                                        when cancelling an
                                                        unpaid order.
                                                    </p>
                                                )}

                                                <div className="grid gap-1.5">
                                                    <Label htmlFor="status-note">
                                                        Note (optional)
                                                    </Label>
                                                    <Textarea
                                                        id="status-note"
                                                        value={
                                                            statusForm.data.note
                                                        }
                                                        onChange={(event) =>
                                                            statusForm.setData(
                                                                'note',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="Why is the status changing?"
                                                        maxLength={500}
                                                        className="min-h-20"
                                                    />
                                                </div>
                                                {statusError && (
                                                    <Alert variant="danger">
                                                        {statusError}
                                                    </Alert>
                                                )}
                                                <Button
                                                    type="submit"
                                                    size="sm"
                                                    disabled={
                                                        statusForm.processing
                                                    }
                                                >
                                                    {statusForm.processing
                                                        ? 'Updating…'
                                                        : 'Update status'}
                                                </Button>
                                            </form>
                                        )}
                                    </section>

                                    {(actions.can_cancel ||
                                        actions.can_refund) && (
                                        <hr className="border-line" />
                                    )}

                                    {actions.can_cancel && (
                                        <section className="grid gap-3">
                                            <div>
                                                <h3 className="text-sm font-semibold text-ink">
                                                    Cancel order
                                                </h3>
                                                <p className="mt-1 text-[12.5px] leading-relaxed text-muted">
                                                    {actions.restock_choice_required
                                                        ? 'Closes this order. Choose whether reserved stock returns to inventory.'
                                                        : 'Closes this order and releases any reserved stock back to inventory.'}
                                                </p>
                                            </div>
                                            {actions.has_captured_payment && (
                                                <Alert
                                                    variant="warning"
                                                    title="Captured payment"
                                                >
                                                    Cancelling does not return
                                                    the money. Record the
                                                    refund after sending it
                                                    back from your payment
                                                    provider.
                                                </Alert>
                                            )}
                                            <form
                                                onSubmit={submitCancel}
                                                className="grid gap-3"
                                            >
                                                <div className="grid gap-1.5">
                                                    <Label htmlFor="cancel-note">
                                                        Reason (optional)
                                                    </Label>
                                                    <Textarea
                                                        id="cancel-note"
                                                        value={
                                                            cancelForm.data.note
                                                        }
                                                        onChange={(event) =>
                                                            cancelForm.setData(
                                                                'note',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="e.g. Customer asked to cancel by phone"
                                                        maxLength={500}
                                                        className="min-h-20"
                                                    />
                                                </div>
                                                {actions.restock_choice_required && (
                                                    <label
                                                        htmlFor="cancel-restock"
                                                        className="flex items-start gap-3 rounded-xl border border-line bg-surface-subtle/60 p-3"
                                                    >
                                                        <Checkbox
                                                            id="cancel-restock"
                                                            checked={
                                                                cancelForm.data
                                                                    .restock
                                                            }
                                                            onCheckedChange={(
                                                                checked,
                                                            ) =>
                                                                cancelForm.setData(
                                                                    'restock',
                                                                    checked ===
                                                                        true,
                                                                )
                                                            }
                                                            className="mt-0.5"
                                                        />
                                                        <span className="min-w-0">
                                                            <span className="block text-[13px] font-semibold text-ink">
                                                                Restock items
                                                            </span>
                                                            <span className="mt-0.5 block text-[12px] leading-relaxed text-muted">
                                                                Turn off to
                                                                cancel without
                                                                adding the
                                                                units back to
                                                                inventory.
                                                            </span>
                                                        </span>
                                                    </label>
                                                )}
                                                {cancelError && (
                                                    <Alert variant="danger">
                                                        {cancelError}
                                                    </Alert>
                                                )}
                                                <Button
                                                    type="submit"
                                                    size="sm"
                                                    variant="danger"
                                                    disabled={
                                                        cancelForm.processing
                                                    }
                                                >
                                                    <Ban aria-hidden="true" />
                                                    {cancelForm.processing
                                                        ? 'Cancelling…'
                                                        : 'Cancel order'}
                                                </Button>
                                            </form>
                                        </section>
                                    )}

                                    {actions.can_refund && (
                                        <section className="grid gap-3">
                                            <div>
                                                <h3 className="text-sm font-semibold text-ink">
                                                    Record refund
                                                </h3>
                                                <p className="mt-1 text-[12.5px] leading-relaxed text-muted">
                                                    Send the money back from
                                                    your payment provider
                                                    dashboard first, then record
                                                    the reference here.
                                                    Refundable balance:{' '}
                                                    <span className="font-semibold text-ink">
                                                        {
                                                            actions.refundable_amount_label
                                                        }
                                                    </span>
                                                    .
                                                </p>
                                            </div>
                                            <form
                                                onSubmit={submitRefund}
                                                className="grid gap-3"
                                            >
                                                <div className="grid gap-1.5">
                                                    <Label htmlFor="refund-amount">
                                                        Amount (KES)
                                                    </Label>
                                                    <Input
                                                        id="refund-amount"
                                                        type="number"
                                                        min={1}
                                                        step="1"
                                                        value={
                                                            refundForm.data
                                                                .amount
                                                        }
                                                        onChange={(event) =>
                                                            refundForm.setData(
                                                                'amount',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        aria-invalid={
                                                            Boolean(
                                                                refundForm
                                                                    .errors
                                                                    .amount,
                                                            ) || undefined
                                                        }
                                                    />
                                                    {refundForm.errors
                                                        .amount && (
                                                        <p className="text-xs font-medium text-danger-700">
                                                            {
                                                                refundForm
                                                                    .errors
                                                                    .amount
                                                            }
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="grid gap-1.5">
                                                    <Label htmlFor="refund-reference">
                                                        Refund reference
                                                    </Label>
                                                    <Input
                                                        id="refund-reference"
                                                        value={
                                                            refundForm.data
                                                                .reference
                                                        }
                                                        onChange={(event) =>
                                                            refundForm.setData(
                                                                'reference',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="e.g. Paystack refund ID"
                                                        aria-invalid={
                                                            Boolean(
                                                                refundForm
                                                                    .errors
                                                                    .reference,
                                                            ) || undefined
                                                        }
                                                    />
                                                    {refundForm.errors
                                                        .reference && (
                                                        <p className="text-xs font-medium text-danger-700">
                                                            {
                                                                refundForm
                                                                    .errors
                                                                    .reference
                                                            }
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="grid gap-1.5">
                                                    <Label htmlFor="refund-note">
                                                        Note (optional)
                                                    </Label>
                                                    <Textarea
                                                        id="refund-note"
                                                        value={
                                                            refundForm.data.note
                                                        }
                                                        onChange={(event) =>
                                                            refundForm.setData(
                                                                'note',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="Reason for the refund"
                                                        maxLength={500}
                                                        className="min-h-20"
                                                    />
                                                </div>
                                                {refundError && (
                                                    <Alert variant="danger">
                                                        {refundError}
                                                    </Alert>
                                                )}
                                                <Button
                                                    type="submit"
                                                    size="sm"
                                                    variant="secondary"
                                                    disabled={
                                                        refundForm.processing
                                                    }
                                                >
                                                    <RotateCcw aria-hidden="true" />
                                                    {refundForm.processing
                                                        ? 'Recording…'
                                                        : 'Record refund'}
                                                </Button>
                                            </form>
                                        </section>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <div className="flex items-center gap-2.5">
                                        <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                            <UserRound
                                                aria-hidden="true"
                                                className="size-4.5"
                                            />
                                        </span>
                                        <div>
                                            <CardTitle className="text-base">
                                                Customer & delivery
                                            </CardTitle>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent className="grid gap-4">
                                    <dl className="grid gap-3">
                                        <MetaItem label="Customer">
                                            <span className="inline-flex flex-wrap items-center gap-2">
                                                {order.customer.name}
                                                <Badge variant="soft">
                                                    {order.customer.is_guest
                                                        ? 'Guest checkout'
                                                        : 'Customer account'}
                                                </Badge>
                                            </span>
                                        </MetaItem>
                                        <MetaItem label="Email">
                                            <a
                                                href={`mailto:${order.customer.email}`}
                                                className="break-all text-electric-600 hover:underline"
                                            >
                                                {order.customer.email}
                                            </a>
                                        </MetaItem>
                                        <MetaItem label="Phone">
                                            {order.customer.phone}
                                        </MetaItem>
                                        <MetaItem label="Delivery address">
                                            {address.formatted ? (
                                                <span className="whitespace-pre-line">
                                                    {address.formatted}
                                                </span>
                                            ) : addressLines.length > 0 ? (
                                                <span className="inline-flex items-start gap-1.5">
                                                    <MapPin
                                                        aria-hidden="true"
                                                        className="mt-0.5 size-3.5 shrink-0 text-muted"
                                                    />
                                                    <span>
                                                        {address.name && (
                                                            <>
                                                                {address.name}
                                                                <br />
                                                            </>
                                                        )}
                                                        {addressLines.join(
                                                            ', ',
                                                        )}
                                                    </span>
                                                </span>
                                            ) : (
                                                '—'
                                            )}
                                        </MetaItem>
                                        <MetaItem label="Delivery quote">
                                            {order.delivery.provider_label ??
                                                '—'}
                                            {order.delivery.eta_label
                                                ? ` · ${order.delivery.eta_label}`
                                                : ''}
                                            {order.delivery.fee_label
                                                ? ` · ${order.delivery.fee_label}`
                                                : ''}
                                        </MetaItem>
                                        {order.delivery.quote_id && (
                                            <MetaItem label="Quote ID">
                                                <span className="font-mono text-[12px] break-all">
                                                    {order.delivery.quote_id}
                                                </span>
                                            </MetaItem>
                                        )}
                                        {order.delivery.expires_at_label && (
                                            <MetaItem label="Quote expires">
                                                {
                                                    order.delivery
                                                        .expires_at_label
                                                }
                                            </MetaItem>
                                        )}
                                        {pickup && pickup.address && (
                                            <MetaItem label="Pickup point">
                                                {pickup.name ??
                                                    'Vape Circuit'}
                                                <br />
                                                {pickup.address}
                                                {pickup.city
                                                    ? `, ${pickup.city}`
                                                    : ''}
                                                {pickup.phone && (
                                                    <>
                                                        <br />
                                                        {pickup.phone}
                                                    </>
                                                )}
                                            </MetaItem>
                                        )}
                                        <MetaItem label="Order notes">
                                            {order.notes ? (
                                                <span className="whitespace-pre-line">
                                                    {order.notes}
                                                </span>
                                            ) : (
                                                '—'
                                            )}
                                        </MetaItem>
                                        {(order.fulfilment.courier_name ||
                                            order.fulfilment
                                                .tracking_reference) && (
                                            <MetaItem label="Courier">
                                                <span className="inline-flex items-start gap-1.5">
                                                    <Truck
                                                        aria-hidden="true"
                                                        className="mt-0.5 size-3.5 shrink-0 text-muted"
                                                    />
                                                    <span>
                                                        {order.fulfilment
                                                            .courier_name ??
                                                            'Courier'}
                                                        {order.fulfilment
                                                            .tracking_reference && (
                                                            <>
                                                                <br />
                                                                <span className="font-mono text-[12px]">
                                                                    {
                                                                        order
                                                                            .fulfilment
                                                                            .tracking_reference
                                                                    }
                                                                </span>
                                                            </>
                                                        )}
                                                    </span>
                                                </span>
                                            </MetaItem>
                                        )}
                                        {order.fulfilment.delivered_to && (
                                            <MetaItem label="Received by">
                                                {
                                                    order.fulfilment
                                                        .delivered_to
                                                }
                                            </MetaItem>
                                        )}
                                    </dl>

                                    {timeline.length > 0 && (
                                        <>
                                            <hr className="border-line" />
                                            <dl className="grid gap-2.5">
                                                {timeline.map((entry) => (
                                                    <div
                                                        key={entry.label}
                                                        className="flex items-center justify-between gap-3 text-[12.5px]"
                                                    >
                                                        <dt className="text-muted">
                                                            {entry.label}
                                                        </dt>
                                                        <dd className="text-right font-mono text-[11.5px] text-ink">
                                                            {entry.value}
                                                        </dd>
                                                    </div>
                                                ))}
                                            </dl>
                                        </>
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                </div>
            </AdminLayout>
        </>
    );
}
