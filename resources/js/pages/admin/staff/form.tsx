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
import AdminLayout from '@/layouts/admin-layout';
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

interface StaffMemberPayload {
    id: number;
    name: string;
    email: string;
    role: string;
    role_label: string;
    is_self: boolean;
    is_last_admin: boolean;
    role_locked: boolean;
    created_at_label: string | null;
}

interface RoleOption {
    value: string;
    label: string;
    description: string;
}

interface StaffFormProps {
    member: StaffMemberPayload | null;
    roles: RoleOption[];
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-surface-subtle disabled:opacity-70';

export default function StaffForm({ member, roles }: StaffFormProps) {
    const [clientError, setClientError] = useState<string | null>(null);
    const editing = member !== null;

    const form = useForm<{
        name: string;
        email: string;
        role: string;
        password: string;
        password_confirmation: string;
    }>({
        name: member?.name ?? '',
        email: member?.email ?? '',
        role: member?.role ?? 'staff',
        password: '',
        password_confirmation: '',
    });

    const errors = form.errors as Record<string, string | undefined>;
    const errorSummary = Array.from(
        new Set(
            Object.values(errors).filter((message): message is string =>
                Boolean(message),
            ),
        ),
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setClientError(null);

        if (form.data.name.trim() === '') {
            setClientError('Enter the team member’s name before saving.');

            return;
        }

        if (form.data.email.trim() === '') {
            setClientError('Enter an email address for this team member.');

            return;
        }

        if (!editing && form.data.password === '') {
            setClientError('Set an initial password for this account.');

            return;
        }

        if (
            form.data.password !== '' &&
            form.data.password !== form.data.password_confirmation
        ) {
            setClientError('The password confirmation does not match.');

            return;
        }

        if (editing && member !== null) {
            form.put(`/admin/staff/${member.id}`, {
                preserveScroll: true,
                onSuccess: () =>
                    form.reset('password', 'password_confirmation'),
            });

            return;
        }

        form.post('/admin/staff', {
            preserveScroll: true,
        });
    };

    const roleLocked = member?.role_locked ?? false;

    return (
        <AdminLayout
            title={
                editing
                    ? `Edit ${member?.name ?? 'team member'}`
                    : 'New team member'
            }
            description={
                editing
                    ? 'Update account details, role or password for this team member.'
                    : 'Create an admin or staff account. They can sign in right away with this email and password.'
            }
            active="staff"
        >
            <form onSubmit={submit} className="grid grid-cols-1 gap-5">
                {(clientError !== null || errorSummary.length > 0) && (
                    <Alert
                        variant="danger"
                        title="Please fix the following before saving"
                    >
                        {clientError !== null ? (
                            clientError
                        ) : (
                            <ul className="mt-1 list-disc space-y-1 pl-5">
                                {errorSummary.map((message) => (
                                    <li key={message}>{message}</li>
                                ))}
                            </ul>
                        )}
                    </Alert>
                )}

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_340px] xl:items-start">
                    <div className="grid grid-cols-1 gap-5">
                        <Card>
                            <CardHeader>
                                <CardTitle>Account details</CardTitle>
                                <CardDescription>
                                    The name and sign-in email for this team
                                    member. Accounts created here are verified
                                    and can sign in immediately.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-4">
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <Field
                                        label="Full name"
                                        htmlFor="staff-name"
                                        required
                                        error={errors.name}
                                    >
                                        <Input
                                            id="staff-name"
                                            value={form.data.name}
                                            maxLength={120}
                                            autoComplete="off"
                                            placeholder="e.g. Faith Wambui"
                                            onChange={(event) =>
                                                form.setData(
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Email address"
                                        htmlFor="staff-email"
                                        required
                                        error={errors.email}
                                    >
                                        <Input
                                            id="staff-email"
                                            type="email"
                                            value={form.data.email}
                                            maxLength={190}
                                            autoComplete="off"
                                            placeholder="name@vapecircuit.co.ke"
                                            onChange={(event) =>
                                                form.setData(
                                                    'email',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>

                                <div className="grid grid-cols-1 gap-4 rounded-xl border border-line bg-surface-subtle/50 p-4">
                                    <div>
                                        <p className="text-sm font-semibold text-ink">
                                            {editing
                                                ? 'Reset password'
                                                : 'Initial password'}
                                        </p>
                                        <p className="mt-0.5 text-xs leading-relaxed text-muted">
                                            {editing
                                                ? 'Leave both fields blank to keep the current password. Share a new password securely if you reset it.'
                                                : 'At least 8 characters, including letters and numbers. Share it securely — they can change it from their account.'}
                                        </p>
                                    </div>
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <Field
                                            label={
                                                editing
                                                    ? 'New password'
                                                    : 'Password'
                                            }
                                            htmlFor="staff-password"
                                            required={!editing}
                                            optional={editing}
                                            error={errors.password}
                                        >
                                            <Input
                                                id="staff-password"
                                                type="password"
                                                value={form.data.password}
                                                autoComplete="new-password"
                                                maxLength={255}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'password',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Confirm password"
                                            htmlFor="staff-password-confirmation"
                                            required={!editing}
                                            optional={editing}
                                            error={errors.password_confirmation}
                                        >
                                            <Input
                                                id="staff-password-confirmation"
                                                type="password"
                                                value={
                                                    form.data
                                                        .password_confirmation
                                                }
                                                autoComplete="new-password"
                                                maxLength={255}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'password_confirmation',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Role</CardTitle>
                                <CardDescription>
                                    Choose what this person can access in the
                                    admin workspace.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid grid-cols-1 gap-3">
                                <Field
                                    label="Role"
                                    htmlFor="staff-role"
                                    required
                                    error={errors.role}
                                    hint={
                                        roleLocked
                                            ? member?.is_self
                                                ? 'You cannot change your own role. Ask another administrator if this needs to change.'
                                                : 'This is the only administrator account, so its role is locked to keep the workspace accessible.'
                                            : undefined
                                    }
                                >
                                    <select
                                        id="staff-role"
                                        className={selectClass}
                                        disabled={roleLocked}
                                        value={form.data.role}
                                        onChange={(event) =>
                                            form.setData(
                                                'role',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        {roles.map((role) => (
                                            <option
                                                key={role.value}
                                                value={role.value}
                                            >
                                                {role.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>

                                <ul className="grid grid-cols-1 gap-2">
                                    {roles.map((role) => (
                                        <li
                                            key={role.value}
                                            className={[
                                                'rounded-xl border px-3.5 py-3 text-[12.5px] leading-relaxed',
                                                form.data.role === role.value
                                                    ? 'border-electric-200 bg-electric-50/70 text-navy-800'
                                                    : 'border-line bg-surface-subtle/50 text-muted',
                                            ].join(' ')}
                                        >
                                            <span className="font-semibold text-ink">
                                                {role.label}
                                            </span>
                                            {' — '}
                                            {role.description}
                                        </li>
                                    ))}
                                </ul>

                                {editing && member !== null && (
                                    <div className="flex flex-wrap items-center gap-2 text-xs text-muted">
                                        <Badge variant="soft">
                                            Current role: {member.role_label}
                                        </Badge>
                                        {member.created_at_label && (
                                            <span>
                                                Account created{' '}
                                                {member.created_at_label}
                                            </span>
                                        )}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="grid grid-cols-1 gap-5">
                        <Card>
                            <CardContent className="grid grid-cols-1 gap-3 pt-5 sm:pt-6">
                                <Button
                                    type="submit"
                                    size="lg"
                                    disabled={form.processing}
                                >
                                    {form.processing
                                        ? 'Saving…'
                                        : editing
                                          ? 'Save team member'
                                          : 'Create account'}
                                </Button>
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="w-full"
                                >
                                    <Link href="/admin/staff">
                                        Back to staff
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>

                        <Alert variant="info">
                            Team accounts skip email verification so they can
                            sign in as soon as you create them. Ask them to
                            change the temporary password from Account → Profile
                            after their first sign-in.
                        </Alert>
                    </div>
                </div>
            </form>
        </AdminLayout>
    );
}
