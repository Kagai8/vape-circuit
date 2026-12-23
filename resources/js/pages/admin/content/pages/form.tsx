import { confirmAction } from '@/components/admin/confirm-dialog';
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
import { ArrowLeft, ExternalLink, Eye, Save, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';

interface AdminPageFormPayload {
    id: number;
    title: string;
    slug: string;
    summary: string | null;
    body: string;
    meta_title: string | null;
    meta_description: string | null;
    is_published: boolean;
    show_in_header: boolean;
    show_in_footer: boolean;
    published_at: string | null;
    url: string;
    is_live: boolean;
}

interface PageFormProps {
    page: AdminPageFormPayload | null;
}

const checkboxClass =
    'size-4 rounded border-line-strong text-electric-600 accent-electric-500';

export default function PageForm({ page }: PageFormProps) {
    const form = useForm({
        title: page?.title ?? '',
        slug: page?.slug ?? '',
        summary: page?.summary ?? '',
        body: page?.body ?? '',
        meta_title: page?.meta_title ?? '',
        meta_description: page?.meta_description ?? '',
        is_published: page?.is_published ?? false,
        show_in_header: page?.show_in_header ?? false,
        show_in_footer: page?.show_in_footer ?? false,
        published_at: page?.published_at ?? '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (page) {
            form.put(`/admin/content/pages/${page.id}`, {
                preserveScroll: true,
            });
        } else {
            form.post('/admin/content/pages', { preserveScroll: true });
        }
    };

    const destroy = async () => {
        if (!page) {
            return;
        }

        const confirmed = await confirmAction({
            title: 'Delete this page?',
            description: `Delete “${page.title}”? The public page will stop working and any saved redirects to it will be removed.`,
            confirmLabel: 'Delete page',
        });

        if (!confirmed) {
            return;
        }

        router.delete(`/admin/content/pages/${page.id}`);
    };

    return (
        <AdminLayout
            title={page ? `Edit page · ${page.title}` : 'New page'}
            description="Write in Markdown. Raw HTML and unsafe links are stripped automatically before the page is shown publicly."
            active="content"
        >
            <form onSubmit={submit} className="grid max-w-4xl gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button asChild variant="outline" size="sm">
                        <Link href="/admin/content/pages">
                            <ArrowLeft aria-hidden="true" />
                            All pages
                        </Link>
                    </Button>
                    {page && (
                        <div className="flex items-center gap-2">
                            <Badge variant={page.is_live ? 'success' : 'soft'}>
                                {page.is_live ? 'Live' : 'Not published'}
                            </Badge>
                            <Button asChild variant="outline" size="sm">
                                <a
                                    href={`/admin/content/pages/${page.id}/preview`}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Eye aria-hidden="true" />
                                    Preview
                                </a>
                            </Button>
                            {page.is_live && (
                                <Button asChild variant="outline" size="sm">
                                    <Link href={page.url} target="_blank">
                                        <ExternalLink aria-hidden="true" />
                                        View page
                                    </Link>
                                </Button>
                            )}
                        </div>
                    )}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Content</CardTitle>
                        <CardDescription>
                            The page title, URL slug, optional summary and
                            Markdown body.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field
                                label="Title"
                                htmlFor="title"
                                required
                                error={form.errors.title}
                            >
                                <Input
                                    id="title"
                                    value={form.data.title}
                                    onChange={(event) =>
                                        form.setData(
                                            'title',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={
                                        form.errors.title ? true : undefined
                                    }
                                />
                            </Field>
                            <Field
                                label="Slug"
                                htmlFor="slug"
                                error={form.errors.slug}
                                hint="Leave blank to generate from the title. Changing it later adds a 301 redirect from the old URL."
                            >
                                <Input
                                    id="slug"
                                    value={form.data.slug}
                                    onChange={(event) =>
                                        form.setData('slug', event.target.value)
                                    }
                                    placeholder="about-us"
                                    aria-invalid={
                                        form.errors.slug ? true : undefined
                                    }
                                />
                            </Field>
                        </div>
                        <Field
                            label="Summary"
                            htmlFor="summary"
                            optional
                            error={form.errors.summary}
                        >
                            <Textarea
                                id="summary"
                                rows={2}
                                value={form.data.summary}
                                onChange={(event) =>
                                    form.setData('summary', event.target.value)
                                }
                                aria-invalid={
                                    form.errors.summary ? true : undefined
                                }
                            />
                        </Field>
                        <Field
                            label="Body (Markdown)"
                            htmlFor="body"
                            required
                            error={form.errors.body}
                            hint="Supports headings, lists, bold, emphasis, links, quotes and code blocks. HTML input is stripped for safety."
                        >
                            <Textarea
                                id="body"
                                rows={16}
                                className="font-mono text-[13.5px] leading-relaxed"
                                value={form.data.body}
                                onChange={(event) =>
                                    form.setData('body', event.target.value)
                                }
                                aria-invalid={
                                    form.errors.body ? true : undefined
                                }
                            />
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>SEO</CardTitle>
                        <CardDescription>
                            Optional overrides for the page’s title tag and meta
                            description.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <Field
                            label="Meta title"
                            htmlFor="meta_title"
                            optional
                            error={form.errors.meta_title}
                            hint="Up to 70 characters. Defaults to the page title."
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
                            hint="Up to 320 characters; aim for about 155."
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
                        <CardTitle>Publishing</CardTitle>
                        <CardDescription>
                            Control when the page is live and whether it appears
                            in header or footer navigation.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4">
                        <label className="flex items-start gap-2.5 text-sm text-ink">
                            <input
                                type="checkbox"
                                className={checkboxClass}
                                checked={form.data.is_published}
                                onChange={(event) =>
                                    form.setData(
                                        'is_published',
                                        event.target.checked,
                                    )
                                }
                            />
                            <span>
                                <span className="font-medium">Published</span>
                                <span className="block text-[13px] text-muted">
                                    Visible on the storefront once the publish
                                    date has passed.
                                </span>
                            </span>
                        </label>
                        <Field
                            label="Publish date"
                            htmlFor="published_at"
                            optional
                            error={form.errors.published_at}
                            hint="Leave blank to publish immediately."
                        >
                            <Input
                                id="published_at"
                                type="datetime-local"
                                value={form.data.published_at}
                                onChange={(event) =>
                                    form.setData(
                                        'published_at',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    form.errors.published_at ? true : undefined
                                }
                            />
                        </Field>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label className="flex items-center gap-2.5 text-sm text-ink">
                                <input
                                    type="checkbox"
                                    className={checkboxClass}
                                    checked={form.data.show_in_header}
                                    onChange={(event) =>
                                        form.setData(
                                            'show_in_header',
                                            event.target.checked,
                                        )
                                    }
                                />
                                Show in header navigation
                            </label>
                            <label className="flex items-center gap-2.5 text-sm text-ink">
                                <input
                                    type="checkbox"
                                    className={checkboxClass}
                                    checked={form.data.show_in_footer}
                                    onChange={(event) =>
                                        form.setData(
                                            'show_in_footer',
                                            event.target.checked,
                                        )
                                    }
                                />
                                Show in footer navigation
                            </label>
                        </div>
                    </CardContent>
                </Card>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? (
                            <>
                                <Spinner />
                                Saving…
                            </>
                        ) : (
                            <>
                                <Save aria-hidden="true" />
                                {page ? 'Save changes' : 'Create page'}
                            </>
                        )}
                    </Button>
                    {page && (
                        <Button
                            type="button"
                            variant="danger"
                            onClick={destroy}
                        >
                            <Trash2 aria-hidden="true" />
                            Delete page
                        </Button>
                    )}
                </div>
            </form>
        </AdminLayout>
    );
}
