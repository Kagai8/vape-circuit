import { SeoHead } from '@/components/seo-head';
import { ProductImage } from '@/components/storefront/product-image';
import { Alert } from '@/components/ui/alert';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import StorefrontLayout from '@/layouts/storefront-layout';
import type {
    CheckoutPageProps,
    CheckoutQuoteResponse,
    CheckoutTotals,
    DeliveryQuotePayload,
} from '@/types/checkout';
import { Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Clock3,
    MapPin,
    RefreshCw,
    ShieldCheck,
    Truck,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

interface QuoteState {
    status: 'idle' | 'loading' | 'ready' | 'error';
    quote: DeliveryQuotePayload | null;
    totals: CheckoutTotals | null;
    error: string | null;
    fieldErrors: Record<string, string>;
}

const IDLE_QUOTE: QuoteState = {
    status: 'idle',
    quote: null,
    totals: null,
    error: null,
    fieldErrors: {},
};

const QUOTE_FALLBACK_ERROR =
    'We could not calculate delivery for this address right now. Please try again.';

function csrfToken(): string {
    return (
        document
            .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

function formatCountdown(totalSeconds: number): string {
    const safe = Math.max(0, totalSeconds);
    const minutes = Math.floor(safe / 60);
    const seconds = safe % 60;

    return `${minutes}:${seconds.toString().padStart(2, '0')}`;
}

export default function Checkout({
    cart,
    defaults,
    idempotency_key,
    reservation_minutes,
}: CheckoutPageProps) {
    const form = useForm({
        idempotency_key,
        customer_name: defaults.customer_name,
        customer_email: defaults.customer_email,
        customer_phone: defaults.customer_phone ?? '',
        address_line1: defaults.address_line1 ?? '',
        address_line2: defaults.address_line2 ?? '',
        area: defaults.area ?? '',
        city: defaults.city || 'Nairobi',
        postal_code: defaults.postal_code ?? '',
        delivery_notes: defaults.delivery_notes ?? '',
    });
    const formRef = useRef(form);
    formRef.current = form;

    const [quoteState, setQuoteState] = useState<QuoteState>(IDLE_QUOTE);
    const [nowMs, setNowMs] = useState(() => Date.now());
    const [summaryOpen, setSummaryOpen] = useState(false);
    const [submitted, setSubmitted] = useState(false);

    const abortRef = useRef<AbortController | null>(null);
    const requestSeqRef = useRef(0);
    const autoRefreshRef = useRef<string | null>(null);
    const previousFieldValuesRef = useRef<Record<string, string>>({
        ...form.data,
    });

    // Clear a field's validation message as soon as the shopper edits it.
    useEffect(() => {
        const previous = previousFieldValuesRef.current;
        const current = formRef.current.data;
        previousFieldValuesRef.current = { ...current };

        const changed = (
            Object.keys(current) as Array<keyof typeof current>
        ).filter((field) => current[field] !== previous[field]);

        if (changed.length === 0) {
            return;
        }

        const activeForm = formRef.current;
        const activeErrors = activeForm.errors as Record<
            string,
            string | undefined
        >;

        changed.forEach((field) => {
            if (activeErrors[String(field)]) {
                (activeForm.clearErrors as (field: string) => void)(field);
            }
        });

        setQuoteState((prev) => {
            const stale = changed.filter(
                (field) => String(field) in prev.fieldErrors,
            );

            if (stale.length === 0) {
                return prev;
            }

            const next = { ...prev.fieldErrors };
            stale.forEach((field) => delete next[String(field)]);

            return { ...prev, fieldErrors: next };
        });
    }, [form.data]);

    const address = useMemo(
        () => ({
            address_line1: form.data.address_line1,
            address_line2: form.data.address_line2,
            area: form.data.area,
            city: form.data.city,
            postal_code: form.data.postal_code,
        }),
        [
            form.data.address_line1,
            form.data.address_line2,
            form.data.area,
            form.data.city,
            form.data.postal_code,
        ],
    );
    const addressKey = JSON.stringify(address);
    const addressComplete =
        address.address_line1.trim().length >= 3 &&
        address.city.trim().length > 0;

    const fetchQuote = useCallback(async (payload: typeof address) => {
        abortRef.current?.abort();
        const controller = new AbortController();
        abortRef.current = controller;
        const seq = ++requestSeqRef.current;

        setQuoteState({
            status: 'loading',
            quote: null,
            totals: null,
            error: null,
            fieldErrors: {},
        });

        try {
            const response = await fetch('/checkout/quote', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload),
                signal: controller.signal,
            });
            const body = (await response.json().catch(() => null)) as {
                quote?: DeliveryQuotePayload;
                totals?: CheckoutTotals;
                message?: string;
                errors?: Record<string, string[]>;
            } | null;

            if (seq !== requestSeqRef.current) {
                return;
            }

            if (response.ok && body?.quote && body?.totals) {
                const data = body as CheckoutQuoteResponse;
                setQuoteState({
                    status: 'ready',
                    quote: data.quote,
                    totals: data.totals,
                    error: null,
                    fieldErrors: {},
                });
                (formRef.current.clearErrors as (field: string) => void)(
                    'delivery',
                );
                return;
            }

            if (response.status === 422) {
                const fieldErrors: Record<string, string> = {};
                Object.entries(body?.errors ?? {}).forEach(
                    ([field, messages]) => {
                        const first = Array.isArray(messages)
                            ? messages[0]
                            : null;

                        if (typeof first === 'string') {
                            fieldErrors[field] = first;
                        }
                    },
                );
                const firstError =
                    Object.values(fieldErrors)[0] ??
                    body?.message ??
                    'Check your delivery address and try again.';

                setQuoteState({
                    status: 'error',
                    quote: null,
                    totals: null,
                    error: firstError,
                    fieldErrors,
                });
                return;
            }

            setQuoteState({
                status: 'error',
                quote: null,
                totals: null,
                error: body?.message ?? QUOTE_FALLBACK_ERROR,
                fieldErrors: {},
            });
        } catch (error) {
            if ((error as Error).name === 'AbortError') {
                return;
            }

            if (seq !== requestSeqRef.current) {
                return;
            }

            setQuoteState({
                status: 'error',
                quote: null,
                totals: null,
                error: QUOTE_FALLBACK_ERROR,
                fieldErrors: {},
            });
        }
    }, []);

    const retryQuote = useCallback(() => {
        if (!addressComplete) {
            return;
        }

        autoRefreshRef.current = null;
        void fetchQuote(address);
    }, [address, addressComplete, fetchQuote]);

    useEffect(() => {
        if (!addressComplete) {
            abortRef.current?.abort();
            requestSeqRef.current += 1;
            autoRefreshRef.current = null;
            setQuoteState(IDLE_QUOTE);
            return;
        }

        const timer = window.setTimeout(() => {
            autoRefreshRef.current = null;
            void fetchQuote(address);
        }, 600);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [addressKey, addressComplete, fetchQuote]);

    useEffect(() => {
        return () => abortRef.current?.abort();
    }, []);

    useEffect(() => {
        if (quoteState.status !== 'ready') {
            return;
        }

        setNowMs(Date.now());
        const timer = window.setInterval(() => setNowMs(Date.now()), 1000);

        return () => window.clearInterval(timer);
    }, [quoteState.status]);

    const expiresAtMs =
        quoteState.status === 'ready' && quoteState.quote
            ? Date.parse(quoteState.quote.expires_at)
            : null;
    const secondsLeft =
        expiresAtMs !== null && !Number.isNaN(expiresAtMs)
            ? Math.max(0, Math.ceil((expiresAtMs - nowMs) / 1000))
            : null;
    const quoteExpired =
        quoteState.status === 'ready' &&
        secondsLeft !== null &&
        secondsLeft <= 0;

    useEffect(() => {
        if (
            quoteExpired &&
            quoteState.quote &&
            addressComplete &&
            autoRefreshRef.current !== quoteState.quote.quote_id
        ) {
            autoRefreshRef.current = quoteState.quote.quote_id;
            void fetchQuote(address);
        }
    }, [quoteExpired, quoteState.quote, addressComplete, address, fetchQuote]);

    const totals = quoteState.status === 'ready' ? quoteState.totals : null;
    const totalLabel = totals?.total_label ?? cart.subtotal_label;
    const quoteReady =
        quoteState.status === 'ready' &&
        quoteState.quote !== null &&
        !quoteExpired;
    const canPlaceOrder = quoteReady && !form.processing;

    const errors = form.errors as Record<string, string | undefined>;
    const cartError = errors.cart;
    const deliveryError = errors.delivery;

    const fieldError = (field: keyof typeof form.data): string | undefined =>
        form.errors[field] ?? quoteState.fieldErrors[field];

    const placeOrder = (event?: FormEvent<HTMLFormElement>) => {
        event?.preventDefault();
        setSubmitted(true);

        if (!canPlaceOrder || form.processing) {
            return;
        }

        setSummaryOpen(false);
        form.post('/checkout', {
            preserveScroll: true,
            onError: () => {
                window.setTimeout(() => {
                    const target =
                        document.querySelector<HTMLElement>(
                            '[aria-invalid="true"]',
                        ) ??
                        document.querySelector<HTMLElement>(
                            '[data-checkout-error]',
                        );
                    target?.focus?.();
                }, 80);
            },
        });
    };

    const quoteBlock = (
        <div className={`vc-quote is-${quoteState.status}`} aria-live="polite">
            {quoteState.status === 'idle' && (
                <>
                    <span className="vc-quote-icon" aria-hidden="true">
                        <Truck className="size-4" />
                    </span>
                    <div>
                        <p className="vc-quote-title">Delivery estimate</p>
                        <p className="vc-quote-copy">
                            Enter your street address and city and we will
                            calculate the delivery fee and ETA.
                        </p>
                    </div>
                </>
            )}

            {quoteState.status === 'loading' && (
                <>
                    <span className="vc-quote-icon" aria-hidden="true">
                        <Spinner />
                    </span>
                    <div>
                        <p className="vc-quote-title">Calculating delivery…</p>
                        <p className="vc-quote-copy">
                            Checking fee and ETA for this address.
                        </p>
                    </div>
                </>
            )}

            {quoteState.status === 'ready' && quoteState.quote && (
                <>
                    <span className="vc-quote-icon" aria-hidden="true">
                        <Truck className="size-4" />
                    </span>
                    <div className="vc-quote-body">
                        <div className="vc-quote-row">
                            <p className="vc-quote-title">Delivery</p>
                            <strong className="vc-quote-fee">
                                {quoteState.quote.fee_label}
                            </strong>
                        </div>
                        <p className="vc-quote-meta">
                            <Clock3 aria-hidden="true" className="size-3.5" />
                            {quoteState.quote.eta_label} ·{' '}
                            {quoteState.quote.provider_label}
                        </p>
                        <p className="vc-quote-expiry">
                            {secondsLeft !== null
                                ? `Quote valid for ${formatCountdown(secondsLeft)}`
                                : 'Quote valid shortly'}
                            <button
                                type="button"
                                className="vc-quote-refresh"
                                onClick={retryQuote}
                            >
                                <RefreshCw
                                    aria-hidden="true"
                                    className="size-3.5"
                                />
                                Refresh
                            </button>
                        </p>
                    </div>
                </>
            )}

            {quoteState.status === 'error' && (
                <>
                    <span className="vc-quote-icon" aria-hidden="true">
                        <Truck className="size-4" />
                    </span>
                    <div className="vc-quote-body">
                        <p className="vc-quote-title">
                            Delivery estimate unavailable
                        </p>
                        <p className="vc-quote-copy" role="alert">
                            {quoteState.error ?? QUOTE_FALLBACK_ERROR}
                        </p>
                        <button
                            type="button"
                            className="vc-quote-retry"
                            onClick={retryQuote}
                        >
                            <RefreshCw
                                aria-hidden="true"
                                className="size-3.5"
                            />
                            Try again
                        </button>
                    </div>
                </>
            )}
        </div>
    );

    const summaryContent = (
        <>
            <div className="vc-checkout-summary-head">
                <h2>Order summary</h2>
                <Link href="/cart">Edit cart</Link>
            </div>

            <ul className="vc-checkout-items">
                {cart.items.map((line) => (
                    <li key={line.id} className="vc-checkout-item">
                        <span className="vc-checkout-item-media">
                            <ProductImage
                                image={line.image}
                                sizes="56px"
                                alt={line.product_name}
                            />
                        </span>
                        <span className="vc-checkout-item-info">
                            <Link href={line.product_url}>
                                {line.product_name}
                            </Link>
                            <small>
                                {line.variant_name ?? 'Default'} · Qty{' '}
                                {line.quantity}
                            </small>
                        </span>
                        <span className="vc-checkout-item-price">
                            {line.line_total_label}
                        </span>
                    </li>
                ))}
            </ul>

            <dl className="vc-cart-summary-rows">
                <div>
                    <dt>Subtotal</dt>
                    <dd>{totals?.subtotal_label ?? cart.subtotal_label}</dd>
                </div>
                <div>
                    <dt>Delivery</dt>
                    <dd>
                        {totals ? (
                            totals.delivery_fee_label
                        ) : (
                            <span className="vc-pending">
                                {quoteState.status === 'loading'
                                    ? 'Calculating…'
                                    : 'Pending quote'}
                            </span>
                        )}
                    </dd>
                </div>
            </dl>
            <div className="vc-cart-summary-total">
                <span>Total</span>
                <strong>{totalLabel}</strong>
            </div>

            {deliveryError && (
                <Alert
                    variant="danger"
                    title="Delivery estimate failed"
                    className="mt-1"
                >
                    <div className="grid gap-2">
                        <span>{deliveryError}</span>
                        <button
                            type="button"
                            className="vc-quote-retry justify-self-start"
                            onClick={retryQuote}
                        >
                            <RefreshCw
                                aria-hidden="true"
                                className="size-3.5"
                            />
                            Refresh quote
                        </button>
                    </div>
                </Alert>
            )}

            <p className="vc-checkout-reserve">
                <ShieldCheck aria-hidden="true" className="size-4" />
                Items are reserved for {reservation_minutes} minutes once you
                place your order. Stock and prices are confirmed at that moment.
            </p>

            <button
                type="submit"
                className="vc-pill vc-pill--block"
                disabled={!canPlaceOrder}
                aria-disabled={!canPlaceOrder}
            >
                {form.processing ? (
                    <>
                        <Spinner />
                        Placing order…
                    </>
                ) : (
                    `Place order · ${totalLabel}`
                )}
            </button>
            {!quoteReady && !form.processing && (
                <p className="vc-checkout-hint" role="status">
                    {quoteState.status === 'loading'
                        ? 'Waiting for your delivery estimate…'
                        : quoteState.status === 'error'
                          ? 'Refresh the delivery estimate to place your order.'
                          : 'Add your address for a delivery estimate to place your order.'}
                </p>
            )}
            {submitted && Object.keys(form.errors).length > 0 && (
                <p
                    className="vc-checkout-hint is-error"
                    role="alert"
                    data-checkout-error
                    tabIndex={-1}
                >
                    Please fix the highlighted fields above.
                </p>
            )}
            <p className="vc-checkout-note">
                After you place your order you’ll head to a secure hosted
                checkout to pay. We email your confirmation and payment link to{' '}
                <strong>
                    {form.data.customer_email || 'your email address'}
                </strong>
                .
            </p>
        </>
    );

    return (
        <StorefrontLayout>
            <SeoHead
                title="Checkout"
                description="Complete your Vape Circuit order and get a delivery estimate."
                noindex
            />

            <section className="vc-checkout-page vc-surface">
                <div className="vc-wrap">
                    <header className="vc-checkout-head">
                        <div>
                            <p className="vc-mono">Checkout</p>
                            <h1>Checkout</h1>
                            <p className="vc-cart-head-sub">
                                Contact, delivery address and a live delivery
                                estimate. Takes about a minute.
                            </p>
                        </div>
                        <Link href="/cart" className="vc-checkout-back">
                            <ArrowLeft aria-hidden="true" className="size-4" />
                            Back to cart
                        </Link>
                    </header>

                    <form
                        onSubmit={placeOrder}
                        noValidate
                        className="vc-checkout-form"
                    >
                        <div className="vc-checkout-layout">
                            <div className="vc-checkout-main">
                                {cartError && (
                                    <Alert
                                        variant="danger"
                                        title="Your cart needs attention"
                                        data-checkout-error
                                        tabIndex={-1}
                                    >
                                        <div className="grid gap-2">
                                            <span>{cartError}</span>
                                            <Link
                                                href="/cart"
                                                className="font-semibold underline underline-offset-4"
                                            >
                                                Review your cart
                                            </Link>
                                        </div>
                                    </Alert>
                                )}

                                <fieldset className="vc-checkout-card">
                                    <legend>
                                        <span className="vc-checkout-step">
                                            01
                                        </span>
                                        Contact details
                                    </legend>
                                    <p className="vc-checkout-card-copy">
                                        We use these to confirm your order and
                                        arrange delivery.
                                    </p>
                                    <div className="vc-checkout-grid">
                                        <Field
                                            label="Full name"
                                            htmlFor="customer_name"
                                            required
                                            error={fieldError('customer_name')}
                                            className="vc-checkout-span-2"
                                        >
                                            <Input
                                                id="customer_name"
                                                name="customer_name"
                                                autoComplete="name"
                                                value={form.data.customer_name}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'customer_name',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    fieldError('customer_name')
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Email"
                                            htmlFor="customer_email"
                                            required
                                            error={fieldError('customer_email')}
                                            hint="Your order confirmation and payment link go here."
                                        >
                                            <Input
                                                id="customer_email"
                                                name="customer_email"
                                                type="email"
                                                inputMode="email"
                                                autoComplete="email"
                                                value={form.data.customer_email}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'customer_email',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    fieldError('customer_email')
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Mobile number"
                                            htmlFor="customer_phone"
                                            required
                                            error={fieldError('customer_phone')}
                                            hint="Kenyan mobile, e.g. 0712 345 678."
                                        >
                                            <Input
                                                id="customer_phone"
                                                name="customer_phone"
                                                type="tel"
                                                inputMode="tel"
                                                autoComplete="tel"
                                                placeholder="0712 345 678"
                                                value={form.data.customer_phone}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'customer_phone',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    fieldError('customer_phone')
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                    </div>
                                </fieldset>

                                <fieldset className="vc-checkout-card">
                                    <legend>
                                        <span className="vc-checkout-step">
                                            02
                                        </span>
                                        Delivery address
                                    </legend>
                                    <p className="vc-checkout-card-copy">
                                        <MapPin
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        As soon as the street and city are
                                        filled in we fetch a delivery fee and
                                        ETA.
                                    </p>
                                    <div className="vc-checkout-grid">
                                        <Field
                                            label="Street address"
                                            htmlFor="address_line1"
                                            required
                                            error={fieldError('address_line1')}
                                            className="vc-checkout-span-2"
                                        >
                                            <Input
                                                id="address_line1"
                                                name="address_line1"
                                                autoComplete="address-line1"
                                                placeholder="Street, building, house or apartment number"
                                                value={form.data.address_line1}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'address_line1',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    fieldError('address_line1')
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Apartment, suite or landmark"
                                            htmlFor="address_line2"
                                            optional
                                            error={fieldError('address_line2')}
                                            className="vc-checkout-span-2"
                                        >
                                            <Input
                                                id="address_line2"
                                                name="address_line2"
                                                autoComplete="address-line2"
                                                value={form.data.address_line2}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'address_line2',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    fieldError('address_line2')
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Area or estate"
                                            htmlFor="area"
                                            optional
                                            error={fieldError('area')}
                                        >
                                            <Input
                                                id="area"
                                                name="area"
                                                placeholder="e.g. Westlands"
                                                value={form.data.area}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'area',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    fieldError('area')
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="City"
                                            htmlFor="city"
                                            required
                                            error={fieldError('city')}
                                        >
                                            <Input
                                                id="city"
                                                name="city"
                                                autoComplete="address-level2"
                                                value={form.data.city}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'city',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    fieldError('city')
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Postal code"
                                            htmlFor="postal_code"
                                            optional
                                            error={fieldError('postal_code')}
                                            hint="5 digits if you know it, e.g. 00100."
                                            className="vc-checkout-span-2"
                                        >
                                            <Input
                                                id="postal_code"
                                                name="postal_code"
                                                inputMode="numeric"
                                                autoComplete="postal-code"
                                                maxLength={5}
                                                value={form.data.postal_code}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'postal_code',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    fieldError('postal_code')
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                    </div>

                                    <div className="vc-checkout-mobile-quote">
                                        {quoteBlock}
                                    </div>
                                </fieldset>

                                <fieldset className="vc-checkout-card">
                                    <legend>
                                        <span className="vc-checkout-step">
                                            03
                                        </span>
                                        Delivery notes
                                    </legend>
                                    <p className="vc-checkout-card-copy">
                                        Optional — anything the rider should
                                        know, like a gate colour or best time to
                                        call.
                                    </p>
                                    <Field
                                        htmlFor="delivery_notes"
                                        error={fieldError('delivery_notes')}
                                    >
                                        <Textarea
                                            id="delivery_notes"
                                            name="delivery_notes"
                                            rows={3}
                                            maxLength={1000}
                                            placeholder="e.g. Call on arrival, black gate next to the pharmacy"
                                            value={form.data.delivery_notes}
                                            onChange={(event) =>
                                                form.setData(
                                                    'delivery_notes',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                fieldError('delivery_notes')
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                </fieldset>
                            </div>

                            <aside
                                className="vc-checkout-side"
                                aria-label="Order summary"
                            >
                                <div className="vc-checkout-summary">
                                    <div className="vc-checkout-summary-quote">
                                        {quoteBlock}
                                    </div>
                                    {summaryContent}
                                </div>
                            </aside>
                        </div>

                        <div className="vc-checkout-sticky">
                            <div className="vc-checkout-sticky-total">
                                <span>Total</span>
                                <strong>{totalLabel}</strong>
                            </div>
                            <div className="vc-checkout-sticky-actions">
                                <button
                                    type="button"
                                    className="vc-checkout-sticky-summary"
                                    onClick={() => setSummaryOpen(true)}
                                >
                                    Summary
                                </button>
                                <button
                                    type="submit"
                                    className="vc-pill"
                                    disabled={!canPlaceOrder}
                                    aria-disabled={!canPlaceOrder}
                                >
                                    {form.processing ? (
                                        <>
                                            <Spinner />
                                            Placing…
                                        </>
                                    ) : (
                                        'Place order'
                                    )}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </section>

            <Sheet open={summaryOpen} onOpenChange={setSummaryOpen}>
                <SheetContent
                    side="bottom"
                    className="vc-checkout-sheet vc-surface"
                >
                    <SheetHeader>
                        <p className="vc-mono">Checkout</p>
                        <SheetTitle>Order summary</SheetTitle>
                        <SheetDescription className="sr-only">
                            Items, totals and delivery estimate for this order.
                        </SheetDescription>
                    </SheetHeader>
                    <div className="vc-checkout-sheet-body">
                        <div className="vc-checkout-sheet-quote">
                            {quoteBlock}
                        </div>
                        <ul className="vc-checkout-items">
                            {cart.items.map((line) => (
                                <li key={line.id} className="vc-checkout-item">
                                    <span className="vc-checkout-item-media">
                                        <ProductImage
                                            image={line.image}
                                            sizes="56px"
                                            alt={line.product_name}
                                        />
                                    </span>
                                    <span className="vc-checkout-item-info">
                                        <span>{line.product_name}</span>
                                        <small>
                                            {line.variant_name ?? 'Default'} ·
                                            Qty {line.quantity}
                                        </small>
                                    </span>
                                    <span className="vc-checkout-item-price">
                                        {line.line_total_label}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <dl className="vc-cart-summary-rows">
                            <div>
                                <dt>Subtotal</dt>
                                <dd>
                                    {totals?.subtotal_label ??
                                        cart.subtotal_label}
                                </dd>
                            </div>
                            <div>
                                <dt>Delivery</dt>
                                <dd>
                                    {totals ? (
                                        totals.delivery_fee_label
                                    ) : (
                                        <span className="vc-pending">
                                            Pending quote
                                        </span>
                                    )}
                                </dd>
                            </div>
                        </dl>
                        <div className="vc-cart-summary-total">
                            <span>Total</span>
                            <strong>{totalLabel}</strong>
                        </div>
                        <button
                            type="button"
                            className="vc-pill vc-pill--block"
                            onClick={() => setSummaryOpen(false)}
                        >
                            Continue
                        </button>
                    </div>
                </SheetContent>
            </Sheet>
        </StorefrontLayout>
    );
}
