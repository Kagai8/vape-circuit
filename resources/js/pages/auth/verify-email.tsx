import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { resolveStatus } from '@/lib/status';
import { router, useForm } from '@inertiajs/react';
import { ExternalLink, LogOut, Mail } from 'lucide-react';
import type { FormEvent } from 'react';

interface VerifyEmailProps {
    status?: string | null;
    email?: string | null;
    devMailboxUrl?: string | null;
}

export default function VerifyEmail({
    status = null,
    email = null,
    devMailboxUrl = null,
}: VerifyEmailProps) {
    const { post, processing } = useForm({});
    const statusMessage = resolveStatus(status);

    const resend = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post('/email/verification-notification', { preserveScroll: true });
    };

    return (
        <AuthLayout
            title="Check your inbox."
            description="One quick step to activate your Vape Circuit account."
            panelTitle={
                <>
                    Almost
                    <br />
                    <span className="text-electric-400">on the circuit.</span>
                </>
            }
            panelCopy="Verifying your email keeps your account secure and makes sure you receive order updates."
            highlights={[
                'Click the link in your verification email to activate your account',
                'Add a passkey once you’re verified for passwordless sign-in',
                'Unverified links expire automatically for your security',
            ]}
        >
            <div className="grid gap-5">
                {statusMessage && (
                    <Alert variant="success">{statusMessage}</Alert>
                )}

                <Alert variant="info" title="Verify your email address">
                    {email ? (
                        <>
                            We sent a verification link to{' '}
                            <span className="font-semibold break-all text-ink">
                                {email}
                            </span>
                            . Open the email and click the link to continue.
                        </>
                    ) : (
                        'We sent a verification link to your email address. Open the email and click the link to continue.'
                    )}
                </Alert>

                <form onSubmit={resend} className="grid gap-3">
                    <Button
                        type="submit"
                        size="lg"
                        className="w-full"
                        disabled={processing}
                    >
                        {processing ? (
                            <>
                                <Spinner />
                                Sending a new link…
                            </>
                        ) : (
                            <>
                                <Mail aria-hidden="true" />
                                Resend verification email
                            </>
                        )}
                    </Button>
                    <p className="text-center text-xs leading-relaxed text-muted">
                        Didn’t get it? Check spam, or wait a minute before
                        requesting another link.
                    </p>
                </form>

                {devMailboxUrl && (
                    <div className="flex flex-col gap-2 rounded-xl border border-dashed border-line-strong bg-surface-subtle px-4 py-3.5 text-[13px] text-muted sm:flex-row sm:items-center sm:justify-between">
                        <span>
                            Local development: emails are captured by Mailpit.
                        </span>
                        <a
                            href={devMailboxUrl}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex shrink-0 items-center gap-1.5 font-semibold text-electric-600 underline-offset-4 hover:underline"
                        >
                            Open Mailpit
                            <ExternalLink
                                aria-hidden="true"
                                className="size-3.5"
                            />
                        </a>
                    </div>
                )}

                <div className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm text-muted">
                    <button
                        type="button"
                        onClick={() => router.post('/logout')}
                        className="inline-flex items-center gap-1.5 rounded-md font-semibold text-ink-soft transition-colors hover:text-ink"
                    >
                        <LogOut aria-hidden="true" className="size-3.5" />
                        Sign out
                    </button>
                    <span className="text-xs">
                        Wrong email? Sign out and register again.
                    </span>
                </div>
            </div>
        </AuthLayout>
    );
}
