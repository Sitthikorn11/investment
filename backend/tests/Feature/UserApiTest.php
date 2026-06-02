<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use App\Models\UserPreference;

class UserApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_get_default_user_preferences()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/user/preferences');

        $response->assertStatus(200)
                 ->assertJson([
                     'settings' => ['default_limit' => 100, 'show_ma' => true, 'theme' => 'dark'],
                     'watchlist' => ['BTCUSDT']
                 ]);
    }

    public function test_can_update_user_preferences()
    {
        $user = User::factory()->create();
        
        // Ensure default is created first (optional depending on implementation, but good for flow)
        $this->actingAs($user)->getJson('/api/v1/user/preferences');

        $payload = [
            'settings' => ['default_limit' => 50, 'show_ma' => false, 'theme' => 'light'],
            'watchlist' => ['ETHUSDT', 'BNBUSDT']
        ];

        $response = $this->actingAs($user)->postJson('/api/v1/user/preferences', $payload);

        $response->assertStatus(200)
                 ->assertJsonFragment([
                     'theme' => 'light'
                 ])
                 ->assertJsonPath('watchlist', ['ETHUSDT', 'BNBUSDT']);

        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $user->id,
            'watchlist' => json_encode(['ETHUSDT', 'BNBUSDT'])
        ]);
    }

    public function test_unauthenticated_user_cannot_access_preferences()
    {
        $response = $this->getJson('/api/v1/user/preferences');

        $response->assertStatus(401);
    }
}
