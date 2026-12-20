<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * EN-22 (ADP-11, ADP-12): alasan dan aktor keputusan admin, waktu server saat bukti dikirim,
 * dan satu pengembalian terbuka (PENDING/APPROVED) per adopsi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adoption_returns', function (Blueprint $table) {
            $table->text('decision_note')->nullable();
            $table->char('decided_by', 26)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('evidence_submitted_at')->nullable();

            $table->foreign('decided_by')->references('id')->on('users')->nullOnDelete();
        });

        DB::statement("CREATE UNIQUE INDEX adoption_return_one_open_per_adoption ON adoption_returns (adoption_id) WHERE status IN ('PENDING', 'APPROVED')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS adoption_return_one_open_per_adoption');

        Schema::table('adoption_returns', function (Blueprint $table) {
            $table->dropForeign(['decided_by']);
            $table->dropColumn(['decision_note', 'decided_by', 'decided_at', 'evidence_submitted_at']);
        });
    }
};
