import { BrandMark } from '@/components/brand/brand-logo';
import { SeoHead } from '@/components/seo-head';
import { router } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    FlaskConical,
    RotateCcw,
    ShieldCheck,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

interface FakeCheckoutProps {
    reference: string;
    amount_label: string;
    currency: string;
    email: string;
    customer_name: string;
    order_number: string;
    order_url: string;
    payment_status: string;
    submit_url: string;
}

type FakeOutcome = 'success' | 'failed' | 'cancelled';

const outcomes: Array<{
    value: FakeOutcome;
    label: string;
    description: string;
    icon: typeof CheckCircle2;
    className: string;
}> = [
    {
        value: 'success',
        label: 'Approve payment',
        description:
            'Marks the payment as successful and returns you to the order.',
        icon: CheckCircle2,
        className:
            'border-electric-500 bg-electric-500 text-white hover:bg-electric-600',
    },
    {
        value: 'failed',
        label: 'Decline payment',
        description: 'Simulates a failed charge so you can retry paying.',
        icon: XCircle,
        className:
            'border-danger-100 bg-danger-50 text-danger-700 hover:bg-danger-100',
    },
    {
        value: 'cancelled',
        label: 'Cancel checkout',
        description: 'Leaves the payment attempt abandoned and returns unpaid.',
        icon: RotateCcw,
        className:
            'border-line bg-surface text-ink hover:border-line-strong hover:bg-surface-subtle',
    },
];

export default function FakeCheckout({
    reference,
    amount_label,
    email,
    customer_name,
    order_number,
    order_url,
    submit_url,
}: FakeCheckoutProps) {
    const [processing, setProcessing] = useState<FakeOutcome | null>(null);
    const [error, setError] = useState<string | null>(null);

    const chooseOutcome = (outcome: FakeOutcome) => {
        if (processing) {
            return;
        }

        setError(null);
        setProcessing(outcome);
        router.post(
            submit_url,
            { outcome },
            {
                onError: (errors) => {
                    setProcessing(null);
                    setError(
                        Object.values(errors)[0] ??
                            'We could not simulate that payment outcome. Try again.',
                    );
                },
                onFinish: () => setProcessing(null),
            },
        );
    };

    return (
        <div className="flex min-h-screen flex-col bg-surface-subtle">
            <SeoHead
                title={`Pay ${amount_label}`}
                description="Fake payment gateway for local development and tests."
                noindex
            />

            <header className="border-b border-line bg-white">
                <div className="mx-auto flex w-full max-w-5xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
                    <span className="inline-flex items-center gap-2.5">
                        <BrandMark className="h-7 w-auto" />
                        <span className="font-display text-lg font-semibold tracking-tight text-ink">
                            Vape Circuit
                        </span>
                    </span>
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-warning-100 bg-warning-50 px-3 py-1 font-label text-[10px] font-medium tracking-[0.12em] text-warning-700 uppercase">
                        <FlaskConical aria-hidden="true" className="size-3.5" />
                        Fake gateway · test mode
                    </span>
                </div>
            </header>

            <main className="mx-auto flex w-full max-w-5xl flex-1 items-start justify-center px-4 py-8 sm:px-6 sm:py-14">
                <div className="grid w-full max-w-4xl gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <section
                        className="rounded-3xl border border-line bg-white p-6 shadow-card sm:p-8"
                        aria-labelledby="fake-checkout-title"
                    >
                        <p className="font-label text-[10px] font-medium tracking-[0.14em] text-muted uppercase">
                            Secure hosted checkout (simulated)
                        </p>
                        <h1
                            id="fake-checkout-title"
                            className="mt-2 text-2xl font-semibold tracking-tight text-ink sm:text-3xl"
                        >
                            Choose how this payment should resolve
                        </h1>
                        <p className="mt-3 max-w-xl text-sm leading-relaxed text-ink-soft">
                            No real money moves here. This page stands in for
                            Paystack or another provider during local
                            development and automated tests — pick an outcome to
                            return to Vape Circuit with the corresponding
                            result.
                        </p>

                        <div className="mt-6 grid gap-3">
                            {outcomes.map((outcome) => {
                                const Icon = outcome.icon;
                                const isBusy = processing === outcome.value;

                                return (
                                    <button
                                        key={outcome.value}
                                        type="button"
                                        disabled={processing !== null}
                                        onClick={() =>
                                            chooseOutcome(outcome.value)
                                        }
                                        className={`flex w-full items-start gap-3 rounded-2xl border px-4 py-3.5 text-left transition disabled:cursor-wait disabled:opacity-60 ${outcome.className}`}
                                    >
                                        <Icon
                                            aria-hidden="true"
                                            className="mt-0.5 size-5 shrink-0"
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block text-sm font-semibold">
                                                {isBusy
                                                    ? 'Processing…'
                                                    : outcome.label}
                                            </span>
                                            <span className="mt-0.5 block text-xs leading-relaxed opacity-80">
                                                {outcome.description}
                                            </span>
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        {error && (
                            <p
                                role="alert"
                                className="mt-4 rounded-xl border border-danger-100 bg-danger-50 px-3.5 py-2.5 text-xs leading-relaxed text-danger-700"
                            >
                                {error}
                            </p>
                        )}

                        <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5">
                            <a
                                href={order_url}
                                className="inline-flex items-center gap-2 text-sm font-medium text-muted transition hover:text-ink"
                            >
                                <ArrowLeft
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                Back to your order
                            </a>
                            <span className="inline-flex items-center gap-1.5 text-xs text-muted">
                                <ShieldCheck
                                    aria-hidden="true"
                                    className="size-4 text-success-600"
                                />
                                Simulated · no card details required
                            </span>
                        </div>
                    </section>

                    <aside className="rounded-3xl border border-line bg-white p-6 shadow-card lg:sticky lg:top-8">
                        <p className="font-label text-[10px] font-medium tracking-[0.14em] text-muted uppercase">
                            Amount due
                        </p>
                        <p className="mt-1 font-display text-4xl font-semibold tracking-tight text-ink">
                            {amount_label}
                        </p>
                        <dl className="mt-5 grid gap-3 border-t border-line pt-5 text-sm">
                            <div className="flex items-baseline justify-between gap-4">
                                <dt className="text-muted">Order</dt>
                                <dd className="font-mono text-xs font-medium text-ink">
                                    {order_number}
                                </dd>
                            </div>
                            <div className="flex items-baseline justify-between gap-4">
                                <dt className="text-muted">Reference</dt>
                                <dd className="text-right font-mono text-xs font-medium break-all text-ink">
                                    {reference}
                                </dd>
                            </div>
                            <div className="flex items-baseline justify-between gap-4">
                                <dt className="text-muted">Customer</dt>
                                <dd className="text-right text-xs font-medium break-words text-ink">
                                    {customer_name}
                                    <span className="block text-muted">
                                        {email}
                                    </span>
                                </dd>
                            </div>
                        </dl>
                        <p className="mt-5 rounded-xl border border-line bg-surface-subtle px-3.5 py-3 text-xs leading-relaxed text-muted">
                            Switching to Paystack? Add test keys in Admin →
                            Settings (or your <code>.env</code>) and set the
                            provider to Paystack; this fake checkout is disabled
                            automatically outside local/testing.
                        </p>
                    </aside>
                </div>
            </main>
        </div>
    );
}
