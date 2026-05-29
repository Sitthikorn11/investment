<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HistoricalPrice extends Model
{
    protected $fillable = ['asset_id', 'timestamp', 'open', 'high', 'low', 'close', 'volume'];

    protected $casts = [
        'timestamp' => 'datetime',
    ];

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }
}
