<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_pages_render_the_inertia_404_page_for_browser_requests(): void
    {
        $this->get('/this-page-does-not-exist')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('errors/404')
                ->where('auth.user', null)
                ->where('appName', 'Vape Circuit'));
    }

    public function test_missing_pages_return_json_for_json_requests(): void
    {
        $response = $this->getJson('/this-page-does-not-exist');

        $response->assertNotFound()->assertJsonStructure(['message']);
        $this->assertNull($response->json('component'));
    }

    public function test_forbidden_pages_return_json_for_json_requests(): void
    {
        $this->getJson('/admin')->assertUnauthorized();
    }
}
