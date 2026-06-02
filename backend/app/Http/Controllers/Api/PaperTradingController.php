<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PaperWallet;
use App\Models\PaperPosition;
use App\Models\PaperTrade;
use App\Models\Asset;
use App\Models\HistoricalPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PaperTradingController extends Controller
{
    private function getCurrentPrice($assetId)
    {
        $latestPrice = HistoricalPrice::where('asset_id', $assetId)
            ->orderBy('timestamp', 'desc')
            ->first();
            
        if ($latestPrice) {
            return $latestPrice->close;
        }

        // Fallback: fetch from API directly if no historical data is available yet
        $asset = Asset::find($assetId);
        if ($asset) {
            return \Illuminate\Support\Facades\Cache::remember('live_price_' . $asset->symbol, 30, function () use ($asset) {
                try {
                    if ($asset->type === 'crypto' || str_ends_with($asset->symbol, 'USDT')) {
                        $response = Http::withoutVerifying()->timeout(3)->get("https://api.binance.com/api/v3/ticker/price?symbol={$asset->symbol}");
                        if ($response->successful()) {
                            return $response->json('price');
                        }
                    } else {
                        $response = Http::withoutVerifying()->timeout(3)->get("https://query1.finance.yahoo.com/v8/finance/chart/{$asset->symbol}?interval=1m&range=1d");
                        if ($response->successful()) {
                            $data = $response->json();
                            $result = $data['chart']['result'][0] ?? null;
                            if ($result && isset($result['meta']['regularMarketPrice'])) {
                                return $result['meta']['regularMarketPrice'];
                            }
                        }
                    }
                } catch (\Exception $e) {
                    \Log::error("API fallback failed for {$asset->symbol}: " . $e->getMessage());
                }
                return null;
            });
        }
            
        return null;
    }

    public function getPortfolio(Request $request)
    {
        $user = $request->user();
        
        $wallet = PaperWallet::firstOrCreate(
            ['user_id' => $user->id],
            ['balance_usdt' => 10000]
        );

        $positions = PaperPosition::with('asset:id,symbol,name')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get();

        // Lazy SL/TP Engine Evaluation
        foreach ($positions as $pos) {
            if (!$pos->stop_loss && !$pos->take_profit) continue;

            $currentPrice = $this->getCurrentPrice($pos->asset_id) ?? $pos->avg_buy_price;
            $shouldClose = false;

            if ($pos->type === 'long') {
                if ($pos->stop_loss && $currentPrice <= $pos->stop_loss) $shouldClose = true;
                if ($pos->take_profit && $currentPrice >= $pos->take_profit) $shouldClose = true;
            } else {
                if ($pos->stop_loss && $currentPrice >= $pos->stop_loss) $shouldClose = true;
                if ($pos->take_profit && $currentPrice <= $pos->take_profit) $shouldClose = true;
            }

            if ($shouldClose) {
                // Manually close position using internal logic to avoid duplicate code
                $this->internalClosePosition($user, $pos, $currentPrice);
            }
        }

        // Re-fetch positions after potential auto-closes
        $positions = PaperPosition::with('asset:id,symbol,name')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($pos) {
                $currentPrice = $this->getCurrentPrice($pos->asset_id) ?? $pos->avg_buy_price;
                
                $currentValue = $pos->amount * $currentPrice;
                $investedValue = $pos->amount * $pos->avg_buy_price;
                
                if ($pos->type === 'short') {
                    $pnl = $investedValue - $currentValue;
                } else {
                    $pnl = $currentValue - $investedValue;
                }
                
                $pnlPercent = $pos->investment_usdt > 0 ? ($pnl / $pos->investment_usdt) * 100 : 0;
                
                return [
                    'id' => $pos->id,
                    'type' => $pos->type,
                    'asset' => $pos->asset,
                    'amount' => $pos->amount,
                    'avg_buy_price' => $pos->avg_buy_price,
                    'investment_usdt' => $pos->investment_usdt,
                    'current_price' => $currentPrice,
                    'current_value' => round($currentValue, 2),
                    'unrealized_pnl' => round($pnl, 2),
                    'unrealized_pnl_percent' => round($pnlPercent, 2),
                ];
            });

        $totalPositionsEquity = $positions->sum(function ($pos) {
            return $pos['investment_usdt'] + $pos['unrealized_pnl'];
        });

        $totalEquity = $wallet->balance_usdt + $totalPositionsEquity;
        $totalPnl = $totalEquity - 10000;

        $trades = PaperTrade::with('asset:id,symbol')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        return response()->json([
            'wallet' => [
                'balance_usdt' => round($wallet->balance_usdt, 2),
                'total_equity' => round($totalEquity, 2),
                'total_pnl' => round($totalPnl, 2),
            ],
            'positions' => $positions,
            'recent_trades' => $trades
        ]);
    }

    private function getLivePriceForTrade($asset)
    {
        $apiPrice = \Illuminate\Support\Facades\Cache::remember('live_price_' . $asset->symbol, 30, function () use ($asset) {
            try {
                if ($asset->type === 'crypto' || str_ends_with($asset->symbol, 'USDT')) {
                    // Binance API
                    $response = Http::withoutVerifying()->timeout(5)->get("https://api.binance.com/api/v3/ticker/price?symbol={$asset->symbol}");
                    if ($response->successful()) {
                        return $response->json('price');
                    }
                } else {
                    // Yahoo Finance API
                    $response = Http::withoutVerifying()->timeout(5)->get("https://query1.finance.yahoo.com/v8/finance/chart/{$asset->symbol}?interval=1m&range=1d");
                    if ($response->successful()) {
                        $data = $response->json();
                        $result = $data['chart']['result'][0] ?? null;
                        if ($result && isset($result['meta']['regularMarketPrice'])) {
                            return $result['meta']['regularMarketPrice'];
                        }
                    }
                }
            } catch (\Exception $e) {
                \Log::warning("API failed for trade execution ({$asset->symbol}): " . $e->getMessage());
            }
            return null;
        });

        if ($apiPrice !== null) return $apiPrice;

        // Fallback to database historical price if API fails
        $latestPrice = HistoricalPrice::where('asset_id', $asset->id)
            ->orderBy('timestamp', 'desc')
            ->first();
            
        return $latestPrice ? $latestPrice->close : null;
    }

    public function executeTrade(Request $request)
    {
        $request->validate([
            'symbol' => 'required|string',
            'type' => 'required|in:buy,sell',
            'amount_usdt' => 'required|numeric|min:10', // Minimum $10 trade
            'stop_loss' => 'nullable|numeric|min:0',
            'take_profit' => 'nullable|numeric|min:0',
        ]);

        $user = $request->user();
        $asset = Asset::where('symbol', $request->symbol)->firstOrFail();
        
        $currentPrice = $this->getLivePriceForTrade($asset);
        if (!$currentPrice) {
            return response()->json(['error' => 'Current price not available for trading.'], 400);
        }

        $wallet = PaperWallet::firstOrCreate(
            ['user_id' => $user->id],
            ['balance_usdt' => 10000]
        );

        $amountUsdt = $request->amount_usdt;
        $amountAsset = $amountUsdt / $currentPrice;

        DB::beginTransaction();
        try {
            if ($wallet->balance_usdt < $amountUsdt) {
                throw new \Exception("Insufficient USDT balance for this trade margin.");
            }

            // Deduct margin from wallet
            $wallet->balance_usdt -= $amountUsdt;
            $wallet->save();

            // Create a new distinct position (IQ Option style)
            $position = PaperPosition::create([
                'user_id' => $user->id,
                'asset_id' => $asset->id,
                'type' => $request->type === 'buy' ? 'long' : 'short',
                'investment_usdt' => $amountUsdt,
                'amount' => $amountAsset,
                'avg_buy_price' => $currentPrice,
                'stop_loss' => $request->stop_loss,
                'take_profit' => $request->take_profit
            ]);

            $trade = PaperTrade::create([
                'user_id' => $user->id,
                'asset_id' => $asset->id,
                'type' => $request->type,
                'amount_usdt' => $amountUsdt,
                'amount_asset' => $amountAsset,
                'price' => $currentPrice
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Trade position opened successfully',
                'trade' => $trade,
                'position' => $position
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    public function closePosition(Request $request, $id)
    {
        $user = $request->user();
        $position = PaperPosition::where('id', $id)->where('user_id', $user->id)->firstOrFail();
        
        $asset = Asset::find($position->asset_id);
        $currentPrice = $this->getLivePriceForTrade($asset);
        
        if (!$currentPrice) {
            return response()->json(['error' => 'Current price not available for closing.'], 400);
        }

        DB::beginTransaction();
        try {
            $pnl = $this->internalClosePosition($user, $position, $currentPrice);
            DB::commit();
            return response()->json([
                'message' => 'Position closed successfully',
                'pnl' => round($pnl, 2),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to close position: ' . $e->getMessage()], 500);
        }
    }

    private function internalClosePosition($user, $position, $currentPrice)
    {
        $currentValue = $position->amount * $currentPrice;
            $investedValue = $position->amount * $position->avg_buy_price;
            
            if ($position->type === 'short') {
                $pnl = $investedValue - $currentValue;
            } else {
                $pnl = $currentValue - $investedValue;
            }

            $wallet = PaperWallet::firstOrCreate(['user_id' => $user->id]);
            // Return initial investment margin + PnL
            $returnAmount = $position->investment_usdt + $pnl;
            
            // Cannot have negative balance from a trade, bounded to 0 (margin call protection simulated)
            if ($returnAmount < 0) $returnAmount = 0;
            
            $wallet->balance_usdt += $returnAmount;
            $wallet->save();

            $trade = PaperTrade::create([
                'user_id' => $user->id,
                'asset_id' => $position->asset_id,
                'type' => $position->type === 'long' ? 'sell' : 'buy', // opposing action to close
                'amount_usdt' => $returnAmount,
                'amount_asset' => $position->amount,
                'price' => $currentPrice,
                'pnl' => $pnl
            ]);

            $position->delete();

            return $pnl;
    }

    public function resetAccount(Request $request)
    {
        $user = $request->user();
        
        DB::beginTransaction();
        try {
            PaperPosition::where('user_id', $user->id)->delete();
            PaperTrade::where('user_id', $user->id)->delete();
            
            $wallet = PaperWallet::firstOrCreate(['user_id' => $user->id]);
            $wallet->balance_usdt = 10000;
            $wallet->save();
            
            DB::commit();
            return response()->json(['message' => 'Account reset to $10,000 successfully.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to reset account.'], 500);
        }
    }

    public function getAiBrief(Request $request)
    {
        $user = $request->user();
        
        $positions = PaperPosition::with('asset')->where('user_id', $user->id)->get();
        $news = \App\Models\NewsArticle::orderBy('published_at', 'desc')->limit(20)->get();
        
        $avgScore = $news->isEmpty() ? 0 : $news->avg('sentiment_score');
        
        $brief = "";
        $recommendation = "";
        
        if ($positions->isEmpty()) {
            if ($avgScore > 0.2) {
                $brief = "The overall market sentiment is positive right now. It might be a good time to look for entry opportunities in major assets.";
                $recommendation = "Consider opening a Long position in strong assets like BTC or ETH.";
            } elseif ($avgScore < -0.2) {
                $brief = "Market sentiment is currently bearish, driven by recent negative news. Caution is advised.";
                $recommendation = "You might want to explore Short positions or wait for the market to stabilize.";
            } else {
                $brief = "The market is currently showing mixed signals with a neutral sentiment.";
                $recommendation = "Hold onto your cash and watch for clear trend formations before trading.";
            }
        } else {
            $longCount = $positions->where('type', 'long')->count();
            $shortCount = $positions->where('type', 'short')->count();
            
            $brief = "You currently hold {$positions->count()} active positions ({$longCount} Long, {$shortCount} Short). ";
            
            if ($avgScore > 0.2) {
                $brief .= "Recent market news is highly positive. ";
                if ($longCount > $shortCount) {
                    $recommendation = "Your portfolio is well-positioned for the current bullish sentiment. Consider holding your long positions to maximize profits.";
                } else {
                    $recommendation = "Warning: The bullish market sentiment works against your short-heavy portfolio. Consider tightening stop-losses or closing risky short positions.";
                }
            } elseif ($avgScore < -0.2) {
                $brief .= "Recent market news is negative, signaling a bearish trend. ";
                if ($shortCount > $longCount) {
                    $recommendation = "Your short positions align well with the current bearish market sentiment. You are positioned to profit from market drops.";
                } else {
                    $recommendation = "Warning: The bearish market sentiment is a risk to your long positions. Consider hedging or cutting losses early if support levels break.";
                }
            } else {
                $brief .= "The overall market sentiment is neutral right now. ";
                $recommendation = "Keep an eye on individual asset technicals, as macro news is not providing a strong directional bias.";
            }
        }

        return response()->json([
            'brief' => $brief,
            'recommendation' => $recommendation,
            'sentiment_score' => round($avgScore, 2),
            'generated_at' => now()->toIso8601String()
        ]);
    }

    public function executeAutoPilot(Request $request)
    {
        $user = $request->user();
        $symbol = $request->input('symbol', 'BTCUSDT');
        
        $asset = Asset::where('symbol', $symbol)->first();
        if (!$asset) {
            return response()->json(['success' => false, 'error' => 'Asset not found']);
        }

        // Get Latest Price
        $currentPrice = $this->getCurrentPrice($asset->id);
        if (!$currentPrice) {
            return response()->json(['success' => false, 'error' => 'Could not fetch current price']);
        }

        // Get MA50
        $sql = "
            SELECT AVG(close) as ma_50
            FROM (
                SELECT close FROM historical_prices 
                WHERE asset_id = ? 
                ORDER BY timestamp DESC 
                LIMIT 50
            ) sub
        ";
        $maResult = DB::selectOne($sql, [$asset->id]);
        $ma50 = $maResult->ma_50 ?? $currentPrice;

        // Get Sentiment
        $news = \App\Models\NewsArticle::orderBy('published_at', 'desc')->limit(20)->get();
        $avgScore = $news->isEmpty() ? 0 : $news->avg('sentiment_score');
        $gaugeScore = round(($avgScore + 1) * 50);

        // Simple Decision Logic
        $action = 'hold';
        $reason = "Market conditions are neutral (Price: $currentPrice, MA50: " . round($ma50, 2) . ", Sentiment: $gaugeScore). Holding.";

        if ($currentPrice > $ma50 && $gaugeScore >= 55) {
            $action = 'buy';
            $reason = "Price is above MA50 and sentiment is positive ($gaugeScore/100). Executing LONG.";
        } elseif ($currentPrice < $ma50 && $gaugeScore <= 45) {
            $action = 'sell';
            $reason = "Price is below MA50 and sentiment is negative ($gaugeScore/100). Executing SHORT.";
        }

        if ($action === 'hold') {
            return response()->json([
                'success' => true,
                'action' => 'hold',
                'reason' => $reason
            ]);
        }

        // Check if we already have an open position for this asset to prevent spamming
        $existingPos = PaperPosition::where('user_id', $user->id)->where('asset_id', $asset->id)->first();
        if ($existingPos) {
            return response()->json([
                'success' => true,
                'action' => 'hold',
                'reason' => "Conditions met for $action, but you already have an open position for $symbol. Holding."
            ]);
        }

        // Execute Trade (Margin = 500 USDT)
        $amountUsdt = 500;
        
        $wallet = PaperWallet::firstOrCreate(
            ['user_id' => $user->id],
            ['balance_usdt' => 10000]
        );

        if ($wallet->balance_usdt < $amountUsdt) {
            return response()->json([
                'success' => false,
                'action' => 'error',
                'reason' => "Insufficient balance to execute auto-pilot trade."
            ]);
        }

        $wallet->balance_usdt -= $amountUsdt;
        $wallet->save();

        $amountToken = $amountUsdt / $currentPrice;

        // Set SL/TP (2% Risk, 5% Reward)
        $sl = $action === 'buy' ? $currentPrice * 0.98 : $currentPrice * 1.02;
        $tp = $action === 'buy' ? $currentPrice * 1.05 : $currentPrice * 0.95;

        $pos = PaperPosition::create([
            'user_id' => $user->id,
            'asset_id' => $asset->id,
            'type' => $action === 'buy' ? 'long' : 'short',
            'amount' => $amountToken,
            'avg_buy_price' => $currentPrice,
            'investment_usdt' => $amountUsdt,
            'stop_loss' => $sl,
            'take_profit' => $tp,
        ]);

        PaperTrade::create([
            'user_id' => $user->id,
            'asset_id' => $asset->id,
            'type' => $action === 'buy' ? 'long' : 'short',
            'amount' => $amountToken,
            'price' => $currentPrice,
            'status' => 'opened',
        ]);

        return response()->json([
            'success' => true,
            'action' => $action,
            'reason' => $reason
        ]);
    }
}
