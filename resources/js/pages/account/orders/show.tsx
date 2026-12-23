import { ProductImage } from '@/components/storefront/product-image';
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
import AccountLayout from '@/layouts/account-layout';
import type { AccountOrderDetail } from '@/types/account';
import { Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Ban,
    CircleDollarSign,
    Clock3,
    FileText,
    History,
    MapPin,
    PackageCheck,
    Phone,
    ShieldCheck,
    ShoppingBag,
    Truck,
    UserRound,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';

interface OrderShowProps {
    order: AccountOrderDetail;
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

export default function OrderShow({ order }: OrderShowProps) {
    const [paying, setPaying] = useState(false);
    const address = order.address ?? {};
    const addressLines = [
        address.line1,
        address.line2,
        address.area,
        address.city,
        address.postal_code,
    ].filter((line): line is string => Boolean(line && line.trim() !== ''));
    const pickup = order.delivery.pickup;

    const startPayment = () => {
        if (!order.payment.pay_url || paying) {
            return;
        }

        setPaying(true);
        router.post(
            order.payment.pay_url,
            {},
            { onFinish: () => setPaying(false) },
        );
    };

    const timeline: Array<{ label: string; value: string | null }> = [
        { label: 'Placed', value: order.placed_at_label },
        { label: 'Paid', value: order.paid_at_label },
        { label: 'Dispatched', value: order.dispatched_at_label },
        { label: 'Delivered', value: order.delivered_at_label },
        { label: 'Cancelled', value: order.cancelled_at_label },
        { label: 'Refunded', value: order.refunded_at_label },
    ].filter((entry) => entry.value !== null);

    return (
        <AccountLayout
            title={`Order ${order.order_number}`}
            description={
                order.placed_at_label
                    ? `Placed ${order.placed_at_label}`
                    : 'Your order details and updates.'
            }
            active="orders"
        >
            <div className="grid gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href="/account/orders"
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
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={order.invoice_url}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <FileText aria-hidden="true" />
                                View invoice
                            </a>
                        </Button>
                    </div>
                </div>

                <Card
                    className={
                        order.status === 'cancelled'
                            ? 'border-danger-100 bg-danger-50/50'
                            : undefined
                    }
                >
                    <CardContent className="flex flex-col gap-4 p-5 sm:flex-row sm:items-start sm:justify-between">
                        <div className="flex items-start gap-3">
                            <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                {order.status === 'cancelled' ? (
                                    <Ban
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                ) : order.status === 'delivered' ? (
                                    <PackageCheck
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                ) : order.status === 'dispatched' ? (
                                    <Truck
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                ) : (
                                    <CircleDollarSign
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                )}
                            </span>
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <p className="font-display text-lg font-bold tracking-[-0.02em] text-ink">
                                        {order.status_label}
                                    </p>
                                    {order.is_pickup && (
                                        <Badge variant="outline">
                                            Store pickup
                                        </Badge>
                                    )}
                                    {order.payment.status && (
                                        <Badge
                                            variant={
                                                paymentBadge[
                                                    order.payment.status
                                                ] ?? 'soft'
                                            }
                                        >
                                            {order.payment.status_label}
                                        </Badge>
                                    )}
                                </div>
                                <p className="mt-1.5 text-sm leading-relaxed text-ink-soft">
                                    {order.payment.message}
                                </p>
                                {order.payment.reference && (
                                    <p className="mt-1.5 font-mono text-[11.5px] text-muted">
                                        Payment ref {order.payment.reference}
                                        {order.payment.method
                                            ? ` · ${order.payment.method}`
                                            : ''}
                                        {order.payment.provider_label
                                            ? ` · ${order.payment.provider_label}`
                                            : ''}
                                    </p>
                                )}
                            </div>
                        </div>

                        {order.payment.payable && order.payment.pay_url && (
                            <div className="grid shrink-0 gap-2">
                                <Button
                                    type="button"
                                    onClick={startPayment}
                                    disabled={paying}
                                >
                                    {paying
                                        ? 'Redirecting…'
                                        : `Pay ${order.payment.amount_label}`}
                                    <ArrowRight aria-hidden="true" />
                                </Button>
                                <p className="flex items-center gap-1.5 text-[11.5px] text-muted">
                                    <ShieldCheck
                                        aria-hidden="true"
                                        className="size-3.5"
                                    />
                                    Secure hosted checkout
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_19rem]">
                    <div className="grid min-w-0 gap-5">
                        <Card className="overflow-hidden">
                            <CardHeader className="border-b border-line">
                                <div className="flex items-center gap-2.5">
                                    <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                        <ShoppingBag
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
                                            className="flex items-start gap-3 px-5 py-3.5 sm:px-6"
                                        >
                                            <span className="size-14 shrink-0 overflow-hidden rounded-xl border border-line bg-surface-subtle">
                                                <ProductImage
                                                    image={item.image}
                                                    sizes="56px"
                                                    alt={item.product_name}
                                                />
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                {item.product_url ? (
                                                    <Link
                                                        href={item.product_url}
                                                        className="text-sm font-semibold text-ink transition-colors hover:text-electric-600"
                                                    >
                                                        {item.product_name}
                                                    </Link>
                                                ) : (
                                                    <p className="text-sm font-semibold text-ink">
                                                        {item.product_name}
                                                    </p>
                                                )}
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
                                            <p className="shrink-0 text-sm font-semibold whitespace-nowrap text-ink">
                                                {item.line_total_label}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                                <dl className="grid gap-2 border-t border-line bg-surface-subtle/60 px-5 py-4 text-sm sm:px-6">
                                    <div className="flex items-center justify-between gap-4">
                                        <dt className="text-muted">Subtotal</dt>
                                        <dd className="text-ink">
                                            {order.subtotal_label}
                                        </dd>
                                    </div>
                                    <div className="flex items-center justify-between gap-4">
                                        <dt className="text-muted">
                                            {order.is_pickup
                                                ? 'Pickup'
                                                : 'Delivery'}
                                            {order.delivery.provider_label && (
                                                <span className="ml-1.5 text-[12px]">
                                                    (
                                                    {
                                                        order.delivery
                                                            .provider_label
                                                    }
                                                    {order.delivery.eta_label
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
                                <div className="flex items-center gap-2.5">
                                    <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                        <History
                                            aria-hidden="true"
                                            className="size-4.5"
                                        />
                                    </span>
                                    <div>
                                        <CardTitle className="text-base">
                                            Status timeline
                                        </CardTitle>
                                        <CardDescription>
                                            Every update on this order, newest
                                            last.
                                        </CardDescription>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                {order.history.length === 0 ? (
                                    <p className="text-sm text-muted">
                                        No updates have been recorded yet.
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
                                                    className={[
                                                        'absolute top-1.5 -left-[1.72rem] size-2.5 rounded-full border-2 border-surface',
                                                        entry.to_status ===
                                                        'cancelled'
                                                            ? 'bg-danger-500'
                                                            : entry.to_status ===
                                                                'delivered'
                                                              ? 'bg-success-500'
                                                              : 'bg-electric-500',
                                                    ].join(' ')}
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
                                                                {entry.to_label}
                                                            </>
                                                        ) : (
                                                            entry.to_label
                                                        )}
                                                    </p>
                                                    <Badge variant="soft">
                                                        {entry.reason_label}
                                                    </Badge>
                                                </div>
                                                {entry.note && (
                                                    <p className="mt-1 text-[13px] leading-relaxed text-ink-soft">
                                                        {entry.note}
                                                    </p>
                                                )}
                                                <p className="mt-1 font-mono text-[11px] text-muted">
                                                    {entry.created_at_label ??
                                                        '—'}
                                                </p>
                                            </li>
                                        ))}
                                    </ol>
                                )}
                            </CardContent>
                        </Card>

                        {(order.fulfilment.courier_name ||
                            order.fulfilment.tracking_reference ||
                            order.fulfilment.delivered_to ||
                            order.dispatched_at_label ||
                            order.delivered_at_label) && (
                            <Card>
                                <CardHeader>
                                    <div className="flex items-center gap-2.5">
                                        <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                            <Truck
                                                aria-hidden="true"
                                                className="size-4.5"
                                            />
                                        </span>
                                        <div>
                                            <CardTitle className="text-base">
                                                Delivery updates
                                            </CardTitle>
                                            <CardDescription>
                                                Courier and delivery
                                                confirmation details.
                                            </CardDescription>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    <dl className="grid gap-3 sm:grid-cols-2">
                                        {order.fulfilment.courier_name && (
                                            <MetaItem label="Courier">
                                                {order.fulfilment.courier_name}
                                            </MetaItem>
                                        )}
                                        {order.fulfilment
                                            .tracking_reference && (
                                            <MetaItem label="Tracking reference">
                                                <span className="font-mono text-[12.5px]">
                                                    {
                                                        order.fulfilment
                                                            .tracking_reference
                                                    }
                                                </span>
                                            </MetaItem>
                                        )}
                                        {order.fulfilment.delivered_to && (
                                            <MetaItem label="Received by">
                                                {order.fulfilment.delivered_to}
                                            </MetaItem>
                                        )}
                                        {order.dispatched_at_label && (
                                            <MetaItem label="Dispatched">
                                                {order.dispatched_at_label}
                                            </MetaItem>
                                        )}
                                        {order.delivered_at_label && (
                                            <MetaItem label="Delivered">
                                                {order.delivered_at_label}
                                            </MetaItem>
                                        )}
                                    </dl>
                                </CardContent>
                            </Card>
                        )}
                    </div>

                    <div className="grid min-w-0 gap-5">
                        <Card>
                            <CardHeader>
                                <div className="flex items-center gap-2.5">
                                    <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                        <MapPin
                                            aria-hidden="true"
                                            className="size-4.5"
                                        />
                                    </span>
                                    <div>
                                        <CardTitle className="text-base">
                                            {order.is_pickup
                                                ? 'Pickup details'
                                                : 'Delivery details'}
                                        </CardTitle>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent className="grid gap-4">
                                <dl className="grid gap-3">
                                    <MetaItem
                                        label={
                                            order.is_pickup
                                                ? 'Collect from'
                                                : 'Delivering to'
                                        }
                                    >
                                        {address.name && (
                                            <>
                                                {address.name}
                                                <br />
                                            </>
                                        )}
                                        {address.formatted ? (
                                            <span className="whitespace-pre-line">
                                                {address.formatted}
                                            </span>
                                        ) : addressLines.length > 0 ? (
                                            addressLines.join(', ')
                                        ) : (
                                            '—'
                                        )}
                                    </MetaItem>
                                    <MetaItem label="Contact">
                                        <span className="inline-flex items-center gap-1.5">
                                            <Phone
                                                aria-hidden="true"
                                                className="size-3.5 text-muted"
                                            />
                                            {address.phone ??
                                                order.customer.phone}
                                        </span>
                                        <br />
                                        <span className="break-all">
                                            {address.email ??
                                                order.customer.email}
                                        </span>
                                    </MetaItem>
                                    <MetaItem
                                        label={
                                            order.is_pickup
                                                ? 'Collection'
                                                : 'Delivery estimate'
                                        }
                                    >
                                        {order.delivery.provider_label ?? '—'}
                                        {order.delivery.eta_label
                                            ? ` · ${order.delivery.eta_label}`
                                            : ''}
                                    </MetaItem>
                                    {order.notes && (
                                        <MetaItem
                                            label={
                                                order.is_pickup
                                                    ? 'Order notes'
                                                    : 'Delivery notes'
                                            }
                                        >
                                            <span className="whitespace-pre-line">
                                                {order.notes}
                                            </span>
                                        </MetaItem>
                                    )}
                                    {pickup && pickup.address && (
                                        <MetaItem label="Store details">
                                            {pickup.name ?? 'Vape Circuit'}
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
                                    <MetaItem label="Recipient">
                                        <span className="inline-flex items-center gap-1.5">
                                            <UserRound
                                                aria-hidden="true"
                                                className="size-3.5 text-muted"
                                            />
                                            {order.customer.name}
                                        </span>
                                    </MetaItem>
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

                        <Card>
                            <CardHeader>
                                <div className="flex items-center gap-2.5">
                                    <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                        <FileText
                                            aria-hidden="true"
                                            className="size-4.5"
                                        />
                                    </span>
                                    <div>
                                        <CardTitle className="text-base">
                                            Invoice
                                        </CardTitle>
                                        <CardDescription>
                                            Print or save a PDF copy for your
                                            records.
                                        </CardDescription>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent className="grid gap-2.5">
                                <Button asChild variant="secondary">
                                    <a
                                        href={order.invoice_url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <FileText aria-hidden="true" />
                                        Open invoice
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <Link href="/account/orders">
                                        <ArrowLeft aria-hidden="true" />
                                        Back to orders
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>

                        {order.status === 'pending_payment' && (
                            <Alert variant="info" title="Reserved for you">
                                <span className="inline-flex items-start gap-2">
                                    <Clock3
                                        aria-hidden="true"
                                        className="mt-0.5 size-4 shrink-0"
                                    />
                                    Your items are held until payment is
                                    completed. If the reservation lapses, the
                                    stock is released automatically.
                                </span>
                            </Alert>
                        )}
                    </div>
                </div>
            </div>
        </AccountLayout>
    );
}
