<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_request_passkey_login_options(): void
    {
        $response = $this->getJson('/passkeys/login/options');

        $response->assertOk()->assertJsonStructure(['options' => ['challenge']]);

        $this->assertIsString($response->json('options.challenge'));
        $this->assertNotEmpty(session('passkey.verification_options'));
    }

    public function test_passkey_login_validates_the_credential_payload(): void
    {
        $this->postJson('/passkeys/login', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['credential']);
    }

    public function test_passkey_login_options_are_not_available_to_signed_in_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/passkeys/login/options')
            ->assertRedirect();
    }

    public function test_guests_cannot_request_passkey_registration_options(): void
    {
        $this->getJson('/user/passkeys/options')->assertUnauthorized();
    }

    public function test_passkey_registration_requires_password_confirmation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/user/passkeys/options')
            ->assertStatus(423)
            ->assertJson(['message' => 'Password confirmation required.']);

        $this->actingAs($user)
            ->postJson('/user/passkeys', ['name' => 'My device'])
            ->assertStatus(423);
    }

    public function test_confirmed_users_can_request_passkey_registration_options(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/user/passkeys/options');

        $response->assertOk()->assertJsonStructure(['options' => ['challenge']]);

        $this->assertSame($user->email, $response->json('options.user.name'));
        $this->assertNotEmpty(session('passkey.registration_options'));
    }

    public function test_passkey_registration_validates_the_payload(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/user/passkeys', ['name' => 'My device'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['credential']);
    }

    public function test_account_overview_lists_the_users_passkeys_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $user->passkeys()->create([
            'name' => 'Work MacBook',
            'credential_id' => Str::random(40),
            'credential' => ['publicKeyCredentialId' => Str::random(40)],
        ]);

        $other->passkeys()->create([
            'name' => 'Someone Else Key',
            'credential_id' => Str::random(40),
            'credential' => ['publicKeyCredentialId' => Str::random(40)],
        ]);

        $this->actingAs($user)
            ->get('/account')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('account/index')
                ->has('passkeys', 1)
                ->where('passkeys.0.name', 'Work MacBook')
                ->where('passkeys.0.id', (string) $user->passkeys()->firstOrFail()->id));
    }

    public function test_confirmed_users_can_request_passkey_confirmation_options(): void
    {
        $user = User::factory()->create();

        $this->getJson('/passkeys/confirm/options')->assertUnauthorized();

        $response = $this->actingAs($user)->getJson('/passkeys/confirm/options');

        $response->assertOk()->assertJsonStructure(['options' => ['challenge']]);
        $this->assertNotEmpty(session('passkey.verification_options'));
    }

    public function test_deleting_a_passkey_requires_password_confirmation(): void
    {
        $user = User::factory()->create();

        $passkey = $user->passkeys()->create([
            'name' => 'Personal key',
            'credential_id' => Str::random(40),
            'credential' => ['publicKeyCredentialId' => Str::random(40)],
        ]);

        $this->actingAs($user)
            ->deleteJson("/user/passkeys/{$passkey->id}")
            ->assertStatus(423);

        $this->assertDatabaseHas('passkeys', ['id' => $passkey->id]);
    }

    public function test_users_cannot_delete_someone_elses_passkey(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $passkey = $owner->passkeys()->create([
            'name' => 'Owner key',
            'credential_id' => Str::random(40),
            'credential' => ['publicKeyCredentialId' => Str::random(40)],
        ]);

        $this->actingAs($intruder)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->deleteJson("/user/passkeys/{$passkey->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('passkeys', ['id' => $passkey->id]);
    }

    public function test_confirmed_users_can_delete_their_own_passkey(): void
    {
        $user = User::factory()->create();

        $passkey = $user->passkeys()->create([
            'name' => 'Old laptop',
            'credential_id' => Str::random(40),
            'credential' => ['publicKeyCredentialId' => Str::random(40)],
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->deleteJson("/user/passkeys/{$passkey->id}")
            ->assertOk()
            ->assertJson(['status' => 'passkey-deleted']);

        $this->assertDatabaseMissing('passkeys', ['id' => $passkey->id]);
    }
}
