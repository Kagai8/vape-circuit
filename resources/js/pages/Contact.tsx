import { SeoHead } from '@/components/seo-head';
import { Alert } from '@/components/ui/alert';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import StorefrontLayout from '@/layouts/storefront-layout';
import { formatPickupAddress } from '@/lib/pickup';
import type { SharedPageProps } from '@/types';
import type { SeoPayload } from '@/types/catalogue';
import type { PickupDetails } from '@/types/checkout';
import { Link, useForm, usePage } from '@inertiajs/react';
import {
    Clock3,
    Mail,
    MapPin,
    MessageCircle,
    Phone,
    Store,
} from 'lucide-react';
import type { FormEvent } from 'react';

interface ContactProps {
    pickup: PickupDetails;
    seo: SeoPayload;
}

export default function Contact({ pickup, seo }: ContactProps) {
    const { storefront, flash } = usePage<SharedPageProps>().props;
    const contact = storefront.contact;
    const pickupAddress = formatPickupAddress(pickup);
    const socialLinks = storefront.social ?? [];
    const form = useForm({
        name: '',
        email: '',
        phone: '',
        subject: '',
        message: '',
        website: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post('/contact', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('name', 'phone', 'subject', 'message');
            },
        });
    };

    const errorFor = (field: keyof typeof form.data): string | undefined =>
        form.errors[field];

    return (
        <StorefrontLayout>
            <SeoHead
                title={seo.title}
                description={seo.description}
                canonical={seo.canonical}
                image={seo.image}
                imageAlt={seo.image_alt}
                type={seo.type}
                noindex={seo.noindex}
                jsonLd={seo.json_ld}
            />

            <section className="vc-contact-page vc-surface" id="top">
                <div className="vc-wrap">
                    <header className="vc-contact-head">
                        <p className="vc-mono">Contact</p>
                        <h1>Talk to a real person.</h1>
                        <p className="vc-cart-head-sub">
                            Questions about a product, an order or store pickup?
                            Send a message and we’ll reply within one business
                            day.
                        </p>
                    </header>

                    <div className="vc-contact-layout">
                        <div className="vc-contact-form-card">
                            {flash?.success && (
                                <div className="mb-5 grid gap-2">
                                    <Alert
                                        variant="success"
                                        title="Message sent"
                                    >
                                        {flash.success}
                                    </Alert>
                                    <p className="text-xs leading-relaxed text-muted">
                                        Our reply can land in your Spam or Junk
                                        folder. If you don’t see it, check there
                                        and mark Vape Circuit as “Not spam”.
                                    </p>
                                </div>
                            )}
                            {flash?.error && (
                                <Alert
                                    variant="danger"
                                    title="Message not sent"
                                    className="mb-5"
                                >
                                    {flash.error}
                                </Alert>
                            )}

                            <form onSubmit={submit} noValidate>
                                <div className="vc-contact-grid">
                                    <Field
                                        label="Your name"
                                        htmlFor="name"
                                        required
                                        error={errorFor('name')}
                                    >
                                        <Input
                                            id="name"
                                            name="name"
                                            autoComplete="name"
                                            value={form.data.name}
                                            onChange={(event) =>
                                                form.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                errorFor('name')
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Email"
                                        htmlFor="email"
                                        required
                                        error={errorFor('email')}
                                        hint="We send our reply here."
                                    >
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            inputMode="email"
                                            autoComplete="email"
                                            value={form.data.email}
                                            onChange={(event) =>
                                                form.setData(
                                                    'email',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                errorFor('email')
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Mobile number"
                                        htmlFor="phone"
                                        optional
                                        error={errorFor('phone')}
                                    >
                                        <Input
                                            id="phone"
                                            name="phone"
                                            type="tel"
                                            inputMode="tel"
                                            autoComplete="tel"
                                            placeholder="0712 345 678"
                                            value={form.data.phone}
                                            onChange={(event) =>
                                                form.setData(
                                                    'phone',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                errorFor('phone')
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Subject"
                                        htmlFor="subject"
                                        required
                                        error={errorFor('subject')}
                                    >
                                        <Input
                                            id="subject"
                                            name="subject"
                                            maxLength={150}
                                            placeholder="e.g. Pickup question"
                                            value={form.data.subject}
                                            onChange={(event) =>
                                                form.setData(
                                                    'subject',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                errorFor('subject')
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Message"
                                        htmlFor="message"
                                        required
                                        error={errorFor('message')}
                                        hint="At least 10 characters."
                                        className="vc-contact-span-2"
                                    >
                                        <Textarea
                                            id="message"
                                            name="message"
                                            rows={6}
                                            maxLength={5000}
                                            value={form.data.message}
                                            onChange={(event) =>
                                                form.setData(
                                                    'message',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                errorFor('message')
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                    </Field>
                                </div>

                                <div className="vc-hp" aria-hidden="true">
                                    <label htmlFor="website">
                                        Website (leave this empty)
                                    </label>
                                    <input
                                        id="website"
                                        name="website"
                                        type="text"
                                        tabIndex={-1}
                                        autoComplete="off"
                                        value={form.data.website}
                                        onChange={(event) =>
                                            form.setData(
                                                'website',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>

                                <div className="vc-contact-actions">
                                    <button
                                        type="submit"
                                        className="vc-pill"
                                        disabled={form.processing}
                                    >
                                        {form.processing ? (
                                            <>
                                                <Spinner />
                                                Sending…
                                            </>
                                        ) : (
                                            'Send message'
                                        )}
                                    </button>
                                    <span className="vc-contact-hint">
                                        We use your details only to reply to
                                        this enquiry. Replies can land in Spam
                                        or Junk — if you don’t see ours, check
                                        there and mark us “Not spam”.
                                    </span>
                                </div>
                            </form>
                        </div>

                        <aside className="vc-contact-side">
                            <div className="vc-contact-card">
                                <h2>
                                    <Store
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                    Visit or collect
                                </h2>
                                <dl className="vc-contact-list">
                                    {pickup.name && (
                                        <div>
                                            <dt>Store</dt>
                                            <dd>{pickup.name}</dd>
                                        </div>
                                    )}
                                    {pickupAddress && (
                                        <div>
                                            <dt>
                                                <MapPin
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                                Pickup address
                                            </dt>
                                            <dd>{pickupAddress}</dd>
                                        </div>
                                    )}
                                    {contact.location && (
                                        <div>
                                            <dt>
                                                <MapPin
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                                Area
                                            </dt>
                                            <dd>{contact.location}</dd>
                                        </div>
                                    )}
                                    {contact.hours && (
                                        <div>
                                            <dt>
                                                <Clock3
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                                Hours
                                            </dt>
                                            <dd>{contact.hours}</dd>
                                        </div>
                                    )}
                                    {pickup.phone && (
                                        <div>
                                            <dt>
                                                <Phone
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                                Phone
                                            </dt>
                                            <dd>
                                                <a href={`tel:${pickup.phone}`}>
                                                    {pickup.phone}
                                                </a>
                                            </dd>
                                        </div>
                                    )}
                                    {contact.email && (
                                        <div>
                                            <dt>
                                                <Mail
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                                Email
                                            </dt>
                                            <dd>
                                                <a
                                                    href={`mailto:${contact.email}`}
                                                >
                                                    {contact.email}
                                                </a>
                                            </dd>
                                        </div>
                                    )}
                                    {contact.whatsapp && (
                                        <div>
                                            <dt>
                                                <MessageCircle
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                                WhatsApp
                                            </dt>
                                            <dd>
                                                <a
                                                    href={`https://wa.me/${contact.whatsapp.replace(/\D/g, '')}`}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    {contact.whatsapp}
                                                </a>
                                            </dd>
                                        </div>
                                    )}
                                </dl>

                                {socialLinks.length > 0 && (
                                    <div className="vc-contact-social">
                                        <span className="vc-mono">Follow</span>
                                        <div>
                                            {socialLinks.map((link) => (
                                                <a
                                                    key={link.network}
                                                    href={link.href}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    {link.label}
                                                </a>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                <p className="vc-contact-pickup-note">
                                    In a hurry? You can choose free store pickup
                                    at checkout.
                                </p>
                                <Link href="/shop" className="vc-arrow">
                                    Browse the shop →
                                </Link>
                            </div>
                        </aside>
                    </div>
                </div>
            </section>
        </StorefrontLayout>
    );
}
