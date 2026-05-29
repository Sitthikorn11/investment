<?php

namespace Database\Seeders;

use App\Models\Asset;
use Illuminate\Database\Seeder;

class GoldSeeder extends Seeder
{
    public function run(): void
    {
        Asset::firstOrCreate(
            ['symbol' => 'PAXGUSDT'],
            ['name' => 'Gold (PAXG)', 'type' => 'commodity', 'exchange' => 'Binance']
        );
    }
}
