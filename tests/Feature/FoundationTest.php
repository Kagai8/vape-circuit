<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_testing_environment_uses_dedicated_postgres_database(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('vape-circuit-testing', config('database.connections.pgsql.database'));
    }

    public function test_application_baseline_configuration(): void
    {
        $this->assertSame('Vape Circuit', config('app.name'));
        $this->assertSame('Africa/Nairobi', config('app.timezone'));
    }

    public function test_skeleton_migrations_run_against_testing_database(): void
    {
        foreach (['migrations', 'users', 'password_reset_tokens', 'sessions', 'cache', 'jobs'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table [{$table}]");
        }
    }

    public function test_health_endpoint_returns_ok(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_root_page_renders_the_inertia_home_page(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->where('brand.name', 'Vape Circuit')
                ->where('brand.tagline', 'Premium vapes, pods and e-liquids, delivered.'));
    }
}
