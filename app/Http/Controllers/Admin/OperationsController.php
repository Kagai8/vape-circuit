<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Operations\BackupStatusService;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OperationsController extends Controller
{
    public function index(Request $request, BackupStatusService $backups): Response
    {
        $failedJobs = DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->paginate(TablePagination::resolve($request))
            ->withQueryString()
            ->through(function ($job): array {
                $payload = json_decode((string) $job->payload, true);
                $name = is_array($payload)
                    ? (string) ($payload['displayName'] ?? $payload['data']['commandName'] ?? $payload['job'] ?? 'Unknown job')
                    : 'Unknown job';
                $exception = (string) ($job->exception ?? '');
                $lines = preg_split('/\r\n|\r|\n/', trim($exception)) ?: [];
                $firstLine = $lines[0] ?? '';

                return [
                    'uuid' => (string) $job->uuid,
                    'name' => $name,
                    'queue' => (string) ($job->queue ?? 'default'),
                    'failed_at_label' => Carbon::parse($job->failed_at)
                        ->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                    'exception_excerpt' => mb_strimwidth($firstLine, 0, 280, '…'),
                    'exception' => $exception,
                    'retry_url' => route('admin.operations.failed-jobs.retry', ['uuid' => $job->uuid]),
                    'delete_url' => route('admin.operations.failed-jobs.destroy', ['uuid' => $job->uuid]),
                ];
            });

        $queue = $this->queueSummary();

        return Inertia::render('admin/operations/index', [
            'failedJobs' => $failedJobs,
            'queue' => $queue,
            'backups' => $backups->report(),
            'restore' => [
                'title' => 'Restore checklist',
                'warning' => 'Restores overwrite current data. Take a fresh backup first and confirm the target environment before running any command.',
                'steps' => [
                    [
                        'title' => '1. Take a safety backup',
                        'detail' => 'Copy the latest vape-circuit backup folder somewhere safe before touching the live database or uploads.',
                        'command' => null,
                    ],
                    [
                        'title' => '2. Choose the backup folder',
                        'detail' => 'Each backup folder should contain the PostgreSQL dump and the uploads archive. Verify checksums.txt if present.',
                        'command' => 'ls -1 backups/',
                    ],
                    [
                        'title' => '3. Restore the database',
                        'detail' => 'Restore the SQL dump into the target PostgreSQL database using a clean database (or drop and recreate it first).',
                        'command' => 'docker compose exec -T postgres psql -U vape -d vape-circuit < backups/<backup>/database.sql',
                    ],
                    [
                        'title' => '4. Restore uploads',
                        'detail' => 'Restore storage/app/public from the uploads archive and keep ownership/permissions intact.',
                        'command' => 'tar -xzf backups/<backup>/uploads.tar.gz -C storage/app',
                    ],
                    [
                        'title' => '5. Rebuild caches and verify',
                        'detail' => 'Run migrations only if the backup is older than the code, then verify the storefront, admin, media and one test order.',
                        'command' => 'docker compose exec app php artisan migrate --force && docker compose exec app php artisan optimize:clear',
                    ],
                    [
                        'title' => '6. Confirm queue and mail',
                        'detail' => 'Clear failed jobs if needed, process the queue, and send a test email or SMS from the setup checklist.',
                        'command' => 'docker compose exec app php artisan queue:restart',
                    ],
                ],
            ],
            'refresh_url' => route('admin.operations.index'),
        ]);
    }

    public function retryFailedJob(Request $request, string $uuid, AuditLogger $audit): RedirectResponse
    {
        $job = DB::table('failed_jobs')->where('uuid', $uuid)->first();

        if ($job === null) {
            return back()->with('error', 'That failed job is no longer in the queue.');
        }

        try {
            Artisan::call('queue:retry', ['id' => [$uuid]]);
            $audit->record($request, 'operations.failed_job_retried', "Retried failed job {$uuid}", null, [
                'uuid' => $uuid,
            ]);

            return back()->with('success', 'Failed job pushed back onto the queue.');
        } catch (Throwable $exception) {
            return back()->with('error', 'Could not retry the job: '.$exception->getMessage());
        }
    }

    public function destroyFailedJob(Request $request, string $uuid, AuditLogger $audit): RedirectResponse
    {
        $deleted = DB::table('failed_jobs')->where('uuid', $uuid)->delete();

        if ($deleted === 0) {
            return back()->with('error', 'That failed job was already removed.');
        }

        $audit->record($request, 'operations.failed_job_deleted', "Deleted failed job {$uuid}", null, [
            'uuid' => $uuid,
        ]);

        return back()->with('success', 'Failed job removed from the queue.');
    }

    /**
     * @return array{connection: string, pending: int|null, error: string|null}
     */
    private function queueSummary(): array
    {
        $connection = (string) config('queue.default', 'database');

        try {
            $pending = $connection === 'database'
                ? DB::table('jobs')->count()
                : null;

            return [
                'connection' => $connection,
                'pending' => $pending,
                'error' => null,
            ];
        } catch (Throwable $exception) {
            return [
                'connection' => $connection,
                'pending' => null,
                'error' => $exception->getMessage(),
            ];
        }
    }
}
