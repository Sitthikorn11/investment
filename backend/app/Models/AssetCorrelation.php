<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssetCorrelation extends Model
{
    protected $fillable = [
        'asset_id_1',
        'asset_id_2',
        'calculated_date',
        'correlation_coefficient'
    ];

    public function asset1()
    {
        return $this->belongsTo(Asset::class, 'asset_id_1');
    }

    public function asset2()
    {
        return $this->belongsTo(Asset::class, 'asset_id_2');
    }
}
