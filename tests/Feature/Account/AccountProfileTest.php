<?php

namespace Tests\Feature\Account;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_away_from_account_settings(): void
    {
        $this->get('/account/profile')->assertRedirect('/login');
        $this->patch('/account/profile', ['name' => 'Guest', 'email' => 'guest@example.com'])->assertRedirect('/login');
        $this->put('/account/password', [
            'current_password' => 'password',
            'password' => 'NewPassword2026',
            'password_confirmation' => 'NewPassword2026',
        ])->assertRedirect('/login');
    }

    public function test_customer_can_view_and_update_their_profile_without_losing_verification(): void
    {
        $user = User::factory()->create([
            'name' => 'Wanjiku Njoroge',
            'email' => 'wanjiku@example.com',
        ]);

        $this->actingAs($user)
            ->get('/account/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/profile')
                ->where('profile.name', 'Wanjiku Njoroge')
                ->where('profile.email', 'wanjiku@example.com')
                ->where('profile.email_verified', true));

        $this->actingAs($user)
            ->from('/account/profile')
            ->patch('/account/profile', [
                'name' => 'Wanjiku M. Njoroge',
                'email' => '  WANJIKU@example.com ',
            ])
            ->assertRedirect('/account/profile')
            ->assertSessionHas('success', 'Profile updated.');

        $user->refresh();

        $this->assertSame('Wanjiku M. Njoroge', $user->name);
        $this->assertSame('wanjiku@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_changing_email_clears_verification_and_resends_the_verification_link(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'old@example.com',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->patch('/account/profile', [
                'name' => $user->name,
                'email' => 'New.Address@Example.com',
            ])
            ->assertRedirect('/email/verify')
            ->assertSessionHas('status', 'Email updated. We sent a new verification link to new.address@example.com — please confirm it to keep using your account.');

        $user->refresh();

        $this->assertSame('new.address@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmailNotification::class);

        $this->actingAs($user)
            ->get('/account')
            ->assertRedirect('/email/verify');
    }

    public function test_profile_update_rejects_an_email_already_used_by_another_account(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create(['email' => 'mine@example.com']);

        $this->actingAs($user)
            ->from('/account/profile')
            ->patch('/account/profile', [
                'name' => 'Still Me',
                'email' => 'taken@example.com',
            ])
            ->assertRedirect('/account/profile')
            ->assertSessionHasErrors('email');

        $this->assertSame('mine@example.com', $user->fresh()->email);
    }

    public function test_password_change_requires_the_current_password_and_a_strong_new_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPass123'),
        ]);

        $this->actingAs($user)
            ->from('/account/profile')
            ->put('/account/password', [
                'current_password' => 'wrong-password',
                'password' => 'NewPassword2026',
                'password_confirmation' => 'NewPassword2026',
            ])
            ->assertRedirect('/account/profile')
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)
            ->from('/account/profile')
            ->put('/account/password', [
                'current_password' => 'CurrentPass123',
                'password' => 'nodigits',
                'password_confirmation' => 'nodigits',
            ])
            ->assertRedirect('/account/profile')
            ->assertSessionHasErrors('password');

        $this->actingAs($user)
            ->from('/account/profile')
            ->put('/account/password', [
                'current_password' => 'CurrentPass123',
                'password' => 'NewPassword2026',
                'password_confirmation' => 'DifferentPass2026',
            ])
            ->assertRedirect('/account/profile')
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('CurrentPass123', $user->fresh()->password));

        $this->actingAs($user)
            ->from('/account/profile')
            ->put('/account/password', [
                'current_password' => 'CurrentPass123',
                'password' => 'NewPassword2026',
                'password_confirmation' => 'NewPassword2026',
            ])
            ->assertRedirect('/account/profile')
            ->assertSessionHas('success', 'Password updated.');

        $this->assertTrue(Hash::check('NewPassword2026', $user->fresh()->password));
    }
}
