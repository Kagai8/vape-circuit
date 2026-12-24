import { SeoHead } from '@/components/seo-head';
import {
    LocationPicker,
    type PickedPlace,
} from '@/components/storefront/location-picker';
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
import { trackAddShippingInfo, trackBeginCheckout } from '@/lib/analytics';
import { formatPickupAddress } from '@/lib/pickup';
import type {
    CheckoutPageProps,
    CheckoutQuoteResponse,
    CheckoutTotals,
    DeliveryMethod,
    DeliveryQuotePayload,
} from '@/types/checkout';
import { Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Banknote,
    Check,
    Clock3,
    CreditCard,
    LocateFixed,
    MapPin,
    RefreshCw,
    Search,
    ShieldCheck,
    Smartphone,
    Store,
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

type PaymentMethod = 'mpesa' | 'card' | 'cod';

function initialPaymentMethod(
    options: CheckoutPageProps['payment_options'],
): PaymentMethod {
    if (options.online_available) {
        return 'mpesa';
    }

    if (options.cod_enabled) {
        return 'cod';
    }

    return 'mpesa';
}

export default function Checkout({
    cart,
    defaults,
    idempotency_key,
    reservation_minutes,
    delivery_options,
    payment_options,
}: CheckoutPageProps) {
    const deliveryEnabled = delivery_options.enabled;
    const form = useForm({
        idempotency_key,
        delivery_method: (deliveryEnabled
            ? 'delivery'
            : 'pickup') as DeliveryMethod,
        payment_method: initialPaymentMethod(payment_options),
        customer_name: defaults.customer_name,
        customer_email: defaults.customer_email,
        customer_phone: defaults.customer_phone ?? '',
        address_line1: defaults.address_line1 ?? '',
        address_line2: defaults.address_line2 ?? '',
        area: defaults.area ?? '',
        city: defaults.city || 'Nairobi',
        postal_code: defaults.postal_code ?? '',
        latitude: '',
        longitude: '',
        delivery_notes: defaults.delivery_notes ?? '',
    });
    const formRef = useRef(form);
    formRef.current = form;

    const [quoteState, setQuoteState] = useState<QuoteState>(IDLE_QUOTE);
    const [nowMs, setNowMs] = useState(() => Date.now());
    const [summaryOpen, setSummaryOpen] = useState(false);
    const [submitted, setSubmitted] = useState(false);
    const [addressSearch, setAddressSearch] = useState(
        defaults.address_line1 ?? '',
    );
    const [suggestions, setSuggestions] = useState<PickedPlace[]>([]);
    const [searching, setSearching] = useState(false);
    const [searchOpen, setSearchOpen] = useState(false);
    const [geoLoading, setGeoLoading] = useState(false);
    const [geoError, setGeoError] = useState<string | null>(null);
    const [manualMode, setManualMode] = useState(false);
    const [searchCompleted, setSearchCompleted] = useState(false);

    const searchInputRef = useRef<HTMLInputElement | null>(null);
    const abortRef = useRef<AbortController | null>(null);
    const requestSeqRef = useRef(0);
    const autoRefreshRef = useRef<string | null>(null);
    const previousFieldValuesRef = useRef<Record<string, string>>({
        ...form.data,
    });
    const beginCheckoutTrackedRef = useRef(false);
    const shippingTrackedRef = useRef<string | null>(null);
    const isPickup = form.data.delivery_method === 'pickup';
    const paymentMethod = form.data.payment_method;
    const isCod = paymentMethod === 'cod';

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
            latitude: form.data.latitude,
            longitude: form.data.longitude,
        }),
        [
            form.data.address_line1,
            form.data.address_line2,
            form.data.area,
            form.data.city,
            form.data.postal_code,
            form.data.latitude,
            form.data.longitude,
        ],
    );
    const addressComplete =
        isPickup ||
        (address.address_line1.trim().length >= 3 &&
            address.city.trim().length > 0);
    const quotePayload = useMemo(
        () =>
            isPickup
                ? { delivery_method: 'pickup' as const }
                : {
                      delivery_method: 'delivery' as const,
                      address_line1: address.address_line1,
                      address_line2: address.address_line2,
                      area: address.area,
                      city: address.city,
                      postal_code: address.postal_code,
                      ...(address.latitude !== '' && address.longitude !== ''
                          ? {
                                latitude: Number(address.latitude),
                                longitude: Number(address.longitude),
                            }
                          : {}),
                  },
        [isPickup, address],
    );
    const quoteKey = JSON.stringify(quotePayload);

    const analyticsItems = useMemo(
        () =>
            cart.items.map((line) => ({
                item_id: line.sku || String(line.variant_id),
                item_name: line.product_name,
                item_variant: line.variant_name,
                price: line.unit_price,
                quantity: line.quantity,
            })),
        [cart.items],
    );

    useEffect(() => {
        if (beginCheckoutTrackedRef.current) {
            return;
        }

        beginCheckoutTrackedRef.current = true;
        trackBeginCheckout(analyticsItems, cart.subtotal);
    }, [analyticsItems, cart.subtotal]);

    const fetchQuote = useCallback(async (payload: typeof quotePayload) => {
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
        void fetchQuote(quotePayload);
    }, [quotePayload, addressComplete, fetchQuote]);

    useEffect(() => {
        if (!addressComplete) {
            abortRef.current?.abort();
            requestSeqRef.current += 1;
            autoRefreshRef.current = null;
            setQuoteState(IDLE_QUOTE);
            return;
        }

        const timer = window.setTimeout(
            () => {
                autoRefreshRef.current = null;
                void fetchQuote(quotePayload);
            },
            isPickup ? 0 : 600,
        );

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [quoteKey, addressComplete, fetchQuote]);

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
            void fetchQuote(quotePayload);
        }
    }, [
        quoteExpired,
        quoteState.quote,
        addressComplete,
        quotePayload,
        fetchQuote,
    ]);

    const totals = quoteState.status === 'ready' ? quoteState.totals : null;
    const totalLabel = totals?.total_label ?? cart.subtotal_label;
    const quoteReady =
        quoteState.status === 'ready' &&
        quoteState.quote !== null &&
        !quoteExpired;
    const canPlaceOrder = quoteReady && !form.processing;

    useEffect(() => {
        if (!quoteReady || !quoteState.quote) {
            return;
        }

        const tier =
            form.data.delivery_method === 'pickup'
                ? 'Pickup from store'
                : quoteState.quote.provider_label;
        const trackingKey = `${form.data.delivery_method}:${tier}`;

        if (shippingTrackedRef.current === trackingKey) {
            return;
        }

        shippingTrackedRef.current = trackingKey;
        trackAddShippingInfo(
            analyticsItems,
            tier,
            totals?.total ?? cart.subtotal,
        );
    }, [
        quoteReady,
        quoteState.quote,
        form.data.delivery_method,
        analyticsItems,
        totals?.total,
        cart.subtotal,
    ]);

    const clearAddressFields = useCallback(() => {
        formRef.current.setData((data) => ({
            ...data,
            address_line1: '',
            address_line2: '',
            area: '',
            postal_code: '',
            latitude: '',
            longitude: '',
        }));
        (formRef.current.clearErrors as (...fields: string[]) => void)(
            'address_line1',
            'address_line2',
            'area',
            'city',
            'postal_code',
            'latitude',
            'longitude',
        );
        setGeoError(null);
    }, []);

    const applyPlace = useCallback(
        (place: PickedPlace, keepManualMode = false) => {
            formRef.current.setData((data) => ({
                ...data,
                address_line1: place.line1 || data.address_line1,
                area: place.area || data.area,
                city: place.city || data.city,
                postal_code: place.postal_code || data.postal_code,
                latitude: String(place.latitude),
                longitude: String(place.longitude),
            }));
            if (place.label) {
                setAddressSearch(place.line1 || place.label);
            }
            (formRef.current.clearErrors as (...fields: string[]) => void)(
                'address_line1',
                'city',
                'latitude',
                'longitude',
            );
            setManualMode(keepManualMode);
            setSuggestions([]);
            setSearchOpen(false);
            setGeoError(null);
        },
        [],
    );

    const reverseGeocode = useCallback(
        async (
            latitude: number,
            longitude: number,
            keepManualMode = false,
        ): Promise<boolean> => {
            try {
                const response = await fetch(
                    `/locations/reverse?latitude=${encodeURIComponent(latitude)}&longitude=${encodeURIComponent(longitude)}`,
                    {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    },
                );
                const body = (await response.json().catch(() => null)) as {
                    result?: PickedPlace | null;
                } | null;

                if (response.ok && body?.result) {
                    applyPlace(body.result, keepManualMode);
                    return true;
                }
            } catch {
                // Keep the coordinates even when lookup of the street name fails.
            }

            return false;
        },
        [applyPlace],
    );

    const resetAddress = () => {
        clearAddressFields();
        setAddressSearch('');
        setSuggestions([]);
        setSearchOpen(true);
        setSearchCompleted(false);
        setManualMode(false);
        window.setTimeout(() => searchInputRef.current?.focus(), 0);
    };

    const openManualEntry = () => {
        const query = addressSearch.trim();

        if (formRef.current.data.address_line1.trim() === '' && query !== '') {
            formRef.current.setData('address_line1', query);
        }

        setManualMode(true);
        setSuggestions([]);
        setSearchOpen(false);
        setGeoError(null);
        if (formRef.current.data.city.trim() === '') {
            formRef.current.setData('city', 'Nairobi');
        }
    };

    const backToSearch = () => {
        setManualMode(false);
        setGeoError(null);
        window.setTimeout(() => searchInputRef.current?.focus(), 0);
    };

    const setManualField = (
        field:
            'address_line1' | 'address_line2' | 'area' | 'city' | 'postal_code',
        value: string,
    ) => {
        formRef.current.setData((data) => ({
            ...data,
            [field]: value,
            ...(field === 'address_line2'
                ? {}
                : { latitude: '', longitude: '' }),
        }));
    };

    useEffect(() => {
        const query = addressSearch.trim();

        if (
            query.length < 3 ||
            query === form.data.address_line1 ||
            !searchOpen
        ) {
            setSearching(false);
            setSearchCompleted(false);
            return;
        }

        const controller = new AbortController();
        setSearching(true);
        setSearchCompleted(false);
        const timer = window.setTimeout(async () => {
            try {
                const response = await fetch(
                    `/locations/search?q=${encodeURIComponent(query)}`,
                    {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        signal: controller.signal,
                    },
                );
                const body = (await response.json().catch(() => null)) as {
                    results?: PickedPlace[];
                } | null;

                if (response.ok && !controller.signal.aborted) {
                    setSuggestions(
                        Array.isArray(body?.results) ? body.results : [],
                    );
                    setSearchCompleted(true);
                }
            } catch (error) {
                if ((error as Error).name !== 'AbortError') {
                    setSuggestions([]);
                    setSearchCompleted(true);
                }
            } finally {
                if (!controller.signal.aborted) {
                    setSearching(false);
                }
            }
        }, 450);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [addressSearch, searchOpen, form.data.address_line1]);

    const pickOnMap = useCallback(
        (place: PickedPlace) => {
            formRef.current.setData((data) => ({
                ...data,
                latitude: String(place.latitude),
                longitude: String(place.longitude),
            }));
            void reverseGeocode(place.latitude, place.longitude, true);
        },
        [reverseGeocode],
    );

    const useMyLocation = () => {
        if (!navigator.geolocation) {
            setGeoError(
                'Your browser does not support location sharing. Search for your building or street, or enter your address manually.',
            );
            return;
        }

        setGeoError(null);
        setGeoLoading(true);
        navigator.geolocation.getCurrentPosition(
            (position) => {
                const lat = Number(position.coords.latitude.toFixed(6));
                const lng = Number(position.coords.longitude.toFixed(6));
                formRef.current.setData((data) => ({
                    ...data,
                    address_line1: '',
                    address_line2: '',
                    area: '',
                    postal_code: '',
                    latitude: String(lat),
                    longitude: String(lng),
                }));
                setSuggestions([]);
                setSearchOpen(false);
                void reverseGeocode(lat, lng).then((resolved) => {
                    if (!resolved) {
                        setManualMode(true);
                        setGeoError(
                            'We pinned your location but could not read the street name. Fill in your address details below.',
                        );
                    }
                    setGeoLoading(false);
                });
            },
            () => {
                setGeoError(
                    'We could not access your location. Search for your building or street, or enter your address manually.',
                );
                setGeoLoading(false);
            },
            { enableHighAccuracy: true, timeout: 10000 },
        );
    };

    const setDeliveryMethod = (method: DeliveryMethod) => {
        if (method === 'delivery' && !deliveryEnabled) {
            return;
        }

        if (form.data.delivery_method === method) {
            return;
        }

        form.setData('delivery_method', method);

        if (method === 'pickup') {
            (form.clearErrors as (...fields: string[]) => void)(
                'address_line1',
                'address_line2',
                'area',
                'city',
                'postal_code',
            );
        } else {
            shippingTrackedRef.current = null;
        }
    };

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
                        {isPickup ? (
                            <Store className="size-4" />
                        ) : (
                            <Truck className="size-4" />
                        )}
                    </span>
                    <div>
                        <p className="vc-quote-title">
                            {isPickup ? 'Pickup option' : 'Delivery estimate'}
                        </p>
                        <p className="vc-quote-copy">
                            {isPickup
                                ? 'Choose pickup from the store to continue. No delivery fee applies.'
                                : 'Search for your building, street or area above and we will calculate the delivery fee and ETA.'}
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
                        <p className="vc-quote-title">
                            {isPickup
                                ? 'Preparing pickup option…'
                                : 'Calculating delivery…'}
                        </p>
                        <p className="vc-quote-copy">
                            {isPickup
                                ? 'Checking store pickup availability.'
                                : 'Checking fee and ETA for this address.'}
                        </p>
                    </div>
                </>
            )}

            {quoteState.status === 'ready' && quoteState.quote && (
                <>
                    <span className="vc-quote-icon" aria-hidden="true">
                        {isPickup ? (
                            <Store className="size-4" />
                        ) : (
                            <Truck className="size-4" />
                        )}
                    </span>
                    <div className="vc-quote-body">
                        <div className="vc-quote-row">
                            <p className="vc-quote-title">
                                {isPickup ? 'Pickup from store' : 'Delivery'}
                            </p>
                            <strong className="vc-quote-fee">
                                {quoteState.quote.fee_label}
                            </strong>
                        </div>
                        <p className="vc-quote-meta">
                            <Clock3 aria-hidden="true" className="size-3.5" />
                            {quoteState.quote.eta_label} ·{' '}
                            {quoteState.quote.provider_label}
                            {typeof quoteState.quote.distance_km === 'number' &&
                                !isPickup &&
                                ` · approx. ${quoteState.quote.distance_km.toFixed(1)} km from store`}
                        </p>
                        <p className="vc-quote-expiry">
                            {secondsLeft !== null
                                ? `${isPickup ? 'Option held for' : 'Quote valid for'} ${formatCountdown(secondsLeft)}`
                                : isPickup
                                  ? 'Pickup ready shortly'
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
                        {isPickup ? (
                            <Store className="size-4" />
                        ) : (
                            <Truck className="size-4" />
                        )}
                    </span>
                    <div className="vc-quote-body">
                        <p className="vc-quote-title">
                            {isPickup
                                ? 'Pickup option unavailable'
                                : 'Delivery estimate unavailable'}
                        </p>
                        <p className="vc-quote-copy" role="alert">
                            {quoteState.error ??
                                (isPickup
                                    ? 'We could not prepare pickup right now. Please try again.'
                                    : QUOTE_FALLBACK_ERROR)}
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
                    <dt>{isPickup ? 'Pickup' : 'Delivery'}</dt>
                    <dd>
                        {totals ? (
                            isPickup ? (
                                'Free'
                            ) : (
                                totals.delivery_fee_label
                            )
                        ) : (
                            <span className="vc-pending">
                                {quoteState.status === 'loading'
                                    ? isPickup
                                        ? 'Preparing…'
                                        : 'Calculating…'
                                    : isPickup
                                      ? 'Preparing pickup'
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
                {isCod
                    ? 'Stock and prices are confirmed as soon as you place this order. Pay cash when you receive or collect it.'
                    : `Items are reserved for ${reservation_minutes} minutes once you place your order. Stock and prices are confirmed at that moment.`}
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
                        ? isPickup
                            ? 'Preparing the pickup option…'
                            : 'Waiting for your delivery estimate…'
                        : quoteState.status === 'error'
                          ? isPickup
                              ? 'Refresh the pickup option to place your order.'
                              : 'Refresh the delivery estimate to place your order.'
                          : isPickup
                            ? 'Preparing the pickup option…'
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
                {isCod ? (
                    <>
                        Your order is confirmed immediately — pay cash on{' '}
                        {isPickup ? 'collection' : 'delivery'}. We email your
                        confirmation to{' '}
                        <strong>
                            {form.data.customer_email || 'your email address'}
                        </strong>
                        .
                    </>
                ) : (
                    <>
                        After you place your order you’ll head to a secure{' '}
                        {payment_options.provider} page to pay with{' '}
                        {paymentMethod === 'mpesa' ? 'M-Pesa' : 'card'}. We
                        email your confirmation and payment link to{' '}
                        <strong>
                            {form.data.customer_email || 'your email address'}
                        </strong>
                        .
                    </>
                )}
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
                                Contact, delivery or store pickup and a live
                                delivery estimate. Takes about a minute.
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
                                        arrange delivery or store pickup.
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
                                        Delivery or pickup
                                    </legend>
                                    <p className="vc-checkout-card-copy">
                                        Get it delivered to your door or collect
                                        it yourself from our store — no delivery
                                        fee for pickup.
                                    </p>
                                    <div
                                        className="vc-delivery-options"
                                        role="radiogroup"
                                        aria-label="Delivery method"
                                    >
                                        <button
                                            type="button"
                                            role="radio"
                                            aria-checked={!isPickup}
                                            aria-disabled={!deliveryEnabled}
                                            disabled={!deliveryEnabled}
                                            className={`vc-delivery-option${!isPickup ? 'is-selected' : ''}${!deliveryEnabled ? 'is-disabled' : ''}`}
                                            onClick={() =>
                                                setDeliveryMethod('delivery')
                                            }
                                        >
                                            <span
                                                className="vc-delivery-option-icon"
                                                aria-hidden="true"
                                            >
                                                <Truck className="size-5" />
                                            </span>
                                            <span className="vc-delivery-option-body">
                                                <strong>Deliver to me</strong>
                                                <small>
                                                    {deliveryEnabled
                                                        ? `${delivery_options.provider_label} — fee and ETA for your address at checkout.`
                                                        : 'Delivery is temporarily unavailable — please pick up from the store.'}
                                                </small>
                                            </span>
                                        </button>
                                        <button
                                            type="button"
                                            role="radio"
                                            aria-checked={isPickup}
                                            className={`vc-delivery-option${isPickup ? 'is-selected' : ''}`}
                                            onClick={() =>
                                                setDeliveryMethod('pickup')
                                            }
                                        >
                                            <span
                                                className="vc-delivery-option-icon"
                                                aria-hidden="true"
                                            >
                                                <Store className="size-5" />
                                            </span>
                                            <span className="vc-delivery-option-body">
                                                <strong>
                                                    Pick up from the store
                                                </strong>
                                                <small>
                                                    Collect in person — free, no
                                                    delivery fee.
                                                </small>
                                            </span>
                                        </button>
                                    </div>

                                    {isPickup && (
                                        <div className="vc-pickup-details">
                                            <p className="vc-pickup-details-title">
                                                <Store
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                                Collect from{' '}
                                                {delivery_options.pickup.name}
                                            </p>
                                            <p className="vc-pickup-details-address">
                                                {formatPickupAddress(
                                                    delivery_options.pickup,
                                                )}
                                            </p>
                                            {delivery_options.pickup.phone && (
                                                <p className="vc-pickup-details-meta">
                                                    Phone:{' '}
                                                    {
                                                        delivery_options.pickup
                                                            .phone
                                                    }
                                                </p>
                                            )}
                                            <p className="vc-pickup-details-copy">
                                                Pay online, or choose cash on
                                                collection below, then show your
                                                order confirmation at the store.
                                                We’ll email you when your order
                                                is ready for collection.
                                            </p>
                                        </div>
                                    )}

                                    <div className="vc-checkout-mobile-quote">
                                        {quoteBlock}
                                    </div>
                                </fieldset>

                                {!isPickup && (
                                    <fieldset className="vc-checkout-card">
                                        <legend>
                                            <span className="vc-checkout-step">
                                                03
                                            </span>
                                            Delivery address
                                        </legend>
                                        <p className="vc-checkout-card-copy">
                                            <MapPin
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                            Search for your building, street or
                                            area — or pin your exact spot — and
                                            we’ll work out the delivery fee from
                                            the store.
                                        </p>

                                        {!manualMode && (
                                            <>
                                                <div className="vc-address-search">
                                                    <label
                                                        htmlFor="address_search"
                                                        className="vc-address-search-label"
                                                    >
                                                        Find your address
                                                    </label>
                                                    <div className="vc-address-search-row">
                                                        <div className="vc-address-search-input">
                                                            <Search
                                                                aria-hidden="true"
                                                                className="size-4"
                                                            />
                                                            <Input
                                                                ref={
                                                                    searchInputRef
                                                                }
                                                                id="address_search"
                                                                name="address_search"
                                                                autoComplete="off"
                                                                placeholder="Type your apartment, office, etc."
                                                                value={
                                                                    addressSearch
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) => {
                                                                    const value =
                                                                        event
                                                                            .target
                                                                            .value;
                                                                    setAddressSearch(
                                                                        value,
                                                                    );
                                                                    setSearchOpen(
                                                                        true,
                                                                    );
                                                                    setGeoError(
                                                                        null,
                                                                    );
                                                                    const current =
                                                                        formRef
                                                                            .current
                                                                            .data;
                                                                    if (
                                                                        value !==
                                                                        current.address_line1
                                                                    ) {
                                                                        if (
                                                                            current.address_line1 !==
                                                                                '' ||
                                                                            current.latitude !==
                                                                                '' ||
                                                                            current.longitude !==
                                                                                ''
                                                                        ) {
                                                                            clearAddressFields();
                                                                        }
                                                                    }
                                                                }}
                                                                onFocus={() =>
                                                                    setSearchOpen(
                                                                        true,
                                                                    )
                                                                }
                                                                onKeyDown={(
                                                                    event,
                                                                ) => {
                                                                    if (
                                                                        event.key ===
                                                                        'Enter'
                                                                    ) {
                                                                        event.preventDefault();
                                                                    }
                                                                }}
                                                            />
                                                            {searching && (
                                                                <Spinner />
                                                            )}
                                                        </div>
                                                        <button
                                                            type="button"
                                                            className="vc-map-locate"
                                                            onClick={
                                                                useMyLocation
                                                            }
                                                            disabled={
                                                                geoLoading
                                                            }
                                                        >
                                                            <LocateFixed
                                                                aria-hidden="true"
                                                                className="size-4"
                                                            />
                                                            {geoLoading
                                                                ? 'Locating…'
                                                                : 'Use my location'}
                                                        </button>
                                                    </div>
                                                    {searchOpen &&
                                                        suggestions.length >
                                                            0 && (
                                                            <ul
                                                                className="vc-address-suggestions"
                                                                role="listbox"
                                                                aria-label="Address suggestions"
                                                            >
                                                                {suggestions.map(
                                                                    (
                                                                        suggestion,
                                                                        index,
                                                                    ) => (
                                                                        <li
                                                                            key={`${suggestion.label}-${index}`}
                                                                        >
                                                                            <button
                                                                                type="button"
                                                                                onClick={() =>
                                                                                    applyPlace(
                                                                                        suggestion,
                                                                                    )
                                                                                }
                                                                            >
                                                                                <MapPin
                                                                                    aria-hidden="true"
                                                                                    className="size-4"
                                                                                />
                                                                                <span>
                                                                                    <strong>
                                                                                        {
                                                                                            suggestion.line1
                                                                                        }
                                                                                    </strong>
                                                                                    <small>
                                                                                        {
                                                                                            suggestion.label
                                                                                        }
                                                                                    </small>
                                                                                </span>
                                                                            </button>
                                                                        </li>
                                                                    ),
                                                                )}
                                                            </ul>
                                                        )}
                                                    {searchOpen &&
                                                        !searching &&
                                                        searchCompleted &&
                                                        addressSearch.trim()
                                                            .length >= 3 &&
                                                        addressSearch.trim() !==
                                                            form.data
                                                                .address_line1 &&
                                                        suggestions.length ===
                                                            0 && (
                                                            <p className="vc-address-empty">
                                                                No places
                                                                matched “
                                                                {addressSearch.trim()}
                                                                ”. Try a nearby
                                                                landmark or
                                                                building, or
                                                                enter your
                                                                address
                                                                manually.
                                                            </p>
                                                        )}
                                                </div>

                                                {form.data.address_line1.trim() !==
                                                '' ? (
                                                    <div className="vc-address-selected">
                                                        <span
                                                            className="vc-address-selected-icon"
                                                            aria-hidden="true"
                                                        >
                                                            <MapPin className="size-4" />
                                                        </span>
                                                        <div className="vc-address-selected-body">
                                                            <span className="vc-address-selected-label">
                                                                Delivering to
                                                            </span>
                                                            <strong>
                                                                {
                                                                    form.data
                                                                        .address_line1
                                                                }
                                                            </strong>
                                                            {(form.data.area.trim() !==
                                                                '' ||
                                                                form.data.city.trim() !==
                                                                    '' ||
                                                                form.data.postal_code.trim() !==
                                                                    '') && (
                                                                <small>
                                                                    {[
                                                                        form
                                                                            .data
                                                                            .area,
                                                                        form
                                                                            .data
                                                                            .city,
                                                                        form
                                                                            .data
                                                                            .postal_code,
                                                                    ]
                                                                        .map(
                                                                            (
                                                                                part,
                                                                            ) =>
                                                                                part.trim(),
                                                                        )
                                                                        .filter(
                                                                            Boolean,
                                                                        )
                                                                        .join(
                                                                            ', ',
                                                                        )}
                                                                </small>
                                                            )}
                                                            {form.data
                                                                .latitude !==
                                                                '' &&
                                                                form.data
                                                                    .longitude !==
                                                                    '' && (
                                                                    <span className="vc-address-selected-pin">
                                                                        <Check
                                                                            aria-hidden="true"
                                                                            className="size-3.5"
                                                                        />
                                                                        Exact
                                                                        pin set
                                                                    </span>
                                                                )}
                                                        </div>
                                                        <button
                                                            type="button"
                                                            className="vc-address-change"
                                                            onClick={
                                                                resetAddress
                                                            }
                                                        >
                                                            Change
                                                        </button>
                                                    </div>
                                                ) : (
                                                    <p className="vc-address-empty">
                                                        Start typing above and
                                                        pick your building or
                                                        street from the list.
                                                        We’ll show the exact
                                                        delivery fee as soon as
                                                        you choose one.
                                                    </p>
                                                )}

                                                <button
                                                    type="button"
                                                    className="vc-address-manual-toggle"
                                                    onClick={openManualEntry}
                                                >
                                                    Can’t find your location?
                                                    Enter address manually
                                                </button>
                                            </>
                                        )}

                                        {manualMode && (
                                            <>
                                                <div className="vc-address-manual-head">
                                                    <div>
                                                        <strong>
                                                            Enter your address
                                                            manually
                                                        </strong>
                                                        <p>
                                                            Type your street,
                                                            building or area
                                                            below, or tap the
                                                            map to drop a pin at
                                                            your exact spot.
                                                        </p>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        className="vc-address-search-again"
                                                        onClick={backToSearch}
                                                    >
                                                        Search for a place
                                                        instead
                                                    </button>
                                                </div>
                                                <div className="vc-checkout-grid">
                                                    <Field
                                                        label="Street address"
                                                        htmlFor="address_line1"
                                                        required
                                                        error={fieldError(
                                                            'address_line1',
                                                        )}
                                                        className="vc-checkout-span-2"
                                                    >
                                                        <Input
                                                            id="address_line1"
                                                            name="address_line1"
                                                            autoComplete="address-line1"
                                                            placeholder="Street, building, house or apartment number"
                                                            value={
                                                                form.data
                                                                    .address_line1
                                                            }
                                                            onChange={(event) =>
                                                                setManualField(
                                                                    'address_line1',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            aria-invalid={
                                                                fieldError(
                                                                    'address_line1',
                                                                )
                                                                    ? true
                                                                    : undefined
                                                            }
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Apartment, suite or landmark"
                                                        htmlFor="address_line2"
                                                        optional
                                                        error={fieldError(
                                                            'address_line2',
                                                        )}
                                                        className="vc-checkout-span-2"
                                                    >
                                                        <Input
                                                            id="address_line2"
                                                            name="address_line2"
                                                            autoComplete="address-line2"
                                                            value={
                                                                form.data
                                                                    .address_line2
                                                            }
                                                            onChange={(event) =>
                                                                setManualField(
                                                                    'address_line2',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            aria-invalid={
                                                                fieldError(
                                                                    'address_line2',
                                                                )
                                                                    ? true
                                                                    : undefined
                                                            }
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Area or estate"
                                                        htmlFor="area"
                                                        optional
                                                        error={fieldError(
                                                            'area',
                                                        )}
                                                    >
                                                        <Input
                                                            id="area"
                                                            name="area"
                                                            placeholder="e.g. Westlands"
                                                            value={
                                                                form.data.area
                                                            }
                                                            onChange={(event) =>
                                                                setManualField(
                                                                    'area',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            aria-invalid={
                                                                fieldError(
                                                                    'area',
                                                                )
                                                                    ? true
                                                                    : undefined
                                                            }
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="City"
                                                        htmlFor="city"
                                                        required
                                                        error={fieldError(
                                                            'city',
                                                        )}
                                                    >
                                                        <Input
                                                            id="city"
                                                            name="city"
                                                            autoComplete="address-level2"
                                                            value={
                                                                form.data.city
                                                            }
                                                            onChange={(event) =>
                                                                setManualField(
                                                                    'city',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            aria-invalid={
                                                                fieldError(
                                                                    'city',
                                                                )
                                                                    ? true
                                                                    : undefined
                                                            }
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Postal code"
                                                        htmlFor="postal_code"
                                                        optional
                                                        error={fieldError(
                                                            'postal_code',
                                                        )}
                                                        hint="5 digits if you know it, e.g. 00100."
                                                        className="vc-checkout-span-2"
                                                    >
                                                        <Input
                                                            id="postal_code"
                                                            name="postal_code"
                                                            inputMode="numeric"
                                                            autoComplete="postal-code"
                                                            maxLength={5}
                                                            value={
                                                                form.data
                                                                    .postal_code
                                                            }
                                                            onChange={(event) =>
                                                                setManualField(
                                                                    'postal_code',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            aria-invalid={
                                                                fieldError(
                                                                    'postal_code',
                                                                )
                                                                    ? true
                                                                    : undefined
                                                            }
                                                        />
                                                    </Field>
                                                </div>
                                                <LocationPicker
                                                    latitude={
                                                        form.data.latitude !==
                                                        ''
                                                            ? Number(
                                                                  form.data
                                                                      .latitude,
                                                              )
                                                            : null
                                                    }
                                                    longitude={
                                                        form.data.longitude !==
                                                        ''
                                                            ? Number(
                                                                  form.data
                                                                      .longitude,
                                                              )
                                                            : null
                                                    }
                                                    pickupLatitude={
                                                        delivery_options
                                                            .pickup_coordinates
                                                            .latitude
                                                    }
                                                    pickupLongitude={
                                                        delivery_options
                                                            .pickup_coordinates
                                                            .longitude
                                                    }
                                                    onPick={pickOnMap}
                                                />
                                                {form.data.latitude !== '' &&
                                                    form.data.longitude !==
                                                        '' && (
                                                        <p className="vc-map-coords">
                                                            <Check
                                                                aria-hidden="true"
                                                                className="size-3.5"
                                                            />
                                                            Location pinned at{' '}
                                                            {Number(
                                                                form.data
                                                                    .latitude,
                                                            ).toFixed(5)}
                                                            ,{' '}
                                                            {Number(
                                                                form.data
                                                                    .longitude,
                                                            ).toFixed(5)}
                                                        </p>
                                                    )}
                                                {(fieldError('latitude') ||
                                                    fieldError(
                                                        'longitude',
                                                    )) && (
                                                    <p
                                                        className="vc-checkout-hint is-error"
                                                        role="alert"
                                                    >
                                                        {fieldError(
                                                            'latitude',
                                                        ) ??
                                                            fieldError(
                                                                'longitude',
                                                            )}
                                                    </p>
                                                )}
                                            </>
                                        )}

                                        {geoError && (
                                            <p
                                                className="vc-checkout-hint is-error"
                                                role="alert"
                                            >
                                                {geoError}
                                            </p>
                                        )}
                                    </fieldset>
                                )}

                                <fieldset className="vc-checkout-card">
                                    <legend>
                                        <span className="vc-checkout-step">
                                            04
                                        </span>
                                        Payment method
                                    </legend>
                                    <p className="vc-checkout-card-copy">
                                        Choose how you want to pay. Online
                                        payments are secured by{' '}
                                        {payment_options.provider}.
                                    </p>
                                    <div
                                        className="vc-payment-options"
                                        role="radiogroup"
                                        aria-label="Payment method"
                                    >
                                        {payment_options.methods.map(
                                            (method) => {
                                                const online =
                                                    method.value === 'mpesa' ||
                                                    method.value === 'card';
                                                const disabled =
                                                    method.value === 'cod'
                                                        ? !payment_options.cod_enabled
                                                        : !payment_options.online_available;
                                                const selected =
                                                    paymentMethod ===
                                                    method.value;
                                                const Icon =
                                                    method.value === 'mpesa'
                                                        ? Smartphone
                                                        : method.value ===
                                                            'card'
                                                          ? CreditCard
                                                          : Banknote;

                                                return (
                                                    <button
                                                        key={method.value}
                                                        type="button"
                                                        role="radio"
                                                        aria-checked={selected}
                                                        disabled={disabled}
                                                        className={`vc-payment-option${selected ? 'is-selected' : ''}${disabled ? 'is-disabled' : ''}`}
                                                        onClick={() => {
                                                            if (!disabled) {
                                                                form.setData(
                                                                    'payment_method',
                                                                    method.value,
                                                                );
                                                            }
                                                        }}
                                                    >
                                                        <span
                                                            className="vc-payment-option-icon"
                                                            aria-hidden="true"
                                                        >
                                                            <Icon className="size-5" />
                                                        </span>
                                                        <span className="vc-payment-option-body">
                                                            <strong>
                                                                {method.label}
                                                            </strong>
                                                            <small>
                                                                {disabled
                                                                    ? online
                                                                        ? 'Online payments are unavailable right now.'
                                                                        : 'Cash on delivery is not available right now.'
                                                                    : method.description}
                                                            </small>
                                                        </span>
                                                        <span
                                                            className="vc-payment-option-check"
                                                            aria-hidden="true"
                                                        >
                                                            {selected && (
                                                                <Check className="size-4" />
                                                            )}
                                                        </span>
                                                    </button>
                                                );
                                            },
                                        )}
                                    </div>
                                    {form.errors.payment_method && (
                                        <p
                                            className="vc-checkout-hint is-error"
                                            role="alert"
                                        >
                                            {form.errors.payment_method}
                                        </p>
                                    )}
                                    {isCod && (
                                        <Alert
                                            variant="info"
                                            title="Pay cash on delivery or collection"
                                            className="mt-1"
                                        >
                                            {payment_options.cod_instructions}
                                        </Alert>
                                    )}
                                    {!isCod && (
                                        <p className="vc-payment-secure">
                                            <ShieldCheck
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                            You’ll be taken to a secure{' '}
                                            {payment_options.provider} page to
                                            complete this{' '}
                                            {paymentMethod === 'mpesa'
                                                ? 'M-Pesa'
                                                : 'card'}{' '}
                                            payment after placing your order.
                                        </p>
                                    )}
                                </fieldset>

                                <fieldset className="vc-checkout-card">
                                    <legend>
                                        <span className="vc-checkout-step">
                                            05
                                        </span>
                                        {isPickup
                                            ? 'Order notes'
                                            : 'Delivery notes'}
                                    </legend>
                                    <p className="vc-checkout-card-copy">
                                        {isPickup
                                            ? 'Optional — anything we should know before you collect your order.'
                                            : 'Optional — anything the rider should know, like a gate colour or best time to call.'}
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
                                            placeholder={
                                                isPickup
                                                    ? 'e.g. I will collect around 5pm'
                                                    : 'e.g. Call on arrival, black gate next to the pharmacy'
                                            }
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
                                <dt>{isPickup ? 'Pickup' : 'Delivery'}</dt>
                                <dd>
                                    {totals ? (
                                        isPickup ? (
                                            'Free'
                                        ) : (
                                            totals.delivery_fee_label
                                        )
                                    ) : (
                                        <span className="vc-pending">
                                            {isPickup
                                                ? 'Preparing pickup'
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
