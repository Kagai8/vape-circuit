import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Field, describedBy } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { resolveStatus } from '@/lib/status';
import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Mail } from 'lucide-react';
import type { FormEvent } from 'react';

interface ForgotPasswordProps {
    status?: string | null;
}

export default function ForgotPassword({ status = null }: ForgotPasswordProps) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    const statusMessage = resolveStatus(status);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/forgot-password');
    };

    return (
        <AuthLayout
            title="Forgot your password?"
            description="Enter your email address and we’ll send you a secure link to choose a new one."
            panelTitle={
                <>
                    Reset it.
                    <br />
                    <span className="text-electric-400">Back on track.</span>
                </>
            }
            panelCopy="Password reset links are single-use and expire after 60 minutes. Passkeys never need resetting."
        >
            <div className="grid gap-5">
                {statusMessage && (
                    <div className="grid gap-2">
                        <Alert variant="success">{statusMessage}</Alert>
                        <p className="text-xs leading-relaxed text-muted">
                            Can’t see the email? Check your{' '}
                            <strong className="font-semibold text-ink-soft">Spam</strong>{' '}
                            or <strong className="font-semibold text-ink-soft">Junk</strong>{' '}
                            folder and mark Vape Circuit as “Not spam”.
                        </p>
                    </div>
                )}

                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <Field
                        label="Email address"
                        htmlFor="email"
                        error={errors.email}
                        hint="Use the email you registered with."
                    >
                        <Input
                            id="email"
                            name="email"
                            type="email"
                            inputMode="email"
                            autoComplete="email"
                            autoFocus
                            required
                            placeholder="you@example.com"
                            value={data.email}
                            onChange={(event) =>
                                setData('email', event.target.value)
                            }
                            aria-invalid={Boolean(errors.email)}
                            aria-describedby={describedBy(
                                'email',
                                errors.email,
                                'Use the email you registered with.',
                            )}
                        />
                    </Field>

                    <Button
                        type="submit"
                        size="lg"
                        className="mt-1 w-full"
                        disabled={processing}
                    >
                        {processing ? (
                            <>
                                <Spinner />
                                Sending link…
                            </>
                        ) : (
                            <>
                                <Mail aria-hidden="true" />
                                Send reset link
                            </>
                        )}
                    </Button>
                </form>

                <p className="text-center text-xs leading-relaxed text-muted">
                    Reset emails can occasionally land in Spam or Junk. If it
                    doesn’t arrive within a few minutes, check there and mark it
                    “Not spam”.
                </p>

                <p className="text-center text-sm text-muted">
                    <Link
                        href="/login"
                        className="inline-flex items-center gap-1.5 rounded-md font-semibold text-electric-600 underline-offset-4 hover:underline"
                    >
                        <ArrowLeft aria-hidden="true" className="size-3.5" />
                        Back to sign in
                    </Link>
                </p>
            </div>
        </AuthLayout>
    );
}
