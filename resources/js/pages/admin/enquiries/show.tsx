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
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin-layout';
import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    Mail,
    Phone,
    Reply,
    Save,
    Send,
    User,
} from 'lucide-react';
import type { FormEvent } from 'react';

interface EnquiryReplyPayload {
    id: number;
    subject: string;
    body: string;
    user_name: string | null;
    created_at_label: string | null;
}

interface EnquiryPayload {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    subject: string;
    message: string;
    status: string;
    status_label: string;
    created_at_label: string | null;
    replied_at_label: string | null;
    replied_by_name: string | null;
    replies: EnquiryReplyPayload[];
}

interface EnquiryShowProps {
    enquiry: EnquiryPayload;
    statuses: Array<{ value: string; label: string }>;
    indexUrl: string;
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none';

function statusVariant(
    status: string,
): 'brand' | 'success' | 'soft' | 'warning' {
    switch (status) {
        case 'new':
            return 'warning';
        case 'replied':
            return 'success';
        case 'closed':
            return 'soft';
        default:
            return 'brand';
    }
}

export default function EnquiryShow({
    enquiry,
    statuses,
    indexUrl,
}: EnquiryShowProps) {
    const replyForm = useForm({
        subject: `Re: ${enquiry.subject}`,
        body: '',
    });

    const submitReply = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        replyForm.post(`/admin/enquiries/${enquiry.id}/reply`, {
            preserveScroll: true,
            onSuccess: () => {
                replyForm.reset('body');
            },
        });
    };

    const updateStatus = (status: string) => {
        if (status === enquiry.status) {
            return;
        }

        router.patch(
            `/admin/enquiries/${enquiry.id}/status`,
            { status },
            { preserveScroll: true },
        );
    };

