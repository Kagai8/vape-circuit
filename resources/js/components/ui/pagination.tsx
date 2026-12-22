import { buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

interface PaginationProps {
    currentPage: number;
    lastPage: number;
    hrefForPage: (page: number) => string;
    className?: string;
    previousLabel?: string;
    nextLabel?: string;
}

type PageToken = number | 'gap-start' | 'gap-end';

function buildPageTokens(current: number, last: number): PageToken[] {
    if (last <= 7) {
        return Array.from({ length: last }, (_, index) => index + 1);
    }

    const pages = new Set<number>([
        1,
        last,
        current - 1,
        current,
        current + 1,
    ]);

    if (current <= 4) {
        [2, 3, 4, 5].forEach((page) => pages.add(page));
    }

    if (current >= last - 3) {
        [last - 4, last - 3, last - 2, last - 1].forEach((page) =>
            pages.add(page),
        );
    }

    const sorted = [...pages]
        .filter((page) => page >= 1 && page <= last)
        .sort((a, b) => a - b);

    const tokens: PageToken[] = [];
    let previous = 0;

    for (const page of sorted) {
        if (previous > 0 && page - previous > 1) {
            tokens.push(previous === 1 ? 'gap-start' : 'gap-end');
        }

        tokens.push(page);
        previous = page;
    }

    return tokens;
}

const itemClass =
    'inline-flex h-10 min-w-10 items-center justify-center rounded-full px-3 text-sm font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-electric-500/40 focus-visible:ring-offset-2 focus-visible:ring-offset-surface focus-visible:outline-none';

export function Pagination({
    currentPage,
    lastPage,
    hrefForPage,
    className,
    previousLabel = 'Previous',
    nextLabel = 'Next',
}: PaginationProps) {
    if (lastPage <= 1) {
        return null;
    }

    const tokens = buildPageTokens(currentPage, lastPage);

    return (
        <nav
            aria-label="Pagination"
            className={cn(
                'flex flex-wrap items-center justify-between gap-3',
                className,
            )}
        >
            {currentPage > 1 ? (
                <Link
                    href={hrefForPage(currentPage - 1)}
                    preserveScroll
                    className={cn(
                        itemClass,
                        buttonVariants({ variant: 'outline', size: 'sm' }),
                    )}
                >
                    <ChevronLeft aria-hidden="true" className="size-4" />
                    <span className="hidden sm:inline">{previousLabel}</span>
                    <span className="sr-only sm:hidden">{previousLabel}</span>
                </Link>
            ) : (
                <span
                    aria-disabled="true"
                    className={cn(
                        itemClass,
                        buttonVariants({ variant: 'outline', size: 'sm' }),
                        'pointer-events-none opacity-45',
                    )}
                >
                    <ChevronLeft aria-hidden="true" className="size-4" />
                    <span className="hidden sm:inline">{previousLabel}</span>
                </span>
            )}

            <ol className="flex flex-wrap items-center gap-1">
                {tokens.map((token, index) => {
                    if (typeof token === 'string') {
                        return (
                            <li
                                key={`${token}-${index}`}
                                aria-hidden="true"
                                className="inline-flex size-10 items-center justify-center text-sm text-muted"
                            >
                                &hellip;
                            </li>
                        );
                    }

                    const isCurrent = token === currentPage;

                    return (
                        <li key={token}>
                            {isCurrent ? (
                                <span
                                    aria-current="page"
                                    className={cn(
                                        itemClass,
                                        'bg-navy-900 text-white',
                                    )}
                                >
                                    {token}
                                </span>
                            ) : (
                                <Link
                                    href={hrefForPage(token)}
                                    preserveScroll
                                    aria-label={`Go to page ${token}`}
                                    className={cn(
                                        itemClass,
                                        'text-ink-soft hover:bg-surface-muted hover:text-ink',
                                    )}
                                >
                                    {token}
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ol>

            {currentPage < lastPage ? (
                <Link
                    href={hrefForPage(currentPage + 1)}
                    preserveScroll
                    className={cn(
                        itemClass,
                        buttonVariants({ variant: 'outline', size: 'sm' }),
                    )}
                >
                    <span className="hidden sm:inline">{nextLabel}</span>
                    <span className="sr-only sm:hidden">{nextLabel}</span>
                    <ChevronRight aria-hidden="true" className="size-4" />
                </Link>
            ) : (
                <span
                    aria-disabled="true"
                    className={cn(
                        itemClass,
                        buttonVariants({ variant: 'outline', size: 'sm' }),
                        'pointer-events-none opacity-45',
                    )}
                >
                    <span className="hidden sm:inline">{nextLabel}</span>
                    <ChevronRight aria-hidden="true" className="size-4" />
                </span>
            )}
        </nav>
    );
}
