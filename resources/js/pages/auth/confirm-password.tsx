import { PasswordInput } from '@/components/auth/password-input';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Field, describedBy } from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import type { SharedPageProps } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';

interface ConfirmPasswordProps {
    status?: string | null;
}

export default function ConfirmPassword({
    status = null,
}: ConfirmPasswordProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const { data, setData, post, processing, errors, reset } = useForm({
        password: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/user/confirm-password', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout
            title="Confirm your password."
            description="This quick checkpoint keeps your passkeys and security settings safe."
            panelTitle={
                <>
                    One quick
                    <br />
                    <span className="text-electric-400">checkpoint.</span>
                </>
            }
            panelCopy="Password confirmation lasts for a few hours on this device, so you won’t be asked every time."
        >
            <div className="grid gap-5">
                {status && <Alert variant="success">{status}</Alert>}

                {auth?.user && (
                    <p className="text-sm text-muted">
                        Signed in as{' '}
                        <span className="font-semibold break-all text-ink">
                            {auth.user.email}
                        </span>
                    </p>
                )}

                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <Field
                        label="Current password"
                        htmlFor="password"
                        error={errors.password}
                        hint="Enter your account password to continue."
                    >
                        <PasswordInput
                            id="password"
                            name="password"
                            autoComplete="current-password"
                            autoFocus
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
                                'Enter your account password to continue.',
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
                                Confirming…
                            </>
                        ) : (
                            <>
                                <ShieldCheck aria-hidden="true" />
                                Confirm password
                            </>
                        )}
                    </Button>
                </form>

                <p className="text-center text-xs leading-relaxed text-muted">
                    Using a passkey? You can also confirm with your passkey when
                    prompted.
                </p>
            </div>
        </AuthLayout>
    );
}
