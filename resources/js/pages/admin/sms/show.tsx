import { confirmAction } from '@/components/admin/confirm-dialog';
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
import { Pagination } from '@/components/ui/pagination';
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
import type {
    SmsCampaignPayload,
    SmsMessageRow,
    SmsStatusPayload,
} from '@/types/sms';
import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, RefreshCw, RotateCcw } from 'lucide-react';

interface SmsShowProps {
    campaign: SmsCampaignPayload;
    messages: Paginated<SmsMessageRow>;
    sms: SmsStatusPayload;
    index_url: string;
    retry_url: string;
}

function campaignStatusVariant(
    status: string,
): 'warning' | 'brand' | 'success' | 'danger' | 'navy' {
    if (status === 'scheduled') {
        return 'navy';
    }

    if (status === 'completed') {
        return 'success';
    }

    if (status === 'failed') {
        return 'danger';
    }

    if (status === 'sending') {
        return 'brand';
    }

    return 'warning';
}

function messageStatusVariant(
    status: string,
): 'warning' | 'success' | 'danger' {
    if (status === 'sent') {
        return 'success';
    }

    if (status === 'failed') {
        return 'danger';
    }

    return 'warning';
}

export default function SmsShow({
    campaign,
    messages,
    sms,
    index_url,
    retry_url,
}: SmsShowProps) {
    const retryForm = useForm({});
    const attempted = campaign.sent_count + campaign.failed_count;
    const progress =
        campaign.total_recipients > 0
            ? Math.round((attempted / campaign.total_recipients) * 100)
            : 0;
    const inProgress =
        campaign.status === 'queued' || campaign.status === 'sending';

    const retryFailed = async () => {
        if (!sms.configured || campaign.failed_count === 0) {
            return;
        }

        const confirmed = await confirmAction({
            title: 'Retry failed SMS messages?',
            description: `Retry ${campaign.failed_count} failed SMS message${campaign.failed_count === 1 ? '' : 's'}? SMS credit may be used for successful retries.`,
            confirmLabel: 'Retry failed messages',
            tone: 'default',
        });

        if (!confirmed) {
            return;
        }

        retryForm.post(retry_url, { preserveScroll: true });
    };

    return (
        <AdminLayout
            title={campaign.title}
            description="Bulk SMS campaign delivery details."
            active="sms"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={index_url}>
                            <ArrowLeft aria-hidden="true" />
                            SMS offers
                        </Link>
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => router.reload()}
                    >
                        <RefreshCw aria-hidden="true" />
                        Refresh
                    </Button>
                </div>

                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-center gap-2">
                            <CardTitle className="break-words">
                                {campaign.title}
                            </CardTitle>
                            <Badge
                                variant={campaignStatusVariant(campaign.status)}
                            >
                                {campaign.status_label}
                            </Badge>
                            <Badge variant="outline">
                                {campaign.segment_label ??
                                    campaign.audience_label}
                            </Badge>
                        </div>
                        <CardDescription>
                            {campaign.status === 'scheduled' &&
                            campaign.scheduled_at_label
                                ? `Scheduled for ${campaign.scheduled_at_label} · created ${campaign.created_at_label ?? 'recently'}`
                                : `Queued ${campaign.created_at_label ?? 'recently'}`}
                            {campaign.completed_at_label
                                ? ` · finished ${campaign.completed_at_label}`
                                : ''}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3">
                                <p className="font-mono text-[10px] font-semibold tracking-[0.1em] text-muted uppercase">
                                    Recipients
                                </p>
                                <p className="mt-1 text-xl font-semibold text-ink tabular-nums">
                                    {campaign.total_recipients}
                                </p>
                            </div>
                            <div className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3">
                                <p className="font-mono text-[10px] font-semibold tracking-[0.1em] text-muted uppercase">
                                    Sent
                                </p>
                                <p className="mt-1 text-xl font-semibold text-success-700 tabular-nums">
                                    {campaign.sent_count}
                                </p>
                            </div>
                            <div className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3">
                                <p className="font-mono text-[10px] font-semibold tracking-[0.1em] text-muted uppercase">
                                    Failed
                                </p>
                                <p
                                    className={
                                        campaign.failed_count > 0
                                            ? 'mt-1 text-xl font-semibold text-danger-600 tabular-nums'
                                            : 'mt-1 text-xl font-semibold text-ink tabular-nums'
                                    }
                                >
                                    {campaign.failed_count}
                                </p>
                            </div>
                            <div className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3">
                                <p className="font-mono text-[10px] font-semibold tracking-[0.1em] text-muted uppercase">
                                    Waiting
                                </p>
                                <p className="mt-1 text-xl font-semibold text-ink tabular-nums">
                                    {campaign.queued_count}
                                </p>
                            </div>
                        </div>

                        <div>
                            <div className="flex items-center justify-between text-xs text-muted">
                                <span>
                                    {attempted} of {campaign.total_recipients}{' '}
                                    attempted
                                </span>
                                <span className="font-mono tabular-nums">
                                    {progress}%
                                </span>
                            </div>
                            <div
                                role="progressbar"
                                aria-label="Campaign delivery progress"
                                aria-valuemin={0}
                                aria-valuemax={100}
                                aria-valuenow={progress}
                                className="mt-1.5 h-2 overflow-hidden rounded-full bg-surface-muted"
                            >
                                <div
                                    className="h-full rounded-full bg-electric-500 transition-[width]"
                                    style={{ width: `${progress}%` }}
                                />
                            </div>
                        </div>

                        <div className="rounded-xl border border-line bg-surface px-3.5 py-3">
                            <p className="font-mono text-[10px] font-semibold tracking-[0.1em] text-muted uppercase">
                                Message
                            </p>
                            <p className="mt-1.5 text-sm leading-relaxed break-words whitespace-pre-wrap text-ink">
                                {campaign.message}
                            </p>
                        </div>

                        {inProgress && (
                            <Alert variant="info">
                                Messages are being delivered in the background.
                                Use Refresh to check progress.
                            </Alert>
                        )}

                        {campaign.failed_count > 0 && (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-warning-100 bg-warning-50/70 px-3.5 py-3">
                                <p className="text-sm leading-relaxed text-warning-700">
                                    {campaign.failed_count} message
                                    {campaign.failed_count === 1
                                        ? ''
                                        : 's'}{' '}
                                    failed to send. Retry re-queues only the
                                    failed recipients.
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        !sms.configured || retryForm.processing
                                    }
                                    onClick={retryFailed}
                                >
                                    <RotateCcw aria-hidden="true" />
                                    {retryForm.processing
                                        ? 'Retrying…'
                                        : `Retry failed (${campaign.failed_count})`}
                                </Button>
                            </div>
                        )}

                        {campaign.failed_count > 0 && !sms.configured && (
                            <p className="text-xs text-muted">
                                Configure SMS in Settings before retrying failed
                                messages.
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Recipients</CardTitle>
                        <CardDescription>
                            Every phone number in this campaign with its
                            provider response. Showing {messages.from ?? 0}–
                            {messages.to ?? 0} of {messages.total}.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="px-0 pb-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Recipient</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Provider reference</TableHead>
                                    <TableHead>Sent at</TableHead>
                                    <TableHead>Details</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {messages.data.map((message) => (
                                    <TableRow key={message.id}>
                                        <TableCell className="font-mono text-xs font-semibold whitespace-nowrap text-ink">
                                            {message.phone}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={messageStatusVariant(
                                                    message.status,
                                                )}
                                            >
                                                {message.status_label}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="font-mono text-xs text-muted">
                                            {message.provider_message_id ? (
                                                <span className="block text-ink-soft">
                                                    {
                                                        message.provider_message_id
                                                    }
                                                </span>
                                            ) : null}
                                            {message.provider_status ? (
                                                <span className="block">
                                                    {message.provider_status}
                                                </span>
                                            ) : null}
                                            {!message.provider_message_id &&
                                                !message.provider_status && (
                                                    <span>—</span>
                                                )}
                                        </TableCell>
                                        <TableCell className="text-xs whitespace-nowrap text-muted">
                                            {message.sent_at_label ?? '—'}
                                        </TableCell>
                                        <TableCell className="max-w-[280px] text-xs leading-relaxed">
                                            {message.error ? (
                                                <span className="break-words text-danger-600">
                                                    {message.error}
                                                </span>
                                            ) : (
                                                <span className="text-muted">
                                                    {message.status === 'sent'
                                                        ? 'Delivered to provider'
                                                        : message.status ===
                                                            'queued'
                                                          ? 'Waiting in queue'
                                                          : '—'}
                                                </span>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {messages.total > 0 && (
                        <div className="border-t border-line px-5 py-4 sm:px-6">
                            <Pagination
                                currentPage={messages.current_page}
                                lastPage={messages.last_page}
                                perPage={messages.per_page}
                                total={messages.total}
                                hrefForPage={(page) =>
                                    page === 1
                                        ? campaign.url
                                        : `${campaign.url}?page=${page}`
                                }
                            />
                        </div>
                    )}
                </Card>
            </div>
        </AdminLayout>
    );
}
