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
import { useForm } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Megaphone,
    Plus,
    Save,
    Share2,
    Trash2,
} from 'lucide-react';
import type { FormEvent } from 'react';

interface NavLinkRow {
    label: string;
    href: string;
    visible: boolean;
}

interface NavigationProps {
    header: NavLinkRow[];
    footer: NavLinkRow[];
    announcement: {
        active: boolean;
        text: string;
        href: string | null;
    };
    social: Record<string, string | null>;
    socialNetworks: Record<string, string>;
}

function LinkRows({
    location,
    rows,
    errors,
    onChange,
}: {
    location: 'header' | 'footer';
    rows: NavLinkRow[];
    errors: Record<string, string | undefined>;
    onChange: (rows: NavLinkRow[]) => void;
}) {
    const title = location === 'header' ? 'Header links' : 'Footer links';

    const update = (index: number, patch: Partial<NavLinkRow>) => {
        onChange(
            rows.map((row, rowIndex) =>
                rowIndex === index ? { ...row, ...patch } : row,
            ),
        );
    };

    const move = (index: number, direction: -1 | 1) => {
        const target = index + direction;

        if (target < 0 || target >= rows.length) {
            return;
        }

        const next = [...rows];
        [next[index], next[target]] = [next[target], next[index]];
        onChange(next);
    };

    return (
        <div className="grid grid-cols-1 gap-3">
            <div className="flex items-center justify-between gap-3">
                <div>
                    <h3 className="text-sm font-semibold text-ink">{title}</h3>
                    <p className="text-[13px] text-muted">
                        Reorder with the arrows; untick to hide without
                        deleting.
                    </p>
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() =>
                        onChange([
                            ...rows,
                            { label: '', href: '', visible: true },
                        ])
                    }
                >
                    <Plus aria-hidden="true" />
                    Add link
                </Button>
            </div>

            {rows.length === 0 && (
                <p className="rounded-xl border border-dashed border-line-strong px-4 py-5 text-center text-[13px] text-muted">
                    No {location} links yet. Add one, or show a published page
                    in this location from the Pages screen.
                </p>
            )}

            <div className="grid grid-cols-1 gap-2.5">
                {rows.map((row, index) => {
                    const labelError = errors[`${location}.${index}.label`];
                    const hrefError = errors[`${location}.${index}.href`];

                    return (
                        <div
                            key={index}
                            className="grid grid-cols-1 gap-2 rounded-xl border border-line bg-surface-subtle/40 p-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto] sm:items-start"
                        >
                            <Field
                                label="Label"
                                htmlFor={`${location}-${index}-label`}
                                error={labelError}
                            >
                                <Input
                                    id={`${location}-${index}-label`}
                                    value={row.label}
                                    placeholder="Shop"
                                    onChange={(event) =>
                                        update(index, {
                                            label: event.target.value,
                                        })
                                    }
                                    aria-invalid={labelError ? true : undefined}
                                />
                            </Field>
                            <Field
                                label="Link"
                                htmlFor={`${location}-${index}-href`}
                                error={hrefError}
                                hint="Use a path like /shop or /pages/about, an anchor like /#about, or a full https:// link."
                            >
                                <Input
                                    id={`${location}-${index}-href`}
                                    value={row.href}
                                    placeholder="/shop"
                                    onChange={(event) =>
                                        update(index, {
                                            href: event.target.value,
                                        })
                                    }
                                    aria-invalid={hrefError ? true : undefined}
                                />
                            </Field>
                            <div className="flex flex-wrap items-center gap-1.5 pt-0 sm:pt-7">
                                <Button
                                    type="button"
                                    size="icon-sm"
                                    variant="outline"
                                    aria-label={`Move ${row.label || 'link'} up`}
                                    disabled={index === 0}
                                    onClick={() => move(index, -1)}
                                >
                                    <ArrowUp aria-hidden="true" />
                                </Button>
                                <Button
                                    type="button"
                                    size="icon-sm"
                                    variant="outline"
                                    aria-label={`Move ${row.label || 'link'} down`}
                                    disabled={index === rows.length - 1}
                                    onClick={() => move(index, 1)}
                                >
                                    <ArrowDown aria-hidden="true" />
                                </Button>
                                <Button
                                    type="button"
                                    size="icon-sm"
                                    variant="outline"
                                    aria-label={`Delete ${row.label || 'link'}`}
                                    onClick={() =>
                                        onChange(
                                            rows.filter(
                                                (_, rowIndex) =>
                                                    rowIndex !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 aria-hidden="true" />
                                </Button>
                            </div>
                            <label className="flex items-center gap-2 text-[13px] font-medium text-ink sm:col-span-3">
                                <input
                                    type="checkbox"
                                    className="size-4 accent-electric-500"
                                    checked={row.visible}
                                    onChange={(event) =>
                                        update(index, {
                                            visible: event.target.checked,
                                        })
                                    }
                                />
                                Visible in {location}
                            </label>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

export default function Navigation({
    header,
    footer,
    announcement,
    social,
    socialNetworks,
}: NavigationProps) {
    const form = useForm({
        header: header.map((link) => ({ ...link })),
        footer: footer.map((link) => ({ ...link })),
        announcement: {
            active: announcement.active,
            text: announcement.text,
            href: announcement.href ?? '',
        },
        social: Object.fromEntries(
            Object.keys(socialNetworks).map((network) => [
                network,
                social[network] ?? '',
            ]),
        ) as Record<string, string>,
    });

    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.put('/admin/content/navigation', { preserveScroll: true });
    };

    return (
        <AdminLayout
            title="Navigation & site settings"
            description="Header and footer links, the announcement bar and social profiles. Changes appear on the storefront right away."
            active="content"
        >
            <form onSubmit={submit} className="grid max-w-4xl gap-5">
                <Card>
                    <CardHeader>
                        <CardTitle>Navigation links</CardTitle>
                        <CardDescription>
                            Published pages set to show in the header or footer
                            are added automatically after these links.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-6">
                        <LinkRows
                            location="header"
                            rows={form.data.header}
                            errors={errors}
                            onChange={(rows) => form.setData('header', rows)}
                        />
                        <div className="h-px bg-line" />
                        <LinkRows
                            location="footer"
                            rows={form.data.footer}
                            errors={errors}
                            onChange={(rows) => form.setData('footer', rows)}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="inline-flex items-center gap-2">
                            <Megaphone
                                aria-hidden="true"
                                className="size-4.5"
                            />
                            Announcement bar
                        </CardTitle>
                        <CardDescription>
                            A short message shown at the very top of the
                            storefront.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <label className="flex items-center gap-2.5 text-sm font-medium text-ink">
                            <input
                                type="checkbox"
                                className="size-4 accent-electric-500"
                                checked={form.data.announcement.active}
                                onChange={(event) =>
                                    form.setData('announcement', {
                                        ...form.data.announcement,
                                        active: event.target.checked,
                                    })
                                }
                            />
                            Show announcement bar
                        </label>
                        <Field
                            label="Message"
                            htmlFor="announcement_text"
                            error={errors['announcement.text']}
                            hint="Up to 280 characters."
                        >
                            <Input
                                id="announcement_text"
                                maxLength={280}
                                value={form.data.announcement.text}
                                onChange={(event) =>
                                    form.setData('announcement', {
                                        ...form.data.announcement,
                                        text: event.target.value,
                                    })
                                }
                                aria-invalid={
                                    errors['announcement.text']
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Link"
                            htmlFor="announcement_href"
                            optional
                            error={errors['announcement.href']}
                        >
                            <Input
                                id="announcement_href"
                                value={form.data.announcement.href}
                                placeholder="/shop or /pages/delivery"
                                onChange={(event) =>
                                    form.setData('announcement', {
                                        ...form.data.announcement,
                                        href: event.target.value,
                                    })
                                }
                                aria-invalid={
                                    errors['announcement.href']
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
                            <Share2 aria-hidden="true" className="size-4.5" />
                            Social profiles
                        </CardTitle>
                        <CardDescription>
                            Leave a field blank to hide that network from the
                            footer and contact page. Use full https:// links.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {Object.entries(socialNetworks).map(
                            ([network, label]) => (
                                <Field
                                    key={network}
                                    label={label}
                                    htmlFor={`social-${network}`}
                                    error={errors[`social.${network}`]}
                                >
                                    <Input
                                        id={`social-${network}`}
                                        type="url"
                                        inputMode="url"
                                        placeholder={`https://${network === 'x' ? 'x' : network}.com/vapecircuit`}
                                        value={form.data.social[network] ?? ''}
                                        onChange={(event) =>
                                            form.setData('social', {
                                                ...form.data.social,
                                                [network]: event.target.value,
                                            })
                                        }
                                        aria-invalid={
                                            errors[`social.${network}`]
                                                ? true
                                                : undefined
                                        }
                                    />
                                </Field>
                            ),
                        )}
                    </CardContent>
                </Card>

                <div>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? (
                            <>
                                <Spinner />
                                Saving…
                            </>
                        ) : (
                            <>
                                <Save aria-hidden="true" />
                                Save navigation
                            </>
                        )}
                    </Button>
                </div>
            </form>
        </AdminLayout>
    );
}
