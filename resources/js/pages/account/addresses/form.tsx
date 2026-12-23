import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AccountLayout from '@/layouts/account-layout';
import type { AddressPayload } from '@/types/account';
import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, MapPin, Save } from 'lucide-react';
import type { FormEvent } from 'react';

interface AddressFormDefaults {
    label: string;
    name: string;
    phone: string;
    address_line1: string;
    address_line2: string;
    area: string;
    city: string;
    postal_code: string;
    delivery_notes: string;
    is_default: boolean;
}

interface AddressFormProps {
    address: AddressPayload | null;
    defaults: AddressFormDefaults;
}

function firstError(errors: Partial<Record<string, string>>): string | null {
    return Object.values(errors).find(Boolean) ?? null;
}

export default function AddressForm({ address, defaults }: AddressFormProps) {
    const isEditing = address !== null;

    const form = useForm({
        label: defaults.label,
        name: defaults.name,
        phone: defaults.phone,
        address_line1: defaults.address_line1,
        address_line2: defaults.address_line2,
        area: defaults.area,
        city: defaults.city,
        postal_code: defaults.postal_code,
        delivery_notes: defaults.delivery_notes,
        is_default: defaults.is_default,
    });

    const defaultLocked = address?.is_default === true && defaults.is_default;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (isEditing && address) {
            form.put(address.update_url, { preserveScroll: true });
        } else {
            form.post('/account/addresses');
        }
    };

    const error = firstError(form.errors);

    return (
        <AccountLayout
            title={isEditing ? 'Edit address' : 'Add delivery address'}
            description={
                isEditing
                    ? `Update the details for “${address?.label}”.`
                    : 'Save a place you order to often — we’ll use it at checkout.'
            }
            active="addresses"
        >
            <div className="grid gap-5">
                <div>
                    <Link
                        href="/account/addresses"
                        className="inline-flex items-center gap-1.5 text-sm font-semibold text-ink-soft transition-colors hover:text-electric-600"
                    >
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        Back to addresses
                    </Link>
                </div>

                <Card>
                    <CardHeader>
                        <div className="flex items-start gap-3">
                            <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                <MapPin aria-hidden="true" className="size-5" />
                            </span>
                            <div>
                                <CardTitle>Address details</CardTitle>
                                <CardDescription className="mt-1.5">
                                    We use these details to quote delivery and
                                    send your order to the right place.
                                </CardDescription>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={submit}
                            className="grid gap-5"
                            noValidate
                        >
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Label"
                                    htmlFor="address-label"
                                    error={form.errors.label}
                                    hint="e.g. Home, Office, Studio"
                                    required
                                >
                                    <Input
                                        id="address-label"
                                        name="label"
                                        value={form.data.label}
                                        onChange={(event) =>
                                            form.setData(
                                                'label',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={60}
                                        placeholder="Home"
                                        aria-invalid={
                                            Boolean(form.errors.label) ||
                                            undefined
                                        }
                                        required
                                    />
                                </Field>
                                <Field
                                    label="Recipient name"
                                    htmlFor="address-name"
                                    error={form.errors.name}
                                    required
                                >
                                    <Input
                                        id="address-name"
                                        name="name"
                                        value={form.data.name}
                                        onChange={(event) =>
                                            form.setData(
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="name"
                                        maxLength={120}
                                        aria-invalid={
                                            Boolean(form.errors.name) ||
                                            undefined
                                        }
                                        required
                                    />
                                </Field>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Phone number"
                                    htmlFor="address-phone"
                                    error={form.errors.phone}
                                    hint="Kenyan mobile, e.g. 0712 345 678"
                                    required
                                >
                                    <Input
                                        id="address-phone"
                                        name="phone"
                                        type="tel"
                                        value={form.data.phone}
                                        onChange={(event) =>
                                            form.setData(
                                                'phone',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="tel"
                                        maxLength={20}
                                        aria-invalid={
                                            Boolean(form.errors.phone) ||
                                            undefined
                                        }
                                        required
                                    />
                                </Field>
                                <Field
                                    label="City or town"
                                    htmlFor="address-city"
                                    error={form.errors.city}
                                    required
                                >
                                    <Input
                                        id="address-city"
                                        name="city"
                                        value={form.data.city}
                                        onChange={(event) =>
                                            form.setData(
                                                'city',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="address-level2"
                                        maxLength={120}
                                        aria-invalid={
                                            Boolean(form.errors.city) ||
                                            undefined
                                        }
                                        required
                                    />
                                </Field>
                            </div>

                            <div className="grid gap-4">
                                <Field
                                    label="Street address"
                                    htmlFor="address-line1"
                                    error={form.errors.address_line1}
                                    hint="Building, apartment, street or landmark."
                                    required
                                >
                                    <Input
                                        id="address-line1"
                                        name="address_line1"
                                        value={form.data.address_line1}
                                        onChange={(event) =>
                                            form.setData(
                                                'address_line1',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="address-line1"
                                        maxLength={160}
                                        aria-invalid={
                                            Boolean(
                                                form.errors.address_line1,
                                            ) || undefined
                                        }
                                        required
                                    />
                                </Field>
                                <Field
                                    label="Apartment, suite or floor"
                                    htmlFor="address-line2"
                                    error={form.errors.address_line2}
                                    optional
                                >
                                    <Input
                                        id="address-line2"
                                        name="address_line2"
                                        value={form.data.address_line2}
                                        onChange={(event) =>
                                            form.setData(
                                                'address_line2',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="address-line2"
                                        maxLength={160}
                                        aria-invalid={
                                            Boolean(
                                                form.errors.address_line2,
                                            ) || undefined
                                        }
                                    />
                                </Field>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Area or neighbourhood"
                                    htmlFor="address-area"
                                    error={form.errors.area}
                                    hint="e.g. Westlands, Kilimani, CBD"
                                    optional
                                >
                                    <Input
                                        id="address-area"
                                        name="area"
                                        value={form.data.area}
                                        onChange={(event) =>
                                            form.setData(
                                                'area',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={120}
                                        aria-invalid={
                                            Boolean(form.errors.area) ||
                                            undefined
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Postal code"
                                    htmlFor="address-postal"
                                    error={form.errors.postal_code}
                                    hint="5 digits, e.g. 00100"
                                    optional
                                >
                                    <Input
                                        id="address-postal"
                                        name="postal_code"
                                        inputMode="numeric"
                                        value={form.data.postal_code}
                                        onChange={(event) =>
                                            form.setData(
                                                'postal_code',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="postal-code"
                                        maxLength={12}
                                        aria-invalid={
                                            Boolean(form.errors.postal_code) ||
                                            undefined
                                        }
                                    />
                                </Field>
                            </div>

                            <Field
                                label="Delivery notes"
                                htmlFor="address-notes"
                                error={form.errors.delivery_notes}
                                hint="Gate instructions, landmarks or anything our rider should know."
                                optional
                            >
                                <Textarea
                                    id="address-notes"
                                    name="delivery_notes"
                                    value={form.data.delivery_notes}
                                    onChange={(event) =>
                                        form.setData(
                                            'delivery_notes',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={1000}
                                    placeholder="e.g. Call at the gate, blue building opposite the petrol station"
                                    aria-invalid={
                                        Boolean(form.errors.delivery_notes) ||
                                        undefined
                                    }
                                />
                            </Field>

                            <label
                                htmlFor="address-default"
                                className="flex items-start gap-3 rounded-xl border border-line bg-surface-subtle px-4 py-3.5"
                            >
                                <Checkbox
                                    id="address-default"
                                    checked={form.data.is_default}
                                    disabled={defaultLocked}
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'is_default',
                                            checked === true,
                                        )
                                    }
                                    className="mt-0.5"
                                />
                                <span className="min-w-0">
                                    <span className="block text-sm font-semibold text-ink">
                                        Use as my default delivery address
                                    </span>
                                    <span className="mt-0.5 block text-[13px] leading-relaxed text-muted">
                                        {defaultLocked
                                            ? 'This is your default address. Make another address default to change it.'
                                            : 'We’ll prefill this address at checkout and keep it at the top of your address book.'}
                                    </span>
                                </span>
                            </label>

                            {error && <Alert variant="danger">{error}</Alert>}

                            <div className="flex flex-wrap items-center justify-end gap-2.5">
                                <Button asChild type="button" variant="outline">
                                    <Link href="/account/addresses">
                                        Cancel
                                    </Link>
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    <Save aria-hidden="true" />
                                    {form.processing
                                        ? 'Saving…'
                                        : isEditing
                                          ? 'Save changes'
                                          : 'Save address'}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AccountLayout>
    );
}
