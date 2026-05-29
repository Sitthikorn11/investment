<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\HistoricalPrice;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

#[Signature('fetch:asset-data')]
#[Description('Fetch daily OHLC data for all assets')]
class FetchCryptoData extends Command
{
    public function handle()
    {
        $assets = Asset::all();

        if ($assets->isEmpty()) {
            $this->info('No assets found in database. Please run seeders.');
            return;
        }

        foreach ($assets as $asset) {
            $this->info("Dispatching fetch job for {$asset->symbol} to the queue...");
            \App\Jobs\FetchAssetData::dispatch($asset);
        }
        
        $this->info('Finished fetching asset data.');
    }
}
