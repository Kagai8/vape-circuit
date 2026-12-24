import type { PickupDetails } from '@/types/checkout';

export function formatPickupAddress(
    pickup: Partial<PickupDetails> | null | undefined,
): string {
    if (!pickup) {
        return '';
    }

    const unique: string[] = [];

    for (const raw of [
        pickup.building,
        pickup.address,
        pickup.area,
        pickup.city,
    ]) {
        const part = typeof raw === 'string' ? raw.trim() : '';

        if (part.length === 0) {
            continue;
        }

        const needle = part.toLowerCase();

        if (unique.some((kept) => kept.toLowerCase().includes(needle))) {
            continue;
        }

        unique.push(part);
    }

    return unique.join(', ');
}
