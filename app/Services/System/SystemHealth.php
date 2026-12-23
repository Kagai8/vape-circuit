<?php

namespace App\Services\System;

use App\Services\Settings\StoreSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

class SystemHealth
{
    public function __construct(private readonly StoreSettings $settings) {}

    /**
     * @return array{summary: array{ok: int, warn: int, fail: int, ready: bool}, items: list<array<string, mixed>>}
     */
    public function report(): array
    {
        $items = [
            $this->mail(),
            $this->payments(),
            $this->delivery(),
            $this->sms(),
            $this->storage(),
            $this->queue(),
        ];

        $counts = ['ok' => 0, 'warn' => 0, 'fail' => 0];

        foreach ($items as $item) {
            $counts[$item['status']] = ($counts[$item['status']] ?? 0) + 1;
        }

        return [
            'summary' => [
                ...$counts,
                'ready' => $counts['fail'] === 0,
            ],
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mail(): array
    {
        $mailer = (string) config('mail.default', 'log');
        $from = (string) config('mail.from.address', '');
        $action = ['url' => route('admin.settings.edit'), 'label' => 'Mail settings'];

        if (in_array($mailer, ['log', 'array'], true)) {
            return $this->item('mail', 'Email delivery', 'warn', "Mailer is “{$mailer}” — emails are captured locally and not delivered.", $action, 'mail');
        }

        if ($from === '') {
            return $this->item('mail', 'Email delivery', 'warn', "Mailer is “{$mailer}” but no from-address is configured.", $action, 'mail');
        }

        return $this->item('mail', 'Email delivery', 'ok', "Mailer “{$mailer}” configured from {$from}.", $action, 'mail');
    }

    /**
     * @return array<string, mixed>
     */
    private function payments(): array
    {
        $payments = $this->settings->payments();
        $action = ['url' => route('admin.settings.edit'), 'label' => 'Payment settings'];

        if ($payments['provider'] === 'fake') {
            return $this->item('payments', 'Payments', 'warn', 'Fake test gateway is active — online payments are simulated.', $action);
        }

        if ($payments['configured']) {
            $mode = $payments['paystack']['mode'] ?? 'unknown';

            return $this->item('payments', 'Payments', 'ok', "{$this->settings->paymentProviderLabel()} is configured ({$mode} mode).", $action);
        }

        return $this->item('payments', 'Payments', 'fail', 'Paystack is selected but its API keys are missing.', $action);
    }

    /**
     * @return array<string, mixed>
     */
    private function delivery(): array
    {
        $delivery = $this->settings->delivery();
        $action = ['url' => route('admin.settings.edit'), 'label' => 'Delivery settings'];

        if ($delivery['provider'] === 'uber_direct') {
            $uber = $this->settings->uberDirectStatus();

            return $uber['configured']
                ? $this->item('delivery', 'Delivery', 'ok', "Uber Direct configured ({$uber['environment']}).", $action)
                : $this->item('delivery', 'Delivery', 'fail', 'Uber Direct is selected but its credentials are missing.', $action);
        }

        $fee = $delivery['provider'] === 'own_driver' ? $delivery['own_driver_fee'] : $delivery['flat_rate_fee'];
        $label = $delivery['provider'] === 'own_driver' ? 'Own driver' : 'Flat rate';

        return $this->item('delivery', 'Delivery', 'ok', "{$label} delivery at KES ".number_format($fee).'.', $action);
    }

    /**
     * @return array<string, mixed>
     */
    private function sms(): array
    {
        $sms = $this->settings->smsStatus();
        $action = ['url' => route('admin.sms.index'), 'label' => 'SMS console'];

        if ($sms['provider'] === 'log') {
            return $this->item('sms', 'SMS', 'warn', 'Log-only SMS provider is active — messages are not sent to phones.', $action, 'sms');
        }

        if ($sms['configured']) {
            return $this->item('sms', 'SMS', 'ok', "{$sms['provider_label']} configured ({$sms['environment']}).", $action, 'sms');
        }

        return $this->item('sms', 'SMS', 'fail', "SMS is not configured — add your Africa's Talking API key.", $action, 'sms');
    }

    /**
     * @return array<string, mixed>
     */
    private function storage(): array
    {
        $root = storage_path('app/public');
        $writable = is_dir($root) && is_writable($root);
        $linked = file_exists(public_path('storage')) || is_link(public_path('storage'));
        $action = ['url' => route('admin.products.index'), 'label' => 'Catalogue'];

        if (! $writable) {
            return $this->item('storage', 'File storage', 'fail', 'storage/app/public is not writable — uploads will fail.', $action);
        }

        if (! $linked) {
            return $this->item('storage', 'File storage', 'fail', 'Public storage link is missing. Run “php artisan storage:link”.', $action);
        }

        return $this->item('storage', 'File storage', 'ok', 'Public uploads are writable and linked.', $action);
    }

    /**
     * @return array<string, mixed>
     */
    private function queue(): array
    {
        $connection = (string) config('queue.default', 'sync');
        $action = ['url' => route('admin.operations.index'), 'label' => 'Operations'];

        if ($connection === 'sync') {
            return $this->item('queue', 'Queue worker', 'warn', 'Queue is set to “sync” — emails and SMS send during requests.', $action);
        }

        try {
            $pending = Queue::connection()->size();
            $failed = DB::table('failed_jobs')->count();
        } catch (Throwable $exception) {
            return $this->item('queue', 'Queue worker', 'fail', 'Queue connection failed: '.$exception->getMessage(), $action);
        }

        if ($failed > 0) {
            return $this->item('queue', 'Queue worker', 'warn', "{$failed} failed job(s) need attention · {$pending} pending.", $action);
        }

        return $this->item('queue', 'Queue worker', 'ok', "Queue “{$connection}” reachable · {$pending} pending · 0 failed.", $action);
    }

    /**
     * @return array<string, mixed>
     */
    private function item(
        string $key,
        string $label,
        string $status,
        string $detail,
        array $action,
        ?string $test = null,
    ): array {
        return [
            'key' => $key,
            'label' => $label,
            'status' => $status,
            'detail' => $detail,
            'action' => $action,
            'test' => $test,
        ];
    }
}
