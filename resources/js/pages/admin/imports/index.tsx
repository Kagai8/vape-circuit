import { ExportMenu } from '@/components/admin/export-menu';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { Field } from '@/components/ui/field';
import { FileUpload } from '@/components/ui/file-upload';
import { Pagination, perPageParam } from '@/components/ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/catalogue';
import { Link, router, useForm } from '@inertiajs/react';
import {
    CheckCircle2,
    Download,
    FileDown,
    FileSpreadsheet,
    Play,
    RefreshCw,
    UploadCloud,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';

interface ImportRowData {
    id: number;
    filename: string;
    mode: string;
    status: string;
    total_rows: number | null;
    product_count: number | null;
    created_count: number | null;
    updated_count: number | null;
    failed_count: number | null;
    errors_count: number | null;
    can_run: boolean;
    user: string | null;
    created_at: string | null;
    finished_at: string | null;
    error_report_url: string | null;
}

interface ImportErrorRow {
    id: number;
    row_number: number | null;
    column_name: string | null;
    message: string;
    severity: string;
}

interface SampleProduct {
    name: string;
    slug: string;
    category: string;
    status: string;
    featured: boolean;
    variants: number;
    option_groups: string[];
    image_count: number;
}

interface SelectedImport extends ImportRowData {
    errors: ImportErrorRow[];
    sample_products: SampleProduct[];
}

interface ImportsIndexProps {
    imports: Paginated<ImportRowData>;
    selected_import: SelectedImport | null;
    modes: Array<{ value: string; label: string }>;
    columns: string[];
    template_url: string;
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none';

const statusMeta: Record<
    string,
    {
        label: string;
        variant:
            'soft' | 'brand' | 'success' | 'warning' | 'danger' | 'outline';
    }
> = {
    previewed: { label: 'Previewed', variant: 'brand' },
    queued: { label: 'Queued', variant: 'outline' },
    processing: { label: 'Processing', variant: 'outline' },
    completed: { label: 'Completed', variant: 'success' },
    completed_with_errors: {
        label: 'Completed with errors',
        variant: 'warning',
    },
    failed: { label: 'Failed', variant: 'danger' },
    invalid: { label: 'Needs attention', variant: 'danger' },
};

const statusLabel = (status: string): string =>
    statusMeta[status]?.label ?? status.replaceAll('_', ' ');

const statusVariant = (
    status: string,
): 'soft' | 'brand' | 'success' | 'warning' | 'danger' | 'outline' =>
    statusMeta[status]?.variant ?? 'soft';

const showNumber = (value: number | null | undefined): string =>
    value === null || value === undefined ? '—' : String(value);

export default function ImportsIndex({
    imports,
    selected_import: selected,
    modes,
    columns,
    template_url,
}: ImportsIndexProps) {
    const [uploadError, setUploadError] = useState<string | null>(null);
    const perPage = perPageParam(imports.per_page);

    const form = useForm<{ file: File | null; mode: string }>({
        file: null,
        mode: modes[0]?.value ?? 'create_only',
    });

    const modeLabel = (mode: string): string => {
        const match = modes.find((item) => item.value === mode);

        if (match !== undefined) {
            return match.value === 'upsert'
                ? 'Upsert'
                : match.value === 'create_only'
                  ? 'Create only'
                  : match.label;
        }

        return mode.replaceAll('_', ' ');
    };

    const errors = form.errors as Record<string, string | undefined>;
    const uploadErrorSummary = Array.from(
        new Set([
            ...(uploadError !== null ? [uploadError] : []),
            ...Object.values(errors).filter((message): message is string =>
                Boolean(message),
            ),
        ]),
    );

    const submitPreview = (event: FormEvent) => {
        event.preventDefault();
        setUploadError(null);

        if (form.data.file === null) {
            setUploadError('Choose a CSV file to validate.');

            return;
        }

        form.post('/admin/imports/preview', {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const runImport = (row: ImportRowData) => {
        router.post(
            `/admin/imports/${row.id}/run`,
            {},
            {
                preserveScroll: true,
                preserveState: true,
            },
        );
    };

    const refreshStatus = () => {
        router.reload();
    };

    return (
        <AdminLayout
            title="CSV import"
            description="Bulk-create or update products from a CSV file: one row per variant, grouped by product name. Validate first, then run the import in the background."
            active="catalogue"
        >
            <div className="grid grid-cols-1 gap-6">
                <div className="flex justify-end">
                    <ExportMenu table="imports" />
                </div>
                <div className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_360px] xl:items-start">
                    <Card>
                        <CardHeader>
                            <CardTitle>Import a CSV file</CardTitle>
                            <CardDescription>
                                Upload a .csv up to 10 MB. Every row is
                                validated before anything is written — you can
                                review the preview and errors first.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-4">
                            {uploadErrorSummary.length > 0 && (
                                <Alert
                                    variant="danger"
                                    title="Please check the upload"
                                >
                                    <ul className="mt-1 list-disc space-y-1 pl-5">
                                        {uploadErrorSummary.map((message) => (
                                            <li key={message}>{message}</li>
                                        ))}
                                    </ul>
                                </Alert>
                            )}

                            <form
                                onSubmit={submitPreview}
                                className="grid grid-cols-1 gap-4"
                            >
                                <FileUpload
                                    label="Drop a CSV file here, or browse"
                                    hint="CSV or TXT · up to 10 MB · one row per variant"
                                    accept=".csv,text/csv,text/plain"
                                    files={
                                        form.data.file ? [form.data.file] : []
                                    }
                                    onChange={(files) =>
                                        form.setData('file', files[0] ?? null)
                                    }
                                    error={form.errors.file}
                                />
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                                    <Field
                                        label="Import mode"
                                        htmlFor="import-mode"
                                        required
                                        hint="Create-only skips products that already exist. Upsert updates matching products and variants in place."
                                    >
                                        <select
                                            id="import-mode"
                                            className={selectClass}
                                            value={form.data.mode}
                                            onChange={(event) =>
                                                form.setData(
                                                    'mode',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            {modes.map((mode) => (
                                                <option
                                                    key={mode.value}
                                                    value={mode.value}
                                                >
                                                    {mode.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Button
                                        type="submit"
                                        variant="secondary"
                                        disabled={form.processing}
                                    >
                                        <UploadCloud aria-hidden="true" />
                                        {form.processing
                                            ? 'Validating…'
                                            : 'Validate and preview'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Template and columns</CardTitle>
                            <CardDescription>
                                Start from the template so the headers match.
                                The import expects {columns.length} columns, in
                                any order.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-4">
                            <Button asChild variant="outline">
                                <a href={template_url}>
                                    <Download aria-hidden="true" />
                                    Download CSV template
                                </a>
                            </Button>
                            <details className="group rounded-xl border border-line bg-surface-subtle/50 px-4 py-3">
                                <summary className="cursor-pointer text-sm font-medium text-ink select-none">
                                    Column reference ({columns.length})
                                </summary>
                                <p className="mt-2 text-xs leading-relaxed text-muted">
                                    Required:{' '}
                                    <span className="font-mono text-ink-soft">
                                        product_name
                                    </span>
                                    ,{' '}
                                    <span className="font-mono text-ink-soft">
                                        category
                                    </span>
                                    ,{' '}
                                    <span className="font-mono text-ink-soft">
                                        variant_sku
                                    </span>
                                    ,{' '}
                                    <span className="font-mono text-ink-soft">
                                        variant_price
                                    </span>
                                    . Rows with the same product name are
                                    grouped into one product; option values
                                    define its variants.
                                </p>
                                <ul className="mt-3 flex flex-wrap gap-1.5">
                                    {columns.map((column) => (
                                        <li
                                            key={column}
                                            className="rounded-full border border-line bg-surface px-2.5 py-0.5 font-mono text-[11px] text-ink-soft"
                                        >
                                            {column}
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        </CardContent>
                    </Card>
                </div>

                {selected !== null && (
                    <SelectedImportPanel
                        selected={selected}
                        modeLabel={modeLabel}
                        onRun={() => runImport(selected)}
                        onRefresh={refreshStatus}
                    />
                )}

                <Card className="overflow-hidden">
                    <CardHeader>
                        <CardTitle>Import history</CardTitle>
                        <CardDescription>
                            Every validated file is kept here with its counts,
                            error report and result.
                        </CardDescription>
                    </CardHeader>
                    {imports.data.length === 0 ? (
                        <CardContent>
                            <EmptyState
                                icon={FileSpreadsheet}
                                title="No imports yet"
                                description="Download the template, fill in your products and upload the CSV above. You will see a validation preview before anything is imported."
                            />
                        </CardContent>
                    ) : (
                        <>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Uploaded</TableHead>
                                        <TableHead>File</TableHead>
                                        <TableHead>Mode</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="hidden md:table-cell">
                                            Rows
                                        </TableHead>
                                        <TableHead className="hidden md:table-cell">
                                            Products
                                        </TableHead>
                                        <TableHead className="hidden lg:table-cell">
                                            Result
                                        </TableHead>
                                        <TableHead>Errors</TableHead>
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {imports.data.map((row) => (
                                        <TableRow
                                            key={row.id}
                                            className={
                                                row.id === selected?.id
                                                    ? 'bg-electric-50/60'
                                                    : undefined
                                            }
                                        >
                                            <TableCell className="font-mono text-[11px] whitespace-nowrap">
                                                {row.created_at ?? '—'}
                                                {row.user && (
                                                    <span className="mt-0.5 block font-sans text-[11px] text-muted">
                                                        {row.user}
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="max-w-[220px]">
                                                <p
                                                    className="truncate font-medium text-ink"
                                                    title={row.filename}
                                                >
                                                    {row.filename}
                                                </p>
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                {modeLabel(row.mode)}
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                <Badge
                                                    variant={statusVariant(
                                                        row.status,
                                                    )}
                                                >
                                                    {statusLabel(row.status)}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="hidden font-mono text-xs md:table-cell">
                                                {showNumber(row.total_rows)}
                                            </TableCell>
                                            <TableCell className="hidden font-mono text-xs md:table-cell">
                                                {showNumber(row.product_count)}
                                            </TableCell>
                                            <TableCell className="hidden text-xs lg:table-cell">
                                                <span className="text-success-700">
                                                    {showNumber(
                                                        row.created_count,
                                                    )}{' '}
                                                    created
                                                </span>
                                                {' · '}
                                                <span className="text-electric-700">
                                                    {showNumber(
                                                        row.updated_count,
                                                    )}{' '}
                                                    updated
                                                </span>
                                                {' · '}
                                                <span className="text-danger-700">
                                                    {showNumber(
                                                        row.failed_count,
                                                    )}{' '}
                                                    failed
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-2">
                                                    <span className="font-mono text-xs">
                                                        {showNumber(
                                                            row.errors_count,
                                                        )}
                                                    </span>
                                                    {row.error_report_url && (
                                                        <a
                                                            href={
                                                                row.error_report_url
                                                            }
                                                            className="inline-flex size-7 items-center justify-center rounded-full text-electric-700 transition-colors hover:bg-electric-50"
                                                            aria-label={`Download error report for ${row.filename}`}
                                                            title="Download error report"
                                                        >
                                                            <FileDown
                                                                aria-hidden="true"
                                                                className="size-3.5"
                                                            />
                                                        </a>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex justify-end">
                                                    <Button
                                                        asChild
                                                        variant={
                                                            row.id ===
                                                            selected?.id
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                        size="sm"
                                                    >
                                                        <Link
                                                            href={`/admin/imports?${new URLSearchParams(
                                                                {
                                                                    import: String(
                                                                        row.id,
                                                                    ),
                                                                    ...(perPage !==
                                                                    null
                                                                        ? {
                                                                              per_page:
                                                                                  perPage,
                                                                          }
                                                                        : {}),
                                                                },
                                                            ).toString()}`}
                                                            preserveScroll
                                                        >
                                                            View
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                            <div className="border-t border-line p-4">
                                <Pagination
                                    currentPage={imports.current_page}
                                    lastPage={imports.last_page}
                                    perPage={imports.per_page}
                                    total={imports.total}
                                    hrefForPage={(page) =>
                                        imports.links[page]?.url ??
                                        `/admin/imports?page=${page}`
                                    }
                                />
                            </div>
                        </>
                    )}
                </Card>
            </div>
        </AdminLayout>
    );
}

function SelectedImportPanel({
    selected,
    modeLabel,
    onRun,
    onRefresh,
}: {
    selected: SelectedImport;
    modeLabel: (mode: string) => string;
    onRun: () => void;
    onRefresh: () => void;
}) {
    const isWorking =
        selected.status === 'queued' || selected.status === 'processing';

    return (
        <Card>
            <CardHeader>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="grid min-w-0 gap-1.5">
                        <div className="flex flex-wrap items-center gap-2">
                            <CardTitle className="break-all">
                                {selected.filename}
                            </CardTitle>
                            <Badge variant={statusVariant(selected.status)}>
                                {statusLabel(selected.status)}
                            </Badge>
                            <Badge variant="soft">
                                {modeLabel(selected.mode)}
                            </Badge>
                        </div>
                        <CardDescription>
                            {selected.can_run
                                ? 'Nothing has been written yet. Review the summary below, then run the import.'
                                : selected.status === 'queued' ||
                                    selected.status === 'processing'
                                  ? 'The import is running in the background. Refresh to see the final result.'
                                  : selected.finished_at
                                    ? `Finished ${selected.finished_at}.`
                                    : 'This import cannot be run.'}
                        </CardDescription>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {selected.can_run && (
                            <Button type="button" onClick={onRun}>
                                <Play aria-hidden="true" />
                                Run import
                            </Button>
                        )}
                        {isWorking && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onRefresh}
                            >
                                <RefreshCw aria-hidden="true" />
                                Refresh status
                            </Button>
                        )}
                        {selected.error_report_url && (
                            <Button asChild variant="outline">
                                <a href={selected.error_report_url}>
                                    <Download aria-hidden="true" />
                                    Download error report
                                </a>
                            </Button>
                        )}
                    </div>
                </div>
            </CardHeader>
            <CardContent className="grid grid-cols-1 gap-6">
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <Stat
                        label="Rows"
                        value={showNumber(selected.total_rows)}
                    />
                    <Stat
                        label="Products"
                        value={showNumber(selected.product_count)}
                    />
                    <Stat
                        label="Created"
                        value={showNumber(selected.created_count)}
                        tone="success"
                    />
                    <Stat
                        label="Updated"
                        value={showNumber(selected.updated_count)}
                        tone="brand"
                    />
                    <Stat
                        label="Failed"
                        value={showNumber(selected.failed_count)}
                        tone="danger"
                    />
                    <Stat
                        label="Errors"
                        value={showNumber(selected.errors_count)}
                        tone="danger"
                    />
                </div>

                {selected.errors.length > 0 && (
                    <div className="grid grid-cols-1 gap-2">
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h4 className="text-sm font-semibold text-ink">
                                Validation issues
                            </h4>
                            <span className="text-xs text-muted">
                                Showing {selected.errors.length} of{' '}
                                {showNumber(selected.errors_count)}. Download
                                the error report for the full list.
                            </span>
                        </div>
                        <div className="overflow-hidden rounded-2xl border border-line">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Row</TableHead>
                                        <TableHead>Column</TableHead>
                                        <TableHead>Severity</TableHead>
                                        <TableHead>Message</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {selected.errors.map((error) => (
                                        <TableRow key={error.id}>
                                            <TableCell className="font-mono text-xs">
                                                {error.row_number ?? '—'}
                                            </TableCell>
                                            <TableCell className="font-mono text-[11px] whitespace-nowrap">
                                                {error.column_name ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={
                                                        error.severity ===
                                                        'warning'
                                                            ? 'warning'
                                                            : 'danger'
                                                    }
                                                    className="capitalize"
                                                >
                                                    {error.severity}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="min-w-[220px] text-ink-soft">
                                                {error.message}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </div>
                )}

                {selected.errors.length === 0 &&
                    selected.status !== 'invalid' && (
                        <div className="flex items-start gap-2.5 rounded-2xl border border-success-100 bg-success-50 px-4 py-3 text-sm text-success-700">
                            <CheckCircle2
                                aria-hidden="true"
                                className="mt-0.5 size-4 shrink-0"
                            />
                            <span>
                                No blocking errors were found in this file.
                            </span>
                        </div>
                    )}

                <div className="grid grid-cols-1 gap-2">
                    <h4 className="text-sm font-semibold text-ink">
                        Products in this file
                    </h4>
                    {selected.sample_products.length === 0 ? (
                        <p className="rounded-2xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-4 text-sm text-muted">
                            No products could be read from this file.
                        </p>
                    ) : (
                        <ul className="grid grid-cols-1 gap-2.5">
                            {selected.sample_products.map((product) => (
                                <li
                                    key={product.slug}
                                    className="grid grid-cols-1 gap-2 rounded-2xl border border-line bg-surface p-3.5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                                >
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p className="font-medium text-ink">
                                                {product.name}
                                            </p>
                                            <Badge
                                                variant={
                                                    product.status ===
                                                    'published'
                                                        ? 'success'
                                                        : 'soft'
                                                }
                                                className="capitalize"
                                            >
                                                {product.status}
                                            </Badge>
                                            {product.featured && (
                                                <Badge variant="warning">
                                                    Featured
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="mt-1 font-mono text-[11px] break-all text-muted">
                                            /{product.slug} · {product.category}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted sm:justify-end">
                                        <Badge variant="outline">
                                            {product.variants}{' '}
                                            {product.variants === 1
                                                ? 'variant'
                                                : 'variants'}
                                        </Badge>
                                        <Badge variant="outline">
                                            {product.image_count}{' '}
                                            {product.image_count === 1
                                                ? 'image'
                                                : 'images'}
                                        </Badge>
                                        {product.option_groups.map(
                                            (groupName) => (
                                                <Badge
                                                    key={groupName}
                                                    variant="brand"
                                                >
                                                    {groupName}
                                                </Badge>
                                            ),
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}

function Stat({
    label,
    value,
    tone = 'default',
}: {
    label: string;
    value: string;
    tone?: 'default' | 'success' | 'brand' | 'danger';
}) {
    const toneClass = {
        default: 'text-ink',
        success: 'text-success-700',
        brand: 'text-electric-700',
        danger: 'text-danger-700',
    }[tone];

    return (
        <div className="rounded-xl border border-line bg-surface-subtle/50 px-3.5 py-3">
            <p className="font-mono text-[10px] font-semibold tracking-[0.12em] text-muted uppercase">
                {label}
            </p>
            <p
                className={`mt-1 font-display text-xl font-semibold ${toneClass}`}
            >
                {value}
            </p>
        </div>
    );
}
