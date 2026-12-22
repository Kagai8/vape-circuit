<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Cart\CartManager;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;

class MergeGuestCart
{
    public function __construct(private readonly CartManager $carts) {}

    public function handle(Login|Registered $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $this->carts->mergeGuestCartIntoUser(request(), $user);
    }
}
