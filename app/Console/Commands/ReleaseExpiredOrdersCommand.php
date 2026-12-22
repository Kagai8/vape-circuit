<?php

namespace App\Console\Commands;

use App\Services\Checkout\OrderReservationService;
use Illuminate\Console\Command;

class ReleaseExpiredOrdersCommand extends Command
{
    protected $signature = 'orders:release-expired';

    protected $description = 'Release reserved stock for unpaid orders whose reservation has expired';

    public function handle(OrderReservationService $reservations): int
    {
        $released = $reservations->releaseExpired();

        $this->info("Released stock for {$released} expired order(s).");

        return self::SUCCESS;
    }
}
