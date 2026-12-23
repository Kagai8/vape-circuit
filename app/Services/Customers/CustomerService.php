<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerService
{
    /**
     * Find or create the customer record for an order and keep contact details fresh.
     *
     * @param  array{name?: string|null, email?: string|null, phone?: string|null}  $details
     */
    public function forOrder(array $details, ?User $user = null): Customer
    {
        $email = Str::lower(trim((string) ($details['email'] ?? '')));
        $name = trim((string) ($details['name'] ?? ''));
        $phone = isset($details['phone']) && trim((string) $details['phone']) !== ''
            ? trim((string) $details['phone'])
            : null;

        $customer = Customer::query()->where('email', $email)->first();

        if ($customer === null) {
            $customer = Customer::query()->create([
                'user_id' => $user?->id,
                'name' => $name !== '' ? $name : $email,
                'email' => $email,
                'phone' => $phone,
            ]);

            return $customer;
        }

        $updates = [];

        if ($name !== '' && $customer->name !== $name) {
            $updates['name'] = $name;
        }

        if ($phone !== null && $customer->phone !== $phone) {
            $updates['phone'] = $phone;
        }

        if ($user !== null && $customer->user_id === null) {
            $updates['user_id'] = $user->id;
        }

        if ($updates !== []) {
            $customer->forceFill($updates)->save();
        }

        return $customer;
    }

    /**
     * Attach a guest customer record and its past orders to a new or signing-in user.
     */
    public function claimForUser(?User $user): void
    {
        if ($user === null) {
            return;
        }

        $email = Str::lower(trim((string) $user->email));

        if ($email === '') {
            return;
        }

        DB::transaction(function () use ($user, $email): void {
            $customer = Customer::query()->where('email', $email)->first();

            if ($customer === null) {
                Customer::query()->create([
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'email' => $email,
                ]);
            } elseif ($customer->user_id === null) {
                $customer->forceFill(['user_id' => $user->id])->save();
            }

            Order::query()
                ->whereRaw('lower(customer_email) = ?', [$email])
                ->whereNull('user_id')
                ->update(['user_id' => $user->id]);

            $customerId = $customer?->id ?? Customer::query()->where('email', $email)->value('id');

            if ($customerId !== null) {
                Order::query()
                    ->whereRaw('lower(customer_email) = ?', [$email])
                    ->whereNull('customer_id')
                    ->update(['customer_id' => $customerId]);
            }
        });
    }
}
