<?php

namespace App\Console\Commands;

use App\Models\SmsMessage;
use App\Services\Settings\StoreSettings;
use App\Services\Sms\SmsPhone;
use App\Services\Sms\SmsService;
use Illuminate\Console\Command;

class SendTestSmsCommand extends Command
{
    protected $signature = 'app:sms-test
        {phone : Recipient phone number or Africa\'s Talking simulator number}
        {--message= : Message body (optional)}';

    protected $description = 'Send a test SMS through the configured SMS provider';

    public function handle(StoreSettings $settings, SmsService $sms): int
    {
        $phoneInput = (string) $this->argument('phone');
        $phone = SmsPhone::normalize($phoneInput);

        if ($phone === null) {
            $this->error('Provide a valid mobile number, e.g. 0712345678 or +254712345678.');

            return self::FAILURE;
        }

        $status = $settings->smsStatus();
        $this->line('Provider: '.$status['provider_label'].' · environment: '.$status['environment'].' · configured: '.($status['configured'] ? 'yes' : 'no'));

        if (! $status['configured']) {
            $this->error("SMS is not configured. Add your Africa's Talking API key in Admin Settings → SMS or AFRICASTALKING_API_KEY in the environment.");

            return self::FAILURE;
        }

        $message = trim((string) ($this->option('message') ?: 'Vape Circuit test SMS — order notifications are working.'));

        if (mb_strlen($message) > 640) {
            $this->error('Keep the test message under 640 characters.');

            return self::FAILURE;
        }

        $result = $sms->send($phone, $message, SmsMessage::KIND_TEST);

        if (! $result->success) {
            $this->error('Test SMS failed: '.($result->error ?? 'Unknown SMS provider error.'));

            return self::FAILURE;
        }

        $this->info("Test SMS sent to {$phone}".($result->messageId ? " (message ID {$result->messageId})." : '.'));

        if ($status['environment'] === 'sandbox' && $status['provider'] === 'africastalking') {
            $this->line('Sandbox messages appear in the Africa\'s Talking simulator: '.(string) config('sms.africastalking.simulator_url'));
        }

        return self::SUCCESS;
    }
}
