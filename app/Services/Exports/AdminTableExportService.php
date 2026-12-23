<?php

namespace App\Services\Exports;

use App\Models\AdminActivityLog;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\ProductVariant;
use App\Models\SmsCampaign;
use App\Models\User;
use App\Support\Kes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class AdminTableExportService
{
    /**
     * @return array<string, string>
     */
    public const PERMISSIONS = [
        'orders' => 'orders.view',
        'products' => 'products.view',
        'stock' => 'stock.adjust',
        'categories' => 'categories.view',
        'attributes' => 'products.view',
        'customers' => 'customers.view',
        'enquiries' => 'enquiries.view',
        'staff' => 'staff.manage',
        'activity' => 'audit.view',
        'imports' => 'products.import',
        'pages' => 'content.manage',
        'sms' => 'settings.manage',
        'reports' => 'reports.view',
    ];

    /**
     * @return array{title: string, filename: string, headers: list<string>, rows: list<list<string|int|float|null>>, meta: array<string, string>}
     */
    public function build(string $table, Request $request): array
    {
        return match ($table) {
            'orders' => $this->orders($request),
            'products' => $this->products($request),
            'stock' => $this->stock($request),
            'categories' => $this->categories(),
            'attributes' => $this->attributes(),
            'customers' => $this->customers($request),
            'enquiries' => $this->enquiries($request),
            'staff' => $this->staff(),
            'activity' => $this->activity($request),
            'imports' => $this->imports(),
            'pages' => $this->pages(),
            'sms' => $this->sms(),
            'reports' => $this->reports($request),
            default => abort(404),
        };
    }

    private function formatDate($value): string
    {
        return $value ? $value->timezone(config('app.timezone'))->format('j M Y, g:ia') : '';
    }

    /**
     * @return array{title: string, filename: string, headers: list<string>, rows: list<list<string|int|float|null>>, meta: array<string, string>}
     */
    private function orders(Request $request): array
    {
        $status = trim((string) $request->query('status', ''));
        $q = trim((string) $request->query('q', ''));

        $rows = Order::query()
            ->with('latestPayment')
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($q !== '', function (Builder $query) use ($q): void {
                $needle = "%{$q}%";
                $query->where(function (Builder $inner) use ($needle): void {
                    $inner->where('order_number', 'ilike', $needle)
                        ->orWhere('customer_name', 'ilike', $needle)
                        ->orWhere('customer_email', 'ilike', $needle)
                        ->orWhere('customer_phone', 'ilike', $needle);
                });
            })
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Order $order): array => [
                $order->order_number,
                $order->placed_at?->timezone(config('app.timezone'))->format('j M Y, g:ia') ?? '',
                $order->customer_name,
                $order->customer_email,
                $order->customer_phone ?? '',
                $order->statusLabel(),
                $order->isPickup() ? 'Pickup' : 'Delivery',
                $order->paymentMethodLabel(),
                $order->latestPayment?->statusLabel() ?? 'No payment',
                $order->latestPayment?->reference ?? '',
                Kes::format((float) $order->subtotal),
                Kes::format((float) $order->delivery_fee),
                Kes::format((float) $order->total),
            ])
            ->values()
            ->all();

        return [
            'title' => 'Orders',
            'filename' => 'vape-circuit-orders-'.now()->format('Y-m-d'),
            'headers' => ['Order', 'Placed', 'Customer', 'Email', 'Phone', 'Status', 'Fulfilment', 'Payment method', 'Payment status', 'Payment reference', 'Subtotal', 'Delivery fee', 'Total'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia').($status !== '' ? ' · Status: '.Order::statusLabelFor($status) : '')],
        ];
    }

    /**
     * @return array{title: string, filename: string, headers: list<string>, rows: list<list<string|int|float|null>>, meta: array<string, string>}
     */
    private function products(Request $request): array
    {
        $rows = Product::query()
            ->with(['category:id,name', 'images'])
            ->withMin('activeVariants as min_price', 'price')
            ->withMax('activeVariants as max_price', 'price')
            ->withSum('activeVariants as total_stock', 'stock')
            ->withCount('activeVariants as active_variants_count')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product): array => [
                $product->name,
                $product->category?->name ?? '',
                $product->status === Product::STATUS_PUBLISHED ? 'Published' : 'Draft',
                $product->is_featured ? 'Yes' : 'No',
                Kes::format((float) ($product->min_price ?? 0)),
                Kes::format((float) ($product->max_price ?? $product->min_price ?? 0)),
                (int) ($product->active_variants_count ?? 0),
                (int) ($product->total_stock ?? 0),
                (int) ($product->total_stock ?? 0) <= 0 ? 'Out of stock' : ((int) ($product->total_stock ?? 0) <= 5 ? 'Low stock' : 'In stock'),
                $this->formatDate($product->updated_at),
            ])
            ->values()
            ->all();

        return [
            'title' => 'Products',
            'filename' => 'vape-circuit-products-'.now()->format('Y-m-d'),
            'headers' => ['Product', 'Category', 'Status', 'Featured', 'Min price', 'Max price', 'Variants', 'Total stock', 'Stock state', 'Updated'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia')],
        ];
    }

    /**
     * @return array{title: string, filename: string, headers: list<string>, rows: list<list<string|int|float|null>>, meta: array<string, string>}
     */
    private function stock(Request $request): array
    {
        $state = (string) $request->query('state', '');
        $q = trim((string) $request->query('q', ''));

        $rows = ProductVariant::query()
            ->with('product:id,name')
            ->whereHas('product')
            ->when($q !== '', function (Builder $query) use ($q): void {
                $needle = "%{$q}%";
                $query->where(function (Builder $inner) use ($needle): void {
                    $inner->where('sku', 'ilike', $needle)
                        ->orWhereHas('product', fn (Builder $product) => $product->where('name', 'ilike', $needle));
                });
            })
            ->when($state === 'out', fn (Builder $query) => $query->where('is_active', true)->where('stock', '<=', 0))
            ->when($state === 'low', fn (Builder $query) => $query->where('is_active', true)->where('stock', '>', 0)->whereColumn('stock', '<=', 'low_stock_threshold'))
            ->when($state === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->orderBy('product_id')
            ->orderBy('position')
            ->get()
            ->map(fn (ProductVariant $variant): array => [
                $variant->product?->name ?? '',
                $variant->name ?? 'Standard',
                $variant->sku,
                Kes::format((float) $variant->price),
                (int) $variant->stock,
                (int) $variant->low_stock_threshold,
                ! $variant->is_active ? 'Inactive' : ($variant->stock <= 0 ? 'Out of stock' : ($variant->stock <= $variant->low_stock_threshold ? 'Low stock' : 'In stock')),
            ])
            ->values()
            ->all();

        return [
            'title' => 'Stock',
            'filename' => 'vape-circuit-stock-'.now()->format('Y-m-d'),
            'headers' => ['Product', 'Variant', 'SKU', 'Price', 'Stock', 'Low stock threshold', 'State'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia')],
        ];
    }

    /**
     * @return array{title: string, filename: string, headers: list<string>, rows: list<list<string|int|float|null>>, meta: array<string, string>}
     */
    private function categories(): array
    {
        $rows = Category::query()
            ->with('parent:id,name')
            ->withCount('products')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => [
                $category->name,
                $category->parent?->name ?? '',
                $category->slug,
                $category->is_active ? 'Active' : 'Inactive',
                (int) $category->products_count,
                $this->formatDate($category->updated_at),
            ])
            ->values()
            ->all();

        return [
            'title' => 'Categories',
            'filename' => 'vape-circuit-categories-'.now()->format('Y-m-d'),
            'headers' => ['Category', 'Parent', 'Slug', 'Status', 'Products', 'Updated'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia')],
        ];
    }

    private function attributes(): array
    {
        $rows = Attribute::query()->orderBy('name')->get()->map(fn (Attribute $attribute): array => [
            $attribute->name,
            $attribute->slug,
            $attribute->type,
            $attribute->is_filterable ? 'Yes' : 'No',
            $this->formatDate($attribute->updated_at),
        ])->values()->all();

        return [
            'title' => 'Attributes',
            'filename' => 'vape-circuit-attributes-'.now()->format('Y-m-d'),
            'headers' => ['Attribute', 'Slug', 'Type', 'Filterable', 'Updated'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia')],
        ];
    }

    private function customers(Request $request): array
    {
        $q = trim((string) $request->query('q', ''));

        $rows = Customer::query()
            ->withCount('orders')
            ->withSum('orders as lifetime_value', 'total')
            ->when($q !== '', function (Builder $query) use ($q): void {
                $needle = "%{$q}%";
                $query->where(function (Builder $inner) use ($needle): void {
                    $inner->where('name', 'ilike', $needle)
                        ->orWhere('email', 'ilike', $needle)
                        ->orWhere('phone', 'ilike', $needle);
                });
            })
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (Customer $customer): array => [
                $customer->name,
                $customer->email,
                $customer->phone ?? '',
                $customer->user_id !== null ? 'Account' : 'Guest only',
                (int) $customer->orders_count,
                Kes::format((float) ($customer->lifetime_value ?? 0)),
                $this->formatDate($customer->created_at),
            ])
            ->values()
            ->all();

        return [
            'title' => 'Customers',
            'filename' => 'vape-circuit-customers-'.now()->format('Y-m-d'),
            'headers' => ['Customer', 'Email', 'Phone', 'Type', 'Orders', 'Total spent', 'Joined'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia')],
        ];
    }

    private function enquiries(Request $request): array
    {
        $status = trim((string) $request->query('status', ''));

        $rows = Enquiry::query()
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Enquiry $enquiry): array => [
                $enquiry->name,
                $enquiry->email,
                $enquiry->phone ?? '',
                $enquiry->subject,
                ucfirst($enquiry->status),
                $enquiry->message,
                $this->formatDate($enquiry->created_at),
            ])
            ->values()
            ->all();

        return [
            'title' => 'Enquiries',
            'filename' => 'vape-circuit-enquiries-'.now()->format('Y-m-d'),
            'headers' => ['Name', 'Email', 'Phone', 'Subject', 'Status', 'Message', 'Received'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia')],
        ];
    }

    private function staff(): array
    {
        $rows = User::query()->with('roles')->orderBy('name')->get()->map(fn (User $user): array => [
            $user->name,
            $user->email,
            $user->roles->pluck('name')->map(fn (string $role): string => ucfirst($role))->implode(', '),
            $user->email_verified_at ? 'Verified' : 'Unverified',
            $this->formatDate($user->created_at),
        ])->values()->all();

        return [
            'title' => 'Staff & users',
            'filename' => 'vape-circuit-staff-'.now()->format('Y-m-d'),
            'headers' => ['Name', 'Email', 'Roles', 'Email status', 'Joined'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia')],
        ];
    }

    private function activity(Request $request): array
    {
        $q = trim((string) $request->query('q', ''));

        $rows = AdminActivityLog::query()
            ->with('user:id,name,email')
            ->when($q !== '', fn (Builder $query) => $query->where('summary', 'ilike', "%{$q}%"))
            ->orderByDesc('id')
            ->limit(5000)
            ->get()
            ->map(fn (AdminActivityLog $log): array => [
                $this->formatDate($log->created_at),
                $log->user?->name ?? 'System',
                $log->action,
                $log->summary,
                $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '',
                $log->ip_address ?? '',
            ])
            ->values()
            ->all();

        return [
            'title' => 'Activity log',
            'filename' => 'vape-circuit-activity-'.now()->format('Y-m-d'),
            'headers' => ['When', 'User', 'Action', 'Summary', 'Subject', 'IP'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia').' · Latest 5,000 entries'],
        ];
    }

    private function imports(): array
    {
        $rows = ProductImport::query()
            ->with('user:id,name')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ProductImport $import): array => [
                $import->filename,
                $import->user?->name ?? 'System',
                ucfirst($import->mode),
                ucfirst($import->status),
                (int) $import->total_rows,
                (int) $import->created_count,
                (int) $import->updated_count,
                (int) $import->failed_count,
                $this->formatDate($import->created_at),
            ])
            ->values()
            ->all();

        return [
            'title' => 'Import history',
            'filename' => 'vape-circuit-imports-'.now()->format('Y-m-d'),
            'headers' => ['File', 'Uploaded by', 'Mode', 'Status', 'Rows', 'Created', 'Updated', 'Failed', 'Uploaded'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia')],
        ];
    }

    private function pages(): array
    {
        $rows = Page::query()->orderBy('title')->get()->map(fn (Page $page): array => [
            $page->title,
            $page->slug,
            $page->is_published ? 'Published' : 'Draft',
            $this->formatDate($page->updated_at),
        ])->values()->all();

        return [
            'title' => 'Content pages',
            'filename' => 'vape-circuit-pages-'.now()->format('Y-m-d'),
            'headers' => ['Page', 'Slug', 'Status', 'Updated'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia')],
        ];
    }

    private function sms(): array
    {
        $rows = SmsCampaign::query()
            ->with('user:id,name')
            ->orderByDesc('id')
            ->get()
            ->map(fn (SmsCampaign $campaign): array => [
                $campaign->title,
                $campaign->audience,
                ucfirst($campaign->status),
                (int) $campaign->total_recipients,
                (int) $campaign->sent_count,
                (int) $campaign->failed_count,
                $campaign->user?->name ?? 'System',
                $this->formatDate($campaign->created_at),
            ])
            ->values()
            ->all();

        return [
            'title' => 'SMS campaigns',
            'filename' => 'vape-circuit-sms-campaigns-'.now()->format('Y-m-d'),
            'headers' => ['Campaign', 'Audience', 'Status', 'Recipients', 'Sent', 'Failed', 'Created by', 'Created'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia')],
        ];
    }

    private function reports(Request $request): array
    {
        $from = $request->query('from');
        $to = $request->query('to');

        $rows = Order::query()
            ->whereNotNull('paid_at')
            ->when($from, fn (Builder $query) => $query->whereDate('paid_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('paid_at', '<=', $to))
            ->orderBy('paid_at')
            ->get()
            ->map(fn (Order $order): array => [
                $order->order_number,
                $this->formatDate($order->paid_at),
                $order->customer_name,
                $order->paymentMethodLabel(),
                $order->isPickup() ? 'Pickup' : 'Delivery',
                Kes::format((float) $order->subtotal),
                Kes::format((float) $order->delivery_fee),
                Kes::format((float) $order->total),
                $order->statusLabel(),
            ])
            ->values()
            ->all();

        return [
            'title' => 'Sales report',
            'filename' => 'vape-circuit-sales-report-'.now()->format('Y-m-d'),
            'headers' => ['Order', 'Paid at', 'Customer', 'Payment method', 'Fulfilment', 'Subtotal', 'Delivery fee', 'Total', 'Status'],
            'rows' => $rows,
            'meta' => ['Generated '.now()->format('j M Y, g:ia').($from ? " · From {$from}" : '').($to ? " · To {$to}" : '')],
        ];
    }
}
