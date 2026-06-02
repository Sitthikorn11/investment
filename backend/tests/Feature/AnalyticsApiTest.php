<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\Asset;

class AnalyticsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_fetch_assets()
    {
        Asset::create([
            'symbol' => 'BTCUSDT',
            'name' => 'Bitcoin',
            'type' => 'crypto',
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/assets');

        $response->assertStatus(200)
                 ->assertJsonFragment([
                     'symbol' => 'BTCUSDT'
                 ]);
    }

    public function test_can_fetch_candles_with_valid_parameters()
    {
        $asset = Asset::create([
            'symbol' => 'BTCUSDT',
            'name' => 'Bitcoin',
            'type' => 'crypto',
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/analytics/candles?symbol=BTCUSDT&interval=1d&limit=10');

        // It might be empty if no historical prices are seeded, but should return 200
        $response->assertStatus(200);
    }
}
