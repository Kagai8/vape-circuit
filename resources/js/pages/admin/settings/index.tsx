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
import AdminLayout from '@/layouts/admin-layout';
import type { AdminSettingsProps } from '@/types/checkout';
import { Link, useForm } from '@inertiajs/react';
import {
    Banknote,
    Check,
    CircleAlert,
    Copy,
    CreditCard,
    ExternalLink,
    KeyRound,
    MapPin,
    Phone,
    Search,
    Settings2,
    Smartphone,
    Truck,
    Webhook,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-surface-subtle disabled:opacity-70';

function sourceLabel(source: string | null): string {
    if (source === 'settings') {
        return 'admin settings';
    }

    if (source === 'env') {
        return 'environment (.env)';
    }

    return 'nowhere yet';
}

export default function AdminSettings({
    settings,
    providers,
    uber,
    payments,
    sms,
}: AdminSettingsProps) {
    const [webhookCopied, setWebhookCopied] = useState(false);
    const form = useForm({
        delivery_provider: settings.delivery_provider,
        flat_rate_fee: String(settings.flat_rate_fee),
        flat_rate_per_km: String(settings.flat_rate_per_km),
        flat_rate_eta_min: String(settings.flat_rate_eta_min),
        flat_rate_eta_max: String(settings.flat_rate_eta_max),
        own_driver_fee: String(settings.own_driver_fee),
        own_driver_per_km: String(settings.own_driver_per_km),
        own_driver_eta_min: String(settings.own_driver_eta_min),
        own_driver_eta_max: String(settings.own_driver_eta_max),
        pickup_name: settings.pickup_name,
        pickup_phone: settings.pickup_phone,
        pickup_building: settings.pickup_building ?? '',
        pickup_address: settings.pickup_address,
        pickup_area: settings.pickup_area ?? '',
        pickup_city: settings.pickup_city,
        pickup_latitude:
            settings.pickup_latitude === null
                ? ''
                : String(settings.pickup_latitude),
        pickup_longitude:
            settings.pickup_longitude === null
                ? ''
                : String(settings.pickup_longitude),
        delivery_enabled: settings.delivery_enabled,
        delivery_live_quotes: settings.delivery_live_quotes,
        contact_email: settings.contact_email,
        contact_location: settings.contact_location,
        contact_hours: settings.contact_hours,
        contact_whatsapp: settings.contact_whatsapp,
        payment_provider: settings.payment_provider,
        paystack_public_key: settings.paystack_public_key,
        paystack_secret_key: '',
        remove_paystack_secret: false,
        cod_enabled: settings.cod_enabled,
        cod_instructions: settings.cod_instructions,
        tracking_lookup: settings.tracking_lookup,
        uber_environment:
            uber.environment === 'production' ? 'production' : 'sandbox',
        uber_client_id: uber.client_id ?? '',
        uber_client_secret: '',
        remove_uber_client_secret: false,
        uber_customer_id: uber.customer_id ?? '',
        sms_provider: settings.sms_provider,
        sms_environment: settings.sms_environment,
        sms_username: settings.sms_username,
        sms_sender_id: settings.sms_sender_id,
        sms_api_key: '',
        remove_sms_api_key: false,
        sms_notify_order_placed: settings.sms_notify_order_placed,
        sms_notify_order_status: settings.sms_notify_order_status,
    });

    const errorMessages = Object.values(form.errors).filter(
        (message): message is string => typeof message === 'string',
    );
    const usesUber = form.data.delivery_provider === 'uber_direct';
    const usesOwnDriver = form.data.delivery_provider === 'own_driver';
    const uberSecretWillExist =
        !form.data.remove_uber_client_secret &&
        (form.data.uber_client_secret.trim() !== '' || uber.client_secret_set);
    const uberCredentialsReady =
        form.data.uber_client_id.trim() !== '' &&
        form.data.uber_customer_id.trim() !== '' &&
        uberSecretWillExist;
    const paystack = payments.paystack;
    const usesPaystack = form.data.payment_provider === 'paystack';
    const secretWillExist =
        !form.data.remove_paystack_secret &&
        (form.data.paystack_secret_key.trim() !== '' ||
            paystack.secret_key_set);
    const modeLabel =
        paystack.mode === 'test'
            ? 'Test mode'
            : paystack.mode === 'live'
              ? 'Live mode'
              : 'Mode unknown';
    const smsEnvironment =
        form.data.sms_environment === 'live' ? 'live' : 'sandbox';
    const usesSmsLog = form.data.sms_provider === 'log';
    const usesAfricasTalking = !usesSmsLog;
    const smsKeyWillExist =
        !form.data.remove_sms_api_key &&
        (form.data.sms_api_key.trim() !== '' || sms.api_key_set);
    const smsUsernameMissing =
        usesAfricasTalking &&
        (form.data.sms_username.trim() === '' ||
            (smsEnvironment === 'live' &&
                form.data.sms_username.trim() === 'sandbox'));
    const smsCredentialSummary = usesSmsLog
        ? 'Messages are written to the application log instead of being sent.'
        : smsKeyWillExist
          ? `API key ${sms.api_key_set && form.data.sms_api_key.trim() === '' ? sms.api_key_hint : 'entered below'} ${sms.api_key_set && form.data.sms_api_key.trim() === '' && !form.data.remove_sms_api_key ? `is sourced from ${sourceLabel(sms.api_key_source)}` : 'will be saved encrypted'}. Keys are never shown back in full.`
          : "No Africa's Talking API key has been saved yet.";

    const copyWebhookUrl = async () => {
        try {
            await navigator.clipboard.writeText(payments.webhook_url);
            setWebhookCopied(true);
            window.setTimeout(() => setWebhookCopied(false), 2000);
        } catch {
            setWebhookCopied(false);
        }
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.put('/admin/settings', { preserveScroll: true });
    };

    return (
        <AdminLayout
            title="Settings"
            description="Payment provider credentials, delivery estimates, pickup details and the contact information shown on the storefront and in order emails."
            active="settings"
        >
            <form onSubmit={submit} className="grid max-w-3xl gap-5">
                {errorMessages.length > 0 && (
                    <Alert variant="danger" title="Please fix these fields">
                        <ul className="list-disc space-y-1 pl-4">
                            {errorMessages.map((message) => (
                                <li key={message}>{message}</li>
                            ))}
                        </ul>
                    </Alert>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="inline-flex items-center gap-2">
                            <CreditCard
                                aria-hidden="true"
                                className="size-4.5"
                            />
                            Payments
                        </CardTitle>
                        <CardDescription>
                            Choose the payment provider used at checkout and
                            store its credentials securely. Changes take effect
                            immediately — no code changes or deploy needed.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <Field
                            label="Active payment provider"
                            htmlFor="payment_provider"
                            error={form.errors.payment_provider}
                            hint="Customers are sent to the selected provider's hosted payment page when they pay for an order."
                            required
                        >
                            <select
                                id="payment_provider"
                                name="payment_provider"
                                className={selectClass}
                                value={form.data.payment_provider}
                                onChange={(event) =>
                                    form.setData(
                                        'payment_provider',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.payment_provider
                                        ? true
                                        : undefined
                                }
                            >
                                {payments.providers.map((provider) => (
                                    <option
                                        key={provider.value}
                                        value={provider.value}
                                    >
                                        {provider.label}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <div className="flex flex-wrap items-center gap-2 rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-sm">
                            <span className="font-medium text-ink">
                                Paystack credentials
                            </span>
                            <Badge
                                variant={
                                    paystack.configured ? 'success' : 'soft'
                                }
                            >
                                {paystack.configured
                                    ? 'Configured'
                                    : 'Not configured'}
                            </Badge>
                            {paystack.configured && (
                                <Badge
                                    variant={
                                        paystack.mode === 'live'
                                            ? 'success'
                                            : paystack.mode === 'test'
                                              ? 'warning'
                                              : 'soft'
                                    }
                                >
                                    {modeLabel}
                                </Badge>
                            )}
                            <p className="w-full text-xs leading-relaxed text-muted">
                                {paystack.secret_key_set
                                    ? `Secret key ${paystack.secret_key_hint} is sourced from ${sourceLabel(paystack.secret_source)}.`
                                    : 'No secret key has been saved yet.'}{' '}
                                {paystack.public_key_set
                                    ? `Public key is sourced from ${sourceLabel(paystack.public_source)}.`
                                    : 'No public key is set.'}{' '}
                                Keys entered here are encrypted at rest and
                                never shown back in full.
                            </p>
                        </div>

                        {usesPaystack && !secretWillExist && (
                            <Alert
                                variant="warning"
                                title="Paystack is selected but has no secret key"
                            >
                                Online payment buttons stay disabled until a
                                Paystack secret key is saved. Add your test or
                                live keys below, or switch back to the fake
                                gateway for local development.
                            </Alert>
                        )}

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field
                                label="Paystack public key"
                                htmlFor="paystack_public_key"
                                error={form.errors.paystack_public_key}
                                hint="Starts with pk_test_ or pk_live_. Safe to share with the browser."
                                optional
                            >
                                <Input
                                    id="paystack_public_key"
                                    name="paystack_public_key"
                                    type="text"
                                    autoComplete="off"
                                    spellCheck={false}
                                    placeholder="pk_test_…"
                                    value={form.data.paystack_public_key}
                                    onChange={(event) =>
                                        form.setData(
                                            'paystack_public_key',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={
                                        form.errors.paystack_public_key
                                            ? true
                                            : undefined
                                    }
                                />
                            </Field>

                            <Field
                                label="Paystack secret key"
                                htmlFor="paystack_secret_key"
                                error={form.errors.paystack_secret_key}
                                hint={
                                    paystack.secret_key_set
                                        ? `Saved key ${paystack.secret_key_hint} (${sourceLabel(paystack.secret_source)}). Leave blank to keep it, or paste a new key to replace it.`
                                        : 'Starts with sk_test_ or sk_live_. Stored encrypted; only the last 4 characters are shown.'
                                }
                                optional
                            >
                                <Input
                                    id="paystack_secret_key"
                                    name="paystack_secret_key"
                                    type="password"
                                    autoComplete="new-password"
                                    spellCheck={false}
                                    placeholder={
                                        paystack.secret_key_set
                                            ? `Saved ${paystack.secret_key_hint} — paste a new key to replace`
                                            : 'sk_test_…'
                                    }
                                    value={form.data.paystack_secret_key}
                                    disabled={form.data.remove_paystack_secret}
                                    onChange={(event) =>
                                        form.setData(
                                            'paystack_secret_key',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={
                                        form.errors.paystack_secret_key
                                            ? true
                                            : undefined
                                    }
                                />
                            </Field>
                        </div>

                        {paystack.secret_source === 'env' && (
                            <p className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-xs leading-relaxed text-muted">
                                A Paystack secret key is currently read from the
                                server environment (
                                <code>PAYSTACK_SECRET_KEY</code>). Saving a key
                                above overrides it for this store.
                            </p>
                        )}

                        {paystack.secret_source === 'settings' && (
                            <label className="flex items-start gap-2.5 rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-sm text-ink">
                                <input
                                    id="remove_paystack_secret"
                                    name="remove_paystack_secret"
                                    type="checkbox"
                                    className="mt-0.5 size-4 rounded border-line accent-electric-500"
                                    checked={form.data.remove_paystack_secret}
                                    onChange={(event) => {
                                        const checked = event.target.checked;
                                        form.setData((data) => ({
                                            ...data,
                                            remove_paystack_secret: checked,
                                            paystack_secret_key: checked
                                                ? ''
                                                : data.paystack_secret_key,
                                        }));
                                    }}
                                />
                                <span>
                                    <span className="font-medium">
                                        Remove the saved secret key
                                    </span>
                                    <span className="block text-xs leading-relaxed text-muted">
                                        Tick and save to forget the encrypted
                                        key stored in admin settings. Any key in
                                        the environment is used again if
                                        present.
                                    </span>
                                </span>
                            </label>
                        )}

                        <div className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3">
                            <p className="inline-flex items-center gap-1.5 text-xs font-semibold text-ink">
                                <Webhook
                                    aria-hidden="true"
                                    className="size-3.5"
                                />
                                Paystack webhook URL
                            </p>
                            <div className="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center">
                                <Input
                                    readOnly
                                    aria-label="Paystack webhook URL"
                                    value={payments.webhook_url}
                                    onFocus={(event) =>
                                        event.currentTarget.select()
                                    }
                                    className="font-mono text-xs"
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={copyWebhookUrl}
                                    className="shrink-0"
                                >
                                    {webhookCopied ? (
                                        <>
                                            <Check aria-hidden="true" />
                                            Copied
                                        </>
                                    ) : (
                                        <>
                                            <Copy aria-hidden="true" />
                                            Copy URL
                                        </>
                                    )}
                                </Button>
                            </div>
                            <p className="mt-2 text-xs leading-relaxed text-muted">
                                Add this endpoint in Paystack Dashboard →
                                Settings → API Keys &amp; Webhooks. We verify
                                the <code>X-Paystack-Signature</code> header
                                with your secret key, handle{' '}
                                <code>charge.success</code> and{' '}
                                <code>charge.failed</code>, and ignore other
                                events. Returns are also verified on callback.
                            </p>
                            {!payments.public_url_configured && (
                                <Alert
                                    variant="warning"
                                    title="Paystack needs a public HTTPS URL"
                                    className="mt-3"
                                >
                                    Localhost URLs cannot receive webhooks. For
                                    local testing start a tunnel (for example{' '}
                                    <code>ngrok http 8100</code> or{' '}
                                    <code>
                                        cloudflared tunnel --url
                                        http://localhost:8100
                                    </code>
                                    ), then set <code>APP_PUBLIC_URL</code> in{' '}
                                    <code>.env</code> to the tunnel URL and
                                    restart the app. The public webhook URL will
                                    appear here automatically.
                                </Alert>
                            )}
                            {payments.public_url_configured && (
                                <p className="mt-2 text-xs leading-relaxed text-muted">
                                    Public HTTPS URL is configured through{' '}
                                    <code>APP_PUBLIC_URL</code>. Use the URL
                                    above in the Paystack dashboard.
                                </p>
                            )}
                        </div>

                        <div className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3">
                            <label className="flex items-start gap-2.5 text-sm text-ink">
                                <input
                                    id="cod_enabled"
                                    name="cod_enabled"
                                    type="checkbox"
                                    className="mt-0.5 size-4 rounded border-line accent-electric-500"
                                    checked={form.data.cod_enabled}
                                    onChange={(event) =>
                                        form.setData(
                                            'cod_enabled',
                                            event.target.checked,
                                        )
                                    }
                                />
                                <span>
                                    <span className="inline-flex items-center gap-1.5 font-medium">
                                        <Banknote
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        Allow cash on delivery
                                    </span>
                                    <span className="block text-xs leading-relaxed text-muted">
                                        Customers can place an order and pay
                                        cash on collection or delivery instead
                                        of paying online. The order is confirmed
                                        immediately and marked paid when the
                                        admin records delivery or collection.
                                    </span>
                                </span>
                            </label>
                            <Field
                                label="Cash on delivery instructions"
                                htmlFor="cod_instructions"
                                error={form.errors.cod_instructions}
                                hint="Shown at checkout and in the order confirmation email."
                                className="mt-3"
                                optional
                            >
                                <Input
                                    id="cod_instructions"
                                    name="cod_instructions"
                                    value={form.data.cod_instructions}
                                    onChange={(event) =>
                                        form.setData(
                                            'cod_instructions',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={
                                        form.errors.cod_instructions
                                            ? true
                                            : undefined
                                    }
                                />
                            </Field>
                        </div>

                        {!usesPaystack && (
                            <p className="inline-flex items-start gap-1.5 text-xs leading-relaxed text-muted">
                                <KeyRound
                                    aria-hidden="true"
                                    className="mt-0.5 size-3.5 shrink-0"
                                />
                                The fake gateway is for local development and
                                automated tests only — its hosted checkout page
                                is disabled automatically in production. Switch
                                to Paystack and add your keys before going live.
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="inline-flex items-center gap-2">
                            <Smartphone
                                aria-hidden="true"
                                className="size-4.5"
                            />
                            SMS &amp; offers
                        </CardTitle>
                        <CardDescription>
                            Connect Africa&apos;s Talking for order updates by
                            SMS and bulk offer campaigns. Enter test or live
                            credentials here — no code changes or deploy needed.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <Field
                            label="Active SMS provider"
                            htmlFor="sms_provider"
                            error={form.errors.sms_provider}
                            hint="Africa's Talking sends transactional order texts and bulk offers. The log-only provider is for local development and is blocked in production."
                            required
                        >
                            <select
                                id="sms_provider"
                                name="sms_provider"
                                className={selectClass}
                                value={form.data.sms_provider}
                                onChange={(event) =>
                                    form.setData(
                                        'sms_provider',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.sms_provider ? true : undefined
                                }
                            >
                                {sms.providers.map((provider) => (
                                    <option
                                        key={provider.value}
                                        value={provider.value}
                                    >
                                        {provider.label}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <div className="flex flex-wrap items-center gap-2 rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-sm">
                            <span className="font-medium text-ink">
                                SMS credentials
                            </span>
                            <Badge
                                variant={
                                    usesSmsLog
                                        ? 'warning'
                                        : smsKeyWillExist && !smsUsernameMissing
                                          ? 'success'
                                          : 'soft'
                                }
                            >
                                {usesSmsLog
                                    ? 'Log only'
                                    : smsKeyWillExist && !smsUsernameMissing
                                      ? `Configured · ${smsEnvironment}`
                                      : 'Not configured'}
                            </Badge>
                            {usesAfricasTalking && (
                                <Badge
                                    variant={
                                        smsEnvironment === 'live'
                                            ? 'success'
                                            : 'warning'
                                    }
                                >
                                    {smsEnvironment === 'live'
                                        ? 'Live messages'
                                        : 'Sandbox simulator'}
                                </Badge>
                            )}
                            <p className="w-full text-xs leading-relaxed text-muted">
                                {smsCredentialSummary}
                            </p>
                        </div>

                        {usesSmsLog && (
                            <Alert
                                variant="warning"
                                title="Log-only provider does not send SMS"
                            >
                                Use it to exercise order notifications without
                                spending credit in local development. It is
                                rejected in production.
                            </Alert>
                        )}

                        {usesAfricasTalking && (
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <Field
                                    label="Environment"
                                    htmlFor="sms_environment"
                                    error={form.errors.sms_environment}
                                    hint="Sandbox routes messages to the Africa's Talking simulator. Live sends real SMS using your live username and key."
                                    required
                                >
                                    <select
                                        id="sms_environment"
                                        name="sms_environment"
                                        className={selectClass}
                                        value={smsEnvironment}
                                        onChange={(event) => {
                                            const next = event.target.value;

                                            form.setData((data) => ({
                                                ...data,
                                                sms_environment: next,
                                                sms_username:
                                                    next === 'sandbox'
                                                        ? 'sandbox'
                                                        : data.sms_username ===
                                                            'sandbox'
                                                          ? ''
                                                          : data.sms_username,
                                            }));
                                        }}
                                        aria-invalid={
                                            form.errors.sms_environment
                                                ? true
                                                : undefined
                                        }
                                    >
                                        <option value="sandbox">
                                            Sandbox (simulator)
                                        </option>
                                        <option value="live">
                                            Live (real numbers)
                                        </option>
                                    </select>
                                </Field>

                                <Field
                                    label="Username"
                                    htmlFor="sms_username"
                                    error={form.errors.sms_username}
                                    hint={
                                        smsEnvironment === 'sandbox'
                                            ? "The Africa's Talking sandbox always uses the username sandbox."
                                            : "Your live Africa's Talking username (not sandbox)."
                                    }
                                    required={smsEnvironment === 'live'}
                                >
                                    <Input
                                        id="sms_username"
                                        name="sms_username"
                                        type="text"
                                        autoComplete="off"
                                        spellCheck={false}
                                        placeholder={
                                            smsEnvironment === 'sandbox'
                                                ? 'sandbox'
                                                : 'your-live-username'
                                        }
                                        value={
                                            smsEnvironment === 'sandbox'
                                                ? 'sandbox'
                                                : form.data.sms_username
                                        }
                                        disabled={smsEnvironment === 'sandbox'}
                                        onChange={(event) =>
                                            form.setData(
                                                'sms_username',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={
                                            form.errors.sms_username
                                                ? true
                                                : undefined
                                        }
                                    />
                                </Field>
                            </div>
                        )}

                        {usesAfricasTalking && (
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <Field
                                    label="API key"
                                    htmlFor="sms_api_key"
                                    error={form.errors.sms_api_key}
                                    hint={
                                        sms.api_key_set
                                            ? `Saved key ${sms.api_key_hint} (${sourceLabel(sms.api_key_source)}). Leave blank to keep it, or paste a new key to replace it.`
                                            : "Paste the API key from Africa's Talking Dashboard → Settings → API Key. Stored encrypted; only the last 4 characters are shown."
                                    }
                                    optional
                                >
                                    <Input
                                        id="sms_api_key"
                                        name="sms_api_key"
                                        type="password"
                                        autoComplete="new-password"
                                        spellCheck={false}
                                        placeholder={
                                            sms.api_key_set
                                                ? `Saved ${sms.api_key_hint} — paste a new key to replace`
                                                : "Africa's Talking API key"
                                        }
                                        value={form.data.sms_api_key}
                                        disabled={form.data.remove_sms_api_key}
                                        onChange={(event) =>
                                            form.setData(
                                                'sms_api_key',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={
                                            form.errors.sms_api_key
                                                ? true
                                                : undefined
                                        }
                                    />
                                </Field>

                                <Field
                                    label="Sender ID"
                                    htmlFor="sms_sender_id"
                                    error={form.errors.sms_sender_id}
                                    hint="Optional. Registered alphanumeric sender ID, up to 11 characters with no spaces. Leave blank to use the shared Africa's Talking sender."
                                    optional
                                >
                                    <Input
                                        id="sms_sender_id"
                                        name="sms_sender_id"
                                        type="text"
                                        autoComplete="off"
                                        spellCheck={false}
                                        maxLength={11}
                                        placeholder="VapeCircuit"
                                        value={form.data.sms_sender_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'sms_sender_id',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={
                                            form.errors.sms_sender_id
                                                ? true
                                                : undefined
                                        }
                                    />
                                </Field>
                            </div>
                        )}

                        {usesAfricasTalking && !smsKeyWillExist && (
                            <Alert
                                variant="warning"
                                title="Africa's Talking is selected but has no API key"
                            >
                                SMS notifications and campaigns are skipped
                                until an API key is saved. Paste your sandbox
                                key to test in the simulator, or your live key
                                for production.
                            </Alert>
                        )}

                        {usesAfricasTalking && smsUsernameMissing && (
                            <Alert
                                variant="warning"
                                title="Live SMS needs your live username"
                            >
                                The username sandbox only works with the sandbox
                                environment. Enter your live Africa's Talking
                                username or switch back to sandbox.
                            </Alert>
                        )}

                        {usesAfricasTalking && smsEnvironment === 'sandbox' && (
                            <p className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-xs leading-relaxed text-muted">
                                Sandbox messages appear in the{' '}
                                <a
                                    href={sms.simulator_url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1 font-medium text-electric-600 underline underline-offset-4 hover:text-electric-700"
                                >
                                    Africa&apos;s Talking simulator
                                    <ExternalLink
                                        aria-hidden="true"
                                        className="size-3"
                                    />
                                </a>
                                . Add a simulated phone number there, then send
                                a test SMS from SMS offers using that number.
                                Sandbox keys never send real messages.
                            </p>
                        )}

                        {sms.api_key_source === 'env' && (
                            <p className="rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-xs leading-relaxed text-muted">
                                An SMS API key is currently read from the server
                                environment (<code>AFRICASTALKING_API_KEY</code>
                                ). Saving a key above overrides it for this
                                store.
                            </p>
                        )}

                        {sms.api_key_source === 'settings' && (
                            <label className="flex items-start gap-2.5 rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-sm text-ink">
                                <input
                                    id="remove_sms_api_key"
                                    name="remove_sms_api_key"
                                    type="checkbox"
                                    className="mt-0.5 size-4 rounded border-line accent-electric-500"
                                    checked={form.data.remove_sms_api_key}
                                    onChange={(event) => {
                                        const checked = event.target.checked;
                                        form.setData((data) => ({
                                            ...data,
                                            remove_sms_api_key: checked,
                                            sms_api_key: checked
                                                ? ''
                                                : data.sms_api_key,
                                        }));
                                    }}
                                />
                                <span>
                                    <span className="font-medium">
                                        Remove the saved SMS API key
                                    </span>
                                    <span className="block text-xs leading-relaxed text-muted">
                                        Tick and save to forget the encrypted
                                        key stored in admin settings. Any key in
                                        the environment is used again if
                                        present.
                                    </span>
                                </span>
                            </label>
                        )}

                        <div className="grid grid-cols-1 gap-3 rounded-xl border border-line bg-surface-subtle/40 p-3.5 sm:grid-cols-2">
                            <label className="flex items-start gap-2.5 text-sm text-ink">
                                <input
                                    id="sms_notify_order_placed"
                                    name="sms_notify_order_placed"
                                    type="checkbox"
                                    className="mt-0.5 size-4 rounded border-line accent-electric-500"
                                    checked={form.data.sms_notify_order_placed}
                                    onChange={(event) =>
                                        form.setData(
                                            'sms_notify_order_placed',
                                            event.target.checked,
                                        )
                                    }
                                />
                                <span>
                                    <span className="font-medium">
                                        Order placed SMS
                                    </span>
                                    <span className="block text-xs leading-relaxed text-muted">
                                        Confirm receipt and total right after
                                        checkout (requires a customer phone
                                        number).
                                    </span>
                                </span>
                            </label>
                            <label className="flex items-start gap-2.5 text-sm text-ink">
                                <input
                                    id="sms_notify_order_status"
                                    name="sms_notify_order_status"
                                    type="checkbox"
                                    className="mt-0.5 size-4 rounded border-line accent-electric-500"
                                    checked={form.data.sms_notify_order_status}
                                    onChange={(event) =>
                                        form.setData(
                                            'sms_notify_order_status',
                                            event.target.checked,
                                        )
                                    }
                                />
                                <span>
                                    <span className="font-medium">
                                        Payment &amp; status SMS
                                    </span>
                                    <span className="block text-xs leading-relaxed text-muted">
                                        Payment confirmation and fulfilment
                                        updates through to delivery or
                                        cancellation.
                                    </span>
                                </span>
                            </label>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                asChild
                            >
                                <Link href="/admin/sms">
                                    Open SMS offers &amp; test sender
                                </Link>
                            </Button>
                            <span className="text-xs text-muted">
                                Send a test message, launch bulk offers and
                                review delivery logs there.
                            </span>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="inline-flex items-center gap-2">
                            <Truck aria-hidden="true" className="size-4.5" />
                            Delivery quotes
                        </CardTitle>
                        <CardDescription>
                            Choose how delivery fees and ETAs are estimated at
                            checkout. Switching takes effect immediately — no
                            code changes or deploy needed.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <Field
                            label="Active provider"
                            htmlFor="delivery_provider"
                            error={form.errors.delivery_provider}
                            hint="Flat-rate is the dependable default. Own delivery riders uses your team's flat fee and ETA. Uber Direct fetches live quotes for each address."
                            required
                        >
                            <select
                                id="delivery_provider"
                                name="delivery_provider"
                                className={selectClass}
                                value={form.data.delivery_provider}
                                onChange={(event) =>
                                    form.setData(
                                        'delivery_provider',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.delivery_provider
                                        ? true
                                        : undefined
                                }
                            >
                                {providers.map((provider) => (
                                    <option
                                        key={provider.value}
                                        value={provider.value}
                                    >
                                        {provider.label}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <div className="flex flex-wrap items-center gap-2 rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-sm">
                            <span className="font-medium text-ink">
                                Uber Direct credentials
                            </span>
                            <Badge
                                variant={uber.configured ? 'success' : 'soft'}
                            >
                                {uber.configured
                                    ? `Configured · ${uber.environment}`
                                    : 'Not configured'}
                            </Badge>
                            <p className="w-full text-xs leading-relaxed text-muted">
                                Enter Uber Direct credentials here and save —
                                they are stored encrypted in admin settings
                                (environment values are used as a fallback).
                                Only delivery quotes are requested — no courier
                                is booked automatically.
                            </p>
                        </div>

                        <label className="flex items-start gap-2.5 rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-sm text-ink">
                            <input
                                id="delivery_enabled"
                                name="delivery_enabled"
                                type="checkbox"
                                className="mt-0.5 size-4 rounded border-line accent-electric-500"
                                checked={form.data.delivery_enabled}
                                onChange={(event) =>
                                    form.setData(
                                        'delivery_enabled',
                                        event.target.checked,
                                    )
                                }
                            />
                            <span>
                                <span className="font-medium">
                                    Offer delivery at checkout
                                </span>
                                <span className="block text-xs leading-relaxed text-muted">
                                    Turn this off to hide delivery and offer
                                    store pickup only. Customers can still
                                    collect free of charge from your pickup
                                    point.
                                </span>
                            </span>
                        </label>

                        {!form.data.delivery_enabled && (
                            <Alert variant="warning">
                                Delivery is disabled. Checkout will only offer
                                free store pickup until you turn delivery back
                                on.
                            </Alert>
                        )}

                        {usesUber && (
                            <>
                                <label className="flex items-start gap-2.5 rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-sm text-ink">
                                    <input
                                        id="delivery_live_quotes"
                                        name="delivery_live_quotes"
                                        type="checkbox"
                                        className="mt-0.5 size-4 rounded border-line accent-electric-500"
                                        checked={form.data.delivery_live_quotes}
                                        onChange={(event) =>
                                            form.setData(
                                                'delivery_live_quotes',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    <span>
                                        <span className="font-medium">
                                            Request live Uber Direct quotes
                                        </span>
                                        <span className="block text-xs leading-relaxed text-muted">
                                            When off, checkout falls back to the
                                            flat-rate estimate even though Uber
                                            Direct is the selected provider.
                                        </span>
                                    </span>
                                </label>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <Field
                                        label="Uber environment"
                                        htmlFor="uber_environment"
                                        error={form.errors.uber_environment}
                                    >
                                        <select
                                            id="uber_environment"
                                            name="uber_environment"
                                            className={selectClass}
                                            value={form.data.uber_environment}
                                            onChange={(event) =>
                                                form.setData(
                                                    'uber_environment',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="sandbox">
                                                Sandbox (testing)
                                            </option>
                                            <option value="production">
                                                Production (live)
                                            </option>
                                        </select>
                                    </Field>
                                    <Field
                                        label="Uber customer ID"
                                        htmlFor="uber_customer_id"
                                        error={form.errors.uber_customer_id}
                                        hint="Found in your Uber Direct dashboard."
                                    >
                                        <Input
                                            id="uber_customer_id"
                                            name="uber_customer_id"
                                            autoComplete="off"
                                            spellCheck={false}
                                            value={form.data.uber_customer_id}
                                            onChange={(event) =>
                                                form.setData(
                                                    'uber_customer_id',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                form.errors.uber_customer_id
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Uber client ID"
                                        htmlFor="uber_client_id"
                                        error={form.errors.uber_client_id}
                                        hint="OAuth client ID from your Uber developer application."
                                    >
                                        <Input
                                            id="uber_client_id"
                                            name="uber_client_id"
                                            autoComplete="off"
                                            spellCheck={false}
                                            value={form.data.uber_client_id}
                                            onChange={(event) =>
                                                form.setData(
                                                    'uber_client_id',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                form.errors.uber_client_id
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Uber client secret"
                                        htmlFor="uber_client_secret"
                                        error={form.errors.uber_client_secret}
                                        hint={
                                            uber.client_secret_set
                                                ? `Saved secret ${uber.client_secret_hint} (${sourceLabel(uber.client_secret_source)}). Leave blank to keep it.`
                                                : 'Stored encrypted; only the last 4 characters are shown.'
                                        }
                                    >
                                        <Input
                                            id="uber_client_secret"
                                            name="uber_client_secret"
                                            type="password"
                                            autoComplete="new-password"
                                            spellCheck={false}
                                            placeholder={
                                                uber.client_secret_set
                                                    ? 'Leave blank to keep saved secret'
                                                    : 'Paste client secret'
                                            }
                                            value={form.data.uber_client_secret}
                                            disabled={
                                                form.data
                                                    .remove_uber_client_secret
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'uber_client_secret',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                form.errors.uber_client_secret
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                </div>

                                {uber.client_secret_set && (
                                    <label className="flex items-start gap-2.5 rounded-xl border border-line bg-surface-subtle/60 px-3.5 py-3 text-sm text-ink">
                                        <input
                                            id="remove_uber_client_secret"
                                            name="remove_uber_client_secret"
                                            type="checkbox"
                                            className="mt-0.5 size-4 rounded border-line accent-electric-500"
                                            checked={
                                                form.data
                                                    .remove_uber_client_secret
                                            }
                                            onChange={(event) => {
                                                const checked =
                                                    event.target.checked;
                                                form.setData((data) => ({
                                                    ...data,
                                                    remove_uber_client_secret:
                                                        checked,
                                                    uber_client_secret: checked
                                                        ? ''
                                                        : data.uber_client_secret,
                                                }));
                                            }}
                                        />
                                        <span>
                                            <span className="font-medium">
                                                Remove the saved Uber client
                                                secret
                                            </span>
                                            <span className="block text-xs leading-relaxed text-muted">
                                                Tick and save to forget the
                                                encrypted secret stored in admin
                                                settings.
                                            </span>
                                        </span>
                                    </label>
                                )}
                            </>
                        )}

                        {usesOwnDriver && (
                            <Alert variant="info">
                                Customers see your own riders as the delivery
                                option at checkout, with the fee and ETA you set
                                below. Free store pickup is always offered too.
                            </Alert>
                        )}

                        {usesUber && !uberCredentialsReady && (
                            <Alert
                                variant="warning"
                                title="Uber Direct is selected but has missing credentials"
                            >
                                Delivery estimates will fail at checkout until
                                the Uber client ID, client secret and customer
                                ID are entered above and saved. Switch to the
                                flat-rate estimate in the meantime.
                            </Alert>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="inline-flex items-center gap-2">
                            <Settings2
                                aria-hidden="true"
                                className="size-4.5"
                            />
                            Flat-rate estimate
                        </CardTitle>
                        <CardDescription>
                            Base fee plus a per-kilometre charge based on the
                            distance from your pickup point. Shoppers without a
                            pinned location are charged the base fee only.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Field
                            label="Base delivery fee (KES)"
                            htmlFor="flat_rate_fee"
                            required
                            error={form.errors.flat_rate_fee}
                        >
                            <Input
                                id="flat_rate_fee"
                                name="flat_rate_fee"
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={100000}
                                step={1}
                                value={form.data.flat_rate_fee}
                                onChange={(event) =>
                                    form.setData(
                                        'flat_rate_fee',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.flat_rate_fee ? true : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Fee per km (KES)"
                            htmlFor="flat_rate_per_km"
                            required
                            error={form.errors.flat_rate_per_km}
                            hint="Added for each kilometre from your pickup point. Set 0 for a flat fee only."
                        >
                            <Input
                                id="flat_rate_per_km"
                                name="flat_rate_per_km"
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={10000}
                                step={1}
                                value={form.data.flat_rate_per_km}
                                onChange={(event) =>
                                    form.setData(
                                        'flat_rate_per_km',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.flat_rate_per_km
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="ETA min (minutes)"
                            htmlFor="flat_rate_eta_min"
                            required
                            error={form.errors.flat_rate_eta_min}
                        >
                            <Input
                                id="flat_rate_eta_min"
                                name="flat_rate_eta_min"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                max={600}
                                step={1}
                                value={form.data.flat_rate_eta_min}
                                onChange={(event) =>
                                    form.setData(
                                        'flat_rate_eta_min',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.flat_rate_eta_min
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="ETA max (minutes)"
                            htmlFor="flat_rate_eta_max"
                            required
                            error={form.errors.flat_rate_eta_max}
                        >
                            <Input
                                id="flat_rate_eta_max"
                                name="flat_rate_eta_max"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                max={600}
                                step={1}
                                value={form.data.flat_rate_eta_max}
                                onChange={(event) =>
                                    form.setData(
                                        'flat_rate_eta_max',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.flat_rate_eta_max
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="inline-flex items-center gap-2">
                            <Truck aria-hidden="true" className="size-4.5" />
                            Own delivery riders
                        </CardTitle>
                        <CardDescription>
                            Base fee, per-kilometre charge and ETA when the
                            store fulfils deliveries with its own drivers.
                            Choose “Own delivery riders” as the active provider
                            above to use these at checkout.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Field
                            label="Base delivery fee (KES)"
                            htmlFor="own_driver_fee"
                            required
                            error={form.errors.own_driver_fee}
                        >
                            <Input
                                id="own_driver_fee"
                                name="own_driver_fee"
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={100000}
                                step={1}
                                value={form.data.own_driver_fee}
                                onChange={(event) =>
                                    form.setData(
                                        'own_driver_fee',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.own_driver_fee
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Fee per km (KES)"
                            htmlFor="own_driver_per_km"
                            required
                            error={form.errors.own_driver_per_km}
                            hint="Added for each kilometre from your pickup point. Set 0 for a flat fee only."
                        >
                            <Input
                                id="own_driver_per_km"
                                name="own_driver_per_km"
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={10000}
                                step={1}
                                value={form.data.own_driver_per_km}
                                onChange={(event) =>
                                    form.setData(
                                        'own_driver_per_km',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.own_driver_per_km
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="ETA min (minutes)"
                            htmlFor="own_driver_eta_min"
                            required
                            error={form.errors.own_driver_eta_min}
                        >
                            <Input
                                id="own_driver_eta_min"
                                name="own_driver_eta_min"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                max={600}
                                step={1}
                                value={form.data.own_driver_eta_min}
                                onChange={(event) =>
                                    form.setData(
                                        'own_driver_eta_min',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.own_driver_eta_min
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="ETA max (minutes)"
                            htmlFor="own_driver_eta_max"
                            required
                            error={form.errors.own_driver_eta_max}
                        >
                            <Input
                                id="own_driver_eta_max"
                                name="own_driver_eta_max"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                max={600}
                                step={1}
                                value={form.data.own_driver_eta_max}
                                onChange={(event) =>
                                    form.setData(
                                        'own_driver_eta_max',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.own_driver_eta_max
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="inline-flex items-center gap-2">
                            <MapPin aria-hidden="true" className="size-4.5" />
                            Pickup details
                        </CardTitle>
                        <CardDescription>
                            Where shoppers collect pickup orders and where
                            delivery riders are sent from. The building name,
                            area and coordinates also drive the distance-based
                            delivery fee and map directions.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Field
                            label="Pickup name"
                            htmlFor="pickup_name"
                            required
                            error={form.errors.pickup_name}
                        >
                            <Input
                                id="pickup_name"
                                name="pickup_name"
                                value={form.data.pickup_name}
                                onChange={(event) =>
                                    form.setData(
                                        'pickup_name',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.pickup_name ? true : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Pickup phone"
                            htmlFor="pickup_phone"
                            required
                            error={form.errors.pickup_phone}
                        >
                            <Input
                                id="pickup_phone"
                                name="pickup_phone"
                                type="tel"
                                value={form.data.pickup_phone}
                                onChange={(event) =>
                                    form.setData(
                                        'pickup_phone',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.pickup_phone ? true : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Building name"
                            htmlFor="pickup_building"
                            required
                            error={form.errors.pickup_building}
                            hint="The actual building shoppers should look for."
                        >
                            <Input
                                id="pickup_building"
                                name="pickup_building"
                                placeholder="e.g. Bihi Towers"
                                value={form.data.pickup_building}
                                onChange={(event) =>
                                    form.setData(
                                        'pickup_building',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.pickup_building
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Area"
                            htmlFor="pickup_area"
                            required
                            error={form.errors.pickup_area}
                            hint="The neighbourhood or estate, e.g. Westlands."
                        >
                            <Input
                                id="pickup_area"
                                name="pickup_area"
                                placeholder="e.g. Westlands"
                                value={form.data.pickup_area}
                                onChange={(event) =>
                                    form.setData(
                                        'pickup_area',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.pickup_area ? true : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Street or pickup address"
                            htmlFor="pickup_address"
                            required
                            error={form.errors.pickup_address}
                            hint="Street, floor or shop number, e.g. Moi Avenue, 2nd floor."
                            className="sm:col-span-2"
                        >
                            <Input
                                id="pickup_address"
                                name="pickup_address"
                                value={form.data.pickup_address}
                                onChange={(event) =>
                                    form.setData(
                                        'pickup_address',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.pickup_address
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="City"
                            htmlFor="pickup_city"
                            required
                            error={form.errors.pickup_city}
                        >
                            <Input
                                id="pickup_city"
                                name="pickup_city"
                                value={form.data.pickup_city}
                                onChange={(event) =>
                                    form.setData(
                                        'pickup_city',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.pickup_city ? true : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Latitude"
                            htmlFor="pickup_latitude"
                            error={form.errors.pickup_latitude}
                            hint="Used for the distance-based delivery fee, pickup pin and Uber Direct quotes, e.g. -1.2670."
                            optional
                        >
                            <Input
                                id="pickup_latitude"
                                name="pickup_latitude"
                                type="number"
                                step="any"
                                inputMode="decimal"
                                value={form.data.pickup_latitude}
                                onChange={(event) =>
                                    form.setData(
                                        'pickup_latitude',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.pickup_latitude
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Longitude"
                            htmlFor="pickup_longitude"
                            error={form.errors.pickup_longitude}
                            hint="Used for the distance-based delivery fee, pickup pin and Uber Direct quotes, e.g. 36.8065."
                            optional
                        >
                            <Input
                                id="pickup_longitude"
                                name="pickup_longitude"
                                type="number"
                                step="any"
                                inputMode="decimal"
                                value={form.data.pickup_longitude}
                                onChange={(event) =>
                                    form.setData(
                                        'pickup_longitude',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.pickup_longitude
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="inline-flex items-center gap-2">
                            <Search aria-hidden="true" className="size-4.5" />
                            Order tracking lookup
                        </CardTitle>
                        <CardDescription>
                            Choose what customers must enter on the public order
                            tracking page. They always enter the order number as
                            well.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Field
                            label="Customer verification field"
                            htmlFor="tracking_lookup"
                            error={form.errors.tracking_lookup}
                            hint="Email matches the email used at checkout, phone matches the phone number, and either accepts both."
                        >
                            <select
                                id="tracking_lookup"
                                name="tracking_lookup"
                                className={selectClass}
                                value={form.data.tracking_lookup}
                                onChange={(event) =>
                                    form.setData(
                                        'tracking_lookup',
                                        event.target.value as
                                            'email' | 'phone' | 'either',
                                    )
                                }
                            >
                                <option value="either">
                                    Email or phone (recommended)
                                </option>
                                <option value="email">Email only</option>
                                <option value="phone">Phone only</option>
                            </select>
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="inline-flex items-center gap-2">
                            <Phone aria-hidden="true" className="size-4.5" />
                            Storefront contact
                        </CardTitle>
                        <CardDescription>
                            Shown in the storefront footer, the contact section
                            and used as the recipient for new-order alerts.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field
                            label="Contact email"
                            htmlFor="contact_email"
                            required
                            error={form.errors.contact_email}
                            hint="New-order admin alerts are sent here."
                            className="sm:col-span-2"
                        >
                            <Input
                                id="contact_email"
                                name="contact_email"
                                type="email"
                                value={form.data.contact_email}
                                onChange={(event) =>
                                    form.setData(
                                        'contact_email',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.contact_email ? true : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Location"
                            htmlFor="contact_location"
                            required
                            error={form.errors.contact_location}
                        >
                            <Input
                                id="contact_location"
                                name="contact_location"
                                value={form.data.contact_location}
                                onChange={(event) =>
                                    form.setData(
                                        'contact_location',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.contact_location
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Opening hours"
                            htmlFor="contact_hours"
                            required
                            error={form.errors.contact_hours}
                        >
                            <Input
                                id="contact_hours"
                                name="contact_hours"
                                value={form.data.contact_hours}
                                onChange={(event) =>
                                    form.setData(
                                        'contact_hours',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.contact_hours ? true : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="WhatsApp number"
                            htmlFor="contact_whatsapp"
                            optional
                            error={form.errors.contact_whatsapp}
                            hint="Leave blank to hide WhatsApp links."
                            className="sm:col-span-2"
                        >
                            <Input
                                id="contact_whatsapp"
                                name="contact_whatsapp"
                                type="tel"
                                value={form.data.contact_whatsapp}
                                onChange={(event) =>
                                    form.setData(
                                        'contact_whatsapp',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.contact_whatsapp
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                    </CardContent>
                </Card>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="inline-flex items-center gap-1.5 text-xs text-muted">
                        <CircleAlert aria-hidden="true" className="size-3.5" />
                        Changes apply to new quotes immediately.
                    </p>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        Save settings
                    </Button>
                </div>
            </form>
        </AdminLayout>
    );
}
