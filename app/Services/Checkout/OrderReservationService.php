<?php

namespace App\Services\Checkout;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class OrderReservationService
{
    public function __construct(private readonly OrderLifecycleService $lifecycle) {}

    /**
     * Release stock held by unpaid orders whose reservation has lapsed.
     *
     * @return int number of orders released
     */
    public function releaseExpired(?CarbonInterface $now = null): int
    {
        $cutoff = $now ?? now();

        $orderIds = Order::query()
            ->where('status', Order::STATUS_PENDING_PAYMENT)
            ->whereNotNull('stock_reserved_until')
            ->where('stock_reserved_until', '<=', $cutoff)
            ->whereNull('stock_released_at')
            ->orderBy('id')
            ->pluck('id');

        $released = 0;

        foreach ($orderIds as $orderId) {
            if ($this->expireOrderById((int) $orderId, 'reservation_expired', OrderStatusHistory::SOURCE_SYSTEM, null)) {
                $released++;
            }
        }

        return $released;
    }

    /**
     * Expire a single unpaid order and return its reserved stock.
     */
    public function expireOrder(
        Order $order,
        string $reason = 'reservation_expired',
        string $source = OrderStatusHistory::SOURCE_SYSTEM,
        ?int $userId = null,
        ?string $note = null,
    ): bool {
        return DB::transaction(
            fn (): bool => $this->expireLocked($order->id, $reason, $source, $userId, $note),
        );
    }

    private function expireOrderById(
        int $orderId,
        string $reason,
        string $source,
        ?int $userId,
        ?string $note = null,
    ): bool {
        return DB::transaction(
            fn (): bool => $this->expireLocked($orderId, $reason, $source, $userId, $note),
        );
    }

    private function expireLocked(
        int $orderId,
        string $reason,
        string $source,
        ?int $userId,
        ?string $note,
    ): bool {
        $order = Order::query()->lockForUpdate()->find($orderId);

        if (
            $order === null
            || $order->status !== Order::STATUS_PENDING_PAYMENT
            || $order->stock_released_at !== null
        ) {
            return false;
        }

        foreach ($order->items()->get() as $item) {
            if ($item->product_variant_id === null) {
                continue;
            }

            $variant = ProductVariant::query()->lockForUpdate()->find($item->product_variant_id);

            if ($variant === null) {
                continue;
            }

            $quantity = (int) $item->quantity;
            $variant->increment('stock', $quantity);
            $variant->refresh();

            StockMovement::record(
                $variant,
                $quantity,
                'order_expired',
                $userId,
                "Reservation released for {$order->order_number}",
            );
        }

        $this->lifecycle->transition(
            $order,
            Order::STATUS_EXPIRED,
            $reason,
            $note,
            $source,
            $userId,
            ['stock_released_at' => now()],
        );

        return true;
    }
}
