<?php

namespace App\Jobs;

use App\Models\Asset;
use App\Models\HistoricalPrice;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FetchAssetData implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $asset;

    // Retry job up to 3 times if it fails
    public $tries = 3;

    public function __construct(Asset $asset)
    {
        $this->asset = $asset;
    }

    public function handle()
    {
        try {
            if ($this->asset->type === 'crypto' || str_ends_with($this->asset->symbol, 'USDT')) {
                // Binance API
                $response = Http::withOptions(['verify' => !app()->isLocal()])->get('https://api.binance.com/api/v3/klines', [
                    'symbol' => $this->asset->symbol,
                    'interval' => '1d',
                    'limit' => 100
                ]);

                if ($response->successful()) {
                    $klines = $response->json();
                    $upsertData = [];
                    foreach ($klines as $kline) {
                        $timestamp = Carbon::createFromTimestampMs($kline[0]);
                        $upsertData[] = [
                            'asset_id' => $this->asset->id,
                            'timestamp' => $timestamp->format('Y-m-d H:i:sP'),
                            'open' => $kline[1],
                            'high' => $kline[2],
                            'low' => $kline[3],
                            'close' => $kline[4],
                            'volume' => $kline[5],
                            'created_at' => now()->toDateTimeString(),
                            'updated_at' => now()->toDateTimeString(),
                        ];
                    }
                    $this->upsertData($upsertData);
                    Log::info("Successfully fetched and processed {$this->asset->symbol} via Binance");
                } else {
                    Log::error("Binance API error for {$this->asset->symbol}", ['response' => $response->body()]);
                    throw new \Exception("Binance API returned status: " . $response->status());
                }
            } else {
                // Yahoo Finance API
                $response = Http::withOptions(['verify' => !app()->isLocal()])->get("https://query1.finance.yahoo.com/v8/finance/chart/{$this->asset->symbol}?interval=1d&range=100d");

                if ($response->successful()) {
                    $data = $response->json();
                    $result = $data['chart']['result'][0] ?? null;
                    
                    if ($result && isset($result['timestamp']) && isset($result['indicators']['quote'][0])) {
                        $timestamps = $result['timestamp'];
                        $quotes = $result['indicators']['quote'][0];
                        
                        $upsertData = [];
                        foreach ($timestamps as $index => $ts) {
                            // Skip if close is null (happens sometimes on Yahoo Finance for current active day)
                            if ($quotes['close'][$index] === null) continue;

                            $timestamp = Carbon::createFromTimestamp($ts);
                            $upsertData[] = [
                                'asset_id' => $this->asset->id,
                                'timestamp' => $timestamp->format('Y-m-d H:i:sP'),
                                'open' => $quotes['open'][$index],
                                'high' => $quotes['high'][$index],
                                'low' => $quotes['low'][$index],
                                'close' => $quotes['close'][$index],
                                'volume' => $quotes['volume'][$index] ?? 0,
                                'created_at' => now()->toDateTimeString(),
                                'updated_at' => now()->toDateTimeString(),
                            ];
                        }
                        $this->upsertData($upsertData);
                        Log::info("Successfully fetched and processed {$this->asset->symbol} via Yahoo Finance");
                    } else {
                        throw new \Exception("Invalid Yahoo Finance data format for " . $this->asset->symbol);
                    }
                } else {
                    Log::error("Yahoo Finance API error for {$this->asset->symbol}", ['response' => $response->body()]);
                    throw new \Exception("Yahoo Finance API returned status: " . $response->status());
                }
            }
        } catch (\Exception $e) {
            Log::error("FetchAssetData Job error for {$this->asset->symbol}", ['exception' => $e->getMessage()]);
            throw $e;
        }
    }

    private function upsertData(array $upsertData)
    {
        $chunks = array_chunk($upsertData, 50);
        foreach ($chunks as $chunk) {
            HistoricalPrice::upsert($chunk, ['asset_id', 'timestamp'], ['open', 'high', 'low', 'close', 'volume', 'updated_at']);
        }
    }
}
