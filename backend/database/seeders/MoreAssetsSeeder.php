<?php

namespace Database\Seeders;

use App\Models\Asset;
use Illuminate\Database\Seeder;

class MoreAssetsSeeder extends Seeder
{
    public function run(): void
    {
        $newAssets = [
            ['symbol' => 'SOLUSDT', 'name' => 'Solana'],
            ['symbol' => 'BNBUSDT', 'name' => 'Binance Coin'],
            ['symbol' => 'XRPUSDT', 'name' => 'Ripple'],
            ['symbol' => 'DOGEUSDT', 'name' => 'Dogecoin'],
            ['symbol' => 'ADAUSDT', 'name' => 'Cardano'],
        ];

        foreach ($newAssets as $asset) {
            Asset::firstOrCreate(
                ['symbol' => $asset['symbol']],
                ['name' => $asset['name'], 'type' => 'crypto', 'exchange' => 'Binance']
            );
        }
    }
}
