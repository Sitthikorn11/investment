<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsArticle extends Model
{
    protected $fillable = [
        'title',
        'url',
        'source',
        'published_at',
        'sentiment_score',
        'sentiment_label'
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'sentiment_score' => 'float',
    ];
}
