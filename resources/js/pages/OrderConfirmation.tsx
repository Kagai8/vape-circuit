import { SeoHead } from '@/components/seo-head';
import { ProductImage } from '@/components/storefront/product-image';
import StorefrontLayout from '@/layouts/storefront-layout';
import { trackAddPaymentInfo, trackPurchaseOnce } from '@/lib/analytics';
import type { SharedPageProps } from '@/types';
import type {
    OrderConfirmationPayload,
    PurchaseAnalyticsPayload,
} from '@/types/checkout';
import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    CheckCircle2,
    Clock3,
    Mail,
    MapPin,
    Phone,
    ShieldCheck,
    ShoppingBag,
    Store,
    Truck,
    XCircle,
} from 'lucide-react';
import { useEffect, useState } from 'react';

interface OrderConfirmationProps {
    order: OrderConfirmationPayload;
    analytics?: {
        purchase?: PurchaseAnalyticsPayload | null;
    };
}

interface PaymentPresentation {
    tone: 'brand' | 'info' | 'success' | 'warning' | 'danger' | 'muted';
    tag: string;
    title: string;
    copy: string;
    showReason: boolean;
    reasonPrefix: string;
    payLabel: string | null;
    showCheckAgain: boolean;
}

function presentPayment(order: OrderConfirmationPayload): PaymentPresentation {
    const payment = order.payment;
    const returnState = payment.return_state;

    if (order.status === 'paid') {
        return {
            tone: 'success',
            tag: 'Paid',
            title: 'Payment confirmed',
            copy: payment.message,
            showReason: false,
            reasonPrefix: '',
            payLabel: null,
            showCheckAgain: false,
        };
    }

    if (
        order.status === 'processing' ||
        order.status === 'dispatched' ||
        order.status === 'delivered'
    ) {
        const titles: Record<string, string> = {
            processing: 'Preparing your order',
            dispatched: 'Order dispatched',
            delivered: 'Order delivered',
        };

        return {
            tone: 'success',
            tag: order.status_label,
            title: titles[order.status] ?? order.status_label,
            copy: payment.message,
            showReason: false,
            reasonPrefix: '',
            payLabel: null,
            showCheckAgain: false,
        };
    }

    if (order.status === 'payment_review') {
        return {
            tone: 'warning',
            tag: 'Under review',
            title: 'Payment under review',
            copy: payment.message,
            showReason: Boolean(payment.gateway_response),
            reasonPrefix: 'Review note: ',
            payLabel: null,
            showCheckAgain: false,
        };
    }

    if (order.status === 'expired') {
        return {
            tone: 'muted',
            tag: 'Expired',
            title: 'Reservation expired',
            copy: payment.message,
            showReason: false,
            reasonPrefix: '',
            payLabel: null,
            showCheckAgain: false,
        };
    }

    if (order.status === 'cancelled') {
        return {
            tone: 'muted',
            tag: 'Cancelled',
            title: 'Order cancelled',
            copy: payment.message,
            showReason: false,
            reasonPrefix: '',
            payLabel: null,
            showCheckAgain: false,
        };
    }

    if (order.status === 'refunded') {
        return {
            tone: 'muted',
            tag: 'Refunded',
            title: 'Order refunded',
            copy: payment.message,
            showReason: false,
            reasonPrefix: '',
            payLabel: null,
            showCheckAgain: false,
        };
    }

    // Awaiting payment.
    if (!payment.payments_enabled || !payment.payable) {
        return {
            tone: 'muted',
            tag: 'Unavailable',
            title: 'Online payment unavailable',
            copy: payment.message,
            showReason: false,
            reasonPrefix: '',
            payLabel: null,
            showCheckAgain: false,
        };
    }

    if (returnState === 'failed') {
        return {
            tone: 'danger',
            tag: 'Failed',
            title: 'Payment failed',
            copy: payment.message,
            showReason: Boolean(payment.gateway_response),
            reasonPrefix: 'Reason: ',
            payLabel: `Try payment again · ${payment.amount_label}`,
            showCheckAgain: false,
        };
    }

    if (returnState === 'pending' || returnState === 'verifying') {
        return {
            tone: 'info',
            tag: returnState === 'verifying' ? 'Verifying' : 'Pending',
            title:
                returnState === 'pending'
                    ? 'Payment pending'
                    : 'Verifying your payment',
            copy: payment.message,
            showReason: false,
            reasonPrefix: '',
            payLabel:
                payment.status === 'pending'
                    ? 'Resume payment'
                    : `Try payment again · ${payment.amount_label}`,
            showCheckAgain: true,
        };
    }

    return {
        tone: 'brand',
        tag: payment.provider_label ?? 'Secure checkout',
        title: 'Complete your payment',
        copy: payment.message,
        showReason: false,
        reasonPrefix: '',
        payLabel:
            payment.status === 'failed'
                ? `Try payment again · ${payment.amount_label}`
                : `Pay ${payment.amount_label} now`,
        showCheckAgain: false,
    };
}

