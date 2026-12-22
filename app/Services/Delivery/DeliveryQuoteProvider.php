<?php

namespace App\Services\Delivery;

interface DeliveryQuoteProvider
{
    /**
     * @throws DeliveryQuoteException
     */
    public function quote(DeliveryQuoteRequest $request): DeliveryQuote;
}
