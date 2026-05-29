<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\HistoricalPrice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Models\PaperTrade;
use App\Models\PaperWallet;
use App\Models\PaperPosition;

class AnalyticsController extends Controller
{
    public function assets(Request $request)
    {
        $type = $request->query('type', 'all');
        
        $cacheKey = "assets_{$type}";
        
        $assets = Cache::remember($cacheKey, 3600, function () use ($type) {
            $query = Asset::query();
            if ($type !== 'all') {
                $query->where('type', $type);
            }
            return $query->get()->toArray();
        });
        
        return response()->json($assets);
    }

    public function candles(Request $request)
    {
        $symbol = $request->query('symbol', 'BTCUSDT');
        $limit = $request->query('limit', 100);

        $cacheKey = "candles_{$symbol}_{$limit}";

        $prices = Cache::remember($cacheKey, 3600, function () use ($symbol, $limit) {
            $asset = Asset::where('symbol', $symbol)->firstOrFail();

            // Get latest N records by ordering DESC, then reverse to ASC for charting
            $data = HistoricalPrice::where('asset_id', $asset->id)
                ->orderBy('timestamp', 'desc')
                ->limit($limit)
                ->get(['timestamp', 'open', 'high', 'low', 'close', 'volume']);
                
            return $data->reverse()->values()->toArray();
        });

        return response()->json($prices);
    }

    public function indicators(Request $request)
    {
        $symbol = $request->query('symbol', 'BTCUSDT');
        $limit = $request->query('limit', 100);
        $maPeriod1 = $request->query('ma_period_1', 20);
        $maPeriod2 = $request->query('ma_period_2', 50);

        $cacheKey = "indicators_{$symbol}_{$limit}_{$maPeriod1}_{$maPeriod2}_bb";

        $results = Cache::remember($cacheKey, 3600, function () use ($symbol, $limit, $maPeriod1, $maPeriod2) {
            $asset = Asset::where('symbol', $symbol)->firstOrFail();

            // PostgreSQL Window Functions for Moving Averages and StdDev
            $sql = "
                SELECT * FROM (
                    SELECT 
                        timestamp, open, high, low, close, volume,
                        AVG(close) OVER(
                            PARTITION BY asset_id 
                            ORDER BY timestamp 
                            ROWS BETWEEN ? PRECEDING AND CURRENT ROW
                        ) as ma_1,
                        AVG(close) OVER(
                            PARTITION BY asset_id 
                            ORDER BY timestamp 
                            ROWS BETWEEN ? PRECEDING AND CURRENT ROW
                        ) as ma_2,
                        STDDEV(close) OVER(
                            PARTITION BY asset_id 
                            ORDER BY timestamp 
                            ROWS BETWEEN ? PRECEDING AND CURRENT ROW
                        ) as stddev_1
                    FROM historical_prices
                    WHERE asset_id = ?
                ) sub
                ORDER BY timestamp DESC
                LIMIT ?
            ";

            $bindings = [
                $maPeriod1 - 1, 
                $maPeriod2 - 1, 
                $maPeriod1 - 1, // For Bollinger Bands STDDEV
                $asset->id, 
                $limit
            ];

            $data = DB::select($sql, $bindings);

            // Calculate BB bounds and remove intermediate stddev
            $mappedData = array_map(function($row) {
                if ($row->ma_1 !== null && $row->stddev_1 !== null) {
                    $row->bb_upper = $row->ma_1 + (2 * $row->stddev_1);
                    $row->bb_lower = $row->ma_1 - (2 * $row->stddev_1);
                } else {
                    $row->bb_upper = null;
                    $row->bb_lower = null;
                }
                unset($row->stddev_1);
                return $row;
            }, $data);

            // Reverse to chronological order (ASC)
            return array_reverse($mappedData);
        });

        return response()->json($results);
    }

    public function volatility(Request $request)
    {
        $symbol = $request->query('symbol', 'BTCUSDT');
        $period = $request->query('period', 30);

        $cacheKey = "volatility_{$symbol}_{$period}";

        $result = Cache::remember($cacheKey, 3600, function () use ($symbol, $period) {
            $asset = Asset::where('symbol', $symbol)->firstOrFail();

            $sql = "
                WITH daily_returns AS (
                    SELECT 
                        (close - LAG(close) OVER (ORDER BY timestamp)) / LAG(close) OVER (ORDER BY timestamp) as return_val
                    FROM historical_prices
                    WHERE asset_id = ?
                    ORDER BY timestamp DESC
                    LIMIT ?
                )
                SELECT STDDEV(return_val) * SQRT(365) * 100 as annualized_volatility_pct
                FROM daily_returns
            ";

            // Add +1 to period to get enough points for LAG calculation
            $data = DB::selectOne($sql, [$asset->id, $period + 1]); 
            return $data;
        });

        return response()->json($result);
    }

