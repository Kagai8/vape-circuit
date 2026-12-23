<?php

namespace App\Console\Commands;

use App\Services\Sms\SmsCampaignService;
use Illuminate\Console\Command;

class DispatchScheduledSmsCommand extends Command
{
    protected $signature = 'sms:dispatch-scheduled';

    protected $description = 'Queue scheduled SMS campaigns that are due';

    public function handle(SmsCampaignService $campaigns): int
    {
        $count = $campaigns->dispatchDueScheduled();
        $this->info($count === 0 ? 'No scheduled SMS campaigns are due.' : "Queued {$count} scheduled SMS campaign(s).");

        return self::SUCCESS;
    }
}
