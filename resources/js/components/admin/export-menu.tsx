import { Button } from '@/components/ui/button';
import { usePage } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Sheet } from 'lucide-react';

export function ExportMenu({
    table,
    params,
    className,
}: {
    table: string;
    params?: Record<string, string | number | null | undefined>;
    className?: string;
}) {
    const { url } = usePage();
    const search = new URLSearchParams(
        url.includes('?') ? url.slice(url.indexOf('?') + 1) : '',
    );
    const query = new URLSearchParams();

    search.forEach((value, key) => {
        if (key !== 'page' && key !== 'format') {
            query.set(key, value);
        }
    });

    Object.entries(params ?? {}).forEach(([key, value]) => {
        if (value !== null && value !== undefined && value !== '') {
            query.set(key, String(value));
        }
    });

    const hrefFor = (format: 'xlsx' | 'pdf' | 'csv') => {
        const next = new URLSearchParams(query);
        next.set('format', format);

        return `/admin/exports/${table}?${next.toString()}`;
    };

    return (
        <div
            className={`inline-flex flex-wrap items-center gap-1.5 ${className ?? ''}`}
            aria-label="Export this table"
        >
            <span className="mr-1 hidden text-xs font-medium text-muted sm:inline">
                Export
            </span>
            <Button asChild size="xs" variant="outline" className="gap-1.5">
                <a href={hrefFor('xlsx')}>
                    <FileSpreadsheet aria-hidden="true" />
                    Excel
                </a>
            </Button>
            <Button asChild size="xs" variant="outline" className="gap-1.5">
                <a href={hrefFor('pdf')} target="_blank" rel="noreferrer">
                    <FileText aria-hidden="true" />
                    PDF
                </a>
            </Button>
            <Button asChild size="xs" variant="outline" className="gap-1.5">
                <a href={hrefFor('csv')}>
                    <Sheet aria-hidden="true" />
                    CSV
                </a>
            </Button>
        </div>
    );
}
