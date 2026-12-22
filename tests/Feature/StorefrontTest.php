<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_shares_storefront_contact_and_empty_featured_products(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->where('featured', [])
                ->where('storefront.contact.email', 'hello@vapecircuit.co.ke')
                ->where('storefront.contact.location', 'Westlands, Nairobi')
                ->where('storefront.contact.hours', 'Mon–Sat · 9am–6pm')
                ->where('storefront.contact.whatsapp', null));
    }

    public function test_shop_page_renders_the_inertia_shop_page(): void
    {
        $this->get('/shop')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Shop')
                ->where('storefront.contact.email', 'hello@vapecircuit.co.ke')
                ->where('base_url', '/shop')
                ->has('products.data', 0)
                ->has('facets.categories', 0));
    }
}
