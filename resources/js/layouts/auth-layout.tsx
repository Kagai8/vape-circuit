import { BrandLockup, BrandMark } from '@/components/brand/brand-logo';
import { SeoHead } from '@/components/seo-head';
import { Link } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import type { ReactNode } from 'react';

const defaultHighlights = [
    'Passwordless sign-in with Touch ID, Face ID or a security key',
    'Secure email verification and password reset built in',
    'Faster checkout and order tracking when the shop opens',
];

interface AuthLayoutProps {
    title: string;
    description?: ReactNode;
    metaDescription?: string;
    eyebrow?: string;
    children: ReactNode;
    highlights?: string[];
    panelTitle?: ReactNode;
    panelCopy?: string;
}

export default function AuthLayout({
    title,
    description,
    metaDescription,
    eyebrow = 'Vape Circuit account',
    children,
    highlights = defaultHighlights,
    panelTitle,
    panelCopy = 'Track orders, save your details and check out faster — with a passkey or your email and password.',
}: AuthLayoutProps) {
    return (
        <>
            <SeoHead
                title={title}
                description={
                    metaDescription ??
                    'Sign in or create your Vape Circuit account.'
                }
                noindex
            />

            <div className="grid min-h-dvh bg-surface text-ink lg:grid-cols-[minmax(0,1fr)_minmax(27rem,0.92fr)]">
                <div className="flex min-h-dvh flex-col">
                    <div className="flex items-center justify-between gap-4 px-5 py-5 sm:px-8 lg:px-12 lg:py-7">
                        <Link
                            href="/"
                            aria-label="Vape Circuit home"
                            className="inline-flex rounded-lg lg:hidden"
                        >
                            <BrandLockup className="h-7" />
                        </Link>
                        <Link
                            href="/"
                            className="ml-auto inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-[13px] font-semibold text-muted transition-colors hover:text-ink lg:ml-0"
                        >
                            <ArrowLeft
                                aria-hidden="true"
                                className="size-3.5"
                            />
                            Back to home
                        </Link>
                    </div>

                    <div className="flex flex-1 items-center px-5 pb-10 sm:px-8 lg:px-12">
                        <div className="mx-auto w-full max-w-[27.5rem] lg:mx-0">
                            <div className="mb-8">
                                <p className="eyebrow">{eyebrow}</p>
                                <h1 className="mt-3 font-display text-[2.15rem] leading-[1.02] font-bold tracking-[-0.035em] text-ink sm:text-4xl">
                                    {title}
                                </h1>
                                {description && (
                                    <p className="mt-3.5 text-[15px] leading-relaxed text-muted">
                                        {description}
                                    </p>
                                )}
                            </div>

                            {children}
                        </div>
                    </div>

                    <div className="px-5 pb-6 text-center text-xs text-muted sm:px-8 lg:px-12 lg:text-left">
                        Protected with passkeys and encrypted sessions. 18+
                        only.
                    </div>
                </div>

                <aside className="relative hidden overflow-hidden bg-navy-950 text-white lg:flex lg:flex-col lg:justify-between lg:p-10 xl:p-14">
                    <div
                        aria-hidden="true"
                        className="bg-editorial-grid-dark pointer-events-none absolute inset-0 opacity-70"
                    />
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -top-24 -right-24 size-96 rounded-full bg-electric-500/25 blur-3xl"
                    />
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -bottom-40 -left-24 size-96 rounded-full bg-electric-500/15 blur-3xl"
                    />
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -right-24 -bottom-10 w-[34rem] opacity-[0.09]"
                    >
                        <BrandMark tone="white" className="h-auto w-full" />
                    </div>

                    <div className="relative flex items-center justify-between gap-4">
                        <Link
                            href="/"
                            aria-label="Vape Circuit home"
                            className="inline-flex rounded-lg"
                        >
                            <BrandLockup tone="white" className="h-8" />
                        </Link>
                        <span className="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/5 px-3 py-1 font-mono text-[10px] font-semibold tracking-[0.16em] text-white/70 uppercase backdrop-blur">
                            <span className="size-1.5 rounded-full bg-electric-400" />
                            Account access
                        </span>
                    </div>

                    <div className="relative max-w-xl py-12">
                        <h2 className="font-display text-[2.6rem] leading-[0.96] font-bold tracking-[-0.04em] text-white xl:text-[3.3rem]">
                            {panelTitle ?? (
                                <>
                                    Welcome to
                                    <br />
                                    <span className="text-electric-400">
                                        the circuit.
                                    </span>
                                </>
                            )}
                        </h2>
                        <p className="mt-5 max-w-md text-[15px] leading-relaxed text-white/65">
                            {panelCopy}
                        </p>

                        <ul className="mt-8 grid gap-3">
                            {highlights.map((highlight) => (
                                <li
                                    key={highlight}
                                    className="flex items-start gap-3 text-sm leading-relaxed text-white/80"
                                >
                                    <span className="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-electric-500/20 text-electric-300 ring-1 ring-electric-400/30">
                                        <Check
                                            aria-hidden="true"
                                            className="size-3"
                                            strokeWidth={3}
                                        />
                                    </span>
                                    {highlight}
                                </li>
                            ))}
                        </ul>
                    </div>

                    <div className="relative flex items-center justify-between gap-4 border-t border-white/10 pt-5 font-mono text-[10.5px] tracking-[0.14em] text-white/45 uppercase">
                        <span>Premium vapes · pods · e-liquids</span>
                        <span>18+ only</span>
                    </div>
                </aside>
            </div>
        </>
    );
}
