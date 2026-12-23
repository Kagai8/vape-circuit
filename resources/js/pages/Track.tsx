import { SeoHead } from '@/components/seo-head';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import StorefrontLayout from '@/layouts/storefront-layout';
import { Link, useForm } from '@inertiajs/react';
import {
    Check,
    Clock3,
    MapPin,
    PackageSearch,
    Truck,
} from 'lucide-react';
import type { FormEvent } from 'react';

type LookupMode = 'email' | 'phone' | 'either';

interface TrackStep {
    key: string;
    label: string;
    description: string;
    state: 'complete' | 'current' | 'upcoming';
    at: string | null;
}

interface TrackResult {
    order_number: string;
    status: string;
    status_label: string;
    delivery_method: string;
    is_pickup: boolean;
    payment_method_label: string;
    placed_at_label: string | null;
    total_label: string;
    items_count: number;
    items: Array<{
        product_name: string;
        variant_name: string | null;
        quantity: number;
    }>;
    destination: Record<string, string | null> | string | null;
    pickup: Record<string, string | null> | string | null;
    eta_label: string | null;
    courier_name: string | null;
    tracking_reference: string | null;
    dispatched_at_label: string | null;
    delivered_at_label: string | null;
    delivered_to: string | null;
    steps: TrackStep[];
    history: Array<{
        label: string;
        note: string | null;
        created_at_label: string | null;
    }>;
    order_url: string;
}

interface TrackProps {
    mode: LookupMode;
    search: { order_number: string; lookup: string };
    error: string | null;
    result: TrackResult | null;
}

function placeText(place: Record<string, string | null> | string | null): string {
    if (!place) {
        return '';
    }

    if (typeof place === 'string') {
        return place;
    }

    return (
        place.formatted ??
        [place.line1, place.area, place.city]
            .filter((part) => part && part.trim() !== '')
            .join(', ') ??
        ''
    );
}

