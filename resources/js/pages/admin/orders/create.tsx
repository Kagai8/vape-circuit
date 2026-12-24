import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/admin-layout';
import { formatPickupAddress } from '@/lib/pickup';
import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, ReceiptText, Trash2 } from 'lucide-react';
import { useMemo, type FormEvent } from 'react';

interface ManualVariant {
    id: number;
    label: string;
    sku: string;
    price: number;
    price_label: string;
    stock: number;
}

interface ManualCustomer {
    id: number;
    name: string;
    email: string;
}

interface OrdersCreateProps {
    variants: ManualVariant[];
    customers: ManualCustomer[];
    defaults: {
        customer_name: string;
        customer_email: string;
        customer_phone: string;
        delivery_method: string;
        delivery_fee: number;
        city: string;
    };
    pickup: {
        name: string;
        phone: string;
        building?: string;
        address: string;
        area?: string;
        city: string;
    };
    delivery_provider: {
        provider: string;
        label: string;
        fee: number;
    };
}

interface LineItem {
    variant_id: string;
    quantity: string;
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none';

function kes(value: number): string {
    return `KES ${Math.round(value).toLocaleString('en-KE')}`;
}

function firstError(errors: Partial<Record<string, string>>): string | null {
    return Object.values(errors).find(Boolean) ?? null;
}

export default function OrdersCreate({
    variants,
    customers,
    defaults,
    pickup,
    delivery_provider,
}: OrdersCreateProps) {
    const form = useForm({
        customer_name: defaults.customer_name ?? '',
        customer_email: defaults.customer_email ?? '',
        customer_phone: defaults.customer_phone ?? '',
        delivery_method: defaults.delivery_method ?? 'delivery',
        address_line1: '',
        address_line2: '',
        area: '',
        city: defaults.city ?? 'Nairobi',
        postal_code: '',
        delivery_fee: String(defaults.delivery_fee ?? delivery_provider.fee),
        delivery_notes: '',
        items: [{ variant_id: '', quantity: '1' }] as LineItem[],
        payment_mode: 'unpaid',
        payment_method: 'cash',
        payment_reference: '',
        notify_customer: true,
    });

    const variantMap = useMemo(
        () => new Map(variants.map((variant) => [variant.id, variant])),
        [variants],
    );

    const subtotal = form.data.items.reduce((sum, line) => {
        const variant = variantMap.get(Number(line.variant_id));
        const qty = Math.max(0, Number(line.quantity) || 0);

        return sum + (variant ? variant.price * qty : 0);
    }, 0);

    const deliveryFee =
        form.data.delivery_method === 'pickup'
            ? 0
            : Math.max(0, Number(form.data.delivery_fee) || 0);
    const total = subtotal + deliveryFee;

    const setLine = (index: number, patch: Partial<LineItem>) => {
        const next = form.data.items.map((line, lineIndex) =>
            lineIndex === index ? { ...line, ...patch } : line,
        );
        form.setData('items', next);
    };

    const addLine = () => {
        form.setData('items', [
            ...form.data.items,
            { variant_id: '', quantity: '1' },
        ]);
    };

    const removeLine = (index: number) => {
        if (form.data.items.length <= 1) {
            return;
        }

        form.setData(
            'items',
            form.data.items.filter((_, lineIndex) => lineIndex !== index),
        );
    };

    const applyCustomer = (email: string) => {
        const customer = customers.find((item) => item.email === email);

        if (customer) {
            form.setData((data) => ({
                ...data,
                customer_name: customer.name,
                customer_email: customer.email,
            }));
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/admin/orders', {
            preserveScroll: true,
        });
    };

    const error = firstError(form.errors);

