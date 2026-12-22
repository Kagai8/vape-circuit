<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(string $name = 'Amina Otieno', string $email = 'amina@vapecircuit.co.ke'): User
    {
        $admin = User::factory()->create(['name' => $name, 'email' => $email]);
        $admin->assignRole('admin');

        return $admin;
    }

    private function staff(string $name = 'Kevin Mwangi', string $email = 'kevin@vapecircuit.co.ke'): User
    {
        $staff = User::factory()->create(['name' => $name, 'email' => $email]);
        $staff->assignRole('staff');

        return $staff;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function createPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Faith Wanjiru',
            'email' => 'Faith@VapeCircuit.co.ke ',
            'password' => 'Circuit2026',
            'password_confirmation' => 'Circuit2026',
            'role' => 'staff',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function updatePayload(User $user, array $overrides = []): array
    {
        return array_merge([
            'name' => $user->name,
            'email' => $user->email,
            'password' => '',
            'password_confirmation' => '',
            'role' => $user->hasRole('admin') ? 'admin' : 'staff',
        ], $overrides);
    }

    public function test_guests_are_redirected_and_non_admins_are_forbidden_from_staff_management(): void
    {
        $target = $this->staff();

        $this->get('/admin/staff')->assertRedirect('/login');
        $this->get('/admin/staff/create')->assertRedirect('/login');
        $this->post('/admin/staff', $this->createPayload())->assertRedirect('/login');
        $this->get("/admin/staff/{$target->id}/edit")->assertRedirect('/login');
        $this->put("/admin/staff/{$target->id}", $this->updatePayload($target))->assertRedirect('/login');

        $customer = User::factory()->create();
        $staff = $this->staff('Other Staff', 'other@vapecircuit.co.ke');

        foreach ([$customer, $staff] as $actor) {
            $this->actingAs($actor)->get('/admin/staff')->assertForbidden();
            $this->actingAs($actor)->get('/admin/staff/create')->assertForbidden();
            $this->actingAs($actor)
                ->post('/admin/staff', $this->createPayload(['email' => 'new-'.$actor->id.'@example.com']))
                ->assertForbidden();
            $this->actingAs($actor)->get("/admin/staff/{$target->id}/edit")->assertForbidden();
            $this->actingAs($actor)
                ->put("/admin/staff/{$target->id}", $this->updatePayload($target, ['name' => 'Hijacked']))
                ->assertForbidden();
        }

        $this->assertSame('Kevin Mwangi', $target->fresh()->name);
        $this->assertDatabaseMissing('users', ['email' => 'faith@vapecircuit.co.ke']);
    }

    public function test_admin_can_create_staff_and_admin_accounts(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/admin/staff/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/staff/form')
                ->where('member', null)
                ->has('roles', 2)
                ->where('roles.0.value', 'staff')
                ->where('roles.1.value', 'admin'));

        $this->actingAs($admin)
            ->post('/admin/staff', $this->createPayload())
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('success', 'Created Staff account for Faith Wanjiru (faith@vapecircuit.co.ke).');

        $staffMember = User::query()->where('email', 'faith@vapecircuit.co.ke')->firstOrFail();
        $this->assertSame('Faith Wanjiru', $staffMember->name);
        $this->assertNotNull($staffMember->email_verified_at);
        $this->assertTrue($staffMember->hasRole('staff'));
        $this->assertFalse($staffMember->hasRole('admin'));
        $this->assertTrue(Hash::check('Circuit2026', $staffMember->password));

        $this->actingAs($admin)
            ->post('/admin/staff', $this->createPayload([
                'name' => 'Daniel Kiptoo',
                'email' => 'daniel@vapecircuit.co.ke',
                'password' => 'Manager2026',
                'password_confirmation' => 'Manager2026',
                'role' => 'admin',
            ]))
            ->assertRedirect('/admin/staff')
            ->assertSessionHas('success', 'Created Administrator account for Daniel Kiptoo (daniel@vapecircuit.co.ke).');

        $newAdmin = User::query()->where('email', 'daniel@vapecircuit.co.ke')->firstOrFail();
        $this->assertTrue($newAdmin->hasRole('admin'));
        $this->assertFalse($newAdmin->hasRole('staff'));
        $this->assertTrue(Hash::check('Manager2026', $newAdmin->password));

        // New accounts can immediately sign in to the admin workspace.
        $this->actingAs($newAdmin)->get('/admin')->assertOk();
    }

    public function test_staff_creation_validates_input(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from('/admin/staff/create')
            ->post('/admin/staff', [
                'name' => '',
                'email' => $admin->email,
                'password' => 'short',
                'password_confirmation' => 'short',
                'role' => 'superuser',
            ])
            ->assertRedirect('/admin/staff/create')
            ->assertSessionHasErrors(['name', 'email', 'password', 'role'])
            ->assertSessionHasErrors([
                'name' => 'Enter the team member’s name.',
                'email' => 'An account already uses this email address.',
                'role' => 'The role must be admin or staff.',
            ]);

        $this->actingAs($admin)
            ->from('/admin/staff/create')
            ->post('/admin/staff', [
                'name' => 'Faith Wanjiru',
                'email' => 'faith@vapecircuit.co.ke',
                'password' => 'Circuit2026',
                'password_confirmation' => 'Circuit2027',
                'role' => '',
            ])
            ->assertRedirect('/admin/staff/create')
            ->assertSessionHasErrors(['password', 'role'])
            ->assertSessionHasErrors(['role' => 'Choose an admin or staff role.']);

        $this->actingAs($admin)
            ->from('/admin/staff/create')
            ->post('/admin/staff', [
                'name' => 'Faith Wanjiru',
                'email' => 'not-an-email',
                'password' => 'Circuit2026',
                'password_confirmation' => 'Circuit2026',
                'role' => 'staff',
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame(1, User::query()->count());
    }

    public function test_staff_index_lists_only_team_accounts_with_filters_and_stats(): void
    {
        $admin = $this->admin('Amina Otieno', 'amina@vapecircuit.co.ke');
        $staff = $this->staff('Kevin Mwangi', 'kevin@vapecircuit.co.ke');
        $this->staff('Faith Wanjiru', 'faith@vapecircuit.co.ke');
        User::factory()->create(['name' => 'Customer Person', 'email' => 'customer@example.com']);

        $this->actingAs($admin)
            ->get('/admin/staff')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/staff/index')
                ->has('staff.data', 3)
                ->where('stats.admins', 1)
                ->where('stats.staff', 2)
                ->where('filters.q', '')
                ->where('filters.role', '')
                ->where('staff.data.0.name', 'Amina Otieno')
                ->where('staff.data.0.role', 'admin')
                ->where('staff.data.0.role_label', 'Administrator')
                ->where('staff.data.0.is_self', true)
                ->where('staff.data.0.email_verified', true)
                ->where('staff.data.0.edit_url', route('admin.staff.edit', ['user' => $admin->id]))
                ->where('staff.data.1.name', 'Faith Wanjiru')
                ->where('staff.data.1.role', 'staff')
                ->where('staff.data.1.role_label', 'Staff')
                ->where('staff.data.1.is_self', false)
                ->where('staff.data.2.name', 'Kevin Mwangi')
                ->whereType('staff.data.0.created_at_label', 'string'));

        $this->actingAs($admin)
            ->get('/admin/staff?role=staff')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.role', 'staff')
                ->has('staff.data', 2)
                ->where('staff.data.0.name', 'Faith Wanjiru')
                ->where('staff.data.1.id', $staff->id));

        $this->actingAs($admin)
            ->get('/admin/staff?q=kevin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.q', 'kevin')
                ->has('staff.data', 1)
                ->where('staff.data.0.id', $staff->id));

        $this->actingAs($admin)
            ->get('/admin/staff?q=customer')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('staff.data', 0));

        $this->actingAs($admin)
            ->get('/admin/staff?role=owner')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.role', '')
                ->has('staff.data', 3));
    }

    public function test_admin_can_edit_names_emails_roles_and_optional_passwords(): void
    {
        $admin = $this->admin();
        $adminTwo = $this->admin('Daniel Kiptoo', 'daniel@vapecircuit.co.ke');
        $staff = $this->staff();
        $originalHash = $staff->password;

        $this->actingAs($admin)
            ->get("/admin/staff/{$staff->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/staff/form')
                ->where('member.id', $staff->id)
                ->where('member.name', 'Kevin Mwangi')
                ->where('member.email', 'kevin@vapecircuit.co.ke')
                ->where('member.role', 'staff')
                ->where('member.role_label', 'Staff')
                ->where('member.is_self', false)
                ->where('member.is_last_admin', false)
                ->where('member.role_locked', false)
                ->has('roles', 2));

        // Update profile details without touching the password, promoting to admin.
        $this->actingAs($admin)
            ->put("/admin/staff/{$staff->id}", $this->updatePayload($staff, [
                'name' => 'Kevin M. Mwangi',
                'email' => '  Kevin.M@VapeCircuit.co.ke ',
                'role' => 'admin',
            ]))
            ->assertRedirect("/admin/staff/{$staff->id}/edit")
            ->assertSessionHas('success', 'Account for Kevin M. Mwangi saved (Administrator).');

        $staff->refresh();
        $this->assertSame('Kevin M. Mwangi', $staff->name);
        $this->assertSame('kevin.m@vapecircuit.co.ke', $staff->email);
        $this->assertSame($originalHash, $staff->password);
        $this->assertTrue($staff->hasRole('admin'));
        $this->assertFalse($staff->hasRole('staff'));
        $this->assertSame(['admin'], $staff->getRoleNames()->all());

        // Demote the other admin back to staff and reset their password.
        $this->actingAs($admin)
            ->put("/admin/staff/{$adminTwo->id}", $this->updatePayload($adminTwo, [
                'role' => 'staff',
                'password' => 'NewStaff2026',
                'password_confirmation' => 'NewStaff2026',
            ]))
            ->assertRedirect("/admin/staff/{$adminTwo->id}/edit")
            ->assertSessionHas('success', 'Account for Daniel Kiptoo saved (Staff). Password updated.');

        $adminTwo->refresh();
        $this->assertTrue($adminTwo->hasRole('staff'));
        $this->assertFalse($adminTwo->hasRole('admin'));
        $this->assertTrue(Hash::check('NewStaff2026', $adminTwo->password));
        $this->assertSame(['staff'], $adminTwo->getRoleNames()->all());

        // Invalid updates are rejected without changing the account.
        $this->actingAs($admin)
            ->from("/admin/staff/{$staff->id}/edit")
            ->put("/admin/staff/{$staff->id}", $this->updatePayload($staff, [
                'email' => $admin->email,
                'password' => 'weak',
                'password_confirmation' => 'weak',
                'role' => 'owner',
            ]))
            ->assertRedirect("/admin/staff/{$staff->id}/edit")
            ->assertSessionHasErrors(['email', 'password', 'role']);

        $staff->refresh();
        $this->assertSame('kevin.m@vapecircuit.co.ke', $staff->email);
        $this->assertTrue($staff->hasRole('admin'));
        $this->assertSame($originalHash, $staff->password);
    }

    public function test_admins_cannot_change_their_own_role(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get("/admin/staff/{$admin->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('member.is_self', true)
                ->where('member.is_last_admin', true)
                ->where('member.role_locked', true));

        $this->actingAs($admin)
            ->from("/admin/staff/{$admin->id}/edit")
            ->put("/admin/staff/{$admin->id}", $this->updatePayload($admin, [
                'name' => 'Amina O.',
                'role' => 'staff',
            ]))
            ->assertRedirect("/admin/staff/{$admin->id}/edit")
            ->assertSessionHasErrors(['role' => 'You cannot change your own role. Ask another administrator to do it.']);

        $admin->refresh();
        $this->assertSame('Amina Otieno', $admin->name);
        $this->assertTrue($admin->hasRole('admin'));

        // Saving their own profile details with the same role is allowed.
        $this->actingAs($admin)
            ->put("/admin/staff/{$admin->id}", $this->updatePayload($admin, ['name' => 'Amina O.']))
            ->assertRedirect("/admin/staff/{$admin->id}/edit")
            ->assertSessionHas('success', 'Account for Amina O. saved (Administrator).');

        $this->assertTrue($admin->fresh()->hasRole('admin'));
    }

    public function test_the_last_administrator_cannot_be_demoted(): void
    {
        $lastAdmin = $this->admin('Amina Otieno', 'amina@vapecircuit.co.ke');

        $operator = $this->staff('Support Lead', 'lead@vapecircuit.co.ke');
        $operator->givePermissionTo('staff.manage');

        $this->actingAs($operator)
            ->get("/admin/staff/{$lastAdmin->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('member.is_last_admin', true)
                ->where('member.role_locked', true));

        $this->actingAs($operator)
            ->from("/admin/staff/{$lastAdmin->id}/edit")
            ->put("/admin/staff/{$lastAdmin->id}", $this->updatePayload($lastAdmin, ['role' => 'staff']))
            ->assertRedirect("/admin/staff/{$lastAdmin->id}/edit")
            ->assertSessionHasErrors(['role' => 'At least one administrator account must remain.']);

        $this->assertTrue($lastAdmin->fresh()->hasRole('admin'));
        $this->assertSame(1, User::role('admin')->count());
    }

    public function test_customer_accounts_cannot_be_edited_or_updated_through_staff_management(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create(['name' => 'Regular Shopper', 'email' => 'shopper@example.com']);

        $this->actingAs($admin)->get("/admin/staff/{$customer->id}/edit")->assertNotFound();
        $this->actingAs($admin)
            ->put("/admin/staff/{$customer->id}", $this->updatePayload($customer, ['role' => 'staff']))
            ->assertNotFound();

        $customer->refresh();
        $this->assertFalse($customer->hasAnyRole(['admin', 'staff']));
    }
}
