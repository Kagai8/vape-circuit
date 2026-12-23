<?php

namespace App\Jobs;

use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use App\Services\Sms\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SendSmsCampaignBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 20;

    public function __construct(public int $campaignId) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('sms-campaign-'.$this->campaignId))
                ->releaseAfter(30)
                ->expireAfter(300),
        ];
    }

    public function handle(SmsService $sms): void
    {
        $campaign = SmsCampaign::query()->find($this->campaignId);

        if ($campaign === null) {
            return;
        }

        if ($campaign->status === SmsCampaign::STATUS_QUEUED) {
            $campaign->update(['status' => SmsCampaign::STATUS_SENDING]);
        }

        $batchSize = max(1, (int) config('sms.campaign_batch_size', 20));

        $messages = SmsMessage::query()
            ->where('campaign_id', $campaign->id)
            ->where('status', SmsMessage::STATUS_QUEUED)
            ->orderBy('id')
            ->limit($batchSize)
            ->get();

        foreach ($messages as $message) {
            $sms->deliverRecord($message);
        }

        $sent = (int) $campaign->messages()->where('status', SmsMessage::STATUS_SENT)->count();
        $failed = (int) $campaign->messages()->where('status', SmsMessage::STATUS_FAILED)->count();
        $queued = (int) $campaign->messages()->where('status', SmsMessage::STATUS_QUEUED)->count();
        $finished = $queued === 0;

        $campaign->update([
            'sent_count' => $sent,
            'failed_count' => $failed,
            'status' => $finished
                ? ($failed > 0 && $sent === 0 ? SmsCampaign::STATUS_FAILED : SmsCampaign::STATUS_COMPLETED)
                : SmsCampaign::STATUS_SENDING,
            'completed_at' => $finished ? now() : null,
        ]);

        if (! $finished) {
            self::dispatch($campaign->id);
        }
    }

    public function failed(?Throwable $exception = null): void
    {
        $campaign = SmsCampaign::query()->find($this->campaignId);

        if ($campaign === null) {
            return;
        }

        $sent = (int) $campaign->messages()->where('status', SmsMessage::STATUS_SENT)->count();
        $failed = (int) $campaign->messages()->where('status', SmsMessage::STATUS_FAILED)->count();

        $campaign->update([
            'sent_count' => $sent,
            'failed_count' => $failed,
            'status' => SmsCampaign::STATUS_FAILED,
            'completed_at' => now(),
        ]);
    }
}
