<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Services\Settings\StoreSettings;

class AdminAlertRecipients
{
    public function __construct(private readonly StoreSettings $settings) {}

    /**
     * Store contact email plus every Administrator account, de-duplicated case-insensitively.
     *
     * @return list<string>
     */
    public function emails(): array
    {
        $contact = trim((string) ($this->settings->contact()['email'] ?? ''));
        $admins = User::query()
            ->whereHas('roles', fn ($query) => $query->where('name', 'admin'))
            ->pluck('email')
            ->filter(fn (mixed $email): bool => is_string($email) && trim($email) !== '')
            ->map(fn (string $email): string => mb_strtolower(trim($email)))
            ->all();

        $candidates = $contact !== '' ? [mb_strtolower($contact), ...$admins] : $admins;

        return array_values(array_unique($candidates));
    }
}
