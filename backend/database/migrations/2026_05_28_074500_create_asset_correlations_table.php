<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_correlations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id_1')->constrained('assets')->onDelete('cascade');
            $table->foreignId('asset_id_2')->constrained('assets')->onDelete('cascade');
            $table->date('calculated_date');
            $table->decimal('correlation_coefficient', 5, 4);
            $table->timestamps();

            $table->unique(['asset_id_1', 'asset_id_2', 'calculated_date'], 'asset_corr_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_correlations');
    }
};
