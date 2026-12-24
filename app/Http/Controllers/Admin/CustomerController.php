<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\Customers\BulkMessageMail;
use App\Models\CustomerNote;
use App\Models\Order;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Orders\OrderCommunicationService;
use App\Services\Settings\StoreSettings;
use App\Services\Sms\SmsCampaignService;
use App\Support\Kes;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CustomerController extends Controller
{
    private const PAID_STATUSES = [
        Order::STATUS_PAID,
        Order::STATUS_PROCESSING,
        Order::STATUS_DISPATCHED,
        Order::STATUS_DELIVERED,
    ];

    public function index(Request $request, StoreSettings $settings): Response
    {
        $q = trim((string) $request->query('q', ''));

        $rows = Order::query()
            ->when($q !== '', function ($query) use ($q): void {
                $query->where(function ($inner) use ($q): void {
                    $inner->where('customer_name', 'ilike', "%{$q}%")
                        ->orWhere('customer_email', 'ilike', "%{$q}%")
                        ->orWhere('customer_phone', 'ilike', "%{$q}%")
                        ->orWhere('order_number', 'ilike', "%{$q}%");
                });
            })
            ->selectRaw(
                'lower(customer_email) as customer_key, max(customer_name) as customer_name, max(customer_email) as customer_email, max(customer_phone) as customer_phone, count(*) as orders_count, coalesce(sum(case when status in (\'paid\', \'processing\', \'dispatched\', \'delivered\') then total else 0 end), 0) as lifetime_value, max(coalesce(placed_at, created_at)) as last_order_at'
            )
            ->groupByRaw('lower(customer_email)')
            ->orderByRaw('max(coalesce(placed_at, created_at)) desc')
            ->paginate(TablePagination::resolve($request))
            ->withQueryString();

        $emails = $rows->getCollection()
            ->pluck('customer_email')
            ->filter()
            ->values()
            ->all();

        $users = User::query()
            ->whereIn('email', $emails)
            ->get(['id', 'name', 'email'])
            ->keyBy(fn (User $user): string => strtolower($user->email));

        $rows->through(function ($row) use ($users): array {
            $email = (string) $row->customer_email;
            $user = $users->get(strtolower($email));
            $lastOrderAt = $row->last_order_at ? Carbon::parse($row->last_order_at) : null;

            return [
                'customer_key' => (string) $row->customer_key,
                'name' => (string) $row->customer_name,
                'email' => $email,
                'phone' => (string) $row->customer_phone,
                'orders_count' => (int) $row->orders_count,
                'lifetime_value' => (float) $row->lifetime_value,
                'lifetime_value_label' => Kes::format((float) $row->lifetime_value),
                'last_order_at_label' => $lastOrderAt?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
                'has_account' => $user !== null,
                'url' => route('admin.customers.show', ['customer' => $email]),
            ];
        });

        return Inertia::render('admin/customers/index', [
            'customers' => $rows,
            'filters' => ['q' => $q],
            'can_manage' => $request->user()?->can('customers.manage') ?? false,
            'bulk_sms_url' => route('admin.customers.bulk-sms'),
            'bulk_email_url' => route('admin.customers.bulk-email'),
            'sms_configured' => $settings->smsConfigured(),
            'sms_max_length' => (int) config('sms.max_length', 640),
        ]);
    }

    public function show(Request $request, string $customer): Response
    {
        $email = strtolower(trim($customer));

        $orders = Order::query()
            ->whereRaw('lower(customer_email) = ?', [$email])
            ->with('latestPayment')
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->get();

        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($orders->isEmpty() && $user === null) {
            abort(404);
        }

        $latest = $orders->first();
        $displayEmail = $latest?->customer_email ?? $user?->email ?? $customer;
        $name = $latest?->customer_name ?? $user?->name ?? $displayEmail;
        $phone = $latest?->customer_phone ?? '';
        $lifetime = $orders
            ->whereIn('status', self::PAID_STATUSES)
            ->sum(fn (Order $order): float => (float) $order->total);

        $notes = CustomerNote::query()
            ->whereRaw('lower(customer_email) = ?', [$email])
            ->with('author:id,name')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (CustomerNote $note): array => [
                'id' => $note->id,
                'body' => $note->body,
                'author' => $note->author?->name ?? 'System',
                'created_at_label' => $note->created_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
            ])
            ->values()
            ->all();

        $canManage = $request->user()?->can('customers.manage') ?? false;

        return Inertia::render('admin/customers/show', [
            'customer' => [
                'name' => $name,
                'email' => $displayEmail,
                'phone' => $phone,
                'has_account' => $user !== null,
                'account_url' => $user ? route('admin.staff.edit', ['user' => $user]) : null,
                'orders_count' => $orders->count(),
                'lifetime_value' => $lifetime,
                'lifetime_value_label' => Kes::format($lifetime),
                'last_order_at_label' => $latest?->placed_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'first_order_at_label' => $orders->last()?->placed_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
            ],
            'orders' => $orders->map(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'status_label' => $order->statusLabel(),
                'total_label' => Kes::format((float) $order->total),
                'delivery_method' => $order->delivery_method,
                'payment_method' => $order->latestPayment?->provider,
                'payment_status_label' => $order->latestPayment?->statusLabel() ?? 'No payment',
                'placed_at_label' => $order->placed_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
                'url' => route('admin.orders.show', ['order' => $order]),
            ])->values()->all(),
            'notes' => $notes,
            'notes_url' => route('admin.customers.notes.store', ['customer' => $displayEmail]),
            'resend_receipt_url' => route('admin.customers.resend-receipt', ['customer' => $displayEmail]),
            'quick_order_url' => route('admin.orders.create', array_filter([
                'customer_name' => $name,
                'customer_email' => $displayEmail,
                'customer_phone' => $phone !== '' ? $phone : null,
            ])),
            'can_manage' => $canManage,
            'index_url' => route('admin.customers.index'),
        ]);
    }

    public function storeNote(Request $request, string $customer, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:2000'],
        ], [
            'body.required' => 'Write a note before saving.',
        ]);

        $email = strtolower(trim($customer));

        $note = CustomerNote::query()->create([
            'customer_email' => $email,
            'author_id' => $request->user()?->id,
            'body' => trim($validated['body']),
        ]);

        $audit->record($request, 'customer.note_added', "Added a note for {$email}", $note, [
            'customer_email' => $email,
        ]);

        return back()->with('success', 'Customer note saved.');
    }

    public function resendReceipt(Request $request, string $customer, OrderCommunicationService $communications, AuditLogger $audit): RedirectResponse
    {
        $email = strtolower(trim($customer));

        $order = Order::query()
            ->whereRaw('lower(customer_email) = ?', [$email])
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->first();

        if ($order === null) {
            return back()->with('error', 'This customer has no orders to email a receipt for.');
        }

        $result = $communications->resendReceipt($order);

        $audit->record($request, 'customer.receipt_resent', "Resent {$result['kind']} email for {$order->order_number} to {$email}", $order, [
            'order_number' => $order->order_number,
            'kind' => $result['kind'],
        ]);

        return back()->with('success', "Receipt email queued to {$order->customer_email} ({$result['subject']}).");
    }

    public function bulkSms(Request $request, SmsCampaignService $campaigns, AuditLogger $audit): RedirectResponse
    {
        $maxLength = (int) config('sms.max_length', 640);

        $validated = $request->validate([
            'customers' => ['required', 'array', 'min:1', 'max:500'],
            'customers.*' => ['string', 'max:190'],
            'title' => ['nullable', 'string', 'max:120'],
            'message' => ['required', 'string', 'min:3', 'max:'.$maxLength],
        ], [
            'customers.required' => 'Select at least one customer before sending an SMS.',
            'customers.min' => 'Select at least one customer before sending an SMS.',
            'customers.max' => 'Select up to 500 customers at a time.',
            'message.required' => 'Write the SMS message before sending.',
            'message.min' => 'Write a slightly longer SMS message.',
            'message.max' => "Keep the SMS message under {$maxLength} characters.",
            'title.max' => 'Keep the campaign name under 120 characters.',
        ]);

        $selected = $this->resolveSelectedCustomers($validated['customers']);

        if ($selected === []) {
            throw ValidationException::withMessages([
                'customers' => 'None of the selected customers were found. Refresh the page and try again.',
            ]);
        }

        $title = trim((string) ($validated['title'] ?? ''));
        if ($title === '') {
            $title = 'Customer SMS — '.now()->timezone(config('app.timezone'))->format('j M Y');
        }

        $campaign = $campaigns->createForSelectedCustomers(
            $request->user(),
            $title,
            trim($validated['message']),
            array_keys($selected),
        );

        $selectedCount = count($selected);
        $recipientCount = $campaign->total_recipients;
        $skipped = max(0, $selectedCount - $recipientCount);

        $audit->record(
            $request,
            'customer.bulk_sms',
            "Queued SMS campaign “{$campaign->title}” for {$recipientCount} selected customer".($recipientCount === 1 ? '' : 's'),
            $campaign,
            [
                'campaign_id' => $campaign->id,
                'title' => $campaign->title,
                'selected_count' => $selectedCount,
                'recipient_count' => $recipientCount,
                'skipped_count' => $skipped,
            ],
        );

        $message = "SMS campaign “{$campaign->title}” queued for {$recipientCount} recipient".($recipientCount === 1 ? '' : 's').'.';

        if ($skipped > 0) {
            $message .= " {$skipped} selected customer".($skipped === 1 ? ' was' : 's were').' skipped (no valid phone or opted out).';
        }

        return back()->with('success', $message);
    }

    public function bulkEmail(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'customers' => ['required', 'array', 'min:1', 'max:500'],
            'customers.*' => ['string', 'max:190'],
            'subject' => ['required', 'string', 'min:2', 'max:150'],
            'message' => ['required', 'string', 'min:2', 'max:5000'],
        ], [
            'customers.required' => 'Select at least one customer before sending an email.',
            'customers.min' => 'Select at least one customer before sending an email.',
            'customers.max' => 'Select up to 500 customers at a time.',
            'subject.required' => 'Write an email subject before sending.',
            'subject.min' => 'Write a slightly longer email subject.',
            'subject.max' => 'Keep the email subject under 150 characters.',
            'message.required' => 'Write the email message before sending.',
            'message.min' => 'Write a slightly longer email message.',
            'message.max' => 'Keep the email message under 5000 characters.',
        ]);

        $selected = $this->resolveSelectedCustomers($validated['customers']);

        if ($selected === []) {
            throw ValidationException::withMessages([
                'customers' => 'None of the selected customers were found. Refresh the page and try again.',
            ]);
        }

        $subject = trim($validated['subject']);
        $body = trim(str_replace(["\r\n", "\r"], "\n", $validated['message']));
        $queued = 0;
        $failed = 0;

        foreach ($selected as $customer) {
            try {
                Mail::to($customer['email'])->queue(new BulkMessageMail(
                    $customer['name'],
                    $subject,
                    $body,
                ));
                $queued++;
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $audit->record(
            $request,
            'customer.bulk_email',
            "Queued bulk email “{$subject}” for {$queued} selected customer".($queued === 1 ? '' : 's'),
            null,
            [
                'subject' => $subject,
                'selected_count' => count($selected),
                'queued_count' => $queued,
                'failed_count' => $failed,
            ],
        );

        if ($queued === 0) {
            return back()->with('error', 'Email could not be queued for the selected customers. Check the mail settings and try again.');
        }

        if ($failed > 0) {
            return back()->with('warning', "Email queued for {$queued} customer".($queued === 1 ? '' : 's').", but {$failed} could not be queued. Subject: “{$subject}”.");
        }

        return back()->with(
            'success',
            "Email queued for {$queued} customer".($queued === 1 ? '' : 's')." with subject “{$subject}”. Emails can take a minute and may land in Spam/Junk — ask customers to check there.",
        );
    }

    /**
     * @param  array<int, mixed>  $keys
     * @return array<string, array{email: string, name: string, phone: string}>
     */
    private function resolveSelectedCustomers(array $keys): array
    {
        $emails = array_values(array_unique(array_filter(array_map(
            static fn ($key): string => strtolower(trim((string) $key)),
            $keys,
        ), static fn (string $email): bool => $email !== '')));

        if ($emails === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($emails), '?'));

        $orders = Order::query()
            ->whereRaw("lower(customer_email) in ({$placeholders})", $emails)
            ->orderByRaw('coalesce(placed_at, created_at) desc')
            ->orderByDesc('id')
            ->get(['customer_email', 'customer_name', 'customer_phone']);

        $customers = [];

        foreach ($orders as $order) {
            $email = trim((string) $order->customer_email);
            $key = strtolower($email);

            if ($key === '' || isset($customers[$key])) {
                continue;
            }

            $customers[$key] = [
                'email' => $email,
                'name' => trim((string) $order->customer_name),
                'phone' => trim((string) $order->customer_phone),
            ];
        }

        return $customers;
    }
}
