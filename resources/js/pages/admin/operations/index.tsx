import { confirmAction } from '@/components/admin/confirm-dialog';
import { Alert } from '@/components/ui/alert';
import { Badge, type BadgeProps } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { Pagination } from '@/components/ui/pagination';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/catalogue';
import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    Archive,
    CheckCircle2,
    Copy,
    DatabaseBackup,
    ListChecks,
    RefreshCw,
    RotateCcw,
    ServerCog,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

interface FailedJobRow {
    uuid: string;
    name: string;
    queue: string;
    failed_at_label: string;
    exception_excerpt: string;
    exception: string;
    retry_url: string;
    delete_url: string;
}

interface BackupReport {
    directory: string;
    readable: boolean;
    count: number;
    status: 'ok' | 'warn';
    status_label: string;
    detail: string;
    latest: {
        name: string;
        path: string;
        created_at_label: string;
        age_hours: number;
        size_bytes: number;
        size_label: string;
        has_database: boolean;
        has_uploads: boolean;
        checksums_verified_file: boolean;
        manifest: string | null;
    } | null;
}

interface RestoreStep {
    title: string;
    detail: string;
    command: string | null;
}

interface OperationsProps {
    failedJobs: Paginated<FailedJobRow>;
    queue: { connection: string; pending: number | null; error: string | null };
    backups: BackupReport;
    restore: { title: string; warning: string; steps: RestoreStep[] };
    refresh_url: string;
}

function copyText(value: string, label: string) {
    if (!navigator.clipboard) {
        void toast.error(`Could not copy ${label}.`);
        return;
    }
    navigator.clipboard
        .writeText(value)
        .then(() => toast.success(`${label} copied.`))
        .catch(() => toast.error(`Could not copy ${label}.`));
}

