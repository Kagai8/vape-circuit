import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { EmptyState } from '@/components/ui/empty-state';
import { Spinner } from '@/components/ui/spinner';
import AccountLayout from '@/layouts/account-layout';
import type { AddressPayload } from '@/types/account';
import { Link, router } from '@inertiajs/react';
import {
    Check,
    MapPin,
    Pencil,
    Plus,
    Star,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';

interface AddressesIndexProps {
    addresses: AddressPayload[];
}

export default function AddressesIndex({ addresses }: AddressesIndexProps) {
    const [addressToDelete, setAddressToDelete] =
        useState<AddressPayload | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [defaultingId, setDefaultingId] = useState<number | null>(null);

    const makeDefault = (address: AddressPayload) => {
        if (defaultingId !== null) {
            return;
        }

        setDefaultingId(address.id);
        router.post(
            address.set_default_url,
            {},
            {
                preserveScroll: true,
                onFinish: () => setDefaultingId(null),
            },
        );
    };

    const deleteAddress = () => {
        if (!addressToDelete || deleting) {
            return;
        }

        setDeleting(true);
        router.delete(addressToDelete.delete_url, {
            preserveScroll: true,
            onSuccess: () => setAddressToDelete(null),
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <AccountLayout
            title="Delivery addresses"
            description="Save the places you order to most often. Your default address carries into checkout."
            active="addresses"
        >
            <div className="grid gap-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-muted">
                        {addresses.length === 0
                            ? 'You have no saved addresses yet.'
                            : `${addresses.length} saved ${addresses.length === 1 ? 'address' : 'addresses'}`}
                    </p>
                    <Button asChild size="sm">
                        <Link href="/account/addresses/create">
                            <Plus aria-hidden="true" />
                            Add address
                        </Link>
                    </Button>
                </div>

                {addresses.length === 0 ? (
                    <Card>
                        <EmptyState
                            icon={MapPin}
                            title="No saved addresses"
                            description="Add a delivery address and we’ll fill in your checkout details next time."
                            action={
                                <Button asChild size="sm">
                                    <Link href="/account/addresses/create">
                                        <Plus aria-hidden="true" />
                                        Add your first address
                                    </Link>
                                </Button>
                            }
                        />
                    </Card>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2">
                        {addresses.map((address) => (
                            <Card
                                key={address.id}
                                className={
                                    address.is_default
                                        ? 'border-electric-300 ring-1 ring-electric-100'
                                        : undefined
                                }
                            >
                                <div className="flex h-full flex-col gap-4 p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h2 className="truncate font-display text-lg font-bold tracking-[-0.02em] text-ink">
                                                    {address.label}
                                                </h2>
                                                {address.is_default && (
                                                    <Badge variant="brand">
                                                        <Check
                                                            aria-hidden="true"
                                                            className="size-3"
                                                            strokeWidth={3}
                                                        />
                                                        Default
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="mt-1 text-sm font-semibold text-ink-soft">
                                                {address.name}
                                            </p>
                                        </div>
                                        <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                            <MapPin
                                                aria-hidden="true"
                                                className="size-4.5"
                                            />
                                        </span>
                                    </div>

                                    <div className="grid min-w-0 gap-1 text-sm leading-relaxed text-muted">
                                        <p className="break-words text-ink-soft">
                                            {address.formatted}
                                        </p>
                                        <p>{address.phone}</p>
                                        {address.delivery_notes && (
                                            <p className="mt-1 rounded-lg border border-line bg-surface-subtle px-3 py-2 text-[13px]">
                                                {address.delivery_notes}
                                            </p>
                                        )}
                                    </div>

                                    <div className="mt-auto flex flex-wrap items-center gap-2 border-t border-line pt-4">
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="secondary"
                                        >
                                            <Link href={address.edit_url}>
                                                <Pencil
                                                    aria-hidden="true"
                                                    className="size-3.5"
                                                />
                                                Edit
                                            </Link>
                                        </Button>
                                        {!address.is_default && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={defaultingId !== null}
                                                onClick={() =>
                                                    makeDefault(address)
                                                }
                                            >
                                                {defaultingId === address.id ? (
                                                    <Spinner />
                                                ) : (
                                                    <Star aria-hidden="true" />
                                                )}
                                                Make default
                                            </Button>
                                        )}
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="ml-auto text-danger-600 hover:bg-danger-50 hover:text-danger-700"
                                            onClick={() =>
                                                setAddressToDelete(address)
                                            }
                                        >
                                            <Trash2
                                                aria-hidden="true"
                                                className="size-3.5"
                                            />
                                            Delete
                                        </Button>
                                    </div>
                                </div>
                            </Card>
                        ))}
                    </div>
                )}
            </div>

            <Dialog
                open={addressToDelete !== null}
                onOpenChange={(open) => {
                    if (!open && !deleting) {
                        setAddressToDelete(null);
                    }
                }}
            >
                <DialogContent showCloseButton={false}>
                    <DialogHeader>
                        <DialogTitle>Delete this address?</DialogTitle>
                        <DialogDescription>
                            {addressToDelete
                                ? `“${addressToDelete.label}” (${addressToDelete.formatted}) will be removed from your address book. Your past orders are not affected.`
                                : ''}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={deleting}
                            onClick={() => setAddressToDelete(null)}
                        >
                            Keep address
                        </Button>
                        <Button
                            type="button"
                            variant="danger"
                            disabled={deleting}
                            onClick={deleteAddress}
                        >
                            {deleting ? (
                                <Spinner />
                            ) : (
                                <Trash2 aria-hidden="true" />
                            )}
                            {deleting ? 'Deleting…' : 'Delete address'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccountLayout>
    );
}
