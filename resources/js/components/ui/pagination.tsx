import { buttonVariants } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

interface PaginationProps {
    currentPage: number;
    lastPage: number;
    hrefForPage: (page: number) => string;
    perPage?: number | null;
    total?: number;
    className?: string;
    previousLabel?: string;
    nextLabel?: string;
}

type PageToken = number | 'gap-start' | 'gap-end';

export const ALL_ROWS = 1000000;

export function perPageParam(perPage?: number | null): string | null {
    if (perPage == null) {
        return null;
    }

    if (perPage >= ALL_ROWS) {
        return 'all';
    }

    if (perPage === 10 || perPage === 20 || perPage === 50) {
        return String(perPage);
    }

    return null;
}

function withPerPage(href: string, perPage?: number | null): string {
    const value = perPageParam(perPage);

    if (value === null) {
        return href;
    }

    const [path, query = ''] = href.split('?');
    const params = new URLSearchParams(query);
    params.set('per_page', value);
    const search = params.toString();

    return search === '' ? path : `${path}?${search}`;
}

function changePerPage(value: string): void {
    const params = new URLSearchParams(window.location.search);
    params.set('per_page', value);
    params.delete('page');

    const data: Record<string, string> = {};
    params.forEach((paramValue, key) => {
        data[key] = paramValue;
    });

    router.get(window.location.pathname, data, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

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
    perPage,
    total,
    className,
    previousLabel = 'Previous',
    nextLabel = 'Next',
}: PaginationProps) {
    const perPageOption = perPageParam(perPage);

    if (total === 0) {
        return null;
    }

    if (lastPage <= 1 && perPageOption === null) {
        return null;
    }

    const selector =
        perPageOption !== null ? (
            <div className="flex items-center gap-2 text-sm text-muted">
                <span className="whitespace-nowrap">Rows per page</span>
                <Select value={perPageOption} onValueChange={changePerPage}>
                    <SelectTrigger
                        aria-label="Rows per page"
                        className="h-10 w-[86px] rounded-full px-3.5 text-sm font-semibold text-ink"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="10">10</SelectItem>
                        <SelectItem value="20">20</SelectItem>
                        <SelectItem value="50">50</SelectItem>
                        <SelectItem value="all">All</SelectItem>
                    </SelectContent>
                </Select>
            </div>
        ) : null;

    if (lastPage <= 1) {
        return (
            <nav
                aria-label="Pagination"
                className={cn('flex flex-wrap items-center gap-3', className)}
            >
                {selector}
            </nav>
        );
    }

    const tokens = buildPageTokens(currentPage, lastPage);
    const pageHref = (page: number) => withPerPage(hrefForPage(page), perPage);

    return (
        <nav
            aria-label="Pagination"
            className={cn(
                'flex flex-wrap items-center justify-between gap-3',
                className,
            )}
        >
            {selector}

            <div className="flex flex-wrap items-center gap-2">
                {currentPage > 1 ? (
                    <Link
                        href={pageHref(currentPage - 1)}
                        preserveScroll
                        className={cn(
                            itemClass,
                            buttonVariants({ variant: 'outline', size: 'sm' }),
                        )}
                    >
                        <ChevronLeft aria-hidden="true" className="size-4" />
                        <span className="hidden sm:inline">{previousLabel}</span>
                        <span className="sr-only sm:hidden">
                            {previousLabel}
                        </span>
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
                                        href={pageHref(token)}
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
                        href={pageHref(currentPage + 1)}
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
            </div>
        </nav>
    );
}
