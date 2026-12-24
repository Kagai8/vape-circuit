import { PasswordInput } from '@/components/auth/password-input';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Field, describedBy } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { resolveStatus } from '@/lib/status';
import { Link, useForm } from '@inertiajs/react';
import { ArrowRight, UserPlus } from 'lucide-react';
import type { FormEvent } from 'react';

interface RegisterProps {
    status?: string | null;
}

export default function Register({ status = null }: RegisterProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const statusMessage = resolveStatus(status);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/register', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <AuthLayout
            title="Create your account."
            description="One account for passkey sign-in, faster checkout and order history."
            panelTitle={
                <>
                    Join the
                    <br />
                    <span className="text-electric-400">circuit.</span>
                </>
            }
            panelCopy="Create your account now and it will be ready when the Vape Circuit catalogue and checkout open."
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
                    <Field label="Full name" htmlFor="name" error={errors.name}>
                        <Input
                            id="name"
                            name="name"
                            autoComplete="name"
                            autoFocus
                            required
                            placeholder="Your full name"
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            aria-invalid={Boolean(errors.name)}
                            aria-describedby={describedBy('name', errors.name)}
                        />
                    </Field>

                    <Field
                        label="Email address"
                        htmlFor="email"
                        error={errors.email}
                    >
                        <Input
                            id="email"
                            name="email"
                            type="email"
                            inputMode="email"
                            autoComplete="email"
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
                            )}
                        />
                    </Field>

                    <Field
                        label="Password"
                        htmlFor="password"
                        error={errors.password}
                        hint="At least 8 characters, including letters and numbers."
                    >
                        <PasswordInput
                            id="password"
                            name="password"
                            autoComplete="new-password"
                            required
                            placeholder="Create a password"
                            value={data.password}
                            onChange={(event) =>
                                setData('password', event.target.value)
                            }
                            aria-invalid={Boolean(errors.password)}
                            aria-describedby={describedBy(
                                'password',
                                errors.password,
                                'At least 8 characters, including letters and numbers.',
                            )}
                        />
                    </Field>

                    <Field
                        label="Confirm password"
                        htmlFor="password_confirmation"
                        error={errors.password_confirmation}
                    >
                        <PasswordInput
                            id="password_confirmation"
                            name="password_confirmation"
                            autoComplete="new-password"
                            required
                            placeholder="Repeat your password"
                            value={data.password_confirmation}
                            onChange={(event) =>
                                setData(
                                    'password_confirmation',
                                    event.target.value,
                                )
                            }
                            aria-invalid={Boolean(errors.password_confirmation)}
                            aria-describedby={describedBy(
                                'password_confirmation',
                                errors.password_confirmation,
                            )}
                        />
                    </Field>

                    <p className="text-[13px] leading-relaxed text-muted">
                        By creating an account you confirm you are 18 or older.
                        We’ll email you a link to verify your address next.
                    </p>

                    <Button
                        type="submit"
                        size="lg"
                        className="mt-1 w-full"
                        disabled={processing}
                    >
                        {processing ? (
                            <>
                                <Spinner />
                                Creating your account…
                            </>
                        ) : (
                            <>
                                Create account
                                <UserPlus aria-hidden="true" />
                            </>
                        )}
                    </Button>
                </form>

                <p className="text-center text-sm text-muted">
                    Already have an account?{' '}
                    <Link
                        href="/login"
                        className="inline-flex items-center gap-1 rounded-md font-semibold text-electric-600 underline-offset-4 hover:underline"
                    >
                        Sign in
                        <ArrowRight aria-hidden="true" className="size-3.5" />
                    </Link>
                </p>
            </div>
        </AuthLayout>
    );
}
