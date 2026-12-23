<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Customers\CustomerService;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;

class ClaimGuestCustomer
{
    public function __construct(private readonly CustomerService $customers) {}

    public function handle(Login|Registered $event): void
    {
        $user = $event->user;

        if ($user instanceof User) {
            $this->customers->claimForUser($user);
        }
    }
}
