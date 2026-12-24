import { Alert } from '@/components/ui/alert';
import { Badge, type BadgeProps } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin-layout';
import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Mail,
    MessageSquareText,
    Phone,
    Plus,
    ReceiptText,
    RefreshCw,
    UserRound,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';

interface CustomerOrderRow {
    id: number;
    order_number: string;
    status: string;
    status_label: string;
    total_label: string;
    delivery_method: string;
    payment_method: string | null;
    payment_status_label: string;
    placed_at_label: string | null;
    url: string;
}

interface CustomerNoteRow {
    id: number;
    body: string;
    author: string;
    created_at_label: string | null;
}

interface CustomerShowProps {
    customer: {
        name: string;
        email: string;
        phone: string;
        has_account: boolean;
        account_url: string | null;
        orders_count: number;
        lifetime_value: number;
        lifetime_value_label: string;
        last_order_at_label: string | null;
        first_order_at_label: string | null;
    };
    orders: CustomerOrderRow[];
    notes: CustomerNoteRow[];
    notes_url: string;
    resend_receipt_url: string;
    quick_order_url: string;
    can_manage: boolean;
    index_url: string;
}

const orderBadge: Record<string, BadgeProps['variant']> = {
    pending_payment: 'brand',
    paid: 'success',
    processing: 'brand',
    dispatched: 'warning',
    delivered: 'success',
    payment_review: 'warning',
    expired: 'soft',
    cancelled: 'danger',
    refunded: 'navy',
};

