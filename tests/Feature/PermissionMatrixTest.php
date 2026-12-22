<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private User $customer;

    private User $staffTarget;

    private Order $order;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Admin Actor', 'email' => 'admin@vapecircuit.co.ke']);
        $this->admin->assignRole('admin');

        $this->staff = User::factory()->create(['name' => 'Staff Actor', 'email' => 'staff@vapecircuit.co.ke']);
        $this->staff->assignRole('staff');

        $this->staffTarget = User::factory()->create(['name' => 'Staff Target', 'email' => 'target@vapecircuit.co.ke']);
        $this->staffTarget->assignRole('staff');

        $this->customer = User::factory()->create(['name' => 'Customer', 'email' => 'customer@example.com']);

        $this->order = Order::factory()->create(['order_number' => 'VC-MATRIX-01']);

        $product = Product::factory()->withoutDefaultVariant()->create();
        $this->variant = $product->variants()->create([
            'name' => 'Default',
            'sku' => 'VC-MATRIX-SKU',
            'price' => 2500,
            'compare_at_price' => null,
            'stock' => 5,
            'is_active' => true,
            'option_signature' => '',
            'position' => 0,
        ]);
    }

    public function test_role_permission_matrix_matches_the_seeded_roles(): void
    {
        $this->assertEqualsCanonicalizing(
            RolesAndPermissionsSeeder::PERMISSIONS,
            $this->admin->getAllPermissions()->pluck('name')->all(),
        );

        $this->assertEqualsCanonicalizing(
            RolesAndPermissionsSeeder::STAFF_PERMISSIONS,
            $this->staff->getAllPermissions()->pluck('name')->all(),
        );

        $restricted = array_values(array_diff(
            RolesAndPermissionsSeeder::PERMISSIONS,
            RolesAndPermissionsSeeder::STAFF_PERMISSIONS,
        ));

        $this->assertEqualsCanonicalizing(
            ['content.manage', 'products.import', 'settings.manage', 'staff.manage'],
            $restricted,
        );

        foreach (RolesAndPermissionsSeeder::PERMISSIONS as $permission) {
            $this->assertTrue($this->admin->can($permission), "Admin should have {$permission}.");
            $this->assertSame(
                in_array($permission, RolesAndPermissionsSeeder::STAFF_PERMISSIONS, true),
                $this->staff->can($permission),
                "Staff permission mismatch for {$permission}.",
            );
            $this->assertFalse($this->customer->can($permission), "Customer should not have {$permission}.");
        }

        foreach ($restricted as $permission) {
            $this->assertFalse($this->staff->can($permission), "Staff must not have {$permission}.");
        }
    }

    public function test_read_endpoints_follow_the_role_matrix(): void
    {
        $orderUrl = "/admin/orders/{$this->order->order_number}";
        $staffEditUrl = "/admin/staff/{$this->staffTarget->id}/edit";

        $endpoints = [
            ['/admin', 200, 200],
            ['/admin/orders', 200, 200],
            [$orderUrl, 200, 200],
            ['/admin/products', 200, 200],
            ['/admin/products/create', 200, 200],
            ['/admin/categories', 200, 200],
            ['/admin/categories/create', 200, 200],
            ['/admin/attributes', 200, 200],
            ['/admin/attributes/create', 200, 200],
            ['/admin/imports', 200, 403],
            ['/admin/imports/template', 200, 403],
            ['/admin/settings', 200, 403],
            ['/admin/staff', 200, 403],
            ['/admin/staff/create', 200, 403],
            [$staffEditUrl, 200, 403],
        ];

        foreach ($endpoints as [$url, $adminStatus, $staffStatus]) {
            $this->app['auth']->forgetGuards();
            $this->get($url)->assertRedirect('/login');
            $this->actingAs($this->customer)->get($url)->assertForbidden();
            $this->actingAs($this->admin)->get($url)->assertStatus($adminStatus);
            $this->actingAs($this->staff)->get($url)->assertStatus($staffStatus);
        }
    }

    public function test_write_endpoints_follow_the_role_matrix(): void
    {
        $orderUrl = "/admin/orders/{$this->order->order_number}";
        $staffTargetUrl = "/admin/staff/{$this->staffTarget->id}";

        // [method, url, allowed for admin, allowed for staff]
        $endpoints = [
            ['POST', '/admin/products', true, true],
            ['POST', '/admin/categories', true, true],
            ['POST', '/admin/attributes', true, true],
            ['POST', "/admin/variants/{$this->variant->id}/stock", true, true],
            ['POST', "{$orderUrl}/notes", true, true],
            ['PATCH', "{$orderUrl}/status", true, true],
            ['POST', "{$orderUrl}/refund", true, true],
            ['POST', '/admin/imports/preview', true, false],
            ['PUT', '/admin/settings', true, false],
            ['POST', '/admin/staff', true, false],
            ['PUT', $staffTargetUrl, true, false],
        ];

        $cancelUrl = "{$orderUrl}/cancel";

        // Guests are always sent to login and customers are always forbidden.
        foreach ($endpoints as [$method, $url]) {
            $this->call($method, $url, [])->assertRedirect('/login');
        }

        $this->post($cancelUrl)->assertRedirect('/login');

        foreach ($endpoints as [$method, $url]) {
            $this->actingAs($this->customer)->call($method, $url, [])->assertForbidden();
        }

        $this->actingAs($this->customer)->post($cancelUrl)->assertForbidden();

        // Allowed actors reach validation (or the action) and are never refused with 403.
        foreach ($endpoints as [$method, $url, $adminAllowed, $staffAllowed]) {
            $adminResponse = $this->actingAs($this->admin)->call($method, $url, []);
            $this->assertNotSame(403, $adminResponse->status(), "Admin was forbidden from {$method} {$url}.");
            $this->assertLessThan(500, $adminResponse->status(), "Admin hit a server error on {$method} {$url}.");
            $this->assertTrue($adminAllowed);

            $staffResponse = $this->actingAs($this->staff)->call($method, $url, []);
            $this->assertSame($staffAllowed, $staffResponse->status() !== 403, "Unexpected staff access on {$method} {$url}.");

            if (! $staffAllowed) {
                $staffResponse->assertForbidden();
            } else {
                $this->assertLessThan(500, $staffResponse->status(), "Staff hit a server error on {$method} {$url}.");
            }
        }

        // Cancelling an order is allowed for both admin and staff.
        $this->actingAs($this->staff)->post($cancelUrl, ['note' => 'Staff cancel'])->assertRedirect();
        $this->assertSame(Order::STATUS_CANCELLED, $this->order->fresh()->status);
        $this->actingAs($this->admin)->post($cancelUrl, ['note' => 'Admin cancel'])->assertRedirect();
        $this->assertSame(1, User::role('admin')->count());
        $this->assertSame(2, User::role('staff')->count());
    }

    public function test_staff_and_admin_roles_are_not_interchangeable_when_assigning_roles(): void
    {
        $this->assertFalse($this->staff->hasRole('admin'));
        $this->assertTrue($this->staff->hasRole('staff'));
        $this->assertTrue($this->admin->hasRole('admin'));
        $this->assertFalse($this->admin->hasRole('staff'));
        $this->assertFalse($this->customer->hasAnyRole(['admin', 'staff']));

        // Staff cannot reach any staff-management screen to escalate themselves.
        foreach (['/admin/staff', '/admin/staff/create', "/admin/staff/{$this->staff->id}/edit"] as $url) {
            $this->actingAs($this->staff)->get($url)->assertForbidden();
        }

        $response = $this->actingAs($this->staff)->put("/admin/staff/{$this->staff->id}", [
            'name' => $this->staff->name,
            'email' => $this->staff->email,
            'role' => 'admin',
        ]);

        $response->assertForbidden();
        $this->assertFalse($this->staff->fresh()->hasRole('admin'));
    }
}
