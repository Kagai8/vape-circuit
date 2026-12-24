<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\Enquiries\EnquiryReplyMail;
use App\Models\Enquiry;
use App\Models\EnquiryReply;
use App\Models\User;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EnquiryController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
        ];

        $query = Enquiry::query()->withCount('replies');

        if ($filters['q'] !== '') {
            $needle = '%'.$filters['q'].'%';
            $query->where(function ($inner) use ($needle): void {
                $inner->where('name', 'ilike', $needle)
                    ->orWhere('email', 'ilike', $needle)
                    ->orWhere('subject', 'ilike', $needle)
                    ->orWhere('message', 'ilike', $needle);
            });
        }

        if (! in_array($filters['status'], Enquiry::STATUSES, true)) {
            $filters['status'] = '';
        } else {
            $query->status($filters['status']);
        }

        $counts = Enquiry::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $enquiries = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(TablePagination::resolve($request))
            ->withQueryString()
            ->through(fn (Enquiry $enquiry): array => [
                'id' => $enquiry->id,
                'name' => $enquiry->name,
                'email' => $enquiry->email,
                'phone' => $enquiry->phone,
                'subject' => $enquiry->subject,
                'status' => $enquiry->status,
                'status_label' => Enquiry::statusLabelFor($enquiry->status),
                'replies_count' => (int) ($enquiry->replies_count ?? 0),
                'created_at_label' => $enquiry->created_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'replied_at_label' => $enquiry->replied_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'url' => route('admin.enquiries.show', ['enquiry' => $enquiry]),
            ]);

        return Inertia::render('admin/enquiries/index', [
            'enquiries' => $enquiries,
            'filters' => $filters,
            'statuses' => collect(Enquiry::STATUSES)
                ->map(fn (string $status): array => [
                    'value' => $status,
                    'label' => Enquiry::statusLabelFor($status),
                ])
                ->all(),
            'counts' => [
                'all' => (int) $counts->sum(),
                'new' => (int) ($counts[Enquiry::STATUS_NEW] ?? 0),
                'replied' => (int) ($counts[Enquiry::STATUS_REPLIED] ?? 0),
                'closed' => (int) ($counts[Enquiry::STATUS_CLOSED] ?? 0),
            ],
        ]);
    }

    public function show(Enquiry $enquiry): Response
    {
        $enquiry->load(['replies.user:id,name', 'repliedBy:id,name']);

        return Inertia::render('admin/enquiries/show', [
            'enquiry' => [
                'id' => $enquiry->id,
                'name' => $enquiry->name,
                'email' => $enquiry->email,
                'phone' => $enquiry->phone,
                'subject' => $enquiry->subject,
                'message' => $enquiry->message,
                'status' => $enquiry->status,
                'status_label' => Enquiry::statusLabelFor($enquiry->status),
                'created_at_label' => $enquiry->created_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'replied_at_label' => $enquiry->replied_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'replied_by_name' => $enquiry->repliedBy?->name,
                'replies' => $enquiry->replies->map(fn (EnquiryReply $reply): array => [
                    'id' => $reply->id,
                    'subject' => $reply->subject,
                    'body' => $reply->body,
                    'user_name' => $reply->user?->name,
                    'created_at_label' => $reply->created_at
                        ?->timezone(config('app.timezone'))
                        ->format('j M Y, g:ia'),
                ])->values()->all(),
            ],
            'statuses' => collect(Enquiry::STATUSES)
                ->map(fn (string $status): array => [
                    'value' => $status,
                    'label' => Enquiry::statusLabelFor($status),
                ])
                ->all(),
            'indexUrl' => route('admin.enquiries.index'),
        ]);
    }

    public function reply(Request $request, Enquiry $enquiry): RedirectResponse
    {
        $subjectInput = $request->input('subject');

        if (! is_string($subjectInput) || trim($subjectInput) === '') {
            $request->merge(['subject' => "Re: {$enquiry->subject}"]);
        }

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'min:2', 'max:10000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $reply = DB::transaction(function () use ($enquiry, $validated, $user): EnquiryReply {
            $reply = $enquiry->replies()->create([
                'user_id' => $user->id,
                'subject' => trim($validated['subject']),
                'body' => trim($validated['body']),
            ]);

            $enquiry->forceFill([
                'status' => Enquiry::STATUS_REPLIED,
                'replied_at' => now(),
                'replied_by_id' => $user->id,
                'reply_body' => trim($validated['body']),
            ])->save();

            return $reply;
        });

        Mail::to($enquiry->email)->queue(new EnquiryReplyMail($enquiry->fresh(), $reply));

        return back()->with('success', "Reply sent to {$enquiry->email}.");
    }

    public function updateStatus(Request $request, Enquiry $enquiry): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(Enquiry::STATUSES)],
        ]);

        $enquiry->status = $validated['status'];
        $enquiry->save();

        return back()->with('success', 'Enquiry marked as '.Enquiry::statusLabelFor($enquiry->status).'.');
    }
}