    public function correlation(Request $request)
    {
        $cacheKey = "correlation_matrix";

        $results = Cache::remember($cacheKey, 3600, function () {
            return \App\Models\AssetCorrelation::with(['asset1:id,symbol', 'asset2:id,symbol'])
                ->orderBy('calculated_date', 'desc')
                ->get()->toArray();
        });

        return response()->json($results);
    }

    public function sentiment(Request $request)
    {
        // Get latest 20 news
        $news = \App\Models\NewsArticle::orderBy('published_at', 'desc')->limit(20)->get();
        
        if ($news->isEmpty()) {
            return response()->json([
                'gauge_score' => 50,
                'signal' => 'Neutral',
                'news' => []
            ]);
        }

        // Calculate average score (-1 to 1)
        $avgScore = $news->avg('sentiment_score');
        
        // Convert to 0-100 gauge score
        $gaugeScore = round(($avgScore + 1) * 50);

        if ($gaugeScore <= 30) {
            $signal = 'Strong Sell';
        } elseif ($gaugeScore <= 45) {
            $signal = 'Sell';
        } elseif ($gaugeScore <= 54) {
            $signal = 'Neutral';
        } elseif ($gaugeScore <= 69) {
            $signal = 'Buy';
        } else {
            $signal = 'Strong Buy';
        }

        return response()->json([
            'gauge_score' => $gaugeScore,
            'signal' => $signal,
            'news' => $news
        ]);
    }

    public function predict(Request $request)
    {
        $symbol = $request->query('symbol', 'BTCUSDT');
        $cacheKey = "prediction_{$symbol}";

        $prediction = Cache::remember($cacheKey, 300, function () use ($symbol) {
            $asset = Asset::where('symbol', $symbol)->firstOrFail();

            // Fetch last 30 daily/period records for RSI 14
            $prices = HistoricalPrice::where('asset_id', $asset->id)
                ->orderBy('timestamp', 'desc')
                ->limit(30)
                ->get(['close'])
                ->pluck('close')
                ->toArray();

            $prices = array_reverse($prices); // Oldest first
            
            if (count($prices) < 15) {
                return [
                    'trend' => 'Neutral',
                    'signal' => 'Hold (Insufficient Data)',
                    'probability' => 50,
                    'reasoning' => 'Not enough historical data to generate a reliable forecast.',
                    'rsi' => 50
                ];
            }

            // Calculate RSI 14
            $gains = 0;
            $losses = 0;
            
            for ($i = 1; $i <= 14; $i++) {
                $change = $prices[$i] - $prices[$i - 1];
                if ($change > 0) $gains += $change;
                else $losses -= $change;
            }
            
            $avgGain = $gains / 14;
            $avgLoss = $losses / 14;
            
            // Smoothed Moving Average for rest of data
            for ($i = 15; $i < count($prices); $i++) {
                $change = $prices[$i] - $prices[$i - 1];
                $gain = $change > 0 ? $change : 0;
                $loss = $change < 0 ? -$change : 0;
                
                $avgGain = (($avgGain * 13) + $gain) / 14;
                $avgLoss = (($avgLoss * 13) + $loss) / 14;
            }
            
            $rs = $avgLoss == 0 ? 100 : $avgGain / $avgLoss;
            $rsi = $avgLoss == 0 ? 100 : 100 - (100 / (1 + $rs));
            $rsi = round($rsi, 2);

            // Determine Prediction
            $signal = 'Hold';
            $trend = 'Sideways';
            $prob = 50;
            $reason = "Market is currently stable. RSI is {$rsi}, indicating neutral momentum.";

            if ($rsi >= 70) {
                $signal = 'Prepare to Sell';
                $trend = 'Downward Correction';
                $prob = round(min(99, $rsi + 10)); // Higher RSI = Higher prob of drop
                $reason = "RSI is at {$rsi} (Overbought). This strongly suggests the asset is overvalued right now and a downward price correction is highly probable within the next 24-48 hours.";
            } elseif ($rsi >= 60) {
                $signal = 'Hold / Take Profit';
                $trend = 'Bullish but exhausted';
                $prob = 65;
                $reason = "RSI is at {$rsi}. The trend is upward but momentum is slowing. Watch out for a potential reversal.";
            } elseif ($rsi <= 30) {
                $signal = 'Prepare to Buy';
                $trend = 'Upward Bounce';
                $prob = round(min(99, (100 - $rsi) + 10)); 
                $reason = "RSI is at {$rsi} (Oversold). Panic selling has driven the price too low. A sharp upward recovery bounce is highly probable very soon.";
            } elseif ($rsi <= 40) {
                $signal = 'Watch for Entry';
                $trend = 'Bearish but stabilizing';
                $prob = 65;
                $reason = "RSI is at {$rsi}. The downward pressure is high but stabilizing. Look for entry opportunities soon.";
            }

            return [
                'trend' => $trend,
                'signal' => $signal,
                'probability' => $prob,
                'reasoning' => $reason,
                'rsi' => $rsi
            ];
        });

        return response()->json($prediction);
    }

