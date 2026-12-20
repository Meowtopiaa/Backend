<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EN-23 (ADP-13): persetujuan adopter untuk tiket insiden darurat, serta catatan dan waktu penanganan admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adoption_issues', function (Blueprint $table) {
            $table->boolean('incident_requested')->default(false);
            $table->text('handle_note')->nullable();
            $table->timestamp('handled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('adoption_issues', function (Blueprint $table) {
            $table->dropColumn(['incident_requested', 'handle_note', 'handled_at']);
        });
    }
};
