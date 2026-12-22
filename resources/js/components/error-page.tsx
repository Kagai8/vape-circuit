import { BrandMark } from '@/components/brand/brand-logo';
import { SeoHead } from '@/components/seo-head';
import { Button } from '@/components/ui/button';
import StorefrontLayout from '@/layouts/storefront-layout';
import type { SharedPageProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowUpRight,
    Home,
    RotateCw,
    ShieldAlert,
} from 'lucide-react';
import type { ReactNode } from 'react';

type ErrorStatus = 403 | 404 | 419 | 429 | 500;

interface ErrorCopy {
    eyebrow: string;
    title: string;
    description: string;
    code: string;
}

const errorCopy: Record<ErrorStatus, ErrorCopy> = {
    403: {
        eyebrow: 'Restricted route',
        title: 'This part of the circuit is off limits.',
        description:
            'Your account doesn’t have permission to open this page. Sign in with an authorised account, or head back to the storefront.',
        code: '403',
    },
    404: {
        eyebrow: 'Signal lost',
        title: 'This page slipped off the circuit.',
        description:
            'The link may be old, or the page hasn’t been built yet. Let’s get you back to familiar ground.',
        code: '404',
    },
    419: {
        eyebrow: 'Session timed out',
        title: 'You paused a little too long.',
        description:
            'For your security, this page expired. Refresh to pick up where you left off — your basket will be waiting.',
        code: '419',
    },
    429: {
        eyebrow: 'Easy there',
        title: 'A few too many requests at once.',
        description:
            'We’ve slowed things down for a moment to keep the circuit healthy. Give it a minute, then try again.',
        code: '429',
    },
    500: {
        eyebrow: 'Unexpected spark',
        title: 'Something tripped on our end.',
        description:
            'An unexpected error interrupted this page. Our team can see it — try again in a moment, or head back home.',
        code: '500',
    },
};

function secondaryAction(
    status: ErrorStatus,
    isAuthenticated: boolean,
): ReactNode {
    if (status === 403) {
        return (
            <Button asChild variant="outline">
                <Link href={isAuthenticated ? '/account' : '/login'}>
                    <ShieldAlert aria-hidden="true" />
                    {isAuthenticated ? 'Your account' : 'Sign in'}
                </Link>
            </Button>
        );
    }

    if (status === 404) {
        return (
            <Button asChild variant="outline">
                <a href="/#shop">
                    <ArrowUpRight aria-hidden="true" />
                    Explore the shop
                </a>
            </Button>
        );
    }

    if (status === 419 || status === 429 || status === 500) {
        return (
            <Button
                type="button"
                variant="outline"
                onClick={() => window.location.reload()}
            >
                <RotateCw aria-hidden="true" />
                {status === 419 ? 'Refresh session' : 'Try again'}
            </Button>
        );
    }

    return null;
}

export function ErrorPage({ status }: { status: ErrorStatus }) {
    const { auth } = usePage<SharedPageProps>().props;
    const isAuthenticated = Boolean(auth?.user);
    const copy = errorCopy[status];

    return (
        <StorefrontLayout>
            <SeoHead title={`${status} — ${copy.eyebrow}`} noindex />

            <section className="relative overflow-hidden">
                <div
                    aria-hidden="true"
                    className="bg-editorial-grid pointer-events-none absolute inset-0 -z-10 [mask-image:linear-gradient(to_bottom,black,transparent_90%)] opacity-60"
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -top-24 right-[-10%] -z-10 size-96 rounded-full bg-electric-500/10 blur-3xl"
                />

                <div className="container-page grid items-center gap-10 py-14 sm:py-20 lg:grid-cols-[1.05fr_0.95fr] lg:gap-14 lg:py-24">
                    <div>
                        <p className="eyebrow">
                            {copy.eyebrow} · Error {status}
                        </p>
                        <h1 className="mt-4 max-w-xl font-display text-[clamp(2.4rem,6vw,4.25rem)] leading-[0.98] font-bold tracking-[-0.045em] text-ink">
                            {copy.title}
                        </h1>
                        <p className="mt-5 max-w-lg text-base leading-relaxed text-ink-soft">
                            {copy.description}
                        </p>
                        <div className="mt-8 flex flex-wrap gap-3">
                            <Button asChild>
                                <Link href="/">
                                    <Home aria-hidden="true" />
                                    Back to home
                                </Link>
                            </Button>
                            {secondaryAction(status, isAuthenticated)}
                        </div>
                        <button
                            type="button"
                            onClick={() => window.history.back()}
                            className="mt-6 inline-flex items-center gap-1.5 rounded-full text-[13px] font-semibold text-muted transition-colors hover:text-ink"
                        >
                            <ArrowLeft
                                aria-hidden="true"
                                className="size-3.5"
                            />
                            Go back to the previous page
                        </button>
                    </div>

                    <div className="relative mx-auto w-full max-w-md lg:max-w-none">
                        <div className="relative overflow-hidden rounded-[2rem] border border-line bg-navy-950 p-6 text-white shadow-pop sm:p-8">
                            <div
                                aria-hidden="true"
                                className="bg-editorial-grid-dark pointer-events-none absolute inset-0 opacity-60"
                            />
                            <div
                                aria-hidden="true"
                                className="pointer-events-none absolute -top-16 -right-16 size-56 rounded-full bg-electric-500/30 blur-3xl"
                            />
                            <div className="relative flex items-center justify-between gap-3">
                                <BrandMark
                                    tone="white"
                                    className="h-9"
                                    title="Vape Circuit"
                                />
                                <span className="rounded-full border border-white/15 bg-white/5 px-3 py-1 font-mono text-[10px] font-semibold tracking-[0.16em] text-white/65 uppercase">
                                    Off the circuit
                                </span>
                            </div>

                            <p className="relative mt-10 font-display text-[clamp(5.5rem,18vw,9rem)] leading-[0.8] font-bold tracking-[-0.07em] text-white">
                                {copy.code}
                            </p>

                            <div className="relative mt-8 flex items-center gap-2 border-t border-white/10 pt-5 font-mono text-[10.5px] tracking-[0.14em] text-white/50 uppercase">
                                <span className="size-1.5 rounded-full bg-electric-400" />
                                Vape Circuit · Keep it on the circuit
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </StorefrontLayout>
    );
}
