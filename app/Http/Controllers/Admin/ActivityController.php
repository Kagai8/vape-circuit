<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Support\TablePagination;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'action' => trim((string) $request->query('action', '')),
        ];

        $logs = AdminActivityLog::query()
            ->with('user:id,name,email')
            ->when($filters['q'] !== '', function ($query) use ($filters): void {
                $q = $filters['q'];
                $query->where(function ($inner) use ($q): void {
                    $inner->where('summary', 'ilike', "%{$q}%")
                        ->orWhere('action', 'ilike', "%{$q}%")
                        ->orWhere('subject_type', 'ilike', "%{$q}%")
                        ->orWhereHas('user', fn ($user) => $user->where('email', 'ilike', "%{$q}%")->orWhere('name', 'ilike', "%{$q}%"));
                });
            })
            ->when($filters['action'] !== '', fn ($query) => $query->where('action', $filters['action']))
            ->orderByDesc('id')
            ->paginate(TablePagination::resolve($request))
            ->withQueryString()
            ->through(fn (AdminActivityLog $log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'summary' => $log->summary,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'user_name' => $log->user?->name ?? 'System',
                'user_email' => $log->user?->email,
                'ip_address' => $log->ip_address,
                'properties' => $log->properties,
                'created_at_label' => $log->created_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
            ]);

        $actions = AdminActivityLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->values()
            ->all();

        return Inertia::render('admin/activity/index', [
            'logs' => $logs,
            'filters' => $filters,
            'actions' => $actions,
        ]);
    }
}
