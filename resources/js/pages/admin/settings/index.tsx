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
import { useForm } from '@inertiajs/react';
import {
    Check,
    CircleAlert,
    Copy,
    CreditCard,
    KeyRound,
    MapPin,
    Phone,
    Settings2,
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
}: AdminSettingsProps) {
    const [webhookCopied, setWebhookCopied] = useState(false);
    const form = useForm({
        delivery_provider: settings.delivery_provider,
        flat_rate_fee: String(settings.flat_rate_fee),
        flat_rate_eta_min: String(settings.flat_rate_eta_min),
        flat_rate_eta_max: String(settings.flat_rate_eta_max),
        pickup_name: settings.pickup_name,
        pickup_phone: settings.pickup_phone,
        pickup_address: settings.pickup_address,
        pickup_city: settings.pickup_city,
        contact_email: settings.contact_email,
        contact_location: settings.contact_location,
        contact_hours: settings.contact_hours,
        contact_whatsapp: settings.contact_whatsapp,
        payment_provider: settings.payment_provider,
        paystack_public_key: settings.paystack_public_key,
        paystack_secret_key: '',
        remove_paystack_secret: false,
    });

    const errorMessages = Object.values(form.errors).filter(
        (message): message is string => typeof message === 'string',
    );
    const usesUber = form.data.delivery_provider === 'uber_direct';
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
                    <CardContent className="grid gap-4">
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

                        <div className="grid gap-4 sm:grid-cols-2">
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
                            <Truck aria-hidden="true" className="size-4.5" />
                            Delivery quotes
                        </CardTitle>
                        <CardDescription>
                            Choose how delivery fees and ETAs are estimated at
                            checkout. Switching takes effect immediately — no
                            code changes or deploy needed.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        <Field
                            label="Active provider"
                            htmlFor="delivery_provider"
                            error={form.errors.delivery_provider}
                            hint="Flat-rate is the dependable default. Uber Direct fetches live quotes for each address."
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
                                Credentials live in the server environment and
                                never reach the browser. Only delivery quotes
                                are requested — no courier is booked
                                automatically.
                            </p>
                        </div>

                        {usesUber && !uber.configured && (
                            <Alert
                                variant="warning"
                                title="Uber Direct is selected but has no credentials"
                            >
                                Delivery estimates will fail at checkout until
                                the Uber Direct client ID, secret and customer
                                ID are added to the environment. Switch to the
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
                            Used by the local flat-rate provider and as the
                            predictable option during development.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-3">
                        <Field
                            label="Delivery fee (KES)"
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
                            <MapPin aria-hidden="true" className="size-4.5" />
                            Pickup details
                        </CardTitle>
                        <CardDescription>
                            The collection point sent to delivery providers and
                            stored with each order quote.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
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
                            label="Pickup address"
                            htmlFor="pickup_address"
                            required
                            error={form.errors.pickup_address}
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
                            label="Pickup city"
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
                    <CardContent className="grid gap-4 sm:grid-cols-2">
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
