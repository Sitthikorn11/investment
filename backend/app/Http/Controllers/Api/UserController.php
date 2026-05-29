<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserPreference;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function getPreferences(Request $request)
    {
        $preferences = UserPreference::firstOrCreate(
            ['user_id' => $request->user()->id],
            [
                'settings' => ['default_limit' => 100, 'show_ma' => true, 'theme' => 'dark'],
                'watchlist' => ['BTCUSDT']
            ]
        );

        return response()->json($preferences);
    }

    public function updatePreferences(Request $request)
    {
        $request->validate([
            'settings' => 'nullable|array',
            'watchlist' => 'nullable|array'
        ]);

        $preferences = UserPreference::firstOrCreate(['user_id' => $request->user()->id]);
        
        if ($request->has('settings')) {
            $preferences->settings = $request->input('settings');
        }
        
        if ($request->has('watchlist')) {
            $preferences->watchlist = $request->input('watchlist');
        }
        
        $preferences->save();

        return response()->json($preferences);
    }
}
