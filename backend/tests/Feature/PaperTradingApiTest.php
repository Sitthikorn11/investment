<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use App\Models\Asset;
use App\Models\PaperWallet;
use App\Models\HistoricalPrice;

class PaperTradingApiTest extends TestCase
{
    use RefreshDatabase;

    private function setupAssetAndPrice()
    {
        $asset = Asset::create([
            'symbol' => 'BTCUSDT',
            'name' => 'Bitcoin',
            'type' => 'crypto',
            'is_active' => true,
        ]);

        HistoricalPrice::create([
            'asset_id' => $asset->id,
            'timestamp' => now()->subMinute(),
            'open' => 50000,
            'high' => 50500,
            'low' => 49500,
            'close' => 50000,
            'volume' => 100,
        ]);

        return $asset;
    }

    public function test_portfolio_initializes_with_10000_usdt()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/v1/user/paper-trading/portfolio');

        $response->assertStatus(200)
                 ->assertJsonPath('wallet.balance_usdt', 10000)
                 ->assertJsonPath('wallet.total_equity', 10000);
    }

    public function test_user_can_execute_trade_with_sufficient_balance()
    {
        $user = User::factory()->create();
        $this->setupAssetAndPrice();

        // Initial wallet created
        PaperWallet::create([
            'user_id' => $user->id,
            'balance_usdt' => 10000
        ]);

        $payload = [
            'symbol' => 'BTCUSDT',
            'type' => 'buy',
            'amount_usdt' => 1000,
        ];

        $response = $this->actingAs($user)->postJson('/api/v1/user/paper-trading/trade', $payload);

        $response->assertStatus(200)
                 ->assertJsonFragment([
                     'message' => 'Trade position opened successfully'
                 ]);

        // Check wallet balance deducted
        $this->assertDatabaseHas('paper_wallets', [
            'user_id' => $user->id,
            'balance_usdt' => 9000 // 10000 - 1000
        ]);

        $this->assertDatabaseHas('paper_positions', [
            'user_id' => $user->id,
            'investment_usdt' => 1000,
            'type' => 'long'
        ]);
    }

    public function test_user_cannot_execute_trade_with_insufficient_balance()
    {
        $user = User::factory()->create();
        $this->setupAssetAndPrice();

        PaperWallet::create([
            'user_id' => $user->id,
            'balance_usdt' => 500 // Only $500
        ]);

        $payload = [
            'symbol' => 'BTCUSDT',
            'type' => 'buy',
            'amount_usdt' => 1000, // Wants to buy $1000
        ];

        $response = $this->actingAs($user)->postJson('/api/v1/user/paper-trading/trade', $payload);

        $response->assertStatus(400)
                 ->assertJsonFragment([
                     'error' => 'Insufficient USDT balance for this trade margin.'
                 ]);

        // Balance should remain the same
        $this->assertDatabaseHas('paper_wallets', [
            'user_id' => $user->id,
            'balance_usdt' => 500
        ]);
    }

    public function test_user_can_reset_account()
    {
        $user = User::factory()->create();
        $asset = $this->setupAssetAndPrice();

        // Messed up wallet balance
        PaperWallet::create([
            'user_id' => $user->id,
            'balance_usdt' => 200
        ]);

        $response = $this->actingAs($user)->postJson('/api/v1/user/paper-trading/reset');

        $response->assertStatus(200)
                 ->assertJsonFragment([
                     'message' => 'Account reset to $10,000 successfully.'
                 ]);

        // Balance restored to 10000
        $this->assertDatabaseHas('paper_wallets', [
            'user_id' => $user->id,
            'balance_usdt' => 10000
        ]);
    }
}
