<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    protected $fillable = ['symbol', 'name', 'type', 'exchange'];

    public function historicalPrices()
    {
        return $this->hasMany(HistoricalPrice::class);
    }
}
