<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_view_the_forgot_password_page(): void
    {
        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/forgot-password')
                ->where('auth.user', null));
    }

    public function test_password_reset_link_is_emailed(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_unknown_email_does_not_receive_a_reset_link(): void
    {
        Notification::fake();

        $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'nobody@example.com'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHasErrors('email');

        Notification::assertNothingSent();
    }

    public function test_password_reset_link_requests_are_throttled(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('/forgot-password')
                ->post('/forgot-password', ['email' => "nobody{$attempt}@example.com"])
                ->assertSessionHasErrors('email');
        }

        $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'nobody-final@example.com'])
            ->assertStatus(429)
            ->assertInertia(fn (Assert $page) => $page->component('errors/429'));
    }

    public function test_reset_password_page_renders_with_the_token_and_email(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/reset-password')
                ->where('token', $token)
                ->where('email', $user->email));
    }

    public function test_user_can_reset_their_password_with_a_valid_token(): void
    {
        $user = User::factory()->create(['password' => 'OldCircuit2026']);
        $token = Password::broker()->createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewCircuit2026',
            'password_confirmation' => 'NewCircuit2026',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewCircuit2026', $user->fresh()?->password ?? ''));
        $this->assertFalse(Hash::check('OldCircuit2026', $user->fresh()?->password ?? ''));
    }

    public function test_password_reset_rejects_an_invalid_token(): void
    {
        $user = User::factory()->create(['password' => 'OldCircuit2026']);

        $this->from('/reset-password/invalid-token')
            ->post('/reset-password', [
                'token' => 'invalid-token',
                'email' => $user->email,
                'password' => 'NewCircuit2026',
                'password_confirmation' => 'NewCircuit2026',
            ])
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('OldCircuit2026', $user->fresh()?->password ?? ''));
    }

    public function test_password_reset_enforces_password_rules(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->from('/reset-password/'.$token)
            ->post('/reset-password', [
                'token' => $token,
                'email' => $user->email,
                'password' => 'short',
                'password_confirmation' => 'short',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_authenticated_user_can_view_the_confirm_password_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/user/confirm-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/confirm-password')
                ->where('auth.user.id', $user->id));
    }

    public function test_confirm_password_rejects_the_wrong_password(): void
    {
        $user = User::factory()->create(['password' => 'Circuit2026']);

        $this->actingAs($user)
            ->from('/user/confirm-password')
            ->post('/user/confirm-password', ['password' => 'wrong-password'])
            ->assertRedirect('/user/confirm-password')
            ->assertSessionHasErrors('password');

        $this->assertNull(session('auth.password_confirmed_at'));
    }

    public function test_confirm_password_marks_the_session_as_confirmed(): void
    {
        $user = User::factory()->create(['password' => 'Circuit2026']);

        $this->actingAs($user)
            ->post('/user/confirm-password', ['password' => 'Circuit2026'])
            ->assertRedirect('/account');

        $this->assertNotNull(session('auth.password_confirmed_at'));
    }

    public function test_confirmed_password_status_endpoint_reports_the_session_state(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/user/confirmed-password-status')
            ->assertOk()
            ->assertJson(['confirmed' => false]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/user/confirmed-password-status')
            ->assertOk()
            ->assertJson(['confirmed' => true]);
    }
}