export default function CustomerShow({
    customer,
    orders,
    notes,
    notes_url,
    resend_receipt_url,
    quick_order_url,
    can_manage,
}: CustomerShowProps) {
    const noteForm = useForm({ body: '' });
    const [resending, setResending] = useState(false);

    const submitNote = (event: FormEvent) => {
        event.preventDefault();
        noteForm.post(notes_url, {
            preserveScroll: true,
            onSuccess: () => noteForm.reset('body'),
        });
    };

    const resendReceipt = () => {
        setResending(true);
        router.post(
            resend_receipt_url,
            {},
            {
                preserveScroll: true,
                onFinish: () => setResending(false),
            },
        );
    };

    const noteError = Object.values(noteForm.errors).find(Boolean) ?? null;

    return (
        <AdminLayout
            title={customer.name}
            description={`${customer.email}${customer.phone ? ` · ${customer.phone}` : ''}`}
            active="customers"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href="/admin/customers"
                        className="inline-flex items-center gap-1.5 text-sm font-semibold text-ink-soft hover:text-electric-600"
                    >
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        All customers
                    </Link>
                    {can_manage && (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild size="sm">
                                <Link href={quick_order_url}>
                                    <Plus aria-hidden="true" />
                                    New order for customer
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={resending || orders.length === 0}
                                onClick={resendReceipt}
                            >
                                <RefreshCw aria-hidden="true" />
                                {resending
                                    ? 'Queueing…'
                                    : 'Resend latest receipt'}
                            </Button>
                            <p className="w-full text-xs leading-relaxed text-muted">
                                Receipts can land in Spam or Junk — ask the
                                customer to check there and mark Vape Circuit
                                as “Not spam”.
                            </p>
                        </div>
                    )}
                </div>

                <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_21rem]">
                    <div className="grid min-w-0 gap-5">
                        <Card>
                            <CardHeader>
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2.5">
                                        <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                            <ReceiptText
                                                aria-hidden="true"
                                                className="size-4.5"
                                            />
                                        </span>
                                        <div>
                                            <CardTitle className="text-base">
                                                Order history
                                            </CardTitle>
                                            <CardDescription>
                                                {customer.orders_count} order
                                                {customer.orders_count === 1
                                                    ? ''
                                                    : 's'}{' '}
                                                · lifetime value{' '}
                                                {customer.lifetime_value_label}
                                            </CardDescription>
                                        </div>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent>
                                {orders.length === 0 ? (
                                    <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-5 text-center text-sm text-muted">
                                        No orders yet. Create a manual order to
                                        get started.
                                    </p>
                                ) : (
                                    <ul className="grid grid-cols-1 gap-2.5">
                                        {orders.map((order) => (
                                            <li
                                                key={order.id}
                                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line px-3.5 py-3"
                                            >
                                                <div className="min-w-0">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <Link
                                                            href={order.url}
                                                            className="font-mono text-[13px] font-semibold text-ink hover:text-electric-600"
                                                        >
                                                            {order.order_number}
                                                        </Link>
                                                        <Badge
                                                            variant={
                                                                orderBadge[
                                                                    order.status
                                                                ] ?? 'soft'
                                                            }
                                                        >
                                                            {order.status_label}
                                                        </Badge>
                                                        {order.delivery_method ===
                                                            'pickup' && (
                                                            <Badge variant="outline">
                                                                Pickup
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <p className="mt-1 text-xs text-muted">
                                                        {order.placed_at_label ??
                                                            '—'}{' '}
                                                        ·{' '}
                                                        {
                                                            order.payment_status_label
                                                        }
                                                        {order.payment_method
                                                            ? ` · ${order.payment_method}`
                                                            : ''}
                                                    </p>
                                                </div>
                                                <div className="flex items-center gap-3">
                                                    <span className="text-sm font-semibold text-ink">
                                                        {order.total_label}
                                                    </span>
                                                    <Button
                                                        asChild
                                                        size="xs"
                                                        variant="outline"
                                                    >
                                                        <Link href={order.url}>
                                                            View
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <div className="flex items-center gap-2.5">
                                    <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                        <MessageSquareText
                                            aria-hidden="true"
                                            className="size-4.5"
                                        />
                                    </span>
                                    <div>
                                        <CardTitle className="text-base">
                                            Customer notes
                                        </CardTitle>
                                        <CardDescription>
                                            Shared team notes about this
                                            customer — never shown to them.
                                        </CardDescription>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-4">
                                {can_manage && (
                                    <form
                                        onSubmit={submitNote}
                                        className="grid grid-cols-1 gap-2.5"
                                    >
                                        <Label htmlFor="customer-note">
                                            Add a note
                                        </Label>
                                        <Textarea
                                            id="customer-note"
                                            value={noteForm.data.body}
                                            onChange={(event) =>
                                                noteForm.setData(
                                                    'body',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="e.g. Prefers pickup after 5pm, wholesale enquiry"
                                            maxLength={2000}
                                            className="min-h-20"
                                        />
                                        {noteError && (
                                            <Alert variant="danger">
                                                {noteError}
                                            </Alert>
                                        )}
                                        <div className="flex justify-end">
                                            <Button
                                                type="submit"
                                                size="sm"
                                                variant="secondary"
                                                disabled={noteForm.processing}
                                            >
                                                {noteForm.processing
                                                    ? 'Saving…'
                                                    : 'Save note'}
                                            </Button>
                                        </div>
                                    </form>
                                )}

                                {notes.length === 0 ? (
                                    <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-4 text-center text-[13px] text-muted">
                                        No notes for this customer yet.
                                    </p>
                                ) : (
                                    <ul className="grid grid-cols-1 gap-2.5">
                                        {notes.map((note) => (
                                            <li
                                                key={note.id}
                                                className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3"
                                            >
                                                <p className="text-[13.5px] leading-relaxed whitespace-pre-line text-ink">
                                                    {note.body}
                                                </p>
                                                <p className="mt-1.5 font-mono text-[11px] text-muted">
                                                    {note.author} ·{' '}
                                                    {note.created_at_label ??
                                                        '—'}
                                                </p>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="grid min-w-0 gap-5">
                        <Card>
                            <CardHeader>
                                <div className="flex items-center gap-2.5">
                                    <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                        <UserRound
                                            aria-hidden="true"
                                            className="size-4.5"
                                        />
                                    </span>
                                    <div>
                                        <CardTitle className="text-base">
                                            Customer details
                                        </CardTitle>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid grid-cols-1 gap-3 text-[13.5px]">
                                    <div>
                                        <dt className="font-mono text-[10px] font-semibold tracking-[0.14em] text-muted uppercase">
                                            Name
                                        </dt>
                                        <dd className="mt-1 flex flex-wrap items-center gap-2 text-ink">
                                            {customer.name}
                                            <Badge
                                                variant={
                                                    customer.has_account
                                                        ? 'success'
                                                        : 'soft'
                                                }
                                            >
                                                {customer.has_account
                                                    ? 'Customer account'
                                                    : 'Guest checkout'}
                                            </Badge>
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="font-mono text-[10px] font-semibold tracking-[0.14em] text-muted uppercase">
                                            Email
                                        </dt>
                                        <dd className="mt-1">
                                            <a
                                                href={`mailto:${customer.email}`}
                                                className="inline-flex items-center gap-1.5 break-all text-electric-600 hover:underline"
                                            >
                                                <Mail
                                                    aria-hidden="true"
                                                    className="size-3.5 shrink-0"
                                                />
                                                {customer.email}
                                            </a>
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="font-mono text-[10px] font-semibold tracking-[0.14em] text-muted uppercase">
                                            Phone
                                        </dt>
                                        <dd className="mt-1 inline-flex items-center gap-1.5 text-ink">
                                            <Phone
                                                aria-hidden="true"
                                                className="size-3.5 text-muted"
                                            />
                                            {customer.phone || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="font-mono text-[10px] font-semibold tracking-[0.14em] text-muted uppercase">
                                            Lifetime value
                                        </dt>
                                        <dd className="mt-1 font-semibold text-ink">
                                            {customer.lifetime_value_label}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="font-mono text-[10px] font-semibold tracking-[0.14em] text-muted uppercase">
                                            First order
                                        </dt>
                                        <dd className="mt-1 text-ink">
                                            {customer.first_order_at_label ??
                                                '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="font-mono text-[10px] font-semibold tracking-[0.14em] text-muted uppercase">
                                            Last order
                                        </dt>
                                        <dd className="mt-1 text-ink">
                                            {customer.last_order_at_label ??
                                                '—'}
                                        </dd>
                                    </div>
                                </dl>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
