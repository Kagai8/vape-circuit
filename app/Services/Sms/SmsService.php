<?php

namespace App\Services\Sms;

use App\Models\SmsMessage;
use App\Services\Settings\StoreSettings;
use Throwable;

class SmsService
{
    public function __construct(
        private readonly StoreSettings $settings,
        private readonly AfricaTalkingGateway $africaTalking,
        private readonly LogSmsGateway $logGateway,
    ) {}

    public function isConfigured(): bool
    {
        return $this->settings->smsConfigured();
    }

    public function send(
        string $phone,
        string $message,
        string $kind = SmsMessage::KIND_TRANSACTIONAL,
        ?int $orderId = null,
        ?int $campaignId = null,
        ?int $userId = null,
    ): SmsResult {
        $normalized = SmsPhone::normalize($phone);

        if ($normalized === null) {
            return SmsResult::failure('Enter a valid mobile number, e.g. 0712 345 678 or +254712345678.');
        }

        $segments = SmsPhone::segments($message)['segments'];
        $provider = $this->settings->smsProvider();

        $record = SmsMessage::query()->create([
            'campaign_id' => $campaignId,
            'order_id' => $orderId,
            'user_id' => $userId,
            'phone' => $normalized,
            'message' => $message,
            'kind' => $kind,
            'provider' => $provider,
            'status' => SmsMessage::STATUS_QUEUED,
            'segments' => max(1, $segments),
        ]);

        return $this->deliverRecord($record);
    }

    public function deliverRecord(SmsMessage $record): SmsResult
    {
        $provider = $this->settings->smsProvider();
        $record->forceFill(['provider' => $provider])->save();

        try {
            if ($provider === 'log') {
                $result = $this->logGateway->send($record->phone, $record->message);
            } elseif ($provider === 'africastalking') {
                $status = $this->settings->smsStatus();

                if (! $status['configured']) {
                    $result = SmsResult::failure("Africa's Talking SMS is not configured. Add an API key in Admin Settings → SMS.");
                } else {
                    $environment = $status['environment'];
                    $baseUrls = (array) config('sms.africastalking.base_urls', []);

                    $result = $this->africaTalking->send($record->phone, $record->message, [
                        'username' => $status['username'],
                        'api_key' => (string) $this->settings->smsApiKey(),
                        'base_url' => (string) ($baseUrls[$environment] ?? $baseUrls['sandbox']),
                        'sender_id' => $status['sender_id'] !== '' ? $status['sender_id'] : null,
                        'timeout' => (int) config('sms.africastalking.timeout', 15),
                        'connect_timeout' => (int) config('sms.africastalking.connect_timeout', 5),
                    ]);
                }
            } else {
                $result = SmsResult::failure('Unsupported SMS provider.');
            }
        } catch (Throwable $exception) {
            $result = SmsResult::failure('SMS delivery failed: '.$exception->getMessage());
        }

        $record->forceFill([
            'status' => $result->success ? SmsMessage::STATUS_SENT : SmsMessage::STATUS_FAILED,
            'provider_message_id' => $result->messageId,
            'provider_status' => $result->providerStatus,
            'error' => $result->success ? null : $result->error,
            'sent_at' => $result->success ? now() : null,
        ])->save();

        return $result;
    }
}
