<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_seeder_creates_admin_and_staff_roles_with_expected_permissions(): void
    {
        $admin = Role::findByName('admin', 'web');
        $staff = Role::findByName('staff', 'web');

        $this->assertCount(2, Role::all());
        $this->assertEqualsCanonicalizing(
            RolesAndPermissionsSeeder::PERMISSIONS,
            Permission::query()->pluck('name')->all(),
        );

        foreach (RolesAndPermissionsSeeder::PERMISSIONS as $permission) {
            $this->assertTrue($admin->hasPermissionTo($permission));
        }

        foreach (RolesAndPermissionsSeeder::STAFF_PERMISSIONS as $permission) {
            $this->assertTrue($staff->hasPermissionTo($permission));
        }

        foreach (['audit.view', 'content.manage', 'settings.manage', 'staff.manage', 'products.import'] as $restricted) {
            $this->assertFalse($staff->hasPermissionTo($restricted));
        }

        $this->assertCount(18, RolesAndPermissionsSeeder::PERMISSIONS);
        $this->assertCount(13, RolesAndPermissionsSeeder::STAFF_PERMISSIONS);
    }

    public function test_guests_are_redirected_from_the_admin_workspace(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_unverified_admins_are_sent_to_email_verification(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('admin');

        $this->actingAs($user)
            ->get('/admin')
            ->assertRedirect('/email/verify');
    }

    public function test_customers_without_a_role_receive_a_403_error_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('errors/403')
                ->where('auth.user.id', $user->id));
    }

    public function test_admin_can_view_the_admin_workspace(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $this->actingAs($user)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/index')
                ->where('access.roles', ['admin'])
                ->has('access.permissions', count(RolesAndPermissionsSeeder::PERMISSIONS))
                ->where('auth.user.roles', ['admin'])
                ->has('auth.user.permissions', count(RolesAndPermissionsSeeder::PERMISSIONS)));
    }

    public function test_staff_can_view_the_admin_workspace_with_limited_permissions(): void
    {
        $user = User::factory()->create();
        $user->assignRole('staff');

        $this->actingAs($user)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/index')
                ->where('access.roles', ['staff'])
                ->has('access.permissions', count(RolesAndPermissionsSeeder::STAFF_PERMISSIONS)));
    }

    public function test_make_admin_command_creates_a_verified_administrator(): void
    {
        $this->artisan('app:make-admin', [
            'email' => 'Boss@Example.com',
            '--name' => 'System Boss',
            '--password' => 'Circuit2026',
        ])->assertSuccessful();

        $user = User::query()->where('email', 'boss@example.com')->firstOrFail();

        $this->assertSame('System Boss', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('admin'));
        $this->assertTrue(Hash::check('Circuit2026', $user->password));
    }

    public function test_make_admin_command_generates_a_password_when_none_is_given(): void
    {
        $this->artisan('app:make-admin', ['email' => 'generated@example.com'])
            ->expectsOutputToContain('Generated password')
            ->assertSuccessful();

        $user = User::query()->where('email', 'generated@example.com')->firstOrFail();

        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('admin'));
        $this->assertNotSame('', $user->password);
    }

    public function test_make_admin_command_promotes_and_verifies_an_existing_user(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'existing@example.com']);

        $this->artisan('app:make-admin', ['email' => 'existing@example.com'])
            ->expectsOutputToContain('Promoted existing account')
            ->assertSuccessful();

        $user->refresh();

        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('admin'));
    }

    public function test_make_admin_command_rejects_invalid_input(): void
    {
        $this->artisan('app:make-admin', ['email' => 'not-an-email'])
            ->expectsOutputToContain('Provide a valid email address.')
            ->assertFailed();

        $this->artisan('app:make-admin', [
            'email' => 'short@example.com',
            '--password' => 'short',
        ])
            ->expectsOutputToContain('The password must be at least 8 characters long.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'short@example.com']);
    }
}
