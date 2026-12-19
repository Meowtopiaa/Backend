<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('feeding_spot_favorites')) {
            Schema::create('feeding_spot_favorites', function (Blueprint $table) {
                $table->char('id', 26)->primary();
                $table->char('user_id', 26);
                $table->char('spot_id', 26);
                $table->timestamps();

                $table->unique(['user_id', 'spot_id']);
                $table->index('spot_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('spot_id')->references('id')->on('feeding_spots')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('feeding_spot_favorites');
    }
};
