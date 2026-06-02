<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\PaperTradingController;

// Public Analytics Routes with Rate Limiting (60 requests per minute)
Route::middleware('throttle:60,1')->prefix('v1')->group(function () {
    Route::get('/assets', [AnalyticsController::class, 'assets']);
    Route::get('/analytics/candles', [AnalyticsController::class, 'candles']);
    Route::get('/analytics/indicators', [AnalyticsController::class, 'indicators']);
    Route::get('/analytics/ai-levels', [AnalyticsController::class, 'aiLevels']);
    Route::get('/analytics/volatility', [AnalyticsController::class, 'volatility']);
    Route::get('/analytics/correlation', [AnalyticsController::class, 'correlation']);
    Route::get('/analytics/sentiment', [AnalyticsController::class, 'sentiment']);
    Route::get('/analytics/predict', [AnalyticsController::class, 'predict']);
    
    // Admin / Trigger routes (inside v1 but maybe not throttled or throttled, putting here for testing)
    Route::get('/trigger-news-fetch', [AnalyticsController::class, 'triggerFetchNews']);
});

// Authentication Routes (Rate limited to prevent brute force)
Route::middleware('throttle:5,1')->prefix('v1/auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Protected User Routes
Route::middleware('auth:sanctum')->prefix('v1/user')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/preferences', [UserController::class, 'getPreferences']);
    Route::post('/preferences', [UserController::class, 'updatePreferences']);
    
    // Paper Trading
    Route::get('/paper-trading/portfolio', [PaperTradingController::class, 'getPortfolio']);
    Route::get('/paper-trading/ai-brief', [PaperTradingController::class, 'getAiBrief']);
    Route::post('/paper-trading/trade', [PaperTradingController::class, 'executeTrade']);
    Route::post('/paper-trading/close/{id}', [PaperTradingController::class, 'closePosition']);
    Route::post('/paper-trading/reset', [PaperTradingController::class, 'resetAccount']);
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/paper-trading/chat', [AnalyticsController::class, 'chatAssistant']);
        Route::post('/paper-trading/auto-pilot/execute', [PaperTradingController::class, 'executeAutoPilot']);
    });
    
    Route::get('/paper-trading/metrics', [AnalyticsController::class, 'portfolioMetrics']);
    Route::get('/paper-trading/rebalance-recommendation', [AnalyticsController::class, 'rebalanceRecommendation']);
});
