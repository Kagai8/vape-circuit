<?php

namespace App\Providers;

use App\Listeners\ClaimGuestCustomer;
use App\Listeners\MergeGuestCart;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(Login::class, MergeGuestCart::class);
        Event::listen(Registered::class, MergeGuestCart::class);
        Event::listen(Login::class, ClaimGuestCustomer::class);
        Event::listen(Registered::class, ClaimGuestCustomer::class);

        Event::listen(DiagnosingHealth::class, function (): void {
            DB::select('select 1');

            if (! is_writable(storage_path('app/public'))) {
                throw new RuntimeException('The public uploads directory is not writable.');
            }
        });
    }
}
