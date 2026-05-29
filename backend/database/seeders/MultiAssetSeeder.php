<?php

namespace Database\Seeders;

use App\Models\Asset;
use Illuminate\Database\Seeder;

class MultiAssetSeeder extends Seeder
{
    public function run(): void
    {
        $assets = [
            ['symbol' => 'AAPL', 'name' => 'Apple Inc.', 'type' => 'stock', 'exchange' => 'NASDAQ'],
            ['symbol' => 'TSLA', 'name' => 'Tesla Inc.', 'type' => 'stock', 'exchange' => 'NASDAQ'],
            ['symbol' => 'EURUSD=X', 'name' => 'EUR/USD Forex', 'type' => 'forex', 'exchange' => 'CCY'],
            ['symbol' => 'GC=F', 'name' => 'Gold Futures', 'type' => 'commodity', 'exchange' => 'COMEX'],
        ];

        foreach ($assets as $assetData) {
            Asset::firstOrCreate(
                ['symbol' => $assetData['symbol']],
                $assetData
            );
        }
    }
}
