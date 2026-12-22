import { PasswordInput } from '@/components/auth/password-input';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Field, describedBy } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, KeyRound } from 'lucide-react';
import type { FormEvent } from 'react';

interface ResetPasswordProps {
    token: string;
    email: string;
    status?: string | null;
}

export default function ResetPassword({
    token,
    email,
    status = null,
}: ResetPasswordProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/reset-password', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <AuthLayout
            title="Choose a new password."
            description="Set a fresh password for your Vape Circuit account."
            panelTitle={
                <>
                    Fresh start.
                    <br />
                    <span className="text-electric-400">Same circuit.</span>
                </>
            }
            panelCopy="Once your password is reset you’ll be taken back to sign in. Your passkeys keep working as before."
        >
            <div className="grid gap-5">
                {status && <Alert variant="info">{status}</Alert>}

                {errors.token && (
                    <Alert variant="danger" title="Reset link problem">
                        {errors.token}
                    </Alert>
                )}

                <form onSubmit={submit} className="grid gap-4" noValidate>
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
                        label="New password"
                        htmlFor="password"
                        error={errors.password}
                        hint="At least 8 characters, including letters and numbers."
                    >
                        <PasswordInput
                            id="password"
                            name="password"
                            autoComplete="new-password"
                            autoFocus
                            required
                            placeholder="New password"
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
                        label="Confirm new password"
                        htmlFor="password_confirmation"
                        error={errors.password_confirmation}
                    >
                        <PasswordInput
                            id="password_confirmation"
                            name="password_confirmation"
                            autoComplete="new-password"
                            required
                            placeholder="Repeat your new password"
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

                    <Button
                        type="submit"
                        size="lg"
                        className="mt-1 w-full"
                        disabled={processing}
                    >
                        {processing ? (
                            <>
                                <Spinner />
                                Updating password…
                            </>
                        ) : (
                            <>
                                <KeyRound aria-hidden="true" />
                                Reset password
                            </>
                        )}
                    </Button>
                </form>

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
