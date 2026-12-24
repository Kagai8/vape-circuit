<?php

namespace Tests\Feature;

use App\Services\Location\LocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocationSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * @return array<string, mixed>
     */
    private function photonFeatures(): array
    {
        return [
            'features' => [
                [
                    'geometry' => ['coordinates' => [36.8219, -1.2864]],
                    'properties' => [
                        'countrycode' => 'KE',
                        'name' => 'Bihi Towers',
                        'street' => 'Moi Avenue',
                        'district' => 'Westlands',
                        'city' => 'Nairobi',
                        'postcode' => '00100',
                    ],
                ],
                [
                    'geometry' => ['coordinates' => [36.8219, -1.2864]],
                    'properties' => [
                        'countrycode' => 'KE',
                        'name' => 'Bihi Towers Annex',
                        'street' => 'Moi Avenue',
                        'district' => 'Westlands',
                        'city' => 'Nairobi',
                    ],
                ],
                [
                    'geometry' => ['coordinates' => [2.3522, 48.8566]],
                    'properties' => [
                        'countrycode' => 'FR',
                        'name' => 'Rue Moi',
                        'city' => 'Paris',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function nominatimItems(): array
    {
        return [
            [
                'lat' => '-1.2864',
                'lon' => '36.8219',
                'display_name' => 'Bihi Towers, Moi Avenue, Nairobi, Kenya',
                'name' => 'Bihi Towers',
                'address' => [
                    'country_code' => 'ke',
                    'road' => 'Moi Avenue',
                    'city' => 'Nairobi',
                ],
            ],
            [
                'lat' => '-1.2921',
                'lon' => '36.8250',
                'display_name' => 'Moi Avenue, Nairobi, Kenya',
                'name' => 'Moi Avenue',
                'address' => [
                    'country_code' => 'ke',
                    'road' => 'Moi Avenue',
                    'suburb' => 'Central Business District',
                    'city' => 'Nairobi',
                    'postcode' => '00100',
                ],
            ],
            [
                'lat' => '-6.7924',
                'lon' => '39.2083',
                'display_name' => 'Moi Avenue, Dar es Salaam, Tanzania',
                'name' => 'Moi Avenue',
                'address' => [
                    'country_code' => 'tz',
                    'road' => 'Moi Avenue',
                    'city' => 'Dar es Salaam',
                ],
            ],
        ];
    }

    public function test_search_merges_building_results_from_both_providers_and_keeps_only_kenya(): void
    {
        Http::fake([
            'https://photon.komoot.io/api*' => Http::response($this->photonFeatures(), 200),
            'https://nominatim.openstreetmap.org/search*' => Http::response($this->nominatimItems(), 200),
        ]);

        $results = app(LocationService::class)->search('Moi Avenue');

        $this->assertCount(2, $results);

        $this->assertSame('Bihi Towers, Moi Avenue', $results[0]['line1']);
        $this->assertSame('Westlands', $results[0]['area']);
        $this->assertSame('Nairobi', $results[0]['city']);
        $this->assertSame('00100', $results[0]['postal_code']);
        $this->assertSame(-1.2864, $results[0]['latitude']);
        $this->assertSame(36.8219, $results[0]['longitude']);
        $this->assertSame('Bihi Towers, Moi Avenue, Westlands, Nairobi, Kenya', $results[0]['label']);

        $this->assertSame('Moi Avenue', $results[1]['line1']);
        $this->assertSame('Central Business District', $results[1]['area']);
        $this->assertSame('Nairobi', $results[1]['city']);
        $this->assertSame('00100', $results[1]['postal_code']);
        $this->assertSame(-1.2921, $results[1]['latitude']);
        $this->assertSame(36.8250, $results[1]['longitude']);

        Http::assertSent(function (Request $request): bool {
            if (str_contains($request->url(), 'photon.komoot.io')) {
                return $request['q'] === 'Moi Avenue'
                    && $request['lang'] === 'en'
                    && (int) $request['limit'] === 8
                    && (float) $request['lat'] === (float) config('delivery.geocoding.nearby_lat')
                    && (float) $request['lon'] === (float) config('delivery.geocoding.nearby_lon');
            }

            if (str_contains($request->url(), 'nominatim.openstreetmap.org/search')) {
                return $request['q'] === 'Moi Avenue'
                    && $request['countrycodes'] === 'ke'
                    && $request['format'] === 'jsonv2'
                    && (int) $request['addressdetails'] === 1;
            }

            return false;
        });
    }

    public function test_search_still_returns_nominatim_results_when_photon_fails(): void
    {
        Http::fake([
            'https://photon.komoot.io/api*' => Http::response(['message' => 'down'], 503),
            'https://nominatim.openstreetmap.org/search*' => Http::response([$this->nominatimItems()[1]], 200),
        ]);

        $results = app(LocationService::class)->search('Moi Avenue');

        $this->assertCount(1, $results);
        $this->assertSame('Moi Avenue', $results[0]['line1']);
        $this->assertSame(36.8250, $results[0]['longitude']);
    }

    public function test_search_returns_an_empty_list_when_both_providers_fail(): void
    {
        Http::fake([
            'https://photon.komoot.io/api*' => Http::response([], 500),
            'https://nominatim.openstreetmap.org/search*' => Http::response([], 500),
        ]);

        $this->assertSame([], app(LocationService::class)->search('Moi Avenue'));
    }

    public function test_search_returns_no_results_for_foreign_matches_only(): void
    {
        Http::fake([
            'https://photon.komoot.io/api*' => Http::response(['features' => [$this->photonFeatures()['features'][2]]], 200),
            'https://nominatim.openstreetmap.org/search*' => Http::response([$this->nominatimItems()[2]], 200),
        ]);

        $this->assertSame([], app(LocationService::class)->search('Moi Avenue'));
    }

    public function test_search_ignores_short_queries_without_calling_providers(): void
    {
        Http::fake();

        $this->assertSame([], app(LocationService::class)->search('Mo'));
        Http::assertNothingSent();
    }

    public function test_search_endpoint_returns_results_and_validates_the_query(): void
    {
        Http::fake([
            'https://photon.komoot.io/api*' => Http::response($this->photonFeatures(), 200),
            'https://nominatim.openstreetmap.org/search*' => Http::response($this->nominatimItems(), 200),
        ]);

        $this->getJson('/locations/search?q=Moi%20Avenue')
            ->assertOk()
            ->assertJsonCount(2, 'results')
            ->assertJsonPath('results.0.line1', 'Bihi Towers, Moi Avenue')
            ->assertJsonPath('results.0.area', 'Westlands')
            ->assertJsonPath('results.0.city', 'Nairobi')
            ->assertJsonPath('results.0.postal_code', '00100')
            ->assertJsonPath('results.0.latitude', -1.2864)
            ->assertJsonPath('results.0.longitude', 36.8219)
            ->assertJsonPath('results.1.line1', 'Moi Avenue');

        $this->getJson('/locations/search?q=Mo')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['q']);

        $this->getJson('/locations/search')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['q']);
    }
}
