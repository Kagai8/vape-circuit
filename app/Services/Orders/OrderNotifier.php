<?php

namespace App\Services\Orders;

use App\Mail\Orders\OrderStatusUpdateMail;
use App\Models\Order;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class OrderNotifier
{
    public function statusChanged(Order $order, string $status, ?string $note = null): void
    {
        $order = $order->fresh('items') ?? $order;

        $orderUrl = URL::temporarySignedRoute(
            'orders.show',
            now()->addDays(max(1, (int) config('storefront.checkout.guest_link_days', 30))),
            ['order' => $order->order_number],
            absolute: true,
        );

        Mail::to($order->customer_email)->queue(new OrderStatusUpdateMail($order, $status, $orderUrl, $note));
    }
}