    public function triggerFetchNews()
    {
        $analyzer = new \App\Services\SentimentAnalyzer();
        $rssUrl = 'https://cointelegraph.com/rss';
        
        try {
            $response = \Illuminate\Support\Facades\Http::withOptions(['verify' => !app()->isLocal()])->timeout(10)->get($rssUrl);
            if (!$response->successful()) {
                return response()->json(['error' => 'Failed to fetch RSS']);
            }

            $xml = simplexml_load_string($response->body());
            if (!$xml) return response()->json(['error' => 'Failed to parse XML']);

            $items = [];
            $urls = [];
            foreach ($xml->channel->item as $item) {
                $urls[] = (string)$item->link;
                $items[] = [
                    'title' => (string)$item->title,
                    'url' => (string)$item->link,
                    'pubDate' => (string)$item->pubDate
                ];
            }

            // Fetch existing URLs in one query
            $existingUrls = \App\Models\NewsArticle::whereIn('url', $urls)->pluck('url')->toArray();
            
            $count = 0;
            $newArticles = [];

            foreach ($items as $item) {
                if (in_array($item['url'], $existingUrls)) continue;

                $sentiment = $analyzer->analyze($item['title']);

                $newArticles[] = [
                    'title' => $item['title'],
                    'url' => $item['url'],
                    'source' => 'Cointelegraph',
                    'published_at' => \Carbon\Carbon::parse($item['pubDate'])->setTimezone('UTC')->toDateTimeString(),
                    'sentiment_score' => $sentiment['score'],
                    'sentiment_label' => $sentiment['label'],
                    'created_at' => now()->toDateTimeString(),
                    'updated_at' => now()->toDateTimeString(),
                ];
                $count++;
            }

            if (!empty($newArticles)) {
                \App\Models\NewsArticle::insert($newArticles);
            }
            return response()->json(['message' => "Fetched {$count} articles"]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()]);
        }
    }

    public function aiLevels(Request $request)
    {
        $symbol = $request->query('symbol', 'BTCUSDT');
        $cacheKey = "ai_levels_{$symbol}";

        $levels = Cache::remember($cacheKey, 300, function () use ($symbol) {
            $asset = Asset::where('symbol', $symbol)->firstOrFail();

            $prices = HistoricalPrice::where('asset_id', $asset->id)
                ->orderBy('timestamp', 'desc')
                ->limit(100)
                ->get();

            if ($prices->isEmpty()) {
                return ['support' => null, 'resistance' => null, 'analysis' => 'No data available.'];
            }

            $highs = $prices->pluck('high')->toArray();
            $lows = $prices->pluck('low')->toArray();
            $closes = $prices->pluck('close')->toArray();

            $resistance = max($highs);
            $support = min($lows);
            $current = $closes[0];

            $analysis = "Current price is $" . number_format($current, 2) . ". ";
            if ($current > $resistance * 0.98) {
                $analysis .= "Testing strong resistance at $" . number_format($resistance, 2) . ". A breakout could lead to further upside.";
            } elseif ($current < $support * 1.02) {
                $analysis .= "Approaching strong support at $" . number_format($support, 2) . ". Watch for a potential bounce.";
            } else {
                $analysis .= "Trading within the range of $" . number_format($support, 2) . " (Support) and $" . number_format($resistance, 2) . " (Resistance).";
            }

            return [
                'support' => round($support, 2),
                'resistance' => round($resistance, 2),
                'analysis' => $analysis
            ];
        });

        return response()->json($levels);
    }

    public function portfolioMetrics(Request $request)
    {
        $user = $request->user();

        // 1. Win/Loss Ratio
        $closedTrades = PaperTrade::where('user_id', $user->id)
            ->whereNotNull('pnl')
            ->get();

        $totalTrades = $closedTrades->count();
        $winningTrades = $closedTrades->where('pnl', '>', 0)->count();
        $winRate = $totalTrades > 0 ? ($winningTrades / $totalTrades) * 100 : 0;

        // 2. Max Drawdown (Simulated based on rolling PnL)
        // We calculate peak equity over the sequence of closed trades.
        $wallet = PaperWallet::firstOrCreate(['user_id' => $user->id]);
        $initialBalance = 10000;
        $currentEquity = $initialBalance;
        
        $peakEquity = $initialBalance;
        $maxDrawdown = 0;

        // In a real system, you'd calculate this day-by-day. We simulate it chronologically by trade.
        $orderedTrades = $closedTrades->sortBy('created_at');
        foreach ($orderedTrades as $trade) {
            $currentEquity += $trade->pnl;
            if ($currentEquity > $peakEquity) {
                $peakEquity = $currentEquity;
            }
            $drawdown = ($peakEquity - $currentEquity) / $peakEquity * 100;
            if ($drawdown > $maxDrawdown) {
                $maxDrawdown = $drawdown;
            }
        }

        // 3. Sharpe Ratio (Simulated)
        // Average Return per trade / Standard Deviation of Returns
        $sharpeRatio = 0;
        if ($totalTrades > 1) {
            $avgPnl = $closedTrades->avg('pnl');
            $variance = 0;
            foreach ($closedTrades as $trade) {
                $variance += pow($trade->pnl - $avgPnl, 2);
            }
            $stdDev = sqrt($variance / ($totalTrades - 1));
            
            // Assuming Risk Free Rate is 0 for simplicity
            if ($stdDev > 0) {
                $sharpeRatio = $avgPnl / $stdDev;
            }
        }

        return response()->json([
            'win_rate_percent' => round($winRate, 2),
            'total_closed_trades' => $totalTrades,
            'max_drawdown_percent' => round($maxDrawdown, 2),
            'sharpe_ratio' => round($sharpeRatio, 2),
            'total_realized_pnl' => round($closedTrades->sum('pnl'), 2)
        ]);
    }

    public function rebalanceRecommendation(Request $request)
    {
        $user = $request->user();
        $profile = $request->query('profile', 'Moderate'); // Conservative, Moderate, Aggressive

        // Determine target allocation weights based on profile
        $allocations = [];
        if ($profile === 'Conservative') {
            $allocations = [
                'crypto' => 0.10,
                'stock' => 0.40,
                'commodity' => 0.30,
                'forex' => 0.20
            ];
        } elseif ($profile === 'Aggressive') {
            $allocations = [
                'crypto' => 0.60,
                'stock' => 0.30,
                'commodity' => 0.05,
                'forex' => 0.05
            ];
        } else {
            // Moderate
            $allocations = [
                'crypto' => 0.30,
                'stock' => 0.40,
                'commodity' => 0.20,
                'forex' => 0.10
            ];
        }

        $wallet = PaperWallet::firstOrCreate(['user_id' => $user->id]);
        
        // Calculate Total Equity
        $positions = PaperPosition::with('asset')->where('user_id', $user->id)->get();
        $totalPositionsValue = 0;
        
        $currentAllocations = ['crypto' => 0, 'stock' => 0, 'commodity' => 0, 'forex' => 0];

        foreach ($positions as $pos) {
            // Fetch live price realistically requires HTTP call, but for speed we'll use DB price.
            $latestPrice = HistoricalPrice::where('asset_id', $pos->asset_id)->orderBy('timestamp', 'desc')->value('close') ?? $pos->avg_buy_price;
            $value = $pos->amount * $latestPrice;
            $totalPositionsValue += $value;
            
            $type = $pos->asset->type;
            if (isset($currentAllocations[$type])) {
                $currentAllocations[$type] += $value;
            }
        }

        $totalEquity = $wallet->balance_usdt + $totalPositionsValue;

        // Recommendations
        $recommendations = [];
        foreach ($allocations as $type => $targetWeight) {
            $targetValue = $totalEquity * $targetWeight;
            $currentValue = $currentAllocations[$type];
            $diff = $targetValue - $currentValue;
            
            $action = 'Hold';
            if ($diff > 10) $action = 'Buy';
            elseif ($diff < -10) $action = 'Sell';

            $recommendations[] = [
                'asset_category' => ucfirst($type),
                'current_weight_percent' => $totalEquity > 0 ? round(($currentValue / $totalEquity) * 100, 2) : 0,
                'target_weight_percent' => $targetWeight * 100,
                'difference_usdt' => round($diff, 2),
                'action' => $action
            ];
        }

        return response()->json([
            'profile' => $profile,
            'total_equity' => round($totalEquity, 2),
            'recommendations' => $recommendations
        ]);
    }
}
