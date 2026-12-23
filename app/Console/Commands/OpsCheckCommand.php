<?php

namespace App\Console\Commands;

use App\Services\Settings\StoreSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class OpsCheckCommand extends Command
{
    protected $signature = 'app:ops-check';

    protected $description = 'Run runtime checks for database, cache, queue, storage, mail, and production safety';

    public function handle(): int
    {
        $failed = false;

        $report = function (string $name, bool $ok, string $detail, bool $critical = true) use (&$failed): void {
            $this->line(sprintf('[%s] %s: %s', $ok ? 'OK' : ($critical ? 'FAIL' : 'WARN'), $name, $detail));

            if (! $ok && $critical) {
                $failed = true;
            }
        };

        $report(
            'environment',
            ! (app()->isProduction() && config('app.debug')),
            'APP_ENV='.config('app.env').' APP_DEBUG='.(config('app.debug') ? 'true' : 'false'),
        );
        $report('app key', filled(config('app.key')), filled(config('app.key')) ? 'configured' : 'missing');

        try {
            DB::select('select 1');
            $report('database', true, 'connection OK');
        } catch (Throwable $exception) {
            $report('database', false, $exception->getMessage());
        }

        try {
            $key = 'ops-check:'.Str::random(8);
            Cache::put($key, 'ok', 10);
            $cacheOk = Cache::get($key) === 'ok';
            Cache::forget($key);
            $report('cache', $cacheOk, 'store='.config('cache.default'));
        } catch (Throwable $exception) {
            $report('cache', false, $exception->getMessage());
        }

        try {
            $pending = (int) Queue::connection()->size();
            $report('queue', true, 'connection='.config('queue.default').' pending='.$pending);
        } catch (Throwable $exception) {
            $report('queue', false, $exception->getMessage());
        }

        try {
            $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
            $report('failed jobs', true, (string) $failedJobs.' recorded');
        } catch (Throwable $exception) {
            $report('failed jobs', false, $exception->getMessage());
        }

        $uploads = storage_path('app/public');
        $uploadsOk = is_dir($uploads) && is_writable($uploads);
        $report('uploads', $uploadsOk, $uploadsOk ? 'writable' : 'not writable');
        $link = public_path('storage');
        $report('storage link', file_exists($link) || is_link($link), file_exists($link) ? 'present' : 'missing');

        $mailer = (string) config('mail.default');
        $mailVerdict = ! app()->isProduction() || ! in_array($mailer, ['log', 'array', 'null'], true);
        $report('mailer', $mailVerdict, 'default='.$mailer, false);

        $sms = app(StoreSettings::class)->smsStatus();
        $smsNotifications = collect($sms['notifications'])
            ->filter()
            ->keys()
            ->implode(',');
        $report(
            'sms',
            true,
            'provider='.$sms['provider'].' environment='.$sms['environment'].' configured='.($sms['configured'] ? 'yes' : 'no')
                .' notifications='.($smsNotifications !== '' ? $smsNotifications : 'off'),
            false,
        );

        $free = @disk_free_space(storage_path());
        $report(
            'disk space',
            $free === false || $free >= 1024 * 1024 * 1024,
            $free === false ? 'unknown' : round($free / 1024 / 1024 / 1024, 2).' GiB free',
            false,
        );

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
