import { confirmAction } from '@/components/admin/confirm-dialog';
import { ExportMenu } from '@/components/admin/export-menu';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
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
import { parseManualRecipients, smsSegments } from '@/lib/sms';
import type { Paginated } from '@/types/catalogue';
import type {
    SmsCampaignSummary,
    SmsOptOutRow,
    SmsRecentMessage,
    SmsSegmentOption,
    SmsStatusPayload,
    SmsTemplateRow,
} from '@/types/sms';
import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    Ban,
    Bookmark,
    CalendarClock,
    ExternalLink,
    Megaphone,
    MessageSquareText,
    Save,
    Send,
    Smartphone,
    Trash2,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-surface-subtle disabled:opacity-70';

interface SmsIndexProps {
    sms: SmsStatusPayload;
    audience: { customers_count: number; segments: SmsSegmentOption[] };
    templates: SmsTemplateRow[];
    optOuts: SmsOptOutRow[];
    campaigns: Paginated<SmsCampaignSummary>;
    recent: SmsRecentMessage[];
    limits: { max_length: number; unit_cost_kes: number };
}

function campaignStatusVariant(
    status: string,
): 'warning' | 'brand' | 'success' | 'danger' | 'navy' {
    if (status === 'completed') {
        return 'success';
    }

    if (status === 'failed') {
        return 'danger';
    }

    if (status === 'scheduled') {
        return 'navy';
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

export default function SmsIndex({
    sms,
    audience,
    templates,
    optOuts,
    campaigns,
    recent,
    limits,
}: SmsIndexProps) {
    const campaignForm = useForm({
        title: '',
        message: '',
        audience: 'customers',
        manual_recipients: '',
        segment: 'all',
        scheduled_at: '',
        template_id: '' as string | number,
    });
    const testForm = useForm({
        phone: '',
        message: 'Vape Circuit test SMS - order updates are working.',
    });
    const templateForm = useForm({ name: '', body: '' });
    const optOutForm = useForm({ phone: '', reason: '' });
    const [templateName, setTemplateName] = useState('');

    const manualParsed = parseManualRecipients(
        campaignForm.data.manual_recipients,
    );
    const selectedSegment =
        audience.segments.find(
            (segment) => segment.value === campaignForm.data.segment,
        ) ?? audience.segments[0];
    const recipientCount =
        campaignForm.data.audience === 'customers'
            ? (selectedSegment?.recipients_count ?? audience.customers_count)
            : manualParsed.valid.length;
    const campaignSegments = smsSegments(campaignForm.data.message);
    const testSegments = smsSegments(testForm.data.message);
    const campaignOverLimit = campaignSegments.length > limits.max_length;
    const estimatedCost = (
        recipientCount *
        campaignSegments.segments *
        limits.unit_cost_kes
    ).toFixed(2);
    const isScheduled = campaignForm.data.scheduled_at.trim() !== '';

    const applyTemplate = (id: string) => {
        if (id === '') {
            campaignForm.setData('template_id', '');
            return;
        }
        const template = templates.find((item) => String(item.id) === id);
        if (!template) {
            return;
        }
        campaignForm.setData({
            ...campaignForm.data,
            message: template.body,
            template_id: template.id,
        });
        setTemplateName(template.name);
    };

    const saveTemplate = () => {
        const body = campaignForm.data.message.trim();
        if (templateName.trim() === '' || body === '') {
            return;
        }
        templateForm.transform(() => ({
            name: templateName.trim(),
            body,
        }));
        templateForm.post('/admin/sms/templates', {
            preserveScroll: true,
            onSuccess: () => {
                templateForm.reset();
                setTemplateName('');
            },
        });
    };

    const deleteTemplate = async (template: SmsTemplateRow) => {
        const confirmed = await confirmAction({
            title: 'Delete this SMS template?',
            description: `Delete SMS template “${template.name}”? Existing campaigns are not affected.`,
            confirmLabel: 'Delete template',
        });

        if (!confirmed) {
            return;
        }
        router.delete(template.destroy_url, { preserveScroll: true });
    };

    const submitOptOut = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        optOutForm.post('/admin/sms/opt-outs', {
            preserveScroll: true,
            onSuccess: () => optOutForm.reset(),
        });
    };

    const removeOptOut = async (optOut: SmsOptOutRow) => {
        const confirmed = await confirmAction({
            title: 'Remove this SMS opt-out?',
            description: `Remove the SMS opt-out for ${optOut.phone}? They will receive future campaigns again.`,
            confirmLabel: 'Remove opt-out',
        });

        if (!confirmed) {
            return;
        }
        router.delete(optOut.destroy_url, { preserveScroll: true });
    };

    const firstCampaignError = Object.values(campaignForm.errors).find(Boolean);

    const submitCampaign = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (!sms.configured) {
            return;
        }

        const label = `${recipientCount} recipient${recipientCount === 1 ? '' : 's'}`;
        const scheduleNote = isScheduled
            ? ` Scheduled for ${campaignForm.data.scheduled_at.replace('T', ' ')}.`
            : '';

        const confirmed = await confirmAction({
            title: isScheduled
                ? 'Schedule this SMS campaign?'
                : 'Queue this SMS campaign?',
            description: `${isScheduled ? 'Schedule' : 'Queue'} “${campaignForm.data.title || 'this campaign'}” for ${label}?${scheduleNote} SMS credit may be used when it sends.`,
            confirmLabel: isScheduled ? 'Schedule campaign' : 'Queue campaign',
            tone: 'default',
        });

        if (!confirmed) {
            return;
        }

        campaignForm.transform((data) => ({
            ...data,
            segment: data.audience === 'customers' ? data.segment : 'all',
            manual_recipients:
                data.audience === 'manual' ? data.manual_recipients : null,
            scheduled_at:
                data.scheduled_at.trim() === '' ? null : data.scheduled_at,
            template_id:
                data.template_id === '' || data.template_id === null
                    ? null
                    : Number(data.template_id),
        }));
        campaignForm.post('/admin/sms/campaigns', {
            preserveScroll: true,
            onFinish: () => campaignForm.transform((data) => data),
        });
    };

    const submitTest = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (!sms.configured) {
            return;
        }

        testForm.post('/admin/sms/test', {
            preserveScroll: true,
            onSuccess: () => testForm.reset('phone'),
        });
    };

    return (
        <AdminLayout
            title="SMS offers"
            description="Send transactional order updates and bulk offer campaigns through Africa's Talking, and keep a delivery log for every message."
            active="sms"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex justify-end">
                    <ExportMenu table="sms" />
                </div>
                <Card>
                    <CardContent className="grid grid-cols-1 gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start sm:p-6">
                        <div className="grid grid-cols-1 gap-2.5">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-display text-base font-semibold text-ink">
                                    {sms.provider_label}
                                </span>
                                <Badge
                                    variant={
                                        sms.configured ? 'success' : 'soft'
                                    }
                                >
                                    {sms.configured
                                        ? 'Configured'
                                        : 'Not configured'}
                                </Badge>
                                {sms.provider === 'africastalking' && (
                                    <Badge
                                        variant={
                                            sms.environment === 'live'
                                                ? 'success'
                                                : 'warning'
                                        }
                                    >
                                        {sms.environment === 'live'
                                            ? 'Live'
                                            : 'Sandbox'}
                                    </Badge>
                                )}
                            </div>
                            <p className="text-sm leading-relaxed text-muted">
                                {sms.provider === 'log'
                                    ? 'Log-only mode writes messages to the application log; nothing is delivered.'
                                    : sms.configured
                                      ? `Username ${sms.username || 'not set'} · API key ${sms.api_key_hint ?? 'saved'} (${sms.api_key_source === 'env' ? 'environment' : 'admin settings'}) · Sender ID ${sms.sender_id || 'shared sender'}.`
                                      : 'Add an Africa\u2019s Talking API key and username in Settings to start sending SMS.'}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Badge
                                    variant={
                                        sms.notifications.order_placed
                                            ? 'brand'
                                            : 'outline'
                                    }
                                >
                                    Order placed:{' '}
                                    {sms.notifications.order_placed
                                        ? 'on'
                                        : 'off'}
                                </Badge>
                                <Badge
                                    variant={
                                        sms.notifications.order_status
                                            ? 'brand'
                                            : 'outline'
                                    }
                                >
                                    Payment &amp; status:{' '}
                                    {sms.notifications.order_status
                                        ? 'on'
                                        : 'off'}
                                </Badge>
                            </div>
                        </div>
                        <Button variant="outline" size="sm" asChild>
                            <Link href="/admin/settings">SMS settings</Link>
                        </Button>
                    </CardContent>
                </Card>

                {!sms.configured && (
                    <Alert variant="warning" title="SMS is not configured">
                        Open{' '}
                        <Link
                            href="/admin/settings"
                            className="font-semibold underline underline-offset-4"
                        >
                            Settings
                        </Link>{' '}
                        to save your Africa&apos;s Talking API key and pick the
                        sandbox or live environment. Test sends and campaigns
                        stay disabled until then.
                    </Alert>
                )}

                {sms.provider === 'log' && (
                    <Alert
                        variant="warning"
                        title="Log-only provider is active"
                    >
                        Messages are recorded in the delivery log and
                        application log without being sent. Switch to Africa's
                        Talking in Settings to deliver real SMS.
                    </Alert>
                )}

                {sms.provider === 'africastalking' &&
                    sms.environment === 'sandbox' &&
                    sms.configured && (
                        <Alert
                            variant="info"
                            title="Sandbox uses the AT simulator"
                        >
                            Messages sent in sandbox appear in the{' '}
                            <a
                                href={sms.simulator_url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1 font-semibold underline underline-offset-4"
                            >
                                Africa&apos;s Talking simulator
                                <ExternalLink
                                    aria-hidden="true"
                                    className="size-3.5"
                                />
                            </a>
                            . Add a simulated number there and use it as the
                            test recipient below.
                        </Alert>
                    )}

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="grid min-w-0 gap-5">
                        <Card>
                            <CardHeader>
                                <CardTitle className="inline-flex items-center gap-2">
                                    <Megaphone
                                        aria-hidden="true"
                                        className="size-4.5"
                                    />
                                    New SMS campaign
                                </CardTitle>
                                <CardDescription>
                                    Send a promotional or announcement SMS to
                                    previous customers or a manual list of
                                    Kenyan phone numbers. Recipients are
                                    deduplicated and queued in batches.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitCampaign}
                                    className="grid grid-cols-1 gap-4"
                                >
                                    <Field
                                        label="Campaign title"
                                        htmlFor="campaign_title"
                                        error={campaignForm.errors.title}
                                        hint="Internal label shown in campaign history. Not included in the SMS."
                                        required
                                    >
                                        <Input
                                            id="campaign_title"
                                            name="title"
                                            maxLength={120}
                                            placeholder="Weekend vape offers"
                                            value={campaignForm.data.title}
                                            onChange={(event) =>
                                                campaignForm.setData(
                                                    'title',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                campaignForm.errors.title
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>

                                    {firstCampaignError && (
                                        <Alert variant="danger">
                                            {firstCampaignError}
                                        </Alert>
                                    )}

                                    <Field
                                        label="Audience"
                                        htmlFor="campaign_audience"
                                        error={campaignForm.errors.audience}
                                        hint={
                                            campaignForm.data.audience ===
                                            'customers'
                                                ? `${audience.customers_count} customer phone number${audience.customers_count === 1 ? '' : 's'} from paid or active orders (pending, expired and cancelled orders are excluded).`
                                                : 'Paste Kenyan numbers separated by commas, spaces or new lines. 07…, 01…, 254… and +254… are accepted.'
                                        }
                                        required
                                    >
                                        <select
                                            id="campaign_audience"
                                            name="audience"
                                            className={selectClass}
                                            value={campaignForm.data.audience}
                                            onChange={(event) =>
                                                campaignForm.setData(
                                                    'audience',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                campaignForm.errors.audience
                                                    ? true
                                                    : undefined
                                            }
                                        >
                                            <option value="customers">
                                                Previous customers (
                                                {audience.customers_count})
                                            </option>
                                            <option value="manual">
                                                Manual phone list
                                            </option>
                                        </select>
                                    </Field>

                                    {campaignForm.data.audience ===
                                        'customers' && (
                                        <Field
                                            label="Audience segment"
                                            htmlFor="campaign_segment"
                                            error={campaignForm.errors.segment}
                                            hint={
                                                <>
                                                    {selectedSegment?.recipients_count ??
                                                        audience.customers_count}{' '}
                                                    customer phone number
                                                    {(selectedSegment?.recipients_count ??
                                                        audience.customers_count) ===
                                                    1
                                                        ? ''
                                                        : 's'}{' '}
                                                    match this segment.
                                                    Opted-out numbers are
                                                    skipped automatically.
                                                </>
                                            }
                                        >
                                            <select
                                                id="campaign_segment"
                                                name="segment"
                                                className={selectClass}
                                                value={
                                                    campaignForm.data.segment
                                                }
                                                onChange={(event) =>
                                                    campaignForm.setData({
                                                        ...campaignForm.data,
                                                        segment:
                                                            event.target.value,
                                                    })
                                                }
                                            >
                                                {audience.segments.map(
                                                    (segment) => (
                                                        <option
                                                            key={segment.value}
                                                            value={
                                                                segment.value
                                                            }
                                                        >
                                                            {segment.label} (
                                                            {
                                                                segment.recipients_count
                                                            }
                                                            )
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </Field>
                                    )}

                                    {campaignForm.data.audience ===
                                        'manual' && (
                                        <Field
                                            label="Phone numbers"
                                            htmlFor="manual_recipients"
                                            error={
                                                campaignForm.errors
                                                    .manual_recipients
                                            }
                                            hint={
                                                manualParsed.valid.length > 0 ||
                                                manualParsed.invalid.length > 0
                                                    ? `${manualParsed.valid.length} valid · ${manualParsed.invalid.length} invalid${manualParsed.invalid.length > 0 ? ` (${manualParsed.invalid.slice(0, 5).join(', ')}${manualParsed.invalid.length > 5 ? '…' : ''})` : ''}`
                                                    : 'Example: 0712345678, +254712345679'
                                            }
                                            required
                                        >
                                            <Textarea
                                                id="manual_recipients"
                                                name="manual_recipients"
                                                rows={4}
                                                placeholder="0712345678, 0722000111"
                                                value={
                                                    campaignForm.data
                                                        .manual_recipients
                                                }
                                                onChange={(event) =>
                                                    campaignForm.setData(
                                                        'manual_recipients',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    campaignForm.errors
                                                        .manual_recipients
                                                        ? true
                                                        : undefined
                                                }
                                            />
                                        </Field>
                                    )}

                                    <Field
                                        label="Start from a template"
                                        htmlFor="campaign_template"
                                        hint={
                                            templates.length === 0
                                                ? 'No saved templates yet — save a message below to reuse it later.'
                                                : 'Pick a saved template to fill the message, or write a new one.'
                                        }
                                    >
                                        <select
                                            id="campaign_template"
                                            name="template_id"
                                            className={selectClass}
                                            value={
                                                campaignForm.data
                                                    .template_id === ''
                                                    ? ''
                                                    : String(
                                                          campaignForm.data
                                                              .template_id,
                                                      )
                                            }
                                            onChange={(event) =>
                                                applyTemplate(
                                                    event.target.value,
                                                )
                                            }
                                            disabled={templates.length === 0}
                                        >
                                            <option value="">
                                                No template — write fresh
                                            </option>
                                            {templates.map((template) => (
                                                <option
                                                    key={template.id}
                                                    value={template.id}
                                                >
                                                    {template.name}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>

                                    <Field
                                        label="Message"
                                        htmlFor="campaign_message"
                                        error={campaignForm.errors.message}
                                        hint={`${campaignSegments.length} / ${limits.max_length} characters · ${campaignSegments.segments} SMS part${campaignSegments.segments === 1 ? '' : 's'} (${campaignSegments.encoding})`}
                                        required
                                    >
                                        <Textarea
                                            id="campaign_message"
                                            name="message"
                                            rows={4}
                                            placeholder="Vape Circuit offer: 10% off all pod kits this weekend only. Order at vapecircuit.co.ke"
                                            value={campaignForm.data.message}
                                            onChange={(event) =>
                                                campaignForm.setData(
                                                    'message',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                campaignForm.errors.message ||
                                                campaignOverLimit
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>

                                    {campaignOverLimit && (
                                        <p
                                            role="alert"
                                            className="text-[13px] font-medium text-danger-600"
                                        >
                                            Message is longer than the{' '}
                                            {limits.max_length} character limit.
                                        </p>
                                    )}

                                    <Field
                                        label="Schedule send (optional)"
                                        htmlFor="campaign_scheduled_at"
                                        error={campaignForm.errors.scheduled_at}
                                        hint="Leave empty to queue immediately. Scheduled campaigns send automatically at this time (Africa/Nairobi) when the scheduler is running."
                                    >
                                        <Input
                                            id="campaign_scheduled_at"
                                            name="scheduled_at"
                                            type="datetime-local"
                                            value={
                                                campaignForm.data.scheduled_at
                                            }
                                            onChange={(event) =>
                                                campaignForm.setData(
                                                    'scheduled_at',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>

                                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                                        <div className="grid grid-cols-1 gap-1 text-xs leading-relaxed text-muted">
                                            <p>
                                                <span className="font-semibold text-ink">
                                                    {recipientCount}
                                                </span>{' '}
                                                {recipientCount === 1
                                                    ? 'recipient'
                                                    : 'recipients'}{' '}
                                                · {campaignSegments.segments}{' '}
                                                part
                                                {campaignSegments.segments === 1
                                                    ? ''
                                                    : 's'}{' '}
                                                each
                                            </p>
                                            <p>
                                                Estimated SMS cost{' '}
                                                <span className="font-semibold text-ink">
                                                    KES {estimatedCost}
                                                </span>{' '}
                                                at KES{' '}
                                                {limits.unit_cost_kes.toFixed(
                                                    2,
                                                )}{' '}
                                                per part. Each part is billed
                                                separately by Africa&apos;s
                                                Talking.
                                            </p>
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={
                                                !sms.configured ||
                                                campaignForm.processing ||
                                                recipientCount === 0 ||
                                                campaignOverLimit
                                            }
                                        >
                                            {isScheduled ? (
                                                <CalendarClock aria-hidden="true" />
                                            ) : (
                                                <Send aria-hidden="true" />
                                            )}
                                            {campaignForm.processing
                                                ? isScheduled
                                                    ? 'Scheduling…'
                                                    : 'Queueing…'
                                                : isScheduled
                                                  ? 'Schedule campaign'
                                                  : 'Queue campaign'}
                                        </Button>
                                    </div>

                                    <div className="flex flex-wrap items-end gap-2 rounded-xl border border-dashed border-line-strong bg-surface-subtle/50 p-3.5">
                                        <div className="grid min-w-0 flex-1 gap-1.5">
                                            <label
                                                htmlFor="template_name"
                                                className="text-xs font-semibold text-ink-soft"
                                            >
                                                Save this message as a template
                                            </label>
                                            <Input
                                                id="template_name"
                                                value={templateName}
                                                onChange={(event) =>
                                                    setTemplateName(
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={100}
                                                placeholder="e.g. Weekend 10% off"
                                                className="h-10"
                                            />
                                            {templateForm.errors.name && (
                                                <p className="text-xs text-danger-600">
                                                    {templateForm.errors.name}
                                                </p>
                                            )}
                                            {templateForm.errors.body && (
                                                <p className="text-xs text-danger-600">
                                                    {templateForm.errors.body}
                                                </p>
                                            )}
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={
                                                templateForm.processing ||
                                                templateName.trim() === '' ||
                                                campaignForm.data.message.trim() ===
                                                    ''
                                            }
                                            onClick={saveTemplate}
                                        >
                                            <Save aria-hidden="true" />
                                            {templateForm.processing
                                                ? 'Saving…'
                                                : 'Save template'}
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="inline-flex items-center gap-2">
                                    <Ban
                                        aria-hidden="true"
                                        className="size-4.5"
                                    />
                                    SMS opt-out registry
                                </CardTitle>
                                <CardDescription>
                                    Numbers here are skipped by customer and
                                    manual campaigns. Add a number when someone
                                    asks to stop receiving offers; remove it if
                                    they opt back in.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-4">
                                <form
                                    onSubmit={submitOptOut}
                                    className="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_auto] sm:items-start"
                                >
                                    <Field
                                        label="Phone to opt out"
                                        htmlFor="opt_out_phone"
                                        error={optOutForm.errors.phone}
                                        required
                                    >
                                        <Input
                                            id="opt_out_phone"
                                            name="phone"
                                            type="tel"
                                            inputMode="tel"
                                            placeholder="0712345678"
                                            value={optOutForm.data.phone}
                                            onChange={(event) =>
                                                optOutForm.setData(
                                                    'phone',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Reason (optional)"
                                        htmlFor="opt_out_reason"
                                        error={optOutForm.errors.reason}
                                    >
                                        <Input
                                            id="opt_out_reason"
                                            name="reason"
                                            placeholder="Replied STOP"
                                            value={optOutForm.data.reason}
                                            onChange={(event) =>
                                                optOutForm.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Button
                                        type="submit"
                                        variant="secondary"
                                        className="sm:mt-6"
                                        disabled={optOutForm.processing}
                                    >
                                        {optOutForm.processing
                                            ? 'Adding…'
                                            : 'Add opt-out'}
                                    </Button>
                                </form>

                                {optOuts.length === 0 ? (
                                    <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle/60 px-4 py-4 text-center text-[13px] text-muted">
                                        No opted-out numbers yet.
                                    </p>
                                ) : (
                                    <ul className="grid grid-cols-1 gap-2">
                                        {optOuts.map((optOut) => (
                                            <li
                                                key={optOut.id}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line px-3.5 py-2.5"
                                            >
                                                <div className="min-w-0">
                                                    <p className="font-mono text-[13px] font-semibold text-ink">
                                                        {optOut.phone}
                                                    </p>
                                                    <p className="text-[11px] text-muted">
                                                        {optOut.reason
                                                            ? `${optOut.reason} · `
                                                            : ''}
                                                        Added by{' '}
                                                        {optOut.created_by}
                                                        {optOut.created_at_label
                                                            ? ` · ${optOut.created_at_label}`
                                                            : ''}
                                                    </p>
                                                </div>
                                                <Button
                                                    type="button"
                                                    size="xs"
                                                    variant="outline"
                                                    onClick={() =>
                                                        removeOptOut(optOut)
                                                    }
                                                >
                                                    <Trash2 aria-hidden="true" />
                                                    Remove
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Campaign history</CardTitle>
                                <CardDescription>
                                    Delivery progress for every bulk SMS
                                    campaign. Open a campaign to inspect
                                    recipients and retry failures.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="px-0 pb-0">
                                {campaigns.data.length === 0 ? (
                                    <EmptyState
                                        icon={Megaphone}
                                        title="No SMS campaigns yet"
                                        description="Compose your first offer above. Queued campaigns send in the background and report sent and failed counts here."
                                        className="mx-5 mb-5 border-0 sm:mx-6 sm:mb-6"
                                    />
                                ) : (
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Campaign</TableHead>
                                                <TableHead>Audience</TableHead>
                                                <TableHead>Status</TableHead>
                                                <TableHead>Delivery</TableHead>
                                                <TableHead className="text-right">
                                                    Actions
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {campaigns.data.map((campaign) => (
                                                <TableRow key={campaign.id}>
                                                    <TableCell className="max-w-[280px]">
                                                        <Link
                                                            href={campaign.url}
                                                            className="font-medium text-ink hover:text-electric-600"
                                                        >
                                                            {campaign.title}
                                                        </Link>
                                                        <p className="mt-0.5 line-clamp-1 text-xs text-muted">
                                                            {
                                                                campaign.message_excerpt
                                                            }
                                                        </p>
                                                        <p className="mt-0.5 text-[11px] text-muted">
                                                            {
                                                                campaign.created_at_label
                                                            }
                                                        </p>
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge variant="outline">
                                                            {campaign.segment_label ??
                                                                campaign.audience_label}
                                                        </Badge>
                                                        {campaign.scheduled_at_label && (
                                                            <p className="mt-1 text-[11px] text-muted">
                                                                Scheduled{' '}
                                                                {
                                                                    campaign.scheduled_at_label
                                                                }
                                                            </p>
                                                        )}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge
                                                            variant={campaignStatusVariant(
                                                                campaign.status,
                                                            )}
                                                        >
                                                            {
                                                                campaign.status_label
                                                            }
                                                        </Badge>
                                                    </TableCell>
                                                    <TableCell className="font-mono text-xs whitespace-nowrap tabular-nums">
                                                        <span className="text-ink">
                                                            {
                                                                campaign.sent_count
                                                            }
                                                        </span>
                                                        <span className="text-muted">
                                                            /
                                                            {
                                                                campaign.total_recipients
                                                            }{' '}
                                                            sent
                                                        </span>
                                                        {campaign.failed_count >
                                                            0 && (
                                                            <span className="block text-danger-600">
                                                                {
                                                                    campaign.failed_count
                                                                }{' '}
                                                                failed
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            asChild
                                                        >
                                                            <Link
                                                                href={
                                                                    campaign.url
                                                                }
                                                            >
                                                                View
                                                                <ArrowRight aria-hidden="true" />
                                                            </Link>
                                                        </Button>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                )}
                            </CardContent>
                            {campaigns.total > 0 && (
                                <CardFooter>
                                    <Pagination
                                        className="w-full"
                                        currentPage={campaigns.current_page}
                                        lastPage={campaigns.last_page}
                                        perPage={campaigns.per_page}
                                        total={campaigns.total}
                                        hrefForPage={(page) =>
                                            page === 1
                                                ? '/admin/sms'
                                                : `/admin/sms?page=${page}`
                                        }
                                    />
                                </CardFooter>
                            )}
                        </Card>
                    </div>

                    <div className="grid min-w-0 content-start gap-5">
                        <Card>
                            <CardHeader>
                                <CardTitle className="inline-flex items-center gap-2">
                                    <Smartphone
                                        aria-hidden="true"
                                        className="size-4.5"
                                    />
                                    Send a test SMS
                                </CardTitle>
                                <CardDescription>
                                    Send one message now and see the provider
                                    response immediately. In sandbox, use a
                                    phone number you added to the simulator.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={submitTest}
                                    className="grid grid-cols-1 gap-4"
                                >
                                    <Field
                                        label="Recipient phone"
                                        htmlFor="test_phone"
                                        error={testForm.errors.phone}
                                        hint="Kenyan or international format: 0712345678, 254712345678 or +254712345678."
                                        required
                                    >
                                        <Input
                                            id="test_phone"
                                            name="phone"
                                            type="tel"
                                            inputMode="tel"
                                            autoComplete="off"
                                            placeholder="0712345678"
                                            value={testForm.data.phone}
                                            onChange={(event) =>
                                                testForm.setData(
                                                    'phone',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                testForm.errors.phone
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>

                                    <Field
                                        label="Test message"
                                        htmlFor="test_message"
                                        error={testForm.errors.message}
                                        hint={`${testSegments.length} characters · ${testSegments.segments} part${testSegments.segments === 1 ? '' : 's'} (${testSegments.encoding})`}
                                        required
                                    >
                                        <Textarea
                                            id="test_message"
                                            name="message"
                                            rows={3}
                                            value={testForm.data.message}
                                            onChange={(event) =>
                                                testForm.setData(
                                                    'message',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                testForm.errors.message
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>

                                    <Button
                                        type="submit"
                                        variant="secondary"
                                        disabled={
                                            !sms.configured ||
                                            testForm.processing
                                        }
                                    >
                                        <Send aria-hidden="true" />
                                        {testForm.processing
                                            ? 'Sending…'
                                            : 'Send test SMS'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="inline-flex items-center gap-2">
                                    <Bookmark
                                        aria-hidden="true"
                                        className="size-4.5"
                                    />
                                    Saved templates
                                </CardTitle>
                                <CardDescription>
                                    Reusable offer messages you can load into
                                    any campaign.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {templates.length === 0 ? (
                                    <EmptyState
                                        icon={Bookmark}
                                        title="No templates saved"
                                        description="Write a campaign message and save it as a template to reuse later."
                                        className="px-4 py-8"
                                    />
                                ) : (
                                    <ul className="grid grid-cols-1 gap-2.5">
                                        {templates.map((template) => (
                                            <li
                                                key={template.id}
                                                className="rounded-xl border border-line px-3.5 py-3"
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <p className="text-[13px] font-semibold text-ink">
                                                        {template.name}
                                                    </p>
                                                    <Button
                                                        type="button"
                                                        size="xs"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            deleteTemplate(
                                                                template,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 aria-hidden="true" />
                                                        Delete
                                                    </Button>
                                                </div>
                                                <p className="mt-1 line-clamp-3 text-xs leading-relaxed text-muted">
                                                    {template.body}
                                                </p>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="inline-flex items-center gap-2">
                                    <MessageSquareText
                                        aria-hidden="true"
                                        className="size-4.5"
                                    />
                                    Recent messages
                                </CardTitle>
                                <CardDescription>
                                    Latest transactional, test and campaign
                                    messages with delivery status.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {recent.length === 0 ? (
                                    <EmptyState
                                        icon={MessageSquareText}
                                        title="No messages yet"
                                        description="Order notifications, test sends and campaign messages will appear here."
                                        className="px-4 py-8"
                                    />
                                ) : (
                                    <ul className="grid grid-cols-1 gap-3">
                                        {recent.map((message, index) => (
                                            <li
                                                key={message.id}
                                                className={
                                                    index === recent.length - 1
                                                        ? 'grid grid-cols-1 gap-1'
                                                        : 'grid grid-cols-1 gap-1 border-b border-line/70 pb-3'
                                                }
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="font-mono text-xs font-semibold text-ink">
                                                        {message.phone}
                                                    </span>
                                                    <Badge
                                                        variant={messageStatusVariant(
                                                            message.status,
                                                        )}
                                                    >
                                                        {message.status_label}
                                                    </Badge>
                                                </div>
                                                <p className="line-clamp-2 text-xs leading-relaxed text-ink-soft">
                                                    {message.message}
                                                </p>
                                                <p className="text-[11px] text-muted">
                                                    {message.kind_label}
                                                    {message.created_at_label
                                                        ? ` · ${message.created_at_label}`
                                                        : ''}
                                                </p>
                                                {message.error && (
                                                    <p className="line-clamp-2 text-[11px] leading-relaxed text-danger-600">
                                                        {message.error}
                                                    </p>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
