<?php

namespace App\Services\Sms;

use App\Jobs\SendSmsCampaignBatch;
use App\Models\Order;
use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Models\SmsOptOut;
use App\Models\User;
use App\Services\Settings\StoreSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class SmsCampaignService
{
    public function __construct(
        private readonly StoreSettings $settings,
        private readonly SmsService $sms,
    ) {}

    /**
     * @return list<string>
     */
    public function customerRecipients(string $segment = 'all'): array
    {
        if (! array_key_exists($segment, SmsCampaign::SEGMENTS)) {
            $segment = 'all';
        }

        $query = Order::query()
            ->whereNotNull('customer_phone')
            ->whereNotIn('status', [
                Order::STATUS_PENDING_PAYMENT,
                Order::STATUS_PAYMENT_REVIEW,
                Order::STATUS_EXPIRED,
                Order::STATUS_CANCELLED,
            ]);

        if ($segment === 'e-liquid_buyers' || $segment === 'device_buyers') {
            $categorySlug = $segment === 'e-liquid_buyers' ? 'e-liquids' : 'devices';

            $query->whereHas('items', function ($items) use ($categorySlug): void {
                $items->whereHas('product.category', function ($category) use ($categorySlug): void {
                    $category->where('slug', $categorySlug)
                        ->orWhereHas('parent', fn ($parent) => $parent->where('slug', $categorySlug));
                });
            });
        }

        $this->applyOptOuts($query);

        $orders = $query->orderByDesc('id')->get(['customer_phone', 'placed_at', 'created_at']);
        $optOuts = SmsOptOut::query()->pluck('phone')->flip()->all();
        $inactiveDays = match ($segment) {
            'inactive_30' => 30,
            'inactive_60' => 60,
            'inactive_90' => 90,
            default => null,
        };
        $cutoff = $inactiveDays !== null ? now()->subDays($inactiveDays) : null;
        $lastOrderAt = [];
        $recipients = [];

        foreach ($orders as $order) {
            $normalized = SmsPhone::normalize(is_string($order->customer_phone) ? $order->customer_phone : null);

            if ($normalized === null || isset($optOuts[$normalized]) || isset($lastOrderAt[$normalized])) {
                continue;
            }

            $placedAt = $order->placed_at ?? $order->created_at;
            $lastOrderAt[$normalized] = $placedAt;

            if ($cutoff !== null && $placedAt !== null && CarbonImmutable::parse($placedAt)->greaterThanOrEqualTo($cutoff)) {
                continue;
            }

            $recipients[] = $normalized;
        }

        return $recipients;
    }

    /**
     * @return array{valid: list<string>, invalid: list<string>}
     */
    public function parseManualRecipients(?string $input): array
    {
        $tokens = preg_split('/[\s,;]+/', trim((string) $input)) ?: [];
        $valid = [];
        $invalid = [];
        $buffer = '';

        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }

            $buffer .= $token;
            $normalized = SmsPhone::normalize($buffer);

            if ($normalized !== null) {
                if (! in_array($normalized, $valid, true)) {
                    $valid[] = $normalized;
                }

                $buffer = '';

                continue;
            }

            if (preg_match('/[^0-9+]/', $buffer) === 1) {
                $invalid[] = $buffer;
                $buffer = '';
            }
        }

        if ($buffer !== '') {
            $invalid[] = $buffer;
        }

        return ['valid' => $valid, 'invalid' => $invalid];
    }

    public function recipientCount(string $audience, ?string $manualRecipients = null, string $segment = 'all'): int
    {
        if ($audience === SmsCampaign::AUDIENCE_MANUAL) {
            return count($this->withoutOptOuts($this->parseManualRecipients($manualRecipients)['valid']));
        }

        return count($this->customerRecipients($segment));
    }

    /**
     * @throws ValidationException
     */
    public function create(
        User $actor,
        string $title,
        string $message,
        string $audience,
        ?string $manualRecipients = null,
        ?string $segment = null,
        ?string $scheduledAt = null,
        ?int $templateId = null,
    ): SmsCampaign {
        if (! $this->sms->isConfigured()) {
            throw ValidationException::withMessages([
                'message' => "SMS is not configured yet. Add your Africa's Talking API key in Admin Settings → SMS before sending a campaign.",
            ]);
        }

        $segment = is_string($segment) && array_key_exists($segment, SmsCampaign::SEGMENTS) ? $segment : 'all';

        if ($audience === SmsCampaign::AUDIENCE_MANUAL) {
            $parsed = $this->parseManualRecipients($manualRecipients);

            if ($parsed['invalid'] !== []) {
                $listed = implode(', ', array_slice($parsed['invalid'], 0, 5));
                $remaining = count($parsed['invalid']) - 5;

                throw ValidationException::withMessages([
                    'manual_recipients' => "These entries are not valid phone numbers: {$listed}"
                        .($remaining > 0 ? " and {$remaining} more." : '.'),
                ]);
            }

            $recipients = $this->withoutOptOuts($parsed['valid']);
            $segment = 'all';
        } else {
            $audience = SmsCampaign::AUDIENCE_CUSTOMERS;
            $recipients = $this->customerRecipients($segment);
        }

        if ($recipients === []) {
            throw ValidationException::withMessages([
                $audience === SmsCampaign::AUDIENCE_MANUAL ? 'manual_recipients' : 'audience' => $audience === SmsCampaign::AUDIENCE_MANUAL
                    ? 'No eligible recipients remain — numbers may be invalid or opted out.'
                    : 'No past customers match this audience segment (opted-out numbers are excluded).',
            ]);
        }

        $scheduledFor = null;

        if (is_string($scheduledAt) && trim($scheduledAt) !== '') {
            try {
                $parsedDate = CarbonImmutable::parse($scheduledAt);
            } catch (Throwable) {
                throw ValidationException::withMessages(['scheduled_at' => 'Enter a valid schedule date and time.']);
            }

            if ($parsedDate->greaterThan(now())) {
                $scheduledFor = $parsedDate;
            }
        }

        $campaign = $this->persistCampaign(
            $actor,
            $title,
            $message,
            $audience,
            $segment,
            $recipients,
            $scheduledFor,
            $templateId,
        );

        if ($scheduledFor === null) {
            SendSmsCampaignBatch::dispatch($campaign->id);
        }

        return $campaign;
    }

    /**
     * @param  list<string>  $selectedEmails
     *
     * @throws ValidationException
     */
    public function createForSelectedCustomers(
        User $actor,
        string $title,
        string $message,
        array $selectedEmails,
    ): SmsCampaign {
        if (! $this->sms->isConfigured()) {
            throw ValidationException::withMessages([
                'message' => "SMS is not configured yet. Add your Africa's Talking API key in Admin Settings → SMS before sending a campaign.",
            ]);
        }

        $recipients = $this->selectedCustomerRecipients($selectedEmails);

        if ($recipients === []) {
            throw ValidationException::withMessages([
                'customers' => 'None of the selected customers can receive SMS — they have no valid phone number or have opted out.',
            ]);
        }

        $campaign = $this->persistCampaign(
            $actor,
            $title,
            $message,
            SmsCampaign::AUDIENCE_SELECTED,
            'all',
            $recipients,
            null,
            null,
        );

        SendSmsCampaignBatch::dispatch($campaign->id);

        return $campaign;
    }

    /**
     * @param  list<string>  $selectedEmails
     * @return list<string>
     */
    public function selectedCustomerRecipients(array $selectedEmails): array
    {
        $orders = $this->ordersForEmails($selectedEmails)
            ->orderByRaw('coalesce(placed_at, created_at) desc')
            ->orderByDesc('id')
            ->get(['customer_email', 'customer_phone']);
        $optOuts = SmsOptOut::query()->pluck('phone')->flip()->all();
        $seenCustomers = [];
        $recipients = [];

        foreach ($orders as $order) {
            $key = strtolower(trim((string) $order->customer_email));

            if ($key === '' || isset($seenCustomers[$key])) {
                continue;
            }

            $seenCustomers[$key] = true;
            $normalized = SmsPhone::normalize(is_string($order->customer_phone) ? $order->customer_phone : null);

            if ($normalized === null || isset($optOuts[$normalized]) || in_array($normalized, $recipients, true)) {
                continue;
            }

            $recipients[] = $normalized;
        }

        return $recipients;
    }

    /**
     * @param  list<string>  $selectedEmails
     */
    public function ordersForEmails(array $selectedEmails): Builder
    {
        $emails = array_values(array_unique(array_filter(array_map(
            static fn ($email): string => strtolower(trim((string) $email)),
            $selectedEmails,
        ), static fn (string $email): bool => $email !== '')));

        if ($emails === []) {
            return Order::query()->whereRaw('1 = 0');
        }

        $placeholders = implode(', ', array_fill(0, count($emails), '?'));

        return Order::query()->whereRaw("lower(customer_email) in ({$placeholders})", $emails);
    }

    /**
     * @param  list<string>  $recipients
     */
    private function persistCampaign(
        User $actor,
        string $title,
        string $message,
        string $audience,
        string $segment,
        array $recipients,
        ?CarbonImmutable $scheduledFor,
        ?int $templateId,
    ): SmsCampaign {
        return DB::transaction(function () use ($actor, $title, $message, $audience, $segment, $recipients, $scheduledFor, $templateId): SmsCampaign {
            $now = now();
            $campaign = SmsCampaign::query()->create([
                'user_id' => $actor->id,
                'template_id' => $templateId,
                'title' => $title,
                'message' => $message,
                'audience' => $audience,
                'segment' => $segment,
                'status' => $scheduledFor !== null ? SmsCampaign::STATUS_SCHEDULED : SmsCampaign::STATUS_QUEUED,
                'total_recipients' => count($recipients),
                'scheduled_at' => $scheduledFor,
                'queued_at' => $scheduledFor === null ? $now : null,
            ]);

            $segments = max(1, SmsPhone::segments($message)['segments']);
            $provider = $this->settings->smsProvider();
            $rows = array_map(fn (string $phone): array => [
                'campaign_id' => $campaign->id,
                'phone' => $phone,
                'message' => $message,
                'kind' => SmsMessage::KIND_CAMPAIGN,
                'provider' => $provider,
                'status' => SmsMessage::STATUS_QUEUED,
                'segments' => $segments,
                'created_at' => $now,
                'updated_at' => $now,
            ], $recipients);

            foreach (array_chunk($rows, 500) as $chunk) {
                SmsMessage::query()->insert($chunk);
            }

            return $campaign;
        });
    }

    public function dispatchDueScheduled(): int
    {
        $dueIds = SmsCampaign::query()
            ->where('status', SmsCampaign::STATUS_SCHEDULED)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->pluck('id');

        $dispatched = 0;

        foreach ($dueIds as $id) {
            $started = DB::transaction(function () use ($id): bool {
                $campaign = SmsCampaign::query()->lockForUpdate()->find($id);

                if ($campaign === null || $campaign->status !== SmsCampaign::STATUS_SCHEDULED) {
                    return false;
                }

                $campaign->update([
                    'status' => SmsCampaign::STATUS_QUEUED,
                    'queued_at' => now(),
                ]);

                return true;
            });

            if ($started) {
                SendSmsCampaignBatch::dispatch((int) $id);
                $dispatched++;
            }
        }

        return $dispatched;
    }

    public function retryFailed(SmsCampaign $campaign): int
    {
        $retried = DB::transaction(function () use ($campaign): int {
            $updated = SmsMessage::query()
                ->where('campaign_id', $campaign->id)
                ->where('status', SmsMessage::STATUS_FAILED)
                ->update([
                    'status' => SmsMessage::STATUS_QUEUED,
                    'error' => null,
                    'provider_status' => null,
                    'provider_message_id' => null,
                    'sent_at' => null,
                    'updated_at' => now(),
                ]);

            if ($updated > 0) {
                $campaign->update([
                    'status' => SmsCampaign::STATUS_QUEUED,
                    'failed_count' => 0,
                    'completed_at' => null,
                    'queued_at' => now(),
                ]);
            }

            return $updated;
        });

        if ($retried > 0) {
            SendSmsCampaignBatch::dispatch($campaign->id);
        }

        return $retried;
    }

    /**
     * @param  list<string>  $phones
     * @return list<string>
     */
    private function withoutOptOuts(array $phones): array
    {
        if ($phones === []) {
            return [];
        }

        $optedOut = SmsOptOut::query()->whereIn('phone', $phones)->pluck('phone')->flip()->all();

        return array_values(array_filter($phones, fn (string $phone): bool => ! isset($optedOut[$phone])));
    }

    private function applyOptOuts($query): void
    {
        $optedOut = SmsOptOut::query()->pluck('phone')->all();

        if ($optedOut === []) {
            return;
        }

        $query->whereNotIn('customer_phone', $optedOut);
    }
}
