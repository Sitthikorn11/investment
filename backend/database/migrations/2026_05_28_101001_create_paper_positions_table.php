<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('paper_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('asset_id')->constrained()->onDelete('cascade');
            $table->decimal('amount', 15, 6);
            $table->decimal('avg_buy_price', 15, 4);
            $table->timestamps();

            // A user should only have one active position record per asset
            $table->unique(['user_id', 'asset_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('paper_positions');
    }
};
