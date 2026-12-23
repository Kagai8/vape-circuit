<?php

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Services\Sms\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $backoff = 15;

    public function __construct(
        public string $phone,
        public string $message,
        public string $kind = SmsMessage::KIND_TRANSACTIONAL,
        public ?int $orderId = null,
        public ?int $userId = null,
    ) {}

    public function handle(SmsService $sms): void
    {
        $sms->send(
            phone: $this->phone,
            message: $this->message,
            kind: $this->kind,
            orderId: $this->orderId,
            userId: $this->userId,
        );
    }
}
