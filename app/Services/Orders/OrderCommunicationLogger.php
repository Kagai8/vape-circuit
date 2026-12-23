<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderCommunication;
use Illuminate\Support\Str;

class OrderCommunicationLogger
{
    public function emailQueued(
        Order $order,
        string $kind,
        string $subject,
        ?string $body = null,
        ?string $recipient = null,
    ): OrderCommunication {
        return OrderCommunication::query()->create([
            'order_id' => $order->id,
            'channel' => OrderCommunication::CHANNEL_EMAIL,
            'kind' => $kind,
            'recipient' => $recipient ?? $order->customer_email,
            'subject' => Str::limit($subject, 190, ''),
            'body' => $body,
            'status' => OrderCommunication::STATUS_QUEUED,
            'sent_at' => null,
        ]);
    }
}
