<?php

namespace Tests\Unit;

use App\Models\Payment;
use App\Services\Payments\PaymentStateMachine;
use DomainException;
use PHPUnit\Framework\TestCase;

class PaymentStateMachineTest extends TestCase
{
    private PaymentStateMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->machine = new PaymentStateMachine;
    }

    public function test_pending_can_move_to_success_failure_or_review(): void
    {
        $this->assertTrue($this->machine->can(Payment::STATUS_PENDING, Payment::STATUS_SUCCESSFUL));
        $this->assertTrue($this->machine->can(Payment::STATUS_PENDING, Payment::STATUS_FAILED));
        $this->assertTrue($this->machine->can(Payment::STATUS_PENDING, Payment::STATUS_NEEDS_REVIEW));
    }

    public function test_failed_and_review_can_still_settle_or_be_reclassified(): void
    {
        $this->assertTrue($this->machine->can(Payment::STATUS_FAILED, Payment::STATUS_SUCCESSFUL));
        $this->assertTrue($this->machine->can(Payment::STATUS_FAILED, Payment::STATUS_NEEDS_REVIEW));

        $this->assertTrue($this->machine->can(Payment::STATUS_NEEDS_REVIEW, Payment::STATUS_SUCCESSFUL));
        $this->assertTrue($this->machine->can(Payment::STATUS_NEEDS_REVIEW, Payment::STATUS_FAILED));
    }

    public function test_refund_transitions_only_flow_forward(): void
    {
        $this->assertTrue($this->machine->can(Payment::STATUS_SUCCESSFUL, Payment::STATUS_PARTIALLY_REFUNDED));
        $this->assertTrue($this->machine->can(Payment::STATUS_SUCCESSFUL, Payment::STATUS_REFUNDED));
        $this->assertTrue($this->machine->can(Payment::STATUS_PARTIALLY_REFUNDED, Payment::STATUS_REFUNDED));

        $this->assertFalse($this->machine->can(Payment::STATUS_PARTIALLY_REFUNDED, Payment::STATUS_SUCCESSFUL));
        $this->assertFalse($this->machine->can(Payment::STATUS_REFUNDED, Payment::STATUS_SUCCESSFUL));
        $this->assertFalse($this->machine->can(Payment::STATUS_REFUNDED, Payment::STATUS_PARTIALLY_REFUNDED));
        $this->assertFalse($this->machine->can(Payment::STATUS_SUCCESSFUL, Payment::STATUS_FAILED));
        $this->assertFalse($this->machine->can(Payment::STATUS_SUCCESSFUL, Payment::STATUS_PENDING));
        $this->assertFalse($this->machine->can(Payment::STATUS_FAILED, Payment::STATUS_PENDING));
    }

    public function test_assert_throws_for_disallowed_transition(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Payment status cannot change from [refunded] to [successful].');

        $this->machine->assert(Payment::STATUS_REFUNDED, Payment::STATUS_SUCCESSFUL);
    }
}
