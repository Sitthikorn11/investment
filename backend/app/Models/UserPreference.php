<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserPreference extends Model
{
    protected $fillable = ['user_id', 'settings', 'watchlist'];

    protected $casts = [
        'settings' => 'array',
        'watchlist' => 'array'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
