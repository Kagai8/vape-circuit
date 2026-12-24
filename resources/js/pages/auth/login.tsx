import { PasswordInput } from '@/components/auth/password-input';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, describedBy } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { resolveStatus } from '@/lib/status';
import { Link, router, useForm } from '@inertiajs/react';
import { UserCancelledError } from '@laravel/passkeys';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { ArrowRight, Fingerprint } from 'lucide-react';
import type { FormEvent } from 'react';

interface LoginProps {
    status?: string | null;
    canResetPassword?: boolean;
    canRegister?: boolean;
}

export default function Login({
    status = null,
    canResetPassword = true,
    canRegister = true,
}: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const {
        verify,
        isLoading: passkeyLoading,
        error: passkeyError,
        errorInstance,
        isSupported: passkeysSupported,
    } = usePasskeyVerify({
        autofill: true,
        remember: () => data.remember,
        onSuccess: (response) => {
            router.visit(response.redirect ?? '/account');
        },
    });

    const statusMessage = resolveStatus(status);
    const passkeyMessage =
        errorInstance &&
        !(errorInstance instanceof UserCancelledError) &&
        passkeysSupported
            ? passkeyError
            : null;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout
            title="Welcome back."
            description="Sign in with a passkey, or use your email and password."
            panelTitle={
                <>
                    Back on
                    <br />
                    <span className="text-electric-400">the circuit.</span>
                </>
            }
            panelCopy="Your account keeps order history, faster checkout and passkey sign-in in one place."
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
                    >
                        <Input
                            id="email"
                            name="email"
                            type="email"
                            inputMode="email"
                            autoComplete="email webauthn"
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
                            )}
                        />
                    </Field>

                    <Field
                        label="Password"
                        htmlFor="password"
                        error={errors.password}
                    >
                        <PasswordInput
                            id="password"
                            name="password"
                            autoComplete="current-password"
                            required
                            placeholder="Your password"
                            value={data.password}
                            onChange={(event) =>
                                setData('password', event.target.value)
                            }
                            aria-invalid={Boolean(errors.password)}
                            aria-describedby={describedBy(
                                'password',
                                errors.password,
                            )}
                        />
                    </Field>

                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <label className="inline-flex cursor-pointer items-center gap-2.5 text-sm text-ink-soft select-none">
                            <Checkbox
                                checked={data.remember}
                                onCheckedChange={(checked) =>
                                    setData('remember', checked === true)
                                }
                                aria-label="Keep me signed in"
                            />
                            Keep me signed in
                        </label>

                        {canResetPassword && (
                            <Link
                                href="/forgot-password"
                                className="rounded-md text-[13px] font-semibold text-electric-600 underline-offset-4 hover:underline"
                            >
                                Forgot password?
                            </Link>
                        )}
                    </div>

                    <Button
                        type="submit"
                        size="lg"
                        className="mt-1 w-full"
                        disabled={processing}
                    >
                        {processing ? (
                            <>
                                <Spinner />
                                Signing in…
                            </>
                        ) : (
                            <>
                                Sign in
                                <ArrowRight aria-hidden="true" />
                            </>
                        )}
                    </Button>
                </form>

                {passkeysSupported && (
                    <>
                        <div className="flex items-center gap-3">
                            <span
                                aria-hidden="true"
                                className="h-px flex-1 bg-line"
                            />
                            <span className="font-mono text-[10.5px] font-semibold tracking-[0.16em] text-muted uppercase">
                                or use a passkey
                            </span>
                            <span
                                aria-hidden="true"
                                className="h-px flex-1 bg-line"
                            />
                        </div>

                        <div className="grid gap-2.5">
                            <Button
                                type="button"
                                variant="outline"
                                size="lg"
                                className="w-full"
                                onClick={() => void verify()}
                                disabled={passkeyLoading}
                            >
                                {passkeyLoading ? (
                                    <Spinner />
                                ) : (
                                    <Fingerprint aria-hidden="true" />
                                )}
                                {passkeyLoading
                                    ? 'Waiting for your device…'
                                    : 'Sign in with a passkey'}
                            </Button>
                            <p className="text-center text-xs leading-relaxed text-muted">
                                Use Touch ID, Face ID, Windows Hello or a
                                security key.
                            </p>
                            {passkeyMessage && (
                                <Alert variant="danger">{passkeyMessage}</Alert>
                            )}
                        </div>
                    </>
                )}

                {canRegister && (
                    <p className="text-center text-sm text-muted">
                        New to Vape Circuit?{' '}
                        <Link
                            href="/register"
                            className="rounded-md font-semibold text-electric-600 underline-offset-4 hover:underline"
                        >
                            Create an account
                        </Link>
                    </p>
                )}
            </div>
        </AuthLayout>
    );
}
