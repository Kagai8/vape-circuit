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
import { useForm } from '@inertiajs/react';
import { BarChart3, Globe2, Save, SearchCheck } from 'lucide-react';
import type { FormEvent } from 'react';

interface SeoProps {
    seo: {
        title: string;
        description: string;
        ga4_id: string;
        gsc_verification: string;
    };
}

export default function Seo({ seo }: SeoProps) {
    const form = useForm({
        meta_title: seo.title ?? '',
        meta_description: seo.description ?? '',
        ga4_id: seo.ga4_id ?? '',
        gsc_verification: seo.gsc_verification ?? '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.put('/admin/content/seo', { preserveScroll: true });
    };

    return (
        <AdminLayout
            title="SEO & analytics"
            description="Homepage search metadata, Google Analytics 4 and Search Console verification. Tags only render publicly once a valid value is saved."
            active="content"
        >
            <form onSubmit={submit} className="grid max-w-3xl gap-5">
                <Card>
                    <CardHeader>
                        <CardTitle className="inline-flex items-center gap-2">
                            <Globe2 aria-hidden="true" className="size-4.5" />
                            Homepage metadata
                        </CardTitle>
                        <CardDescription>
                            Used for the homepage title tag, meta description
                            and social sharing previews.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <Field
                            label="Meta title"
                            htmlFor="meta_title"
                            required
                            error={form.errors.meta_title}
                            hint={`${form.data.meta_title.length}/70 characters`}
                        >
                            <Input
                                id="meta_title"
                                maxLength={70}
                                value={form.data.meta_title}
                                onChange={(event) =>
                                    form.setData(
                                        'meta_title',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.meta_title ? true : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Meta description"
                            htmlFor="meta_description"
                            optional
                            error={form.errors.meta_description}
                            hint={`${form.data.meta_description.length}/320 characters; aim for about 155.`}
                        >
                            <Textarea
                                id="meta_description"
                                rows={3}
                                maxLength={320}
                                value={form.data.meta_description}
                                onChange={(event) =>
                                    form.setData(
                                        'meta_description',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.meta_description
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="inline-flex items-center gap-2">
                                <BarChart3
                                    aria-hidden="true"
                                    className="size-4.5"
                                />
                                Google Analytics 4
                            </CardTitle>
                            <Badge
                                variant={
                                    form.data.ga4_id.trim() !== ''
                                        ? 'success'
                                        : 'soft'
                                }
                            >
                                {form.data.ga4_id.trim() !== ''
                                    ? 'Configured'
                                    : 'Not configured'}
                            </Badge>
                        </div>
                        <CardDescription>
                            When a valid Measurement ID is saved, the Google tag
                            loads on the storefront and tracks page views plus
                            ecommerce events. No personal data is sent — only
                            order numbers and item details.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <Field
                            label="GA4 Measurement ID"
                            htmlFor="ga4_id"
                            optional
                            error={form.errors.ga4_id}
                            hint="Format: G-ABC123XYZ4. Clear the field to disable the tag completely."
                        >
                            <Input
                                id="ga4_id"
                                placeholder="G-ABC123XYZ4"
                                value={form.data.ga4_id}
                                onChange={(event) =>
                                    form.setData(
                                        'ga4_id',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                                aria-invalid={
                                    form.errors.ga4_id ? true : undefined
                                }
                            />
                        </Field>
                        <Alert variant="info">
                            Page views fire on first load and on every Inertia
                            navigation. Purchase fires once per confirmed order
                            and is remembered in the customer’s browser to
                            prevent duplicates.
                        </Alert>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="inline-flex items-center gap-2">
                                <SearchCheck
                                    aria-hidden="true"
                                    className="size-4.5"
                                />
                                Search Console verification
                            </CardTitle>
                            <Badge
                                variant={
                                    form.data.gsc_verification.trim() !== ''
                                        ? 'success'
                                        : 'soft'
                                }
                            >
                                {form.data.gsc_verification.trim() !== ''
                                    ? 'Configured'
                                    : 'Not configured'}
                            </Badge>
                        </div>
                        <CardDescription>
                            Adds the Google site verification meta tag to the
                            storefront. Paste only the content value from the
                            HTML tag method.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Field
                            label="Verification content"
                            htmlFor="gsc_verification"
                            optional
                            error={form.errors.gsc_verification}
                            hint="Example: AbCdEf123456_ghiJKL789. Leave blank to remove the meta tag."
                        >
                            <Input
                                id="gsc_verification"
                                value={form.data.gsc_verification}
                                onChange={(event) =>
                                    form.setData(
                                        'gsc_verification',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.gsc_verification
                                        ? true
                                        : undefined
                                }
                            />
                        </Field>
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
                                Save SEO settings
                            </>
                        )}
                    </Button>
                </div>
            </form>
        </AdminLayout>
    );
}
