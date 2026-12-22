<?php

namespace App\Services\Payments;

use Illuminate\Http\Request;

interface PaymentGateway
{
    public function identifier(): string;

    /**
     * @throws PaymentGatewayException
     */
    public function initialize(PaymentRequest $request): PaymentSession;

    /**
     * @throws PaymentGatewayException
     */
    public function verify(string $reference): PaymentResult;

    /**
     * Validate and parse an incoming webhook request.
     *
     * @throws InvalidWebhookSignatureException
     * @throws PaymentGatewayException
     */
    public function webhook(Request $request): PaymentWebhook;
}
