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
import AdminLayout from '@/layouts/admin-layout';
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

interface AttributePayload {
    id: number;
    name: string;
    slug: string;
    type: string;
    unit: string | null;
    is_filterable: boolean;
    position: number;
    values_count: number;
}

interface AttributeFormProps {
    attribute: AttributePayload | null;
    types: string[];
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-surface-subtle disabled:opacity-70';

const typeHints: Record<string, string> = {
    text: 'Free text, for example a brand name or flavour. Text attributes appear as filter checkboxes.',
    number: 'A numeric value such as 20 with an optional unit like mg. Number attributes appear as min / max range filters.',
    boolean:
        'A simple Yes or No value. Boolean attributes appear as Yes / No filter checkboxes.',
};

export default function AttributeForm({
    attribute,
    types,
}: AttributeFormProps) {
    const [clientError, setClientError] = useState<string | null>(null);

    const form = useForm({
        name: attribute?.name ?? '',
        slug: attribute?.slug ?? '',
        type: attribute?.type ?? 'text',
        unit: attribute?.unit ?? '',
        is_filterable: attribute?.is_filterable ?? true,
        position: attribute !== null ? String(attribute.position) : '',
    });

    const errors = form.errors as Record<string, string | undefined>;
    const errorSummary = Array.from(
        new Set(
            Object.values(errors).filter((message): message is string =>
                Boolean(message),
            ),
        ),
    );

    const typeLocked = (attribute?.values_count ?? 0) > 0;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setClientError(null);

        if (form.data.name.trim() === '') {
            setClientError('Give the attribute a name before saving.');

            return;
        }

        if (attribute !== null) {
            form.put(`/admin/attributes/${attribute.id}`, {
                preserveScroll: true,
            });

            return;
        }

        form.post('/admin/attributes', { preserveScroll: true });
    };

    return (
        <AdminLayout
            title={
                attribute !== null ? `Edit ${attribute.name}` : 'New attribute'
            }
            description={
                attribute !== null
                    ? 'Update how this attribute appears in the product editor and storefront filters.'
                    : 'Define a typed spec that products can fill in and the storefront can filter by.'
            }
            active="catalogue"
        >
            <form onSubmit={submit} className="grid grid-cols-1 gap-5 xl:max-w-3xl">
                {(clientError !== null || errorSummary.length > 0) && (
                    <Alert
                        variant="danger"
                        title="Please fix the following before saving"
                    >
                        {clientError !== null ? (
                            clientError
                        ) : (
                            <ul className="mt-1 list-disc space-y-1 pl-5">
                                {errorSummary.map((message) => (
                                    <li key={message}>{message}</li>
                                ))}
                            </ul>
                        )}
                    </Alert>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>Attribute details</CardTitle>
                        <CardDescription>
                            {attribute !== null && attribute.values_count > 0
                                ? `This attribute is used on ${attribute.values_count} product value${attribute.values_count === 1 ? '' : 's'}.`
                                : 'Attributes are available to every product in the editor as soon as you save.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field
                                label="Name"
                                htmlFor="attribute-name"
                                required
                                error={errors.name}
                            >
                                <Input
                                    id="attribute-name"
                                    value={form.data.name}
                                    maxLength={80}
                                    placeholder="e.g. Nicotine strength"
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Slug"
                                htmlFor="attribute-slug"
                                optional
                                error={errors.slug}
                                hint="Leave blank to generate from the name."
                            >
                                <Input
                                    id="attribute-slug"
                                    value={form.data.slug}
                                    maxLength={80}
                                    placeholder="nicotine-strength"
                                    onChange={(event) =>
                                        form.setData('slug', event.target.value)
                                    }
                                />
                            </Field>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field
                                label="Type"
                                htmlFor="attribute-type"
                                required
                                error={errors.type}
                                hint={
                                    typeLocked
                                        ? 'To change the type, first clear this attribute from every product.'
                                        : typeHints[form.data.type]
                                }
                            >
                                <select
                                    id="attribute-type"
                                    className={selectClass}
                                    disabled={typeLocked}
                                    value={form.data.type}
                                    onChange={(event) =>
                                        form.setData('type', event.target.value)
                                    }
                                >
                                    {types.map((type) => (
                                        <option key={type} value={type}>
                                            {type.charAt(0).toUpperCase() +
                                                type.slice(1)}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field
                                label="Unit"
                                htmlFor="attribute-unit"
                                optional
                                error={errors.unit}
                                hint="Shown next to numeric values, e.g. mg, ml or puffs."
                            >
                                <Input
                                    id="attribute-unit"
                                    value={form.data.unit}
                                    maxLength={20}
                                    placeholder="mg"
                                    onChange={(event) =>
                                        form.setData('unit', event.target.value)
                                    }
                                />
                            </Field>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field
                                label="Position"
                                htmlFor="attribute-position"
                                optional
                                error={errors.position}
                                hint="Order in the product editor and filter sidebar. Leave blank to append."
                            >
                                <Input
                                    id="attribute-position"
                                    type="number"
                                    inputMode="numeric"
                                    min="0"
                                    step="1"
                                    value={form.data.position}
                                    onChange={(event) =>
                                        form.setData(
                                            'position',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <div className="flex items-end pb-1">
                                <label className="flex items-start gap-2.5 rounded-xl border border-line bg-surface-subtle/40 px-3.5 py-3 text-sm text-ink-soft">
                                    <Checkbox
                                        className="mt-0.5"
                                        checked={form.data.is_filterable}
                                        onCheckedChange={(checked) =>
                                            form.setData(
                                                'is_filterable',
                                                checked === true,
                                            )
                                        }
                                    />
                                    <span>
                                        <span className="block font-medium text-ink">
                                            Use as a storefront filter
                                        </span>
                                        <span className="mt-0.5 block text-xs leading-relaxed text-muted">
                                            Adds this attribute to the shop
                                            sidebar when products have values
                                            for it.
                                        </span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <div className="flex flex-wrap items-center gap-2.5">
                    <Button type="submit" size="lg" disabled={form.processing}>
                        {form.processing
                            ? 'Saving…'
                            : attribute !== null
                              ? 'Save attribute'
                              : 'Create attribute'}
                    </Button>
                    <Button asChild variant="outline">
                        <Link href="/admin/attributes">Back to attributes</Link>
                    </Button>
                </div>
            </form>
        </AdminLayout>
    );
}
