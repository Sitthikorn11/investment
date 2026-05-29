<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('paper_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->decimal('balance_usdt', 15, 4)->default(10000);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('paper_wallets');
    }
};
