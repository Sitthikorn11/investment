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
        // Clear existing positions as the architecture is completely changing
        \Illuminate\Support\Facades\DB::table('paper_positions')->truncate();
        
        Schema::table('paper_positions', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'asset_id']);
            $table->string('type', 10)->default('long')->after('asset_id');
            $table->decimal('investment_usdt', 15, 4)->default(0)->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('paper_positions', function (Blueprint $table) {
            $table->dropColumn(['type', 'investment_usdt']);
            $table->unique(['user_id', 'asset_id']);
        });
    }
};
