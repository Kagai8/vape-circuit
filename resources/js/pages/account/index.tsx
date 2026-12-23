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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import AccountLayout from '@/layouts/account-layout';
import type { PasskeyItem, SharedPageProps } from '@/types';
import type { AddressPayload } from '@/types/account';
import { Link, router, usePage } from '@inertiajs/react';
import { ServerError, UserCancelledError } from '@laravel/passkeys';
import { usePasskeyRegister } from '@laravel/passkeys/react';
import {
    ArrowRight,
    ArrowUpRight,
    Check,
    Fingerprint,
    KeyRound,
    MapPin,
    PackageSearch,
    Trash2,
    UserRound,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';

interface AccountIndexProps {
    justVerified?: boolean;
    passkeys?: PasskeyItem[];
    ordersCount?: number;
    addressesCount?: number;
    defaultAddress?: AddressPayload | null;
    recentOrders?: Array<{
        order_number: string;
        url: string;
        status: string;
        status_label: string;
        total_label: string;
        placed_at_label: string | null;
    }>;
}

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(date);
}

function csrfToken(): string {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}

export default function AccountIndex({
    justVerified = false,
    passkeys = [],
    ordersCount = 0,
    addressesCount = 0,
    defaultAddress = null,
    recentOrders = [],
}: AccountIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const user = auth?.user ?? null;

    const [passkeyName, setPasskeyName] = useState('');
    const [passkeyError, setPasskeyError] = useState<string | null>(null);
    const [passkeyToDelete, setPasskeyToDelete] = useState<PasskeyItem | null>(
        null,
    );
    const [deleting, setDeleting] = useState(false);

    const {
        register,
        isLoading: registering,
        isSupported: passkeysSupported,
    } = usePasskeyRegister({
        onSuccess: () => {
            setPasskeyError(null);
            setPasskeyName('');
            toast.success('Passkey added', {
                description: 'You can now use it to sign in.',
            });
            router.reload({ only: ['passkeys'] });
        },
        onError: (error) => {
            if (error instanceof ServerError && error.status === 423) {
                toast.info('Confirm your password first', {
                    description: 'Then come back to add your passkey.',
                });
                router.visit('/user/confirm-password');
                return;
            }

            if (error instanceof UserCancelledError) {
                return;
            }

            setPasskeyError(
                error.message ||
                    'Could not add that passkey. Please try again.',
            );
        },
    });

    const handleAddPasskey = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setPasskeyError(null);
        void register(passkeyName.trim() || 'This device');
    };

    const handleDeletePasskey = async () => {
        if (!passkeyToDelete) {
            return;
        }

        setDeleting(true);

        try {
            const response = await fetch(
                `/user/passkeys/${encodeURIComponent(passkeyToDelete.id)}`,
                {
                    method: 'DELETE',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    credentials: 'same-origin',
                },
            );

            if (response.status === 423) {
                setPasskeyToDelete(null);
                toast.info('Confirm your password first', {
                    description: 'Then try removing the passkey again.',
                });
                router.visit('/user/confirm-password');
                return;
            }

            if (!response.ok) {
                let message =
                    'Could not remove that passkey. Please try again.';

                try {
                    const body: unknown = await response.json();

                    if (
                        body &&
                        typeof body === 'object' &&
                        'message' in body &&
                        typeof body.message === 'string' &&
                        body.message.length > 0
                    ) {
                        message = body.message;
                    }
                } catch {
                    // Keep the friendly fallback message.
                }

                toast.error(message);
                return;
            }

            toast.success('Passkey removed');
            setPasskeyToDelete(null);
            router.reload({ only: ['passkeys'] });
        } catch {
            toast.error(
                'Could not remove that passkey. Check your connection and try again.',
            );
        } finally {
            setDeleting(false);
        }
    };

    return (
        <AccountLayout
            title="Account overview"
            description="Manage your details and the ways you sign in to Vape Circuit."
            active="overview"
        >
            <div className="grid gap-5">
                {justVerified && (
                    <Alert variant="success" title="Email verified">
                        Your email address is confirmed. Your account is ready —
                        add a passkey below for faster sign-in.
                    </Alert>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between gap-3">
                                <CardTitle>Account details</CardTitle>
                                <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                    <UserRound
                                        aria-hidden="true"
                                        className="size-4.5"
                                    />
                                </span>
                            </div>
                            <CardDescription>
                                The basics tied to your Vape Circuit account.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3 text-sm">
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-muted">Name</span>
                                <span className="truncate font-semibold text-ink">
                                    {user?.name ?? '—'}
                                </span>
                            </div>
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-muted">Email</span>
                                <span className="truncate font-semibold text-ink">
                                    {user?.email ?? '—'}
                                </span>
                            </div>
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-muted">Status</span>
                                <Badge variant="success">
                                    <Check
                                        aria-hidden="true"
                                        className="size-3"
                                        strokeWidth={3}
                                    />
                                    Verified
                                </Badge>
                            </div>
                            <div className="flex flex-wrap gap-2 border-t border-line pt-3">
                                <Button asChild size="sm" variant="secondary">
                                    <Link href="/account/profile">
                                        Edit profile & password
                                        <ArrowRight aria-hidden="true" />
                                    </Link>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between gap-3">
                                <CardTitle>Recent orders</CardTitle>
                                <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                    <PackageSearch
                                        aria-hidden="true"
                                        className="size-4.5"
                                    />
                                </span>
                            </div>
                            <CardDescription>
                                {ordersCount === 0
                                    ? 'You haven’t placed an order yet.'
                                    : `${ordersCount} ${ordersCount === 1 ? 'order' : 'orders'} on your account.`}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            {recentOrders.length === 0 ? (
                                <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle px-4 py-4 text-[13px] leading-relaxed text-muted">
                                    Signed-in checkouts appear here with their
                                    status and invoice.
                                </p>
                            ) : (
                                <ul className="divide-y divide-line overflow-hidden rounded-xl border border-line">
                                    {recentOrders.map((order) => (
                                        <li key={order.order_number}>
                                            <Link
                                                href={order.url}
                                                className="flex flex-wrap items-center justify-between gap-2 px-3.5 py-3 transition-colors hover:bg-surface-subtle"
                                            >
                                                <div className="min-w-0">
                                                    <p className="font-mono text-[12.5px] font-semibold text-ink">
                                                        {order.order_number}
                                                    </p>
                                                    <p className="mt-0.5 text-[11.5px] text-muted">
                                                        {order.placed_at_label ??
                                                            '—'}
                                                        {' · '}
                                                        {order.total_label}
                                                    </p>
                                                </div>
                                                <Badge variant="soft">
                                                    {order.status_label}
                                                </Badge>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <div>
                                <Button asChild size="sm" variant="outline">
                                    <Link href="/account/orders">
                                        View all orders
                                        <ArrowRight aria-hidden="true" />
                                    </Link>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between gap-3">
                                <CardTitle>Default delivery address</CardTitle>
                                <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                    <MapPin
                                        aria-hidden="true"
                                        className="size-4.5"
                                    />
                                </span>
                            </div>
                            <CardDescription>
                                {addressesCount === 0
                                    ? 'No saved addresses yet.'
                                    : `${addressesCount} saved ${addressesCount === 1 ? 'address' : 'addresses'} in your book.`}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            {defaultAddress ? (
                                <div className="rounded-xl border border-line bg-surface-subtle px-3.5 py-3 text-[13px] leading-relaxed">
                                    <p className="font-semibold text-ink">
                                        {defaultAddress.label} ·{' '}
                                        {defaultAddress.name}
                                    </p>
                                    <p className="mt-1 text-muted">
                                        {defaultAddress.formatted}
                                    </p>
                                    <p className="mt-0.5 text-muted">
                                        {defaultAddress.phone}
                                    </p>
                                </div>
                            ) : (
                                <p className="rounded-xl border border-dashed border-line-strong bg-surface-subtle px-3.5 py-3 text-[13px] leading-relaxed text-muted">
                                    Save an address to prefill your checkout
                                    details next time.
                                </p>
                            )}
                            <div>
                                <Button asChild size="sm" variant="outline">
                                    <Link href="/account/addresses">
                                        Manage addresses
                                        <ArrowRight aria-hidden="true" />
                                    </Link>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div id="security" className="scroll-mt-24">
                    <Card>
                        <CardHeader>
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="flex items-start gap-3">
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                        <Fingerprint
                                            aria-hidden="true"
                                            className="size-5"
                                        />
                                    </span>
                                    <div>
                                        <CardTitle>Passkeys</CardTitle>
                                        <CardDescription className="mt-1.5 max-w-lg">
                                            Sign in with Touch ID, Face ID,
                                            Windows Hello or a security key — no
                                            password to remember or type.
                                        </CardDescription>
                                    </div>
                                </div>
                                <Badge
                                    variant={
                                        passkeys.length > 0 ? 'brand' : 'soft'
                                    }
                                >
                                    {passkeys.length}{' '}
                                    {passkeys.length === 1
                                        ? 'passkey'
                                        : 'passkeys'}
                                </Badge>
                            </div>
                        </CardHeader>
                        <CardContent className="grid gap-5">
                            {passkeys.length === 0 ? (
                                <div className="rounded-2xl border border-dashed border-line-strong bg-surface-subtle px-5 py-8 text-center">
                                    <span className="mx-auto flex size-11 items-center justify-center rounded-2xl bg-surface text-electric-600 shadow-sm ring-1 ring-line">
                                        <KeyRound
                                            aria-hidden="true"
                                            className="size-5"
                                        />
                                    </span>
                                    <p className="mt-3 font-display text-lg font-semibold text-ink">
                                        No passkeys yet
                                    </p>
                                    <p className="mx-auto mt-1.5 max-w-md text-sm leading-relaxed text-muted">
                                        Add one below to sign in faster next
                                        time. Your password still works as a
                                        backup.
                                    </p>
                                </div>
                            ) : (
                                <ul className="divide-y divide-line overflow-hidden rounded-2xl border border-line">
                                    {passkeys.map((passkey) => (
                                        <li
                                            key={passkey.id}
                                            className="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="flex min-w-0 items-center gap-3">
                                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                                    <Fingerprint
                                                        aria-hidden="true"
                                                        className="size-4.5"
                                                    />
                                                </span>
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm font-semibold text-ink">
                                                        {passkey.name}
                                                    </p>
                                                    <p className="mt-0.5 text-xs text-muted">
                                                        Added{' '}
                                                        {formatDate(
                                                            passkey.created_at,
                                                        )}{' '}
                                                        ·{' '}
                                                        {passkey.last_used_at
                                                            ? `Last used ${formatDate(passkey.last_used_at)}`
                                                            : 'Not used yet'}
                                                    </p>
                                                </div>
                                            </div>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="self-start text-danger-600 hover:border-danger-500/40 hover:bg-danger-50 hover:text-danger-700 sm:self-auto"
                                                onClick={() =>
                                                    setPasskeyToDelete(passkey)
                                                }
                                            >
                                                <Trash2 aria-hidden="true" />
                                                Remove
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {passkeyError && (
                                <Alert variant="danger">{passkeyError}</Alert>
                            )}

                            {passkeysSupported ? (
                                <form
                                    onSubmit={handleAddPasskey}
                                    className="grid gap-3 rounded-2xl border border-line bg-surface-subtle p-4"
                                >
                                    <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                                        <Field
                                            label="Passkey name"
                                            htmlFor="passkey-name"
                                        >
                                            <Input
                                                id="passkey-name"
                                                name="passkey_name"
                                                value={passkeyName}
                                                onChange={(event) =>
                                                    setPasskeyName(
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="e.g. My MacBook"
                                                maxLength={60}
                                                autoComplete="off"
                                                disabled={registering}
                                            />
                                        </Field>
                                        <Button
                                            type="submit"
                                            variant="secondary"
                                            disabled={registering}
                                            className="w-full sm:w-auto"
                                        >
                                            {registering ? (
                                                <Spinner />
                                            ) : (
                                                <KeyRound aria-hidden="true" />
                                            )}
                                            {registering
                                                ? 'Waiting for device…'
                                                : 'Add passkey'}
                                        </Button>
                                    </div>
                                    <p className="text-[13px] leading-relaxed text-muted">
                                        Your browser or device will ask you to
                                        confirm with Touch ID, Face ID, Windows
                                        Hello or a security key. Leave the name
                                        blank to call it “This device”.
                                    </p>
                                </form>
                            ) : (
                                <Alert
                                    variant="warning"
                                    title="Passkeys aren’t available in this browser"
                                >
                                    You can still sign in with your email and
                                    password. Try a modern browser or device to
                                    add a passkey.
                                </Alert>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <p className="text-sm text-muted">
                    Looking for the shop?{' '}
                    <Link
                        href="/"
                        className="inline-flex items-center gap-1 rounded-md font-semibold text-electric-600 underline-offset-4 hover:underline"
                    >
                        Back to the storefront
                        <ArrowUpRight aria-hidden="true" className="size-3.5" />
                    </Link>
                </p>
            </div>

            <Dialog
                open={passkeyToDelete !== null}
                onOpenChange={(open) => {
                    if (!open && !deleting) {
                        setPasskeyToDelete(null);
                    }
                }}
            >
                <DialogContent showCloseButton={false}>
                    <DialogHeader>
                        <DialogTitle>Remove this passkey?</DialogTitle>
                        <DialogDescription>
                            {passkeyToDelete
                                ? `“${passkeyToDelete.name}” will no longer be able to sign in to your account. You can add it again later.`
                                : ''}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={deleting}
                            onClick={() => setPasskeyToDelete(null)}
                        >
                            Keep passkey
                        </Button>
                        <Button
                            type="button"
                            variant="danger"
                            disabled={deleting}
                            onClick={() => void handleDeletePasskey()}
                        >
                            {deleting ? (
                                <Spinner />
                            ) : (
                                <Trash2 aria-hidden="true" />
                            )}
                            {deleting ? 'Removing…' : 'Remove passkey'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccountLayout>
    );
}
