<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paper_positions', function (Blueprint $table) {
            $table->decimal('stop_loss', 15, 6)->nullable()->after('avg_buy_price');
            $table->decimal('take_profit', 15, 6)->nullable()->after('stop_loss');
        });

        Schema::table('paper_trades', function (Blueprint $table) {
            $table->decimal('pnl', 15, 4)->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('paper_positions', function (Blueprint $table) {
            $table->dropColumn(['stop_loss', 'take_profit']);
        });

        Schema::table('paper_trades', function (Blueprint $table) {
            $table->dropColumn(['pnl']);
        });
    }
};
