<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EN-24 (ADP-14): waktu email pengingat berhasil dikirim, agar tiap pengingat terkirim sekali
 * dan kegagalan tidak tercatat sebagai terkirim.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adoption_followups', function (Blueprint $table) {
            $table->timestamp('reminder_due_sent_at')->nullable();
            $table->timestamp('reminder_day3_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('adoption_followups', function (Blueprint $table) {
            $table->dropColumn(['reminder_due_sent_at', 'reminder_day3_sent_at']);
        });
    }
};
