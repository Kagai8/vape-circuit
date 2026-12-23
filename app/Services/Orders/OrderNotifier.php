<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Services\Sms\OrderSmsNotifier;

class OrderNotifier
{
    public function __construct(
        private readonly OrderSmsNotifier $orderSms,
        private readonly OrderCommunicationService $communications,
    ) {}

    public function statusChanged(Order $order, string $status, ?string $note = null): void
    {
        $order = $order->fresh('items') ?? $order;

        $this->communications->statusUpdate($order, $status, $note);
        $this->orderSms->statusChanged($order, $status);
    }
}