    return (
        <AdminLayout
            title="New manual order"
            description="Create a phone, WhatsApp or walk-in order from the admin and optionally record payment now."
            active="orders"
        >
            <div className="grid grid-cols-1 gap-5">
                <Link
                    href="/admin/orders"
                    className="inline-flex w-fit items-center gap-1.5 text-sm font-semibold text-ink-soft transition-colors hover:text-electric-600"
                >
                    <ArrowLeft aria-hidden="true" className="size-4" />
                    All orders
                </Link>

                <form onSubmit={submit} className="grid grid-cols-1 gap-5">
                    {error && <Alert variant="danger">{error}</Alert>}

                    <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_21rem]">
                        <div className="grid min-w-0 gap-5">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Customer
                                    </CardTitle>
                                    <CardDescription>
                                        Pick a registered customer to autofill,
                                        or enter details for a walk-in or guest.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-4">
                                    {customers.length > 0 && (
                                        <div className="grid grid-cols-1 gap-1.5">
                                            <Label htmlFor="customer-pick">
                                                Registered account (optional)
                                            </Label>
                                            <select
                                                id="customer-pick"
                                                defaultValue=""
                                                onChange={(event) =>
                                                    applyCustomer(
                                                        event.target.value,
                                                    )
                                                }
                                                className={selectClass}
                                            >
                                                <option value="">
                                                    Enter manually
                                                </option>
                                                {customers.map((customer) => (
                                                    <option
                                                        key={customer.id}
                                                        value={customer.email}
                                                    >
                                                        {customer.name} ·{' '}
                                                        {customer.email}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    )}
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div className="grid grid-cols-1 gap-1.5">
                                            <Label htmlFor="customer_name">
                                                Full name
                                            </Label>
                                            <Input
                                                id="customer_name"
                                                value={form.data.customer_name}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'customer_name',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    Boolean(
                                                        form.errors
                                                            .customer_name,
                                                    ) || undefined
                                                }
                                            />
                                            {form.errors.customer_name && (
                                                <p className="text-xs font-medium text-danger-700">
                                                    {form.errors.customer_name}
                                                </p>
                                            )}
                                        </div>
                                        <div className="grid grid-cols-1 gap-1.5">
                                            <Label htmlFor="customer_phone">
                                                Phone
                                            </Label>
                                            <Input
                                                id="customer_phone"
                                                value={form.data.customer_phone}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'customer_phone',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="0712 345 678"
                                                aria-invalid={
                                                    Boolean(
                                                        form.errors
                                                            .customer_phone,
                                                    ) || undefined
                                                }
                                            />
                                            {form.errors.customer_phone && (
                                                <p className="text-xs font-medium text-danger-700">
                                                    {form.errors.customer_phone}
                                                </p>
                                            )}
                                        </div>
                                        <div className="grid grid-cols-1 gap-1.5 sm:col-span-2">
                                            <Label htmlFor="customer_email">
                                                Email
                                            </Label>
                                            <Input
                                                id="customer_email"
                                                type="email"
                                                value={form.data.customer_email}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'customer_email',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    Boolean(
                                                        form.errors
                                                            .customer_email,
                                                    ) || undefined
                                                }
                                            />
                                            {form.errors.customer_email && (
                                                <p className="text-xs font-medium text-danger-700">
                                                    {form.errors.customer_email}
                                                </p>
                                            )}
                                            <p className="text-xs text-muted">
                                                If a registered account uses
                                                this email, the order is linked
                                                to it automatically.
                                            </p>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Products
                                    </CardTitle>
                                    <CardDescription>
                                        Stock is reserved and decremented as
                                        soon as the order is saved.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-3">
                                    {form.data.items.map((line, index) => {
                                        const variant = variantMap.get(
                                            Number(line.variant_id),
                                        );
                                        const lineError =
                                            form.errors[
                                                `items.${index}.variant_id` as keyof typeof form.errors
                                            ] ??
                                            form.errors[
                                                `items.${index}.quantity` as keyof typeof form.errors
                                            ];

                                        return (
                                            <div
                                                key={index}
                                                className="grid grid-cols-1 gap-2 rounded-xl border border-line p-3 sm:grid-cols-[minmax(0,1fr)_6.5rem_2.5rem]"
                                            >
                                                <div className="grid grid-cols-1 gap-1.5">
                                                    <Label
                                                        htmlFor={`variant-${index}`}
                                                    >
                                                        Product variant
                                                    </Label>
                                                    <select
                                                        id={`variant-${index}`}
                                                        value={line.variant_id}
                                                        onChange={(event) =>
                                                            setLine(index, {
                                                                variant_id:
                                                                    event.target
                                                                        .value,
                                                            })
                                                        }
                                                        aria-invalid={
                                                            Boolean(
                                                                lineError,
                                                            ) || undefined
                                                        }
                                                        className={selectClass}
                                                    >
                                                        <option value="">
                                                            Select a variant…
                                                        </option>
                                                        {variants.map(
                                                            (item) => (
                                                                <option
                                                                    key={
                                                                        item.id
                                                                    }
                                                                    value={
                                                                        item.id
                                                                    }
                                                                    disabled={
                                                                        item.stock <=
                                                                        0
                                                                    }
                                                                >
                                                                    {item.label}{' '}
                                                                    ·{' '}
                                                                    {
                                                                        item.price_label
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {item.stock >
                                                                    0
                                                                        ? `${item.stock} in stock`
                                                                        : 'out of stock'}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    {variant && (
                                                        <p className="font-mono text-[11px] text-muted">
                                                            {variant.sku} ·{' '}
                                                            {
                                                                variant.price_label
                                                            }{' '}
                                                            · {variant.stock}{' '}
                                                            available
                                                        </p>
                                                    )}
                                                    {lineError && (
                                                        <p className="text-xs font-medium text-danger-700">
                                                            {lineError}
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="grid grid-cols-1 gap-1.5">
                                                    <Label
                                                        htmlFor={`quantity-${index}`}
                                                    >
                                                        Quantity
                                                    </Label>
                                                    <Input
                                                        id={`quantity-${index}`}
                                                        type="number"
                                                        min="1"
                                                        max={
                                                            variant?.stock ??
                                                            100
                                                        }
                                                        value={line.quantity}
                                                        onChange={(event) =>
                                                            setLine(index, {
                                                                quantity:
                                                                    event.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                </div>
                                                <div className="flex items-end sm:justify-center">
                                                    <Button
                                                        type="button"
                                                        size="icon-sm"
                                                        variant="ghost"
                                                        disabled={
                                                            form.data.items
                                                                .length <= 1
                                                        }
                                                        onClick={() =>
                                                            removeLine(index)
                                                        }
                                                        aria-label="Remove line"
                                                    >
                                                        <Trash2 aria-hidden="true" />
                                                    </Button>
                                                </div>
                                            </div>
                                        );
                                    })}

                                    {form.errors.items && (
                                        <p className="text-xs font-medium text-danger-700">
                                            {form.errors.items}
                                        </p>
                                    )}

                                    <div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={addLine}
                                        >
                                            <Plus aria-hidden="true" />
                                            Add another product
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Fulfilment
                                    </CardTitle>
                                    <CardDescription>
                                        Choose delivery or store pickup and add
                                        any notes for the courier.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-4">
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        {(['delivery', 'pickup'] as const).map(
                                            (method) => (
                                                <label
                                                    key={method}
                                                    className={[
                                                        'flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 text-sm transition-colors',
                                                        form.data
                                                            .delivery_method ===
                                                        method
                                                            ? 'border-electric-500 bg-electric-50/50'
                                                            : 'border-line hover:border-electric-200',
                                                    ].join(' ')}
                                                >
                                                    <input
                                                        type="radio"
                                                        name="delivery_method"
                                                        value={method}
                                                        checked={
                                                            form.data
                                                                .delivery_method ===
                                                            method
                                                        }
                                                        onChange={() =>
                                                            form.setData(
                                                                (data) => ({
                                                                    ...data,
                                                                    delivery_method:
                                                                        method,
                                                                    delivery_fee:
                                                                        method ===
                                                                        'pickup'
                                                                            ? '0'
                                                                            : String(
                                                                                  delivery_provider.fee,
                                                                              ),
                                                                }),
                                                            )
                                                        }
                                                        className="mt-0.5"
                                                    />
                                                    <span>
                                                        <span className="block font-semibold text-ink">
                                                            {method ===
                                                            'delivery'
                                                                ? 'Deliver'
                                                                : 'Store pickup'}
                                                        </span>
                                                        <span className="mt-0.5 block text-xs text-muted">
                                                            {method ===
                                                            'delivery'
                                                                ? `${delivery_provider.label} · default ${kes(delivery_provider.fee)}`
                                                                : `${pickup.name} · ${formatPickupAddress(pickup)}`}
                                                        </span>
                                                    </span>
                                                </label>
                                            ),
                                        )}
                                    </div>

                                    {form.data.delivery_method ===
                                        'delivery' && (
                                        <>
                                            <div className="grid grid-cols-1 gap-1.5">
                                                <Label htmlFor="address_line1">
                                                    Street address
                                                </Label>
                                                <Input
                                                    id="address_line1"
                                                    value={
                                                        form.data.address_line1
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'address_line1',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="Building, street, house number"
                                                    aria-invalid={
                                                        Boolean(
                                                            form.errors
                                                                .address_line1,
                                                        ) || undefined
                                                    }
                                                />
                                                {form.errors.address_line1 && (
                                                    <p className="text-xs font-medium text-danger-700">
                                                        {
                                                            form.errors
                                                                .address_line1
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                <div className="grid grid-cols-1 gap-1.5">
                                                    <Label htmlFor="area">
                                                        Area / estate (optional)
                                                    </Label>
                                                    <Input
                                                        id="area"
                                                        value={form.data.area}
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'area',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div className="grid grid-cols-1 gap-1.5">
                                                    <Label htmlFor="city">
                                                        City / town
                                                    </Label>
                                                    <Input
                                                        id="city"
                                                        value={form.data.city}
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'city',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        aria-invalid={
                                                            Boolean(
                                                                form.errors
                                                                    .city,
                                                            ) || undefined
                                                        }
                                                    />
                                                </div>
                                            </div>
                                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                <div className="grid grid-cols-1 gap-1.5">
                                                    <Label htmlFor="address_line2">
                                                        Apartment / landmark
                                                        (optional)
                                                    </Label>
                                                    <Input
                                                        id="address_line2"
                                                        value={
                                                            form.data
                                                                .address_line2
                                                        }
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'address_line2',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div className="grid grid-cols-1 gap-1.5">
                                                    <Label htmlFor="postal_code">
                                                        Postal code (optional)
                                                    </Label>
                                                    <Input
                                                        id="postal_code"
                                                        value={
                                                            form.data
                                                                .postal_code
                                                        }
                                                        placeholder="00100"
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'postal_code',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    {form.errors
                                                        .postal_code && (
                                                        <p className="text-xs font-medium text-danger-700">
                                                            {
                                                                form.errors
                                                                    .postal_code
                                                            }
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </>
                                    )}

                                    <div className="grid grid-cols-1 gap-1.5">
                                        <Label htmlFor="delivery_notes">
                                            Delivery / order notes (optional)
                                        </Label>
                                        <Textarea
                                            id="delivery_notes"
                                            value={form.data.delivery_notes}
                                            onChange={(event) =>
                                                form.setData(
                                                    'delivery_notes',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Call on arrival, gate code, pickup time…"
                                            className="min-h-20"
                                        />
                                    </div>
                                </CardContent>
                            </Card>
                        </div>

                        <div className="grid min-w-0 gap-5">
                            <Card>
                                <CardHeader>
                                    <div className="flex items-center gap-2.5">
                                        <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                            <ReceiptText
                                                aria-hidden="true"
                                                className="size-4.5"
                                            />
                                        </span>
                                        <div>
                                            <CardTitle className="text-base">
                                                Totals
                                            </CardTitle>
                                            <CardDescription>
                                                Calculated from current variant
                                                prices.
                                            </CardDescription>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-3 text-sm">
                                    <div className="flex justify-between gap-3">
                                        <span className="text-muted">
                                            Subtotal
                                        </span>
                                        <span className="font-semibold text-ink">
                                            {kes(subtotal)}
                                        </span>
                                    </div>
                                    {form.data.delivery_method ===
                                        'delivery' && (
                                        <div className="grid grid-cols-1 gap-1.5">
                                            <Label htmlFor="delivery_fee">
                                                Delivery fee (KES)
                                            </Label>
                                            <Input
                                                id="delivery_fee"
                                                type="number"
                                                min="0"
                                                value={form.data.delivery_fee}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'delivery_fee',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                    )}
                                    <div className="flex justify-between gap-3 border-t border-line pt-3">
                                        <span className="font-semibold text-ink">
                                            Total
                                        </span>
                                        <span className="font-display text-lg font-bold text-ink">
                                            {kes(total)}
                                        </span>
                                    </div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Payment
                                    </CardTitle>
                                    <CardDescription>
                                        Leave unpaid for pay-later or record an
                                        offline payment now.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-4">
                                    <div className="grid grid-cols-1 gap-2">
                                        {(
                                            [
                                                {
                                                    value: 'unpaid',
                                                    label: 'Unpaid — awaiting payment',
                                                    hint: 'Order stays pending until payment is recorded.',
                                                },
                                                {
                                                    value: 'paid',
                                                    label: 'Paid now',
                                                    hint: 'Records a successful offline payment.',
                                                },
                                            ] as const
                                        ).map((option) => (
                                            <label
                                                key={option.value}
                                                className={[
                                                    'flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 text-sm transition-colors',
                                                    form.data.payment_mode ===
                                                    option.value
                                                        ? 'border-electric-500 bg-electric-50/50'
                                                        : 'border-line hover:border-electric-200',
                                                ].join(' ')}
                                            >
                                                <input
                                                    type="radio"
                                                    name="payment_mode"
                                                    value={option.value}
                                                    checked={
                                                        form.data
                                                            .payment_mode ===
                                                        option.value
                                                    }
                                                    onChange={() =>
                                                        form.setData(
                                                            'payment_mode',
                                                            option.value,
                                                        )
                                                    }
                                                    className="mt-0.5"
                                                />
                                                <span>
                                                    <span className="block font-semibold text-ink">
                                                        {option.label}
                                                    </span>
                                                    <span className="mt-0.5 block text-xs text-muted">
                                                        {option.hint}
                                                    </span>
                                                </span>
                                            </label>
                                        ))}
                                    </div>

                                    {form.data.payment_mode === 'paid' && (
                                        <>
                                            <div className="grid grid-cols-1 gap-1.5">
                                                <Label htmlFor="payment_method">
                                                    Payment method
                                                </Label>
                                                <select
                                                    id="payment_method"
                                                    value={
                                                        form.data.payment_method
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'payment_method',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className={selectClass}
                                                >
                                                    <option value="cash">
                                                        Cash
                                                    </option>
                                                    <option value="mpesa">
                                                        M-Pesa
                                                    </option>
                                                    <option value="bank_transfer">
                                                        Bank transfer
                                                    </option>
                                                    <option value="card">
                                                        Card (offline)
                                                    </option>
                                                    <option value="other">
                                                        Other
                                                    </option>
                                                </select>
                                            </div>
                                            <div className="grid grid-cols-1 gap-1.5">
                                                <Label htmlFor="payment_reference">
                                                    Payment reference (optional)
                                                </Label>
                                                <Input
                                                    id="payment_reference"
                                                    value={
                                                        form.data
                                                            .payment_reference
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'payment_reference',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="e.g. M-Pesa code"
                                                />
                                            </div>
                                        </>
                                    )}

                                    <label className="flex items-start gap-2.5 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={form.data.notify_customer}
                                            onChange={(event) =>
                                                form.setData(
                                                    'notify_customer',
                                                    event.target.checked,
                                                )
                                            }
                                            className="mt-0.5 size-4 rounded border-line"
                                        />
                                        <span>
                                            <span className="block font-semibold text-ink">
                                                Notify customer
                                            </span>
                                            <span className="mt-0.5 block text-xs text-muted">
                                                Sends the receipt / status email
                                                and order SMS (if enabled).
                                                Remind the customer to check
                                                Spam or Junk and mark Vape
                                                Circuit as “Not spam”.
                                            </span>
                                        </span>
                                    </label>

                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                        className="w-full"
                                    >
                                        {form.processing
                                            ? 'Creating order…'
                                            : 'Create manual order'}
                                    </Button>
                                    <Button
                                        asChild
                                        variant="ghost"
                                        size="sm"
                                        className="w-full"
                                    >
                                        <Link href="/admin/orders">Cancel</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                </form>
            </div>
        </AdminLayout>
    );
}
