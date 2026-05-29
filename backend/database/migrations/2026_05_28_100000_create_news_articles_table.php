<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_articles', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('url')->unique();
            $table->string('source')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->decimal('sentiment_score', 5, 2)->default(0);
            $table->string('sentiment_label')->default('neutral'); // bullish, bearish, neutral
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_articles');
    }
};
