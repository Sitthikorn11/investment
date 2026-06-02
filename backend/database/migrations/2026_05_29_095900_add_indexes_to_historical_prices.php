<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('historical_prices', function (Blueprint $table) {
            $table->index(['asset_id', 'timestamp'], 'idx_asset_timestamp');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('historical_prices', function (Blueprint $table) {
            $table->dropIndex('idx_asset_timestamp');
        });
    }
};
