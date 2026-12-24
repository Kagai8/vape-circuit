<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerNote;
use App\Models\Order;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Orders\OrderCommunicationService;
use App\Support\Kes;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    private const PAID_STATUSES = [
        Order::STATUS_PAID,
        Order::STATUS_PROCESSING,
        Order::STATUS_DISPATCHED,
        Order::STATUS_DELIVERED,
    ];

    public function index(Request $request): Response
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
}
