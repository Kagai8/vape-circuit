<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Services\Checkout\OrderStateMachine;
use DomainException;
use PHPUnit\Framework\TestCase;

class OrderStateMachineTest extends TestCase
{
    private OrderStateMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->machine = new OrderStateMachine;
    }

    public function test_allowed_transitions_match_the_documented_lifecycle(): void
    {
        $this->assertTrue($this->machine->can(Order::STATUS_PENDING_PAYMENT, Order::STATUS_PAID));
        $this->assertTrue($this->machine->can(Order::STATUS_PENDING_PAYMENT, Order::STATUS_PAYMENT_REVIEW));
        $this->assertTrue($this->machine->can(Order::STATUS_PENDING_PAYMENT, Order::STATUS_EXPIRED));
        $this->assertTrue($this->machine->can(Order::STATUS_PENDING_PAYMENT, Order::STATUS_CANCELLED));

        $this->assertTrue($this->machine->can(Order::STATUS_PAYMENT_REVIEW, Order::STATUS_PAID));
        $this->assertTrue($this->machine->can(Order::STATUS_PAYMENT_REVIEW, Order::STATUS_CANCELLED));
        $this->assertTrue($this->machine->can(Order::STATUS_PAYMENT_REVIEW, Order::STATUS_REFUNDED));

        $this->assertTrue($this->machine->can(Order::STATUS_EXPIRED, Order::STATUS_PAID));
        $this->assertTrue($this->machine->can(Order::STATUS_EXPIRED, Order::STATUS_PAYMENT_REVIEW));

        $this->assertTrue($this->machine->can(Order::STATUS_PAID, Order::STATUS_PROCESSING));
        $this->assertTrue($this->machine->can(Order::STATUS_PAID, Order::STATUS_DISPATCHED));
        $this->assertTrue($this->machine->can(Order::STATUS_PAID, Order::STATUS_CANCELLED));
        $this->assertTrue($this->machine->can(Order::STATUS_PAID, Order::STATUS_REFUNDED));

        $this->assertTrue($this->machine->can(Order::STATUS_PROCESSING, Order::STATUS_DISPATCHED));
        $this->assertTrue($this->machine->can(Order::STATUS_PROCESSING, Order::STATUS_CANCELLED));
        $this->assertTrue($this->machine->can(Order::STATUS_PROCESSING, Order::STATUS_REFUNDED));

        $this->assertTrue($this->machine->can(Order::STATUS_DISPATCHED, Order::STATUS_DELIVERED));
        $this->assertTrue($this->machine->can(Order::STATUS_DISPATCHED, Order::STATUS_REFUNDED));

        $this->assertTrue($this->machine->can(Order::STATUS_DELIVERED, Order::STATUS_REFUNDED));
        $this->assertTrue($this->machine->can(Order::STATUS_CANCELLED, Order::STATUS_REFUNDED));
    }

    public function test_disallowed_transitions_are_rejected(): void
    {
        $disallowed = [
            [Order::STATUS_PENDING_PAYMENT, Order::STATUS_REFUNDED],
            [Order::STATUS_PAID, Order::STATUS_EXPIRED],
            [Order::STATUS_PAID, Order::STATUS_PAYMENT_REVIEW],
            [Order::STATUS_PAID, Order::STATUS_DELIVERED],
            [Order::STATUS_PAID, Order::STATUS_PENDING_PAYMENT],
            [Order::STATUS_PROCESSING, Order::STATUS_PAID],
            [Order::STATUS_PROCESSING, Order::STATUS_DELIVERED],
            [Order::STATUS_DISPATCHED, Order::STATUS_CANCELLED],
            [Order::STATUS_DISPATCHED, Order::STATUS_PAID],
            [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED],
            [Order::STATUS_DELIVERED, Order::STATUS_PAID],
            [Order::STATUS_EXPIRED, Order::STATUS_CANCELLED],
            [Order::STATUS_EXPIRED, Order::STATUS_EXPIRED],
            [Order::STATUS_CANCELLED, Order::STATUS_PAID],
            [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED],
            [Order::STATUS_REFUNDED, Order::STATUS_PAID],
            [Order::STATUS_REFUNDED, Order::STATUS_REFUNDED],
        ];

        foreach ($disallowed as [$from, $to]) {
            $this->assertFalse($this->machine->can($from, $to), "{$from} → {$to} should not be allowed");
        }
    }

    public function test_assert_throws_a_domain_exception_for_invalid_transitions(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Order status cannot change from [paid] to [pending_payment].');

        $this->machine->assert(Order::STATUS_PAID, Order::STATUS_PENDING_PAYMENT);
    }

    public function test_manual_targets_only_cover_admin_safe_paths(): void
    {
        $this->assertSame([Order::STATUS_CANCELLED], $this->machine->manualTargets(Order::STATUS_PENDING_PAYMENT));
        $this->assertSame(
            [Order::STATUS_PAID, Order::STATUS_CANCELLED],
            $this->machine->manualTargets(Order::STATUS_PAYMENT_REVIEW),
        );
        $this->assertSame(
            [Order::STATUS_PROCESSING, Order::STATUS_DISPATCHED, Order::STATUS_CANCELLED],
            $this->machine->manualTargets(Order::STATUS_PAID),
        );
        $this->assertSame(
            [Order::STATUS_DISPATCHED, Order::STATUS_CANCELLED],
            $this->machine->manualTargets(Order::STATUS_PROCESSING),
        );
        $this->assertSame([Order::STATUS_DELIVERED], $this->machine->manualTargets(Order::STATUS_DISPATCHED));
        $this->assertSame([], $this->machine->manualTargets(Order::STATUS_DELIVERED));
        $this->assertSame([], $this->machine->manualTargets(Order::STATUS_EXPIRED));
        $this->assertSame([], $this->machine->manualTargets(Order::STATUS_CANCELLED));
        $this->assertSame([], $this->machine->manualTargets(Order::STATUS_REFUNDED));
    }
}