export default function OrderConfirmation({
    order,
    analytics,
}: OrderConfirmationProps) {
    const { storefront } = usePage<SharedPageProps>().props;
    const contactEmail = storefront.contact.email;
    const firstName =
        order.customer.name.split(/\s+/)[0] || order.customer.name;
    const [processingPayment, setProcessingPayment] = useState(false);
    const isPickup = order.is_pickup || order.delivery_method === 'pickup';
    const pickupDetails = order.delivery.pickup ?? order.address.store ?? null;

    useEffect(() => {
        if (analytics?.purchase) {
            trackPurchaseOnce(analytics.purchase);
        }
    }, [analytics?.purchase]);

    const presentation = presentPayment(order);
    const isPaid = order.status === 'paid';
    const isFulfilling =
        order.status === 'processing' ||
        order.status === 'dispatched' ||
        order.status === 'delivered';
    const isReview = order.status === 'payment_review';
    const isExpired = order.status === 'expired';
    const isCancelled = order.status === 'cancelled';
    const isRefunded = order.status === 'refunded';
    const isPendingPayment = order.status === 'pending_payment';

    const eyebrow = isPaid
        ? 'Payment confirmed'
        : isFulfilling
          ? 'Order update'
          : isReview
            ? 'Order under review'
            : isExpired
              ? 'Reservation expired'
              : isCancelled
                ? 'Order cancelled'
                : isRefunded
                  ? 'Order refunded'
                  : 'Order received';

    const heading = isPaid
        ? `Thanks, ${firstName} — your order is confirmed.`
        : isFulfilling
          ? `Order ${order.order_number} is ${order.status_label.toLowerCase()}.`
          : isReview
            ? `Thanks, ${firstName} — we’re checking your payment.`
            : isExpired
              ? `Your reservation for ${order.order_number} has expired.`
              : isCancelled
                ? `Order ${order.order_number} was cancelled.`
                : isRefunded
                  ? `Order ${order.order_number} was refunded.`
                  : `Thanks, ${firstName} — we have your order.`;

    const startPayment = () => {
        if (!order.payment.pay_url || processingPayment) {
            return;
        }

        trackAddPaymentInfo(
            order.items.map((item) => ({
                item_id: item.sku || String(item.id),
                item_name: item.product_name,
                item_variant: item.variant_name,
                price: item.unit_price,
                quantity: item.quantity,
            })),
            order.payment.provider_label ?? 'Hosted checkout',
            order.total,
        );

        setProcessingPayment(true);
        router.post(
            order.payment.pay_url,
            {},
            {
                onFinish: () => setProcessingPayment(false),
            },
        );
    };

    const checkAgain = () => {
        if (order.payment.provider && order.payment.reference) {
            window.location.assign(
                `/payments/callback/${encodeURIComponent(order.payment.provider)}?reference=${encodeURIComponent(order.payment.reference)}`,
            );

            return;
        }

        router.reload({ only: ['order'] });
    };

    const showPaymentMeta = Boolean(
        order.payment.reference ||
        order.payment.method ||
        order.payment.paid_at_label ||
        order.payment.refunded_amount_label,
    );

    return (
        <StorefrontLayout>
            <SeoHead
                title={`Order ${order.order_number}`}
                description="Your Vape Circuit order confirmation."
                noindex
            />

            <section className="vc-order-page vc-surface">
                <div className="vc-wrap">
                    <header className="vc-order-head">
                        <span
                            className={`vc-order-check is-${order.status}`}
                            aria-hidden="true"
                        >
                            {isCancelled ? (
                                <XCircle className="size-6" />
                            ) : isPendingPayment || isReview || isExpired ? (
                                <Clock3 className="size-6" />
                            ) : (
                                <CheckCircle2 className="size-6" />
                            )}
                        </span>
                        <p className="vc-mono">{eyebrow}</p>
                        <h1>{heading}</h1>
                        <p className="vc-cart-head-sub">
                            Order{' '}
                            <strong className="vc-order-number">
                                {order.order_number}
                            </strong>
                            {order.placed_at_label
                                ? ` · placed ${order.placed_at_label}`
                                : ''}
                        </p>
                        <span className={`vc-order-status is-${order.status}`}>
                            {order.status_label}
                        </span>
                    </header>

                    <div
                        className={`vc-order-payment is-${presentation.tone}`}
                        role="status"
                        aria-label="Payment status"
                    >
                        <div className="vc-order-payment-body">
                            <p className="vc-order-payment-title">
                                {presentation.title}
                            </p>
                            <p className="vc-order-payment-copy">
                                {presentation.copy}
                            </p>

                            {showPaymentMeta && (
                                <dl className="vc-order-payment-meta">
                                    {order.payment.reference && (
                                        <div>
                                            <dt>Reference</dt>
                                            <dd>{order.payment.reference}</dd>
                                        </div>
                                    )}
                                    {order.payment.method && (
                                        <div>
                                            <dt>Method</dt>
                                            <dd>{order.payment.method}</dd>
                                        </div>
                                    )}
                                    {order.payment.paid_at_label && (
                                        <div>
                                            <dt>Paid</dt>
                                            <dd>
                                                {order.payment.paid_at_label}
                                            </dd>
                                        </div>
                                    )}
                                    {order.payment.refunded_amount_label && (
                                        <div>
                                            <dt>Refunded</dt>
                                            <dd>
                                                {
                                                    order.payment
                                                        .refunded_amount_label
                                                }
                                                {order.payment.refund_reference
                                                    ? ` · ref ${order.payment.refund_reference}`
                                                    : ''}
                                            </dd>
                                        </div>
                                    )}
                                </dl>
                            )}

                            {presentation.showReason &&
                                order.payment.gateway_response && (
                                    <p className="vc-order-payment-reason">
                                        {presentation.reasonPrefix}
                                        {order.payment.gateway_response}
                                    </p>
                                )}

                            {isPendingPayment &&
                                order.payment.payable &&
                                order.payment.pay_url && (
                                    <div className="vc-order-payment-actions">
                                        <button
                                            type="button"
                                            className="vc-pill"
                                            onClick={startPayment}
                                            disabled={processingPayment}
                                        >
                                            {processingPayment
                                                ? 'Redirecting to secure checkout…'
                                                : presentation.payLabel}
                                            <ArrowRight
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                        </button>
                                        {presentation.showCheckAgain && (
                                            <button
                                                type="button"
                                                className="vc-order-payment-link"
                                                onClick={checkAgain}
                                            >
                                                Check payment status
                                            </button>
                                        )}
                                    </div>
                                )}

                            {isPendingPayment &&
                                order.payment.payable &&
                                !processingPayment && (
                                    <p className="vc-order-payment-secure">
                                        <ShieldCheck
                                            aria-hidden="true"
                                            className="size-3.5"
                                        />
                                        Secure hosted checkout via{' '}
                                        {order.payment.provider_label ??
                                            'our payment provider'}
                                        . You’ll return here after paying.
                                    </p>
                                )}

                            {(isExpired || isCancelled) && (
                                <div className="vc-order-payment-actions">
                                    <Link href="/shop" className="vc-pill">
                                        Place a new order
                                        <ArrowRight
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    </Link>
                                </div>
                            )}
                        </div>
                        <span className="vc-order-payment-tag">
                            {presentation.tag}
                        </span>
                    </div>

                    <div className="vc-order-layout">
                        <div className="vc-order-main">
                            <section
                                className="vc-order-card"
                                aria-labelledby="order-items-title"
                            >
                                <h2 id="order-items-title">Items</h2>
                                <ul className="vc-order-items">
                                    {order.items.map((item) => (
                                        <li
                                            key={item.id}
                                            className="vc-order-item"
                                        >
                                            <span className="vc-order-item-media">
                                                <ProductImage
                                                    image={item.image}
                                                    sizes="72px"
                                                    alt={item.product_name}
                                                />
                                            </span>
                                            <span className="vc-order-item-info">
                                                {item.product_url ? (
                                                    <Link
                                                        href={item.product_url}
                                                        className="vc-order-item-name"
                                                    >
                                                        {item.product_name}
                                                    </Link>
                                                ) : (
                                                    <span className="vc-order-item-name">
                                                        {item.product_name}
                                                    </span>
                                                )}
                                                <small>
                                                    {item.variant_name ??
                                                        'Default'}
                                                    {item.variant_name
                                                        ? ' · '
                                                        : ''}
                                                    {item.sku}
                                                </small>
                                                <small>
                                                    Qty {item.quantity} ×{' '}
                                                    {item.unit_price_label}
                                                </small>
                                            </span>
                                            <span className="vc-order-item-price">
                                                {item.line_total_label}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </section>

                            <section
                                className="vc-order-card"
                                aria-labelledby="order-delivery-title"
                            >
                                <h2 id="order-delivery-title">
                                    {isPickup
                                        ? 'Pickup details'
                                        : 'Delivery details'}
                                </h2>
                                <div className="vc-order-details">
                                    <div className="vc-order-detail">
                                        <span
                                            className="vc-order-detail-icon"
                                            aria-hidden="true"
                                        >
                                            {isPickup ? (
                                                <Store className="size-4" />
                                            ) : (
                                                <MapPin className="size-4" />
                                            )}
                                        </span>
                                        <div>
                                            <p className="vc-order-detail-label">
                                                {isPickup
                                                    ? 'Collect from'
                                                    : 'Delivering to'}
                                            </p>
                                            {isPickup && pickupDetails ? (
                                                <>
                                                    <p className="vc-order-detail-value">
                                                        {pickupDetails.name}
                                                    </p>
                                                    <p className="vc-order-detail-copy">
                                                        {pickupDetails.address}
                                                        {pickupDetails.city
                                                            ? `, ${pickupDetails.city}`
                                                            : ''}
                                                    </p>
                                                    {pickupDetails.phone && (
                                                        <p className="vc-order-detail-copy">
                                                            {
                                                                pickupDetails.phone
                                                            }
                                                        </p>
                                                    )}
                                                </>
                                            ) : (
                                                <>
                                                    <p className="vc-order-detail-value">
                                                        {order.address.name}
                                                    </p>
                                                    <p className="vc-order-detail-copy">
                                                        {
                                                            order.address
                                                                .formatted
                                                        }
                                                    </p>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                    <div className="vc-order-detail">
                                        <span
                                            className="vc-order-detail-icon"
                                            aria-hidden="true"
                                        >
                                            <Phone className="size-4" />
                                        </span>
                                        <div>
                                            <p className="vc-order-detail-label">
                                                Contact
                                            </p>
                                            <p className="vc-order-detail-copy">
                                                {order.address.phone}
                                            </p>
                                            <p className="vc-order-detail-copy">
                                                {order.address.email}
                                            </p>
                                        </div>
                                    </div>
                                    {order.address.notes && (
                                        <div className="vc-order-detail">
                                            <span
                                                className="vc-order-detail-icon"
                                                aria-hidden="true"
                                            >
                                                <ShoppingBag className="size-4" />
                                            </span>
                                            <div>
                                                <p className="vc-order-detail-label">
                                                    {isPickup
                                                        ? 'Order notes'
                                                        : 'Delivery notes'}
                                                </p>
                                                <p className="vc-order-detail-copy">
                                                    {order.address.notes}
                                                </p>
                                            </div>
                                        </div>
                                    )}
                                    <div className="vc-order-detail">
                                        <span
                                            className="vc-order-detail-icon"
                                            aria-hidden="true"
                                        >
                                            {isPickup ? (
                                                <Clock3 className="size-4" />
                                            ) : (
                                                <Truck className="size-4" />
                                            )}
                                        </span>
                                        <div>
                                            <p className="vc-order-detail-label">
                                                {isPickup
                                                    ? 'Collection'
                                                    : 'Estimated delivery'}
                                            </p>
                                            <p className="vc-order-detail-copy">
                                                {isPickup
                                                    ? 'We will email you when your order is ready to collect at the store.'
                                                    : `${order.delivery.eta_label ?? 'Confirmed by email'}${order.delivery.provider_label ? ` via ${order.delivery.provider_label}` : ''}`}
                                            </p>
                                        </div>
                                    </div>
                                    {isPendingPayment &&
                                        order.stock_reserved_until_label && (
                                            <div className="vc-order-detail">
                                                <span
                                                    className="vc-order-detail-icon"
                                                    aria-hidden="true"
                                                >
                                                    <Clock3 className="size-4" />
                                                </span>
                                                <div>
                                                    <p className="vc-order-detail-label">
                                                        Items reserved until
                                                    </p>
                                                    <p className="vc-order-detail-copy">
                                                        {
                                                            order.stock_reserved_until_label
                                                        }
                                                        . After that we release
                                                        the stock if the order
                                                        is still unpaid.
                                                    </p>
                                                </div>
                                            </div>
                                        )}
                                </div>
                            </section>
                        </div>

                        <aside className="vc-order-side">
                            <section
                                className="vc-order-card vc-order-totals"
                                aria-labelledby="order-totals-title"
                            >
                                <h2 id="order-totals-title">Order total</h2>
                                <dl className="vc-cart-summary-rows">
                                    <div>
                                        <dt>Subtotal</dt>
                                        <dd>{order.subtotal_label}</dd>
                                    </div>
                                    <div>
                                        <dt>
                                            {isPickup ? 'Pickup' : 'Delivery'}
                                        </dt>
                                        <dd>
                                            {isPickup
                                                ? 'Free'
                                                : order.delivery_fee_label}
                                        </dd>
                                    </div>
                                </dl>
                                <div className="vc-cart-summary-total">
                                    <span>Total</span>
                                    <strong>{order.total_label}</strong>
                                </div>
                                <p className="vc-checkout-note">
                                    We sent a copy of this order to{' '}
                                    <strong>{order.customer.email}</strong>.
                                    If you don’t see it, check your Spam or Junk
                                    folder and mark Vape Circuit as “Not spam” —
                                    order updates can land there too. Keep the
                                    link to this page private — anyone with it
                                    can view the order.
                                </p>
                                <Link
                                    href="/shop"
                                    className="vc-pill vc-pill--block"
                                >
                                    Continue shopping
                                    <ArrowRight
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </Link>
                                <a
                                    href={`mailto:${contactEmail}?subject=${encodeURIComponent(`Order ${order.order_number}`)}`}
                                    className="vc-order-help"
                                >
                                    <Mail
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    Questions? Email {contactEmail}
                                </a>
                            </section>
                        </aside>
                    </div>
                </div>
            </section>
        </StorefrontLayout>
    );
}