export default function Track({ mode, search, error, result }: TrackProps) {
    const form = useForm({
        order_number: search.order_number ?? '',
        lookup: search.lookup ?? '',
    });

    const lookupLabel =
        mode === 'phone'
            ? 'Phone number used at checkout'
            : mode === 'email'
              ? 'Email address used at checkout'
              : 'Email address or phone number used at checkout';
    const lookupPlaceholder =
        mode === 'phone'
            ? 'e.g. 0712 345 678'
            : mode === 'email'
              ? 'you@example.com'
              : 'Email address or phone number';

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.get('/track', { preserveState: true, preserveScroll: true });
    };

    const destination = result
        ? placeText(result.is_pickup ? result.pickup : result.destination)
        : '';
    const pickup = result ? placeText(result.pickup) : '';

    return (
        <StorefrontLayout>
            <SeoHead
                title="Track your order — Vape Circuit"
                description="Track a Vape Circuit order with your order number and the email or phone number used at checkout."
                canonical="/track"
                noindex
            />
            <section className="vc-page vc-surface" id="top">
                <div className="vc-shell">
                    <div className="vc-page-head">
                        <span className="vc-mono">Order tracking</span>
                        <h1>Where’s my order?</h1>
                        <p>
                            Enter your order number and the contact detail you
                            used at checkout to see live status, delivery
                            details and updates.
                        </p>
                    </div>

                    <div
                        className={
                            result
                                ? 'vc-track-layout'
                                : 'vc-track-layout is-empty'
                        }
                    >
                        <form
                            className="vc-checkout-card vc-track-form"
                            onSubmit={submit}
                        >
                            <h2>
                                <PackageSearch
                                    aria-hidden="true"
                                    className="size-5"
                                />
                                Find your order
                            </h2>
                            <Field
                                label="Order number"
                                htmlFor="order_number"
                                error={form.errors.order_number}
                                hint="It looks like VC-XXXXXX and is in your confirmation email."
                            >
                                <Input
                                    id="order_number"
                                    name="order_number"
                                    autoComplete="off"
                                    placeholder="VC-ABC123"
                                    value={form.data.order_number}
                                    onChange={(event) =>
                                        form.setData(
                                            'order_number',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label={lookupLabel}
                                htmlFor="lookup"
                                error={form.errors.lookup}
                            >
                                <Input
                                    id="lookup"
                                    name="lookup"
                                    autoComplete="off"
                                    placeholder={lookupPlaceholder}
                                    value={form.data.lookup}
                                    onChange={(event) =>
                                        form.setData(
                                            'lookup',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            {error && (
                                <Alert variant="danger">{error}</Alert>
                            )}
                            <Button
                                type="submit"
                                size="md"
                                disabled={form.processing}
                            >
                                {form.processing
                                    ? 'Looking up…'
                                    : 'Track order'}
                            </Button>
                            <p className="vc-track-help">
                                Signed in?{' '}
                                <Link href="/account/orders">
                                    View all your orders
                                </Link>{' '}
                                in your account instead.
                            </p>
                        </form>

                        {result && (
                            <div className="vc-track-result">
                                <div className="vc-checkout-card">
                                    <div className="vc-track-summary-head">
                                        <div>
                                            <span className="vc-mono">
                                                {result.order_number}
                                            </span>
                                            <h2>{result.status_label}</h2>
                                        </div>
                                        <span
                                            className={`vc-status-badge vc-status-${result.status}`}
                                        >
                                            {result.status_label}
                                        </span>
                                    </div>
                                    <dl className="vc-track-meta">
                                        <div>
                                            <dt>Placed</dt>
                                            <dd>
                                                {result.placed_at_label ?? '—'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>Items</dt>
                                            <dd>
                                                {result.items_count}{' '}
                                                {result.items_count === 1
                                                    ? 'item'
                                                    : 'items'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>Total</dt>
                                            <dd>{result.total_label}</dd>
                                        </div>
                                        <div>
                                            <dt>Payment</dt>
                                            <dd>{result.payment_method_label}</dd>
                                        </div>
                                    </dl>
                                    <div className="vc-track-progress">
                                        {result.steps.map((step) => (
                                            <div
                                                key={step.key}
                                                className={`vc-track-step is-${step.state}`}
                                            >
                                                <span
                                                    className="vc-track-step-dot"
                                                    aria-hidden="true"
                                                >
                                                    {step.state ===
                                                        'complete' && (
                                                        <Check className="size-3" />
                                                    )}
                                                </span>
                                                <div>
                                                    <strong>
                                                        {step.label}
                                                    </strong>
                                                    {step.at && (
                                                        <small>
                                                            <Clock3
                                                                aria-hidden="true"
                                                                className="size-3"
                                                            />
                                                            {step.at}
                                                        </small>
                                                    )}
                                                    {step.description && (
                                                        <small>
                                                            {step.description}
                                                        </small>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div className="vc-checkout-card">
                                    <h3 className="vc-track-section-title">
                                        <Truck
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        {result.is_pickup
                                            ? 'Pickup details'
                                            : 'Delivery details'}
                                    </h3>
                                    <dl className="vc-track-meta">
                                        {pickup && (
                                            <div>
                                                <dt>
                                                    {result.is_pickup
                                                        ? 'Collect from'
                                                        : 'Pickup'}
                                                </dt>
                                                <dd>{pickup}</dd>
                                            </div>
                                        )}
                                        {destination && (
                                            <div>
                                                <dt>
                                                    {result.is_pickup
                                                        ? 'Collect from'
                                                        : 'Deliver to'}
                                                </dt>
                                                <dd>{destination}</dd>
                                            </div>
                                        )}
                                        {result.eta_label && (
                                            <div>
                                                <dt>Estimated arrival</dt>
                                                <dd>{result.eta_label}</dd>
                                            </div>
                                        )}
                                        {result.courier_name && (
                                            <div>
                                                <dt>Courier</dt>
                                                <dd>{result.courier_name}</dd>
                                            </div>
                                        )}
                                        {result.tracking_reference && (
                                            <div>
                                                <dt>Tracking reference</dt>
                                                <dd>
                                                    {result.tracking_reference}
                                                </dd>
                                            </div>
                                        )}
                                        {result.dispatched_at_label && (
                                            <div>
                                                <dt>Dispatched</dt>
                                                <dd>
                                                    {result.dispatched_at_label}
                                                </dd>
                                            </div>
                                        )}
                                        {result.delivered_at_label && (
                                            <div>
                                                <dt>
                                                    {result.is_pickup
                                                        ? 'Collected'
                                                        : 'Delivered'}
                                                </dt>
                                                <dd>
                                                    {result.delivered_at_label}
                                                </dd>
                                            </div>
                                        )}
                                        {result.delivered_to && (
                                            <div>
                                                <dt>Received by</dt>
                                                <dd>{result.delivered_to}</dd>
                                            </div>
                                        )}
                                    </dl>
                                    <ul className="vc-track-items">
                                        {result.items.map((item, index) => (
                                            <li
                                                key={`${item.product_name}-${index}`}
                                            >
                                                <span>
                                                    {item.product_name}
                                                    {item.variant_name && (
                                                        <small>
                                                            {item.variant_name}
                                                        </small>
                                                    )}
                                                </span>
                                                <strong>
                                                    × {item.quantity}
                                                </strong>
                                            </li>
                                        ))}
                                    </ul>
                                    <a
                                        href={result.order_url}
                                        className="vc-pill w-full justify-center"
                                    >
                                        Open order details
                                    </a>
                                </div>

                                {result.history.length > 0 && (
                                    <div className="vc-checkout-card">
                                        <h3 className="vc-track-section-title">
                                            <MapPin
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                            Status history
                                        </h3>
                                        <ul className="vc-track-history">
                                            {result.history.map(
                                                (entry, index) => (
                                                    <li
                                                        key={`${entry.label}-${index}`}
                                                    >
                                                        <strong>
                                                            {entry.label}
                                                        </strong>
                                                        <small>
                                                            {entry.created_at_label ??
                                                                ''}
                                                        </small>
                                                        {entry.note && (
                                                            <p>{entry.note}</p>
                                                        )}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </section>
        </StorefrontLayout>
    );
}
