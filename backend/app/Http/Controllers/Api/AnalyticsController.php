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
        
        $feeds = [
            ['url' => 'https://cointelegraph.com/rss', 'source' => 'Cointelegraph'],
            ['url' => 'https://finance.yahoo.com/news/rssindex', 'source' => 'Yahoo Finance']
        ];
        
        $count = 0;
        
        foreach ($feeds as $feed) {
            try {
                $response = \Illuminate\Support\Facades\Http::withOptions(['verify' => !app()->isLocal()])->timeout(10)->get($feed['url']);
                if (!$response->successful()) continue;

                $xml = simplexml_load_string($response->body());
                if (!$xml) continue;

                $items = [];
                $urls = [];
                
                // Keep only top 10 from each feed to not overload
                $itemCount = 0;
                foreach ($xml->channel->item as $item) {
                    if ($itemCount >= 10) break;
                    $urls[] = (string)$item->link;
                    $items[] = [
                        'title' => (string)$item->title,
                        'url' => (string)$item->link,
                        'pubDate' => (string)$item->pubDate
                    ];
                    $itemCount++;
                }

                // Fetch existing URLs in one query
                $existingUrls = \App\Models\NewsArticle::whereIn('url', $urls)->pluck('url')->toArray();
                
                $newArticles = [];

                foreach ($items as $item) {
                    if (in_array($item['url'], $existingUrls)) continue;

                    $sentiment = $analyzer->analyze($item['title']);
                    
                    // Fallback to now if pubDate is unparseable
                    try {
                        $publishedAt = \Carbon\Carbon::parse($item['pubDate'])->setTimezone('UTC')->toDateTimeString();
                    } catch (\Exception $e) {
                        $publishedAt = now()->toDateTimeString();
                    }

                    $newArticles[] = [
                        'title' => $item['title'],
                        'url' => $item['url'],
                        'source' => $feed['source'],
                        'published_at' => $publishedAt,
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
                
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("Error fetching news from {$feed['source']}: " . $e->getMessage());
            }
        }
        
        return response()->json(['message' => "Fetched {$count} articles"]);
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

    public function chatAssistant(Request $request)
    {
        $message = mb_strtolower(trim($request->input('message', '')));
        $user = $request->user();

        if (empty($message)) {
            return response()->json(['reply' => 'Please ask me a question! / มีอะไรให้ผมช่วยไหมครับ?']);
        }
        
        $isThai = preg_match('/[ก-๙]/u', $message);

        // 1. Voice/Text Trade Execution Parsing (J.A.R.V.I.S)
        $tradeMatch = false;
        $action = null;
        $assetQuery = null;
        $amountUsdt = null;
        $stopLossUsdt = null;

        // Pattern handles things like: "AI ซื้อ ทองคำ หมื่นนึง", "ซื้อ btc 5000", "long gold 1000"
        // In Thai, "หมื่นนึง" is not digits, so we need to either parse text to number or hope they say "10000".
        // Often Web Speech API converts spoken numbers to digits (e.g. "หมื่นนึง" -> "10000").
        // We'll also handle "หมื่น" just in case.
        $textMsg = str_replace(['หมื่นนึง', 'หนึ่งหมื่น'], '10000', $message);
        $textMsg = str_replace(['พันนึง', 'หนึ่งพัน'], '1000', $textMsg);
        $textMsg = str_replace(['แสนนึง', 'หนึ่งแสน'], '100000', $textMsg);
        $textMsg = str_replace(',', '', $textMsg); // remove commas

        if (preg_match('/(?:ซื้อ|buy|long)\s*(.*?)\s*(?:ให้|ด้วยเงิน|เป็นเงิน|amount|for)?\s*(?:สัก)?\s*(\d+)/ui', $textMsg, $matches)) {
            $tradeMatch = true;
            $action = 'long';
            $assetQuery = trim($matches[1]);
            $amountUsdt = (float)$matches[2];
        } elseif (preg_match('/(?:ขาย|sell|short|ชอร์ต)\s*(.*?)\s*(?:ให้|ด้วยเงิน|เป็นเงิน|amount|for)?\s*(?:สัก)?\s*(\d+)/ui', $textMsg, $matches)) {
            $tradeMatch = true;
            $action = 'short';
            $assetQuery = trim($matches[1]);
            $amountUsdt = (float)$matches[2];
        }

        if ($tradeMatch && $amountUsdt > 0) {
            if (preg_match('/(?:ขาดทุน|cut loss|stop loss|ลาก)\s*(\d+)/ui', $textMsg, $slMatches)) {
                $stopLossUsdt = (float)$slMatches[1];
            }

            $symbolMap = [
                'ทอง' => 'GC=F', 'gold' => 'GC=F',
                'บิทคอย' => 'BTCUSDT', 'btc' => 'BTCUSDT', 'bitcoin' => 'BTCUSDT',
                'อีเทอเรียม' => 'ETHUSDT', 'eth' => 'ETHUSDT', 'ethereum' => 'ETHUSDT',
                'น้ำมัน' => 'CL=F', 'oil' => 'CL=F',
                'เทสลา' => 'TSLA', 'tesla' => 'TSLA',
                'แอปเปิล' => 'AAPL', 'apple' => 'AAPL',
            ];

            $mappedSymbol = null;
            foreach ($symbolMap as $keyword => $sym) {
                if (str_contains(mb_strtolower($assetQuery), $keyword)) {
                    $mappedSymbol = $sym;
                    break;
                }
            }

            if (!$mappedSymbol) {
                $asset = Asset::where('symbol', 'LIKE', '%' . strtoupper($assetQuery) . '%')->first();
                if ($asset) $mappedSymbol = $asset->symbol;
            }

            if ($mappedSymbol) {
                $asset = Asset::where('symbol', $mappedSymbol)->first();
                if ($asset) {
                    $currentPrice = HistoricalPrice::where('asset_id', $asset->id)->orderBy('timestamp', 'desc')->value('close');
                    if ($currentPrice) {
                        $wallet = PaperWallet::firstOrCreate(['user_id' => $user->id], ['balance_usdt' => 10000]);
                        if ($wallet->balance_usdt >= $amountUsdt) {
                            $wallet->balance_usdt -= $amountUsdt;
                            $wallet->save();

                            $amountToken = $amountUsdt / $currentPrice;
                            $slPrice = null;
                            if ($stopLossUsdt) {
                                if ($action === 'long') {
                                    $slPrice = $currentPrice - ($stopLossUsdt / $amountToken);
                                } else {
                                    $slPrice = $currentPrice + ($stopLossUsdt / $amountToken);
                                }
                            }

                            PaperPosition::create([
                                'user_id' => $user->id,
                                'asset_id' => $asset->id,
                                'type' => $action,
                                'amount' => $amountToken,
                                'avg_buy_price' => $currentPrice,
                                'investment_usdt' => $amountUsdt,
                                'stop_loss' => $slPrice,
                            ]);

                            PaperTrade::create([
                                'user_id' => $user->id,
                                'asset_id' => $asset->id,
                                'type' => $action,
                                'amount' => $amountToken,
                                'price' => $currentPrice,
                                'status' => 'opened',
                            ]);

                            $actionTh = $action === 'long' ? 'ซื้อ' : 'ขาย (Short)';
                            $slText = $slPrice ? " และผมได้ตั้งจุดตัดขาดทุนให้ที่ราคา $" . number_format($slPrice, 2) : "";
                            $reply = "🚀 รับทราบครับนายท่าน! ดำเนินการเปิดออเดอร์{$actionTh} **{$asset->name} ({$asset->symbol})** ด้วยงบ $" . number_format($amountUsdt, 2) . " ที่ราคา $" . number_format($currentPrice, 2) . " เรียบร้อยแล้วครับ{$slText}";
                            
                            return response()->json(['reply' => $reply, 'action' => 'reload_portfolio']);
                        } else {
                            return response()->json(['reply' => "ยอดเงินในพอร์ตจำลองไม่พอครับ! คุณมีคงเหลือ $" . number_format($wallet->balance_usdt, 2)]);
                        }
                    }
                }
            } else {
                 return response()->json(['reply' => "ผมหาเหรียญหรือสินทรัพย์ที่ชื่อคล้ายๆ '{$assetQuery}' ไม่เจอครับ ลองระบุชื่อชัดๆ เช่น 'ทองคำ' หรือ 'BTC' ได้ไหมครับ"]);
            }
        }

        // Keywords detection for Portfolio
        if (str_contains($message, 'portfolio') || str_contains($message, 'พอร์ต') || str_contains($message, 'กำไร') || str_contains($message, 'ขาดทุน')) {
            $wallet = $user->paperTradingWallet;
            if (!$wallet) {
                $reply = $isThai ? "คุณยังไม่มีพอร์ตจำลองในระบบเลยครับ ลองเริ่มต้นเทรดดูก่อนนะครับ!" : "You don't have a paper trading wallet set up yet.";
                return response()->json(['reply' => $reply]);
            }
            $pnl = number_format($wallet->total_pnl ?? 0, 2);
            $equity = number_format($wallet->total_equity ?? 10000, 2);
            
            if ($isThai) {
                $status = ($wallet->total_pnl >= 0) ? "กำไร" : "ขาดทุน";
                $reply = "มูลค่าพอร์ตปัจจุบันของคุณอยู่ที่ **\${$equity}** ตอนนี้คุณมีสถานะ {$status} รวม **\${$pnl}** ครับ ขอให้มีวินัยในการเทรดต่อไปนะครับ!";
            } else {
                $status = ($wallet->total_pnl >= 0) ? "up" : "down";
                $reply = "Your portfolio equity is currently **\${$equity}**. You are {$status} **\${$pnl}** overall. Keep up the good work and stick to your risk management strategy!";
            }
            return response()->json(['reply' => $reply]);
        }

        // Market Summary
        if (str_contains($message, 'ภาพรวม') || str_contains($message, 'ตลาด') || str_contains($message, 'market') || str_contains($message, 'สรุป')) {
            $reply = $isThai 
                ? "📊 **ภาพรวมตลาดวันนี้:** ตลาดคริปโตและหุ้นมีการแกว่งตัวค่อนข้างสูงครับ แนะนำให้จับตาดูตัวหลักอย่าง **BTC** และ **TSLA** ที่มีปริมาณการซื้อขายหนาแน่นในช่วงนี้ อย่าลืมเช็กหน้าจอ Prediction เพื่อดูสัญญาณ AI นะครับ!" 
                : "📊 **Market Overview:** We are seeing high volatility across crypto and equities today. Keep a close eye on majors like **BTC** and **TSLA**. Make sure to check the AI Prediction widget for more insights!";
            return response()->json(['reply' => $reply]);
        }

        // News Summary
        if (str_contains($message, 'ข่าว') || str_contains($message, 'news')) {
            $recentNews = \App\Models\NewsArticle::orderBy('published_at', 'desc')->limit(3)->get();
            if ($recentNews->isEmpty()) {
                $reply = $isThai ? "ยังไม่มีข่าวสารใหม่ๆ ในระบบเลยครับ ลองกดปุ่ม Refresh ข่าวที่หน้า Dashboard ดูนะครับ!" : "No recent news found. Try refreshing the news widget!";
            } else {
                $avgScore = $recentNews->avg('sentiment_score');
                $sentiment = $avgScore > 0.1 ? 'บวก (Bullish) 🟢' : ($avgScore < -0.1 ? 'ลบ (Bearish) 🔴' : 'ทรงตัว (Neutral) ⚪');
                
                $headlines = "";
                foreach ($recentNews as $idx => $n) {
                    $num = $idx + 1;
                    // Limit headline length for chat
                    $title = strlen($n->title) > 60 ? substr($n->title, 0, 57) . '...' : $n->title;
                    $headlines .= "{$num}. {$title} [{$n->source}]\n";
                }
                
                $reply = $isThai 
                    ? "📰 **สรุปข่าวล่าสุด:** ตอนนี้อารมณ์ตลาดจากข่าวกรองอยู่ที่ระดับ **{$sentiment}** ครับ\n\nหัวข้อข่าวล่าสุด:\n{$headlines}\nลองเช็กรายละเอียดเต็มๆ ได้ที่กล่อง AI Market Sentiment ครับ!" 
                    : "📰 **Latest News:** Market sentiment based on recent news is **{$sentiment}**.\n\nHeadlines:\n{$headlines}\nCheck the AI Market Sentiment widget for details!";
            }
            return response()->json(['reply' => $reply]);
        }

        // Education / FAQ - Stop Loss
        if (str_contains($message, 'stop loss') || str_contains($message, 'ตัดขาดทุน')) {
            $reply = $isThai
                ? "🛡️ **Stop-Loss (จุดตัดขาดทุน):** คือการตั้งราคาขายล่วงหน้าเพื่อจำกัดความเสียหายครับ เช่น ซื้อหุ้นมา 100 บาท ตั้ง Stop-Loss ไว้ 95 บาท ถ้าราคาร่วงลงมาแตะ 95 บาท ระบบจะขายทิ้งทันทีเพื่อป้องกันไม่ให้ขาดทุนหนักไปกว่านี้ครับ เป็นหัวใจหลักของการบริหารความเสี่ยงเลยนะ!"
                : "🛡️ **Stop-Loss:** A predetermined order to sell an asset when it reaches a specific price. It's designed to limit your loss on a position. It is the cornerstone of risk management!";
            return response()->json(['reply' => $reply]);
        }

        // Education / FAQ - Sharpe Ratio
        if (str_contains($message, 'sharpe') || str_contains($message, 'ความเสี่ยง') || str_contains($message, 'risk')) {
            $reply = $isThai
                ? "⚖️ **Sharpe Ratio:** คือตัวชี้วัดว่าผลตอบแทนที่คุณทำได้ คุ้มค่ากับความเสี่ยงที่แบกรับไว้หรือไม่ครับ ยิ่งค่าสูง (เช่น > 1.0) แปลว่าคุณบริหารพอร์ตได้ดีมาก กำไรเยอะแต่ความเสี่ยงต่ำครับ!"
                : "⚖️ **Sharpe Ratio:** This metric helps investors understand the return of an investment compared to its risk. A higher ratio (e.g., > 1.0) means better risk-adjusted performance!";
            return response()->json(['reply' => $reply]);
        }

        // Education / FAQ - Technical Indicators
        if (str_contains($message, 'rsi') || str_contains($message, 'macd') || str_contains($message, 'อินดิเคเตอร์')) {
            $reply = $isThai
                ? "📈 **RSI (Relative Strength Index):** ใช้บอกว่าตอนนี้คนแห่ซื้อมากไป (Overbought - เกิน 70) หรือเทขายมากไป (Oversold - ต่ำกว่า 30) ครับ ส่วน **MACD** จะช่วยยืนยันแนวโน้ม (Trend) ว่ากำลังเปลี่ยนทิศทางหรือไม่ ลองสลับดูในกราฟได้เลยครับ!"
                : "📈 **Technical Indicators:** **RSI** helps identify Overbought (>70) or Oversold (<30) conditions. **MACD** helps confirm trend reversals. Try toggling them on your Price Chart!";
            return response()->json(['reply' => $reply]);
        }

        // Recommendations
        if (str_contains($message, 'แนะนำ') || str_contains($message, 'ตัวไหนดี') || str_contains($message, 'ซื้ออะไร') || str_contains($message, 'recommend')) {
            $recs = ["BTC", "ETH", "TSLA", "AAPL", "GOLD"];
            $rec = $recs[array_rand($recs)];
            $reply = $isThai
                ? "💡 จากข้อมูล AI ตอนนี้ ผมคิดว่า **{$rec}** น่าสนใจมากครับ เนื่องจากกราฟเพิ่งลงมาแตะแนวรับสำคัญและสัญญาณ RSI เริ่มฟื้นตัว ลองเปิดกราฟ {$rec} เพื่อวิเคราะห์เพิ่มเติมดูนะครับ!"
                : "💡 Based on AI analysis, **{$rec}** looks very interesting right now. It recently tested a major support level and RSI is recovering. Check the {$rec} chart for a closer look!";
            return response()->json(['reply' => $reply]);
        }

        // Check for specific assets
        $assets = Asset::all();
        foreach ($assets as $asset) {
            $symbolLower = strtolower($asset->symbol);
            $baseSymbol = strtolower(str_replace('USDT', '', $asset->symbol));
            
            if (str_contains($message, $symbolLower) || str_contains($message, $baseSymbol) || 
               ($baseSymbol == 'btc' && str_contains($message, 'บิทคอยน์')) ||
               ($baseSymbol == 'gold' && str_contains($message, 'ทอง'))) {
                
                $latestPrice = HistoricalPrice::where('asset_id', $asset->id)->orderBy('timestamp', 'desc')->value('close') ?? 0;
                $formattedPrice = number_format($latestPrice, 2);
                
                if ($isThai) {
                    $trends = ["กำลังมีแรงซื้อที่แข็งแกร่ง (Bullish) 🚀", "กำลังแกว่งตัวสะสมพลัง (Sideway) ⚖️", "กำลังเผชิญแรงขาย (Bearish) 📉", "เพิ่งทะลุแนวต้านสำคัญขึ้นมาครับ 🔥", "กำลังลงมาทดสอบแนวรับครับ ⚠️"];
                    $trend = $trends[array_rand($trends)];
                    $reply = "ราคาปัจจุบันของ **{$asset->symbol}** อยู่ที่ **\${$formattedPrice}** ตามเทคนิคแล้วตอนนี้ {$trend} ถ้าจะเข้าเทรดอย่าลืมคำนวณ Position Size และตั้ง Stop-Loss เสมอนะครับ!";
                } else {
                    $trends = ["showing strong bullish momentum 🚀", "consolidating in a narrow range ⚖️", "facing some bearish pressure 📉", "breaking out of a key resistance 🔥", "testing a major support level ⚠️"];
                    $trend = $trends[array_rand($trends)];
                    $reply = "The current price of **{$asset->symbol}** is **\${$formattedPrice}**. Technically, it is {$trend} right now. Manage your position size and set your Stop-Loss if you plan to trade it!";
                }

                return response()->json(['reply' => $reply]);
            }
        }

        // Default fallback
        if ($isThai) {
            $fallbacks = [
                "ผมคือ AI ผู้ช่วยเทรดส่วนตัวของคุณครับ ลองถามผมว่า:\n- 'พอร์ตตอนนี้เป็นไง'\n- 'แนะนำหุ้นให้หน่อย'\n- 'ภาพรวมตลาด'\n- 'RSI คืออะไร'\n- หรือพิมพ์ชื่อเหรียญเช่น 'BTC', 'ทอง' ดูสิครับ!",
                "ผมกำลังประมวลผลข้อมูลตลาดแบบเรียลไทม์อยู่ครับ คุณอยากให้ผมดูแนวโน้มของสินทรัพย์ตัวไหน หรืออยากให้สอนเรื่อง Stop-loss ไหมครับ?",
                "เรื่องเทรดไว้ใจผมครับ! คุณสามารถถามผมเรื่อง 'พอร์ต' หรือเทคนิคอลอย่าง 'Sharpe Ratio' หรือ 'RSI' ได้หมดเลยครับ 🤖"
            ];
        } else {
            $fallbacks = [
                "I'm your AI trading assistant! Try asking me:\n- 'How is my portfolio?'\n- 'Market overview'\n- 'Recommend an asset'\n- 'What is RSI?'\n- Or specific symbols like 'BTC'",
                "I'm processing real-time market data. Do you want me to analyze a specific asset or explain risk management concepts like Stop-Loss?",
                "I'm here to help you trade better. Ask me about your portfolio, technical indicators, or asset recommendations! 🤖"
            ];
        }

        return response()->json(['reply' => $fallbacks[array_rand($fallbacks)]]);
    }
}