export default function OperationsIndex({
    failedJobs,
    queue,
    backups,
    restore,
    refresh_url,
}: OperationsProps) {
    const [busyUuid, setBusyUuid] = useState<string | null>(null);
    const [expanded, setExpanded] = useState<string | null>(null);

    const refresh = () => {
        router.get(refresh_url, {}, { preserveScroll: true });
    };

    const retry = (job: FailedJobRow) => {
        setBusyUuid(job.uuid);
        router.post(
            job.retry_url,
            {},
            {
                preserveScroll: true,
                onFinish: () => setBusyUuid(null),
            },
        );
    };

    const remove = async (job: FailedJobRow) => {
        const confirmed = await confirmAction({
            title: 'Delete this failed job?',
            description: `Delete failed job "${job.name}" (${job.uuid.slice(0, 8)}…)? This cannot be undone unless you have the payload elsewhere.`,
            confirmLabel: 'Delete job',
        });

        if (!confirmed) {
            return;
        }
        setBusyUuid(job.uuid);
        router.delete(job.delete_url, {
            preserveScroll: true,
            onFinish: () => setBusyUuid(null),
        });
    };

    const backupBadge: BadgeProps['variant'] =
        backups.status === 'ok' ? 'success' : 'warning';
    const queueBadge: BadgeProps['variant'] =
        queue.error !== null
            ? 'danger'
            : queue.pending !== null && queue.pending > 0
              ? 'warning'
              : 'success';

    return (
        <AdminLayout
            title="Operations"
            description="Queue health, failed jobs, backup status and the one-click restore runbook."
            active="operations"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <Card className="p-4">
                        <div className="flex items-center justify-between gap-2">
                            <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                <ServerCog
                                    aria-hidden="true"
                                    className="size-4.5"
                                />
                            </span>
                            <Badge variant={queueBadge}>
                                {queue.error !== null
                                    ? 'Error'
                                    : queue.pending && queue.pending > 0
                                      ? 'Busy'
                                      : 'Healthy'}
                            </Badge>
                        </div>
                        <p className="mt-3 text-[11px] font-semibold tracking-wide text-muted uppercase">
                            Queue
                        </p>
                        <p className="mt-0.5 text-lg font-bold text-ink">
                            {queue.pending === null
                                ? 'Not countable'
                                : `${queue.pending} pending job${queue.pending === 1 ? '' : 's'}`}
                        </p>
                        <p className="mt-1 text-xs break-words text-muted">
                            Connection: {queue.connection}
                            {queue.error ? ` · ${queue.error}` : ''}
                        </p>
                    </Card>

                    <Card className="p-4">
                        <div className="flex items-center justify-between gap-2">
                            <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                <AlertTriangle
                                    aria-hidden="true"
                                    className="size-4.5"
                                />
                            </span>
                            <Badge
                                variant={
                                    failedJobs.total > 0 ? 'danger' : 'success'
                                }
                            >
                                {failedJobs.total > 0
                                    ? 'Needs attention'
                                    : 'All clear'}
                            </Badge>
                        </div>
                        <p className="mt-3 text-[11px] font-semibold tracking-wide text-muted uppercase">
                            Failed jobs
                        </p>
                        <p className="mt-0.5 text-lg font-bold text-ink">
                            {failedJobs.total}
                        </p>
                        <p className="mt-1 text-xs text-muted">
                            Retry a job after fixing the cause (mail, SMS,
                            database).
                        </p>
                    </Card>

                    <Card className="p-4">
                        <div className="flex items-center justify-between gap-2">
                            <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                <DatabaseBackup
                                    aria-hidden="true"
                                    className="size-4.5"
                                />
                            </span>
                            <Badge variant={backupBadge}>
                                {backups.status_label}
                            </Badge>
                        </div>
                        <p className="mt-3 text-[11px] font-semibold tracking-wide text-muted uppercase">
                            Backups
                        </p>
                        <p className="mt-0.5 text-lg font-bold text-ink">
                            {backups.count} backup
                            {backups.count === 1 ? '' : 's'}
                        </p>
                        <p className="mt-1 text-xs break-words text-muted">
                            {backups.latest
                                ? `Latest ${backups.latest.name} · ${backups.latest.created_at_label} (${backups.latest.age_hours}h ago)`
                                : backups.detail}
                        </p>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div className="flex items-center gap-2.5">
                                    <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                        <AlertTriangle
                                            aria-hidden="true"
                                            className="size-4.5"
                                        />
                                    </span>
                                    <div>
                                        <CardTitle className="text-base">
                                            Failed jobs
                                        </CardTitle>
                                        <CardDescription>
                                            Background emails, SMS and
                                            notifications that errored out.
                                        </CardDescription>
                                    </div>
                                </div>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={refresh}
                            >
                                <RefreshCw aria-hidden="true" />
                                Refresh
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {failedJobs.data.length === 0 ? (
                            <EmptyState
                                icon={CheckCircle2}
                                title="No failed jobs"
                                description="The queue is healthy. Failed jobs appear here with retry and delete controls."
                            />
                        ) : (
                            <div className="grid grid-cols-1 gap-3">
                                {failedJobs.data.map((job) => (
                                    <div
                                        key={job.uuid}
                                        className="rounded-xl border border-line px-3.5 py-3"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Badge variant="danger">
                                                        Failed
                                                    </Badge>
                                                    <Badge variant="soft">
                                                        Queue: {job.queue}
                                                    </Badge>
                                                    <span className="text-[11px] text-muted">
                                                        {job.failed_at_label}
                                                    </span>
                                                </div>
                                                <p className="mt-1.5 text-[13px] font-semibold break-all text-ink">
                                                    {job.name}
                                                </p>
                                                <p className="mt-1 font-mono text-[11px] break-all text-muted">
                                                    {job.uuid}
                                                </p>
                                                <p className="mt-2 text-[12.5px] break-words text-danger-700">
                                                    {job.exception_excerpt ||
                                                        'No exception text recorded.'}
                                                </p>
                                            </div>
                                            <div className="flex shrink-0 flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    size="xs"
                                                    variant="secondary"
                                                    disabled={
                                                        busyUuid === job.uuid
                                                    }
                                                    onClick={() => retry(job)}
                                                >
                                                    <RotateCcw aria-hidden="true" />
                                                    {busyUuid === job.uuid
                                                        ? 'Working…'
                                                        : 'Retry'}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="xs"
                                                    variant="outline"
                                                    className="border-danger-200 text-danger-700 hover:bg-danger-50"
                                                    disabled={
                                                        busyUuid === job.uuid
                                                    }
                                                    onClick={() => remove(job)}
                                                >
                                                    <Trash2 aria-hidden="true" />
                                                    Delete
                                                </Button>
                                            </div>
                                        </div>
                                        {job.exception && (
                                            <>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setExpanded(
                                                            expanded ===
                                                                job.uuid
                                                                ? null
                                                                : job.uuid,
                                                        )
                                                    }
                                                    className="mt-2 text-xs font-semibold text-electric-600 hover:underline"
                                                >
                                                    {expanded === job.uuid
                                                        ? 'Hide full trace'
                                                        : 'Show full trace'}
                                                </button>
                                                {expanded === job.uuid && (
                                                    <pre className="mt-2 max-h-80 overflow-auto rounded-lg border border-line bg-surface-subtle p-3 font-mono text-[11px] leading-relaxed whitespace-pre-wrap text-ink-soft">
                                                        {job.exception}
                                                    </pre>
                                                )}
                                            </>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                        <Pagination
                            currentPage={failedJobs.current_page}
                            lastPage={failedJobs.last_page}
                            perPage={failedJobs.per_page}
                            total={failedJobs.total}
                            hrefForPage={(page) =>
                                `/admin/operations?page=${page}`
                            }
                        />
                    </CardContent>
                </Card>

                <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <div className="flex items-center gap-2.5">
                                <span className="flex size-9 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                    <Archive
                                        aria-hidden="true"
                                        className="size-4.5"
                                    />
                                </span>
                                <div>
                                    <CardTitle className="text-base">
                                        Backup status
                                    </CardTitle>
                                    <CardDescription>
                                        Latest backup in{' '}
                                        <span className="font-mono text-[11px]">
                                            {backups.directory}
                                        </span>
                                    </CardDescription>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-3">
                            <Alert
                                variant={
                                    backups.status === 'ok'
                                        ? 'success'
                                        : 'warning'
                                }
                            >
                                {backups.detail}
                            </Alert>
                            {backups.latest ? (
                                <dl className="grid grid-cols-1 gap-2.5 rounded-xl border border-line bg-surface-subtle/50 p-3.5 text-[13px]">
                                    <div className="flex flex-wrap justify-between gap-2">
                                        <dt className="text-muted">Backup</dt>
                                        <dd className="font-mono text-[12px] font-semibold text-ink">
                                            {backups.latest.name}
                                        </dd>
                                    </div>
                                    <div className="flex flex-wrap justify-between gap-2">
                                        <dt className="text-muted">Created</dt>
                                        <dd className="text-ink">
                                            {backups.latest.created_at_label}
                                        </dd>
                                    </div>
                                    <div className="flex flex-wrap justify-between gap-2">
                                        <dt className="text-muted">Size</dt>
                                        <dd className="text-ink">
                                            {backups.latest.size_label}
                                        </dd>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2 border-t border-line pt-2.5">
                                        <dt className="text-muted">Contents</dt>
                                        <dd className="flex flex-wrap gap-1.5">
                                            <Badge
                                                variant={
                                                    backups.latest.has_database
                                                        ? 'success'
                                                        : 'danger'
                                                }
                                            >
                                                Database{' '}
                                                {backups.latest.has_database
                                                    ? '✓'
                                                    : 'missing'}
                                            </Badge>
                                            <Badge
                                                variant={
                                                    backups.latest.has_uploads
                                                        ? 'success'
                                                        : 'warning'
                                                }
                                            >
                                                Uploads{' '}
                                                {backups.latest.has_uploads
                                                    ? '✓'
                                                    : 'missing'}
                                            </Badge>
                                            {backups.latest
                                                .checksums_verified_file && (
                                                <Badge variant="soft">
                                                    SHA256SUMS present
                                                </Badge>
                                            )}
                                        </dd>
                                    </div>
                                    {backups.latest.manifest && (
                                        <div className="border-t border-line pt-2.5">
                                            <dt className="text-muted">
                                                Manifest
                                            </dt>
                                            <dd className="mt-1 font-mono text-[11px] break-words whitespace-pre-wrap text-ink-soft">
                                                {backups.latest.manifest}
                                            </dd>
                                        </div>
                                    )}
                                </dl>
                            ) : (
                                <p className="text-sm text-muted">
                                    {backups.readable
                                        ? 'Run a backup to create the first backup-* folder.'
                                        : 'Make the backup folder visible to the app container or set BACKUP_STATUS_DIR.'}
                                </p>
                            )}
                            <p className="text-xs text-muted">
                                This page reports backup presence and freshness
                                only; it never deletes or restores backups
                                automatically.
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div className="flex items-center gap-2.5">
                                <span className="flex size-9 items-center justify-center rounded-xl bg-warning-50 text-warning-600 ring-1 ring-warning-100">
                                    <ListChecks
                                        aria-hidden="true"
                                        className="size-4.5"
                                    />
                                </span>
                                <div>
                                    <CardTitle className="text-base">
                                        {restore.title}
                                    </CardTitle>
                                    <CardDescription>
                                        Follow in order during an incident.
                                    </CardDescription>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-3">
                            <Alert variant="warning">{restore.warning}</Alert>
                            <ol className="grid grid-cols-1 gap-3">
                                {restore.steps.map((step) => (
                                    <li
                                        key={step.title}
                                        className="rounded-xl border border-line px-3.5 py-3"
                                    >
                                        <p className="text-[13px] font-semibold text-ink">
                                            {step.title}
                                        </p>
                                        <p className="mt-1 text-xs leading-relaxed text-muted">
                                            {step.detail}
                                        </p>
                                        {step.command && (
                                            <div className="mt-2 flex items-start gap-2 rounded-lg border border-line bg-surface-subtle px-2.5 py-2">
                                                <code className="min-w-0 flex-1 font-mono text-[11px] break-all whitespace-pre-wrap text-ink-soft">
                                                    {step.command}
                                                </code>
                                                <Button
                                                    type="button"
                                                    size="xs"
                                                    variant="outline"
                                                    onClick={() =>
                                                        copyText(
                                                            step.command!,
                                                            'Command',
                                                        )
                                                    }
                                                >
                                                    <Copy aria-hidden="true" />
                                                    Copy
                                                </Button>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ol>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AdminLayout>
    );
}
