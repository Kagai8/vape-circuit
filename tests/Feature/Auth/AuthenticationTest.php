<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_view_the_login_page(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/login')
                ->where('canResetPassword', true)
                ->where('canRegister', true)
                ->where('auth.user', null));
    }

    public function test_guests_can_view_the_register_page(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/register')
                ->where('auth.user', null));
    }

    public function test_registration_creates_a_user_sends_verification_and_redirects_to_account(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'Amina Otieno',
            'email' => 'amina@example.com',
            'password' => 'Circuit2026',
            'password_confirmation' => 'Circuit2026',
        ])->assertRedirect('/account');

        $this->assertAuthenticated();

        $user = User::query()->where('email', 'amina@example.com')->firstOrFail();

        $this->assertSame('Amina Otieno', $user->name);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(password_verify('Circuit2026', $user->password));

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_registration_validates_input(): void
    {
        Notification::fake();

        $this->from('/register')
            ->post('/register', [
                'name' => '',
                'email' => 'not-an-email',
                'password' => 'short',
                'password_confirmation' => 'mismatch',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['name', 'email', 'password']);

        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_registration_rejects_a_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->post('/register', [
            'name' => 'Someone Else',
            'email' => 'taken@example.com',
            'password' => 'Circuit2026',
            'password_confirmation' => 'Circuit2026',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_verified_user_can_sign_in_with_password(): void
    {
        $user = User::factory()->create(['password' => 'Circuit2026']);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'Circuit2026',
            'remember' => true,
        ])->assertRedirect('/account');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_rejects_an_invalid_password(): void
    {
        $user = User::factory()->create(['password' => 'Circuit2026']);

        $this->from('/login')
            ->post('/login', [
                'email' => $user->email,
                'password' => 'not-the-password',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $user = User::factory()->create(['password' => 'Circuit2026']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])
            ->assertStatus(429)
            ->assertInertia(fn (Assert $page) => $page->component('errors/429'));

        $this->assertGuest();
    }

    public function test_authenticated_user_can_sign_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_guests_are_redirected_from_the_account_page(): void
    {
        $this->get('/account')->assertRedirect('/login');
    }

    public function test_unverified_users_are_sent_to_the_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get('/account')
            ->assertRedirect('/email/verify');

        $this->actingAs($user)
            ->get('/email/verify')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/verify-email')
                ->where('email', $user->email)
                ->missing('devMailboxUrl'));
    }

    public function test_unverified_user_can_request_another_verification_email(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->from('/email/verify')
            ->post('/email/verification-notification')
            ->assertRedirect('/email/verify')
            ->assertSessionHas('status', 'verification-link-sent');

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_user_can_verify_their_email_with_a_signed_link(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->actingAs($user)
            ->get($url)
            ->assertRedirect('/account?verified=1');

        $this->assertNotNull($user->fresh()?->email_verified_at);
    }

    public function test_guest_can_verify_their_email_from_a_signed_link_and_is_signed_in(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->get($url)
            ->assertRedirect('/account?verified=1')
            ->assertSessionHas('success', 'Email verified — welcome to Vape Circuit.');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()?->email_verified_at);
    }

    public function test_guest_verification_link_with_an_invalid_signature_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get("/email/verify/{$user->id}/".sha1($user->email))
            ->assertForbidden();

        $this->assertGuest();
        $this->assertNull($user->fresh()?->email_verified_at);
    }

    public function test_verification_link_for_an_already_verified_user_says_so(): void
    {
        $user = User::factory()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->get($url)
            ->assertRedirect('/account?verified=1')
            ->assertSessionHas('success', 'Your email is already verified.');

        $this->assertAuthenticatedAs($user);
    }

    public function test_verification_link_with_an_invalid_signature_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get("/email/verify/{$user->id}/".sha1($user->email))
            ->assertForbidden();

        $this->assertNull($user->fresh()?->email_verified_at);
    }

    public function test_verified_user_can_view_the_account_overview(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/account')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/index')
                ->where('justVerified', false)
                ->where('passkeys', [])
                ->where('auth.user.id', $user->id)
                ->where('auth.user.email', $user->email));
    }

    public function test_account_overview_flags_a_fresh_verification(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/account?verified=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/index')
                ->where('justVerified', true));
    }

    public function test_shared_inertia_props_are_exposed_to_guests_and_users(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->where('appName', 'Vape Circuit')
                ->where('auth.user', null)
                ->where('cart.count', 0)
                ->where('storefront.announcement', null)
                ->has('flash'));

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', $user->email)
                ->where('auth.user.roles', [])
                ->where('auth.user.permissions', []));
    }
}
