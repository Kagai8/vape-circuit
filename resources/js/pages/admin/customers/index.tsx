import { ExportMenu } from '@/components/admin/export-menu';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { EmptyState } from '@/components/ui/empty-state';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Pagination, perPageParam } from '@/components/ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin-layout';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/catalogue';
import { Link, router } from '@inertiajs/react';
import { Mail, MessageSquare, Search, Users } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { toast } from 'sonner';

interface CustomerRow {
    customer_key: string;
    name: string;
    email: string;
    phone: string;
    orders_count: number;
    lifetime_value: number;
    lifetime_value_label: string;
    last_order_at_label: string | null;
    has_account: boolean;
    url: string;
}

interface CustomersIndexProps {
    customers: Paginated<CustomerRow>;
    filters: { q: string };
    can_manage: boolean;
    bulk_sms_url: string;
    bulk_email_url: string;
    sms_configured: boolean;
    sms_max_length: number;
}

type BulkMode = 'sms' | 'email';

export default function CustomersIndex({
    customers,
    filters,
    can_manage,
    bulk_sms_url,
    bulk_email_url,
    sms_configured,
    sms_max_length,
}: CustomersIndexProps) {
    const [q, setQ] = useState(filters.q ?? '');
    const perPage = perPageParam(customers.per_page);
    const [selected, setSelected] = useState<string[]>([]);
    const [bulkMode, setBulkMode] = useState<BulkMode | null>(null);
    const [smsTitle, setSmsTitle] = useState('');
    const [smsMessage, setSmsMessage] = useState('');
    const [emailSubject, setEmailSubject] = useState('');
    const [emailMessage, setEmailMessage] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    useEffect(() => {
        setSelected([]);
    }, [customers.current_page, customers.per_page, filters.q]);

    const pageKeys = customers.data.map((customer) => customer.customer_key);
    const selectedCustomers = customers.data.filter((customer) =>
        selected.includes(customer.customer_key),
    );
    const allSelected =
        pageKeys.length > 0 && selectedCustomers.length === pageKeys.length;
    const hasFilters = filters.q !== '';

    const toggleCustomer = (key: string) => {
        setSelected((current) =>
            current.includes(key)
                ? current.filter((item) => item !== key)
                : [...current, key],
        );
    };

    const toggleAllOnPage = () => {
        if (allSelected) {
            setSelected((current) =>
                current.filter((key) => !pageKeys.includes(key)),
            );
            return;
        }

        setSelected((current) =>
            Array.from(new Set([...current, ...pageKeys])),
        );
    };

    const openBulk = (mode: BulkMode) => {
        setSmsTitle('');
        setSmsMessage('');
        setEmailSubject('');
        setEmailMessage('');
        setErrors({});
        setProcessing(false);
        setBulkMode(mode);
    };

    const closeBulk = () => {
        if (!processing) {
            setBulkMode(null);
            setErrors({});
        }
    };

    const submitBulk = (event: FormEvent) => {
        event.preventDefault();

        if (processing || !bulkMode) {
            return;
        }

        setProcessing(true);
        setErrors({});

        const url = bulkMode === 'sms' ? bulk_sms_url : bulk_email_url;
        const payload =
            bulkMode === 'sms'
                ? {
                      customers: selected,
                      title: smsTitle.trim() || null,
                      message: smsMessage.trim(),
                  }
                : {
                      customers: selected,
                      subject: emailSubject.trim(),
                      message: emailMessage.trim(),
                  };

        router.post(url, payload, {
            preserveScroll: true,
            onSuccess: () => {
                setBulkMode(null);
                setSelected([]);
                setSmsTitle('');
                setSmsMessage('');
                setEmailSubject('');
                setEmailMessage('');
            },
            onError: (allErrors) => {
                setErrors(allErrors);
                const firstError = Object.values(allErrors)[0];
                if (firstError) {
                    toast.error(firstError);
                }
            },
            onFinish: () => setProcessing(false),
        });
    };

    const selectedNames = selectedCustomers
        .slice(0, 3)
        .map((customer) => customer.name || customer.email)
        .join(', ');
    const moreSelected = Math.max(0, selectedCustomers.length - 3);
    const selectedLabel = `${selected.length} selected customer${selected.length === 1 ? '' : 's'}`;

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        const query: Record<string, string> = {};
        if (q.trim() !== '') query.q = q.trim();
        if (perPage !== null) query.per_page = perPage;
        router.get('/admin/customers', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <AdminLayout
            title="Customers"
            description="Everyone who has ordered — contact details, lifetime value, order history and notes."
            active="customers"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex justify-end">
                    <ExportMenu table="customers" />
                </div>
                <form
                    onSubmit={apply}
                    className="flex flex-wrap items-center gap-2"
                >
                    <div className="relative min-w-0 flex-1 sm:max-w-xs">
                        <Search
                            aria-hidden="true"
                            className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted"
                        />
                        <Input
                            value={q}
                            onChange={(event) => setQ(event.target.value)}
                            placeholder="Search name, email, phone or order number"
                            aria-label="Search customers"
                            className="pl-10"
                        />
                    </div>
                    <Button type="submit" size="sm" variant="secondary">
                        Search
                    </Button>
                    {hasFilters && (
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => {
                                setQ('');
                                router.get(
                                    '/admin/customers',
                                    perPage !== null
                                        ? { per_page: perPage }
                                        : {},
                                    {
                                        replace: true,
                                    },
                                );
                            }}
                        >
                            Clear
                        </Button>
                    )}
                </form>

                <p className="text-sm text-muted">
                    {customers.total === 0 ? (
                        'No customers found.'
                    ) : (
                        <>
                            Showing{' '}
                            <span className="font-semibold text-ink">
                                {customers.from}–{customers.to}
                            </span>{' '}
                            of{' '}
                            <span className="font-semibold text-ink">
                                {customers.total}
                            </span>{' '}
                            customers
                        </>
                    )}
                </p>

                {can_manage && customers.data.length > 0 && (
                    <Card className="flex flex-wrap items-center justify-between gap-3 p-3.5">
                        <label className="flex cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                            <Checkbox
                                checked={allSelected}
                                onCheckedChange={toggleAllOnPage}
                                aria-label="Select all customers on this page"
                            />
                            <span>Select all on this page</span>
                            {selected.length > 0 && (
                                <span className="ml-1 rounded-full bg-electric-50 px-2.5 py-0.5 text-xs font-semibold text-electric-700">
                                    {selected.length} selected
                                </span>
                            )}
                        </label>
                        <div className="flex flex-wrap items-center gap-2">
                            {selected.length > 0 && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => setSelected([])}
                                >
                                    Clear
                                </Button>
                            )}
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                disabled={selected.length === 0}
                                onClick={() => openBulk('sms')}
                            >
                                <MessageSquare
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                Send SMS
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                disabled={selected.length === 0}
                                onClick={() => openBulk('email')}
                            >
                                <Mail aria-hidden="true" className="size-4" />
                                Send email
                            </Button>
                        </div>
                    </Card>
                )}

                {customers.data.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title={
                            hasFilters
                                ? 'No customers match that search'
                                : 'No customers yet'
                        }
                        description={
                            hasFilters
                                ? 'Try a different name, email, phone number or order number.'
                                : 'Customers appear here as soon as an order is placed.'
                        }
                    />
                ) : (
                    <>
                        <div className="grid grid-cols-1 gap-3 md:hidden">
                            {customers.data.map((customer) => {
                                const isSelected = selected.includes(
                                    customer.customer_key,
                                );

                                return (
                                    <Card
                                        key={customer.customer_key}
                                        className={cn(
                                            'p-4',
                                            isSelected &&
                                                'ring-2 ring-electric-500/40',
                                        )}
                                    >
                                        <div className="flex items-start gap-3">
                                            {can_manage && (
                                                <Checkbox
                                                    checked={isSelected}
                                                    onCheckedChange={() =>
                                                        toggleCustomer(
                                                            customer.customer_key,
                                                        )
                                                    }
                                                    aria-label={`Select ${customer.name || customer.email}`}
                                                    className="mt-0.5"
                                                />
                                            )}
                                            <div className="flex min-w-0 flex-1 items-start justify-between gap-3">
                                                <div className="min-w-0">
                                                    <Link
                                                        href={customer.url}
                                                        className="text-sm font-semibold text-ink hover:text-electric-600"
                                                    >
                                                        {customer.name}
                                                    </Link>
                                                    <p className="mt-0.5 truncate text-xs text-muted">
                                                        {customer.email}
                                                    </p>
                                                    <p className="mt-0.5 text-xs text-muted">
                                                        {customer.phone}
                                                    </p>
                                                </div>
                                                {customer.has_account ? (
                                                    <Badge variant="success">
                                                        Account
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="soft">
                                                        Guest
                                                    </Badge>
                                                )}
                                            </div>
                                        </div>
                                        <div className="mt-3 grid grid-cols-2 gap-2 border-t border-line pt-3 text-sm">
                                            <div>
                                                <p className="text-[11px] text-muted">
                                                    Orders
                                                </p>
                                                <p className="font-semibold text-ink">
                                                    {customer.orders_count}
                                                </p>
                                            </div>
                                            <div>
                                                <p className="text-[11px] text-muted">
                                                    Lifetime value
                                                </p>
                                                <p className="font-semibold text-ink">
                                                    {
                                                        customer.lifetime_value_label
                                                    }
                                                </p>
                                            </div>
                                        </div>
                                        <p className="mt-2 text-xs text-muted">
                                            Last order{' '}
                                            {customer.last_order_at_label ??
                                                '—'}
                                        </p>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="secondary"
                                            className="mt-3 w-full"
                                        >
                                            <Link href={customer.url}>
                                                View customer
                                            </Link>
                                        </Button>
                                    </Card>
                                );
                            })}
                        </div>

                        <div className="hidden md:block">
                            <Card className="overflow-hidden">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="hover:bg-transparent">
                                            {can_manage && (
                                                <TableHead className="w-10 pr-1 pl-5">
                                                    <span className="sr-only">
                                                        Select
                                                    </span>
                                                </TableHead>
                                            )}
                                            <TableHead
                                                className={cn(
                                                    'pr-3',
                                                    !can_manage && 'pl-5',
                                                )}
                                            >
                                                Customer
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Phone
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Orders
                                            </TableHead>
                                            <TableHead className="px-3">
                                                Lifetime value
                                            </TableHead>
                                            <TableHead className="hidden px-3 lg:table-cell">
                                                Last order
                                            </TableHead>
                                            <TableHead className="pr-5 pl-3 text-right">
                                                Actions
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {customers.data.map((customer) => {
                                            const isSelected =
                                                selected.includes(
                                                    customer.customer_key,
                                                );

                                            return (
                                                <TableRow
                                                    key={customer.customer_key}
                                                    className={cn(
                                                        isSelected &&
                                                            'bg-electric-50/40',
                                                    )}
                                                >
                                                    {can_manage && (
                                                        <TableCell className="w-10 pr-1 pl-5">
                                                            <Checkbox
                                                                checked={
                                                                    isSelected
                                                                }
                                                                onCheckedChange={() =>
                                                                    toggleCustomer(
                                                                        customer.customer_key,
                                                                    )
                                                                }
                                                                aria-label={`Select ${customer.name || customer.email}`}
                                                            />
                                                        </TableCell>
                                                    )}
                                                    <TableCell
                                                        className={cn(
                                                            'pr-3',
                                                            !can_manage &&
                                                                'pl-5',
                                                        )}
                                                    >
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <Link
                                                                href={
                                                                    customer.url
                                                                }
                                                                className="text-sm font-semibold text-ink hover:text-electric-600"
                                                            >
                                                                {customer.name}
                                                            </Link>
                                                            {customer.has_account ? (
                                                                <Badge variant="success">
                                                                    Account
                                                                </Badge>
                                                            ) : (
                                                                <Badge variant="soft">
                                                                    Guest
                                                                </Badge>
                                                            )}
                                                        </div>
                                                        <p className="max-w-[220px] truncate text-xs text-muted">
                                                            {customer.email}
                                                        </p>
                                                    </TableCell>
                                                    <TableCell className="px-3 text-[13px] text-ink-soft">
                                                        {customer.phone}
                                                    </TableCell>
                                                    <TableCell className="px-3 text-[13px] font-semibold text-ink">
                                                        {customer.orders_count}
                                                    </TableCell>
                                                    <TableCell className="px-3 text-[13px] font-semibold text-ink">
                                                        {
                                                            customer.lifetime_value_label
                                                        }
                                                    </TableCell>
                                                    <TableCell className="hidden px-3 text-[12px] text-muted lg:table-cell">
                                                        {customer.last_order_at_label ??
                                                            '—'}
                                                    </TableCell>
                                                    <TableCell className="pr-5 pl-3 text-right">
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="secondary"
                                                        >
                                                            <Link
                                                                href={
                                                                    customer.url
                                                                }
                                                            >
                                                                View
                                                            </Link>
                                                        </Button>
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                </Table>
                            </Card>
                        </div>
                    </>
                )}

                <Pagination
                    currentPage={customers.current_page}
                    lastPage={customers.last_page}
                    perPage={customers.per_page}
                    total={customers.total}
                    hrefForPage={(page) => {
                        const params = new URLSearchParams();
                        if (filters.q) {
                            params.set('q', filters.q);
                        }
                        if (page > 1) {
                            params.set('page', String(page));
                        }
                        const query = params.toString();
                        return `/admin/customers${query ? `?${query}` : ''}`;
                    }}
                />
            </div>

            <Dialog
                open={bulkMode !== null}
                onOpenChange={(next) => !next && closeBulk()}
            >
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <p className="font-mono text-[11px] tracking-wider text-muted uppercase">
                            {selectedLabel}
                        </p>
                        <DialogTitle>
                            {bulkMode === 'sms'
                                ? 'Send SMS to selected customers'
                                : 'Email selected customers'}
                        </DialogTitle>
                        <DialogDescription>
                            {bulkMode === 'sms'
                                ? 'Only the customers you selected will receive this SMS. Opted-out or invalid numbers are skipped.'
                                : 'Only the customers you selected will receive this email. Each person gets their own private copy.'}
                        </DialogDescription>
                    </DialogHeader>

                    {bulkMode && (
                        <form
                            onSubmit={submitBulk}
                            className="grid grid-cols-1 gap-4"
                        >
                            <div className="rounded-xl border border-line bg-surface-subtle p-3.5 text-sm">
                                <p className="font-semibold text-ink">
                                    {selectedLabel}
                                </p>
                                <p className="mt-1 text-xs break-words text-muted">
                                    {selectedNames}
                                    {moreSelected > 0
                                        ? ` and ${moreSelected} more`
                                        : ''}
                                </p>
                                {errors.customers && (
                                    <p
                                        role="alert"
                                        className="mt-2 text-[13px] leading-snug font-medium text-danger-600"
                                    >
                                        {errors.customers}
                                    </p>
                                )}
                            </div>

                            {bulkMode === 'sms' ? (
                                <>
                                    {!sms_configured && (
                                        <p className="rounded-xl border border-warning-100 bg-warning-50/70 px-3.5 py-3 text-xs leading-relaxed text-warning-700">
                                            SMS is not configured yet. Ask an
                                            admin to add Africa&apos;s Talking
                                            details in Settings → SMS before
                                            sending.
                                        </p>
                                    )}
                                    <Field
                                        label="Campaign name"
                                        htmlFor="bulk-sms-title"
                                        optional
                                        hint="Only shown to your team in SMS campaigns."
                                        error={errors.title}
                                    >
                                        <Input
                                            id="bulk-sms-title"
                                            value={smsTitle}
                                            onChange={(event) =>
                                                setSmsTitle(event.target.value)
                                            }
                                            maxLength={120}
                                            placeholder="e.g. Weekend offer"
                                            disabled={processing}
                                            aria-invalid={Boolean(errors.title)}
                                        />
                                    </Field>
                                    <Field
                                        label="Message"
                                        htmlFor="bulk-sms-message"
                                        required
                                        hint={`${smsMessage.length}/${sms_max_length} characters. Long messages may be split into multiple SMS parts.`}
                                        error={errors.message}
                                    >
                                        <Textarea
                                            id="bulk-sms-message"
                                            value={smsMessage}
                                            onChange={(event) =>
                                                setSmsMessage(
                                                    event.target.value,
                                                )
                                            }
                                            rows={5}
                                            maxLength={sms_max_length}
                                            placeholder="Write the SMS customers will receive…"
                                            disabled={processing}
                                            aria-invalid={Boolean(
                                                errors.message,
                                            )}
                                        />
                                    </Field>
                                </>
                            ) : (
                                <>
                                    <Field
                                        label="Subject"
                                        htmlFor="bulk-email-subject"
                                        required
                                        error={errors.subject}
                                    >
                                        <Input
                                            id="bulk-email-subject"
                                            value={emailSubject}
                                            onChange={(event) =>
                                                setEmailSubject(
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={150}
                                            placeholder="e.g. Weekend offers are live"
                                            disabled={processing}
                                            aria-invalid={Boolean(
                                                errors.subject,
                                            )}
                                        />
                                    </Field>
                                    <Field
                                        label="Message"
                                        htmlFor="bulk-email-message"
                                        required
                                        hint={`${emailMessage.length}/5000 characters. A greeting with the customer’s name is added automatically and line breaks are kept.`}
                                        error={errors.message}
                                    >
                                        <Textarea
                                            id="bulk-email-message"
                                            value={emailMessage}
                                            onChange={(event) =>
                                                setEmailMessage(
                                                    event.target.value,
                                                )
                                            }
                                            rows={7}
                                            maxLength={5000}
                                            placeholder="Write your message to customers…"
                                            disabled={processing}
                                            aria-invalid={Boolean(
                                                errors.message,
                                            )}
                                        />
                                    </Field>
                                    <p className="rounded-xl border border-warning-100 bg-warning-50/70 px-3.5 py-3 text-xs leading-relaxed text-warning-700">
                                        Emails can land in Spam or Junk.
                                        Customers also see a reminder in the
                                        email to check those folders and mark
                                        Vape Circuit as “Not spam”.
                                    </p>
                                </>
                            )}

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={closeBulk}
                                    disabled={processing}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={
                                        processing ||
                                        selected.length === 0 ||
                                        (bulkMode === 'sms' && !sms_configured)
                                    }
                                >
                                    {processing
                                        ? bulkMode === 'sms'
                                            ? 'Queuing SMS…'
                                            : 'Queuing email…'
                                        : bulkMode === 'sms'
                                          ? `Send SMS to ${selected.length}`
                                          : `Send email to ${selected.length}`}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
