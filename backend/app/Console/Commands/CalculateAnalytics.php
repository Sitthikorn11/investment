<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\AssetCorrelation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CalculateAnalytics extends Command
{
    protected $signature = 'analytics:calculate';
    protected $description = 'Calculate cross-asset correlation matrix';

    public function handle()
    {
        $this->info('Starting correlation calculation...');
        $assets = Asset::all();
        $today = Carbon::today()->toDateString();

        if ($assets->count() < 2) {
            $this->error('Not enough assets to calculate correlation.');
            return;
        }

        foreach ($assets as $asset1) {
            foreach ($assets as $asset2) {
                if ($asset1->id >= $asset2->id) {
                    continue; // Skip self and reverse pairs to avoid duplicates
                }

                $this->info("Calculating correlation for {$asset1->symbol} and {$asset2->symbol}...");

                // PostgreSQL CORR() function over daily returns
                $sql = "
                    WITH returns1 AS (
                        SELECT timestamp, 
                               (close - LAG(close) OVER (ORDER BY timestamp)) / LAG(close) OVER (ORDER BY timestamp) as return_val
                        FROM historical_prices
                        WHERE asset_id = ?
                    ),
                    returns2 AS (
                        SELECT timestamp, 
                               (close - LAG(close) OVER (ORDER BY timestamp)) / LAG(close) OVER (ORDER BY timestamp) as return_val
                        FROM historical_prices
                        WHERE asset_id = ?
                    )
                    SELECT CORR(r1.return_val, r2.return_val) as correlation_coeff
                    FROM returns1 r1
                    JOIN returns2 r2 ON r1.timestamp = r2.timestamp
                    WHERE r1.return_val IS NOT NULL AND r2.return_val IS NOT NULL
                ";

                $result = DB::selectOne($sql, [$asset1->id, $asset2->id]);
                $coeff = $result->correlation_coeff ?? 0;

                AssetCorrelation::updateOrCreate(
                    [
                        'asset_id_1' => $asset1->id,
                        'asset_id_2' => $asset2->id,
                        'calculated_date' => $today
                    ],
                    ['correlation_coefficient' => $coeff]
                );
            }
        }

        $this->info('Correlation calculation finished!');
    }
}
