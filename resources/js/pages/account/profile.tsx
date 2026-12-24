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
import AccountLayout from '@/layouts/account-layout';
import { useForm } from '@inertiajs/react';
import { Check, KeyRound, MailCheck, UserRound } from 'lucide-react';
import type { FormEvent } from 'react';

interface ProfilePageProps {
    profile: {
        name: string;
        email: string;
        email_verified: boolean;
    };
}

function firstError(errors: Partial<Record<string, string>>): string | null {
    return Object.values(errors).find(Boolean) ?? null;
}

export default function Profile({ profile }: ProfilePageProps) {
    const profileForm = useForm({
        name: profile.name,
        email: profile.email,
    });

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const emailChanged =
        profileForm.data.email.trim().toLowerCase() !==
        profile.email.toLowerCase();

    const submitProfile = (event: FormEvent) => {
        event.preventDefault();
        profileForm.patch('/account/profile', {
            preserveScroll: true,
        });
    };

    const submitPassword = (event: FormEvent) => {
        event.preventDefault();
        passwordForm.put('/account/password', {
            preserveScroll: true,
            onSuccess: () => passwordForm.reset(),
        });
    };

    const profileError = firstError(profileForm.errors);
    const passwordError = firstError(passwordForm.errors);

    return (
        <AccountLayout
            title="Profile & security"
            description="Update your personal details and the password you use to sign in."
            active="profile"
        >
            <div className="grid gap-5">
                <Card>
                    <CardHeader>
                        <div className="flex items-start gap-3">
                            <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                <UserRound
                                    aria-hidden="true"
                                    className="size-5"
                                />
                            </span>
                            <div>
                                <CardTitle>Profile details</CardTitle>
                                <CardDescription className="mt-1.5">
                                    Your name appears on orders and emails.
                                    Changing your email sends a fresh
                                    verification link.
                                </CardDescription>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={submitProfile}
                            className="grid gap-4"
                            noValidate
                        >
                            <Field
                                label="Full name"
                                htmlFor="profile-name"
                                error={profileForm.errors.name}
                                required
                            >
                                <Input
                                    id="profile-name"
                                    name="name"
                                    value={profileForm.data.name}
                                    onChange={(event) =>
                                        profileForm.setData(
                                            'name',
                                            event.target.value,
                                        )
                                    }
                                    autoComplete="name"
                                    maxLength={120}
                                    aria-invalid={
                                        Boolean(profileForm.errors.name) ||
                                        undefined
                                    }
                                    required
                                />
                            </Field>
                            <Field
                                label="Email address"
                                htmlFor="profile-email"
                                error={profileForm.errors.email}
                                hint={
                                    emailChanged
                                        ? 'You will need to confirm this new address before continuing. Check the new inbox’s Spam or Junk folder for the confirmation email.'
                                        : 'Used for sign-in, order updates and receipts. If an email seems missing, check Spam or Junk and mark Vape Circuit as “Not spam”.'
                                }
                                required
                            >
                                <Input
                                    id="profile-email"
                                    name="email"
                                    type="email"
                                    value={profileForm.data.email}
                                    onChange={(event) =>
                                        profileForm.setData(
                                            'email',
                                            event.target.value,
                                        )
                                    }
                                    autoComplete="email"
                                    maxLength={190}
                                    aria-invalid={
                                        Boolean(profileForm.errors.email) ||
                                        undefined
                                    }
                                    required
                                />
                            </Field>

                            <div className="flex flex-wrap items-center gap-2 text-[13px] text-muted">
                                <Badge
                                    variant={
                                        profile.email_verified
                                            ? 'success'
                                            : 'warning'
                                    }
                                >
                                    {profile.email_verified ? (
                                        <Check
                                            aria-hidden="true"
                                            className="size-3"
                                            strokeWidth={3}
                                        />
                                    ) : (
                                        <MailCheck
                                            aria-hidden="true"
                                            className="size-3"
                                        />
                                    )}
                                    {profile.email_verified
                                        ? 'Email verified'
                                        : 'Verification pending'}
                                </Badge>
                                {emailChanged && (
                                    <span className="text-warning-700">
                                        Saving will sign you out of verified
                                        sections until you confirm the new
                                        address.
                                    </span>
                                )}
                            </div>

                            {profileError && (
                                <Alert variant="danger">{profileError}</Alert>
                            )}

                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={
                                        profileForm.processing ||
                                        !profileForm.isDirty
                                    }
                                >
                                    {profileForm.processing
                                        ? 'Saving…'
                                        : 'Save profile'}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <div className="flex items-start gap-3">
                            <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                <KeyRound
                                    aria-hidden="true"
                                    className="size-5"
                                />
                            </span>
                            <div>
                                <CardTitle>Change password</CardTitle>
                                <CardDescription className="mt-1.5">
                                    Use at least 8 characters with letters and
                                    numbers. Passkeys on your account continue
                                    to work.
                                </CardDescription>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={submitPassword}
                            className="grid gap-4"
                            noValidate
                        >
                            <Field
                                label="Current password"
                                htmlFor="current-password"
                                error={passwordForm.errors.current_password}
                                required
                            >
                                <Input
                                    id="current-password"
                                    name="current_password"
                                    type="password"
                                    value={passwordForm.data.current_password}
                                    onChange={(event) =>
                                        passwordForm.setData(
                                            'current_password',
                                            event.target.value,
                                        )
                                    }
                                    autoComplete="current-password"
                                    aria-invalid={
                                        Boolean(
                                            passwordForm.errors
                                                .current_password,
                                        ) || undefined
                                    }
                                    required
                                />
                            </Field>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="New password"
                                    htmlFor="new-password"
                                    error={passwordForm.errors.password}
                                    required
                                >
                                    <Input
                                        id="new-password"
                                        name="password"
                                        type="password"
                                        value={passwordForm.data.password}
                                        onChange={(event) =>
                                            passwordForm.setData(
                                                'password',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="new-password"
                                        aria-invalid={
                                            Boolean(
                                                passwordForm.errors.password,
                                            ) || undefined
                                        }
                                        required
                                    />
                                </Field>
                                <Field
                                    label="Confirm new password"
                                    htmlFor="confirm-password"
                                    required
                                >
                                    <Input
                                        id="confirm-password"
                                        name="password_confirmation"
                                        type="password"
                                        value={
                                            passwordForm.data
                                                .password_confirmation
                                        }
                                        onChange={(event) =>
                                            passwordForm.setData(
                                                'password_confirmation',
                                                event.target.value,
                                            )
                                        }
                                        autoComplete="new-password"
                                        required
                                    />
                                </Field>
                            </div>

                            {passwordError && (
                                <Alert variant="danger">{passwordError}</Alert>
                            )}

                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    variant="secondary"
                                    disabled={
                                        passwordForm.processing ||
                                        !passwordForm.isDirty
                                    }
                                >
                                    {passwordForm.processing
                                        ? 'Updating…'
                                        : 'Update password'}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AccountLayout>
    );
}
