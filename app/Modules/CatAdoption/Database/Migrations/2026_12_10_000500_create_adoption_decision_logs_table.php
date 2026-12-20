<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EN-25 (ADP-15): riwayat seluruh keputusan admin. Kolom keputusan di tiap tabel hanya menyimpan keputusan terakhir,
 * sehingga riwayat lengkap (misalnya minta perbaikan lalu disetujui) dicatat di tabel ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adoption_decision_logs', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->string('subject_type'); // APPLICATION, RETURN, ISSUE
            $table->char('subject_id', 26);
            $table->string('action');
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->text('note');
            $table->char('actor_id', 26)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id', 'created_at']);
            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adoption_decision_logs');
    }
};