    return (
        <AdminLayout
            title={enquiry.subject}
            description={`Enquiry from ${enquiry.name} · received ${enquiry.created_at_label ?? 'recently'}`}
            active="enquiries"
        >
            <div className="grid max-w-5xl gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button asChild variant="ghost" size="sm">
                        <Link href={indexUrl}>
                            <ArrowLeft aria-hidden="true" />
                            All enquiries
                        </Link>
                    </Button>
                    <div className="flex items-center gap-2">
                        <Badge variant={statusVariant(enquiry.status)}>
                            {enquiry.status_label}
                        </Badge>
                        {enquiry.replied_at_label && (
                            <span className="text-[12.5px] text-muted">
                                Replied {enquiry.replied_at_label}
                                {enquiry.replied_by_name
                                    ? ` by ${enquiry.replied_by_name}`
                                    : ''}
                            </span>
                        )}
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
                    <div className="grid grid-cols-1 gap-5">
                        <Card>
                            <CardHeader>
                                <CardTitle>Message</CardTitle>
                                <CardDescription>
                                    {enquiry.subject}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-4">
                                <div className="grid grid-cols-1 gap-2 rounded-xl border border-line bg-surface-subtle/40 p-4 text-sm">
                                    <div className="flex items-center gap-2 text-ink">
                                        <User
                                            aria-hidden="true"
                                            className="size-4 text-muted"
                                        />
                                        <span className="font-semibold">
                                            {enquiry.name}
                                        </span>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] text-muted">
                                        <a
                                            href={`mailto:${enquiry.email}`}
                                            className="inline-flex items-center gap-1.5 text-electric-700 hover:underline"
                                        >
                                            <Mail
                                                aria-hidden="true"
                                                className="size-3.5"
                                            />
                                            {enquiry.email}
                                        </a>
                                        {enquiry.phone && (
                                            <a
                                                href={`tel:${enquiry.phone}`}
                                                className="inline-flex items-center gap-1.5 text-ink hover:text-electric-600"
                                            >
                                                <Phone
                                                    aria-hidden="true"
                                                    className="size-3.5"
                                                />
                                                {enquiry.phone}
                                            </a>
                                        )}
                                    </div>
                                </div>
                                <div className="text-sm leading-relaxed whitespace-pre-wrap text-ink">
                                    {enquiry.message}
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Replies sent</CardTitle>
                                <CardDescription>
                                    Reply emails are sent from the store contact
                                    address and saved here for the team.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-4">
                                {enquiry.replies.length === 0 ? (
                                    <p className="text-sm text-muted">
                                        No replies sent yet. Send the first
                                        reply below.
                                    </p>
                                ) : (
                                    enquiry.replies.map((reply) => (
                                        <div
                                            key={reply.id}
                                            className="grid grid-cols-1 gap-2 rounded-xl border border-line p-4"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="text-sm font-semibold text-ink">
                                                    {reply.subject}
                                                </span>
                                                <span className="text-[12px] text-muted">
                                                    {reply.user_name ?? 'Team'}{' '}
                                                    ·{' '}
                                                    {reply.created_at_label ??
                                                        ''}
                                                </span>
                                            </div>
                                            <div className="text-sm leading-relaxed whitespace-pre-wrap text-muted">
                                                {reply.body}
                                            </div>
                                        </div>
                                    ))
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <div className="flex items-start gap-3">
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-electric-50 text-electric-600">
                                        <Reply
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    </span>
                                    <div>
                                        <CardTitle>Reply to customer</CardTitle>
                                        <CardDescription>
                                            Sends an email to {enquiry.email}{' '}
                                            and marks this enquiry as replied.
                                        </CardDescription>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitReply}
                                    className="grid grid-cols-1 gap-4"
                                >
                                    <Field
                                        label="Subject"
                                        htmlFor="reply-subject"
                                        required
                                        error={replyForm.errors.subject}
                                    >
                                        <Input
                                            id="reply-subject"
                                            value={replyForm.data.subject}
                                            onChange={(event) =>
                                                replyForm.setData(
                                                    'subject',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Reply message"
                                        htmlFor="reply-body"
                                        required
                                        error={replyForm.errors.body}
                                        hint="Plain text. The customer receives this with your store branding."
                                    >
                                        <Textarea
                                            id="reply-body"
                                            rows={6}
                                            value={replyForm.data.body}
                                            onChange={(event) =>
                                                replyForm.setData(
                                                    'body',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Write your reply…"
                                        />
                                    </Field>
                                    <div className="grid gap-2">
                                        <div>
                                            <Button
                                                type="submit"
                                                disabled={replyForm.processing}
                                            >
                                                {replyForm.processing ? (
                                                    <Spinner />
                                                ) : (
                                                    <Send aria-hidden="true" />
                                                )}
                                                Send reply
                                            </Button>
                                        </div>
                                        <p className="text-xs leading-relaxed text-muted">
                                            Replies can land in the customer’s
                                            Spam or Junk folder. If they say
                                            it didn’t arrive, ask them to check
                                            there and mark Vape Circuit as
                                            “Not spam”.
                                        </p>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    </div>

                    <aside className="grid content-start gap-5">
                        <Card>
                            <CardHeader>
                                <CardTitle>Status</CardTitle>
                                <CardDescription>
                                    Change where this enquiry sits in the inbox.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-3">
                                <Field
                                    label="Enquiry status"
                                    htmlFor="enquiry-status"
                                >
                                    <select
                                        id="enquiry-status"
                                        className={selectClass}
                                        value={enquiry.status}
                                        onChange={(event) =>
                                            updateStatus(event.target.value)
                                        }
                                    >
                                        {statuses.map((status) => (
                                            <option
                                                key={status.value}
                                                value={status.value}
                                            >
                                                {status.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <p className="text-[12.5px] text-muted">
                                    Sending a reply automatically marks the
                                    enquiry as replied.
                                </p>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Customer</CardTitle>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-3 text-sm">
                                <div className="flex items-center gap-2 text-ink">
                                    <User
                                        aria-hidden="true"
                                        className="size-4 text-muted"
                                    />
                                    {enquiry.name}
                                </div>
                                <a
                                    href={`mailto:${enquiry.email}`}
                                    className="flex items-center gap-2 text-electric-700 hover:underline"
                                >
                                    <Mail
                                        aria-hidden="true"
                                        className="size-4 text-muted"
                                    />
                                    {enquiry.email}
                                </a>
                                {enquiry.phone ? (
                                    <a
                                        href={`tel:${enquiry.phone}`}
                                        className="flex items-center gap-2 text-ink hover:text-electric-600"
                                    >
                                        <Phone
                                            aria-hidden="true"
                                            className="size-4 text-muted"
                                        />
                                        {enquiry.phone}
                                    </a>
                                ) : (
                                    <span className="flex items-center gap-2 text-muted">
                                        <Phone
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        No phone provided
                                    </span>
                                )}
                                <div className="flex items-center gap-2 text-muted">
                                    <Building2
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    Received{' '}
                                    {enquiry.created_at_label ?? 'recently'}
                                </div>
                            </CardContent>
                        </Card>

                        <Alert variant="info">
                            <span className="inline-flex items-start gap-2">
                                <Save
                                    aria-hidden="true"
                                    className="mt-0.5 size-4 shrink-0"
                                />
                                Reply emails are queued and delivered to the
                                customer's address shown above.
                            </span>
                        </Alert>
                    </aside>
                </div>
            </div>
        </AdminLayout>
    );
}
