<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('feeding_evidence') && !Schema::hasColumn('feeding_evidence', 'phash')) {
            Schema::table('feeding_evidence', function (Blueprint $table) {
                $table->string('phash', 16)->nullable()->index()->after('sort_order');
            });
        }

        if (Schema::hasTable('feeding_activities')) {
            Schema::table('feeding_activities', function (Blueprint $table) {
                if (!Schema::hasColumn('feeding_activities', 'appeal_status')) {
                    $table->string('appeal_status', 20)->default('NONE')->after('flags');
                }
                if (!Schema::hasColumn('feeding_activities', 'appeal_reason')) {
                    $table->text('appeal_reason')->nullable()->after('appeal_status');
                }
                if (!Schema::hasColumn('feeding_activities', 'appealed_at')) {
                    $table->timestamp('appealed_at')->nullable()->after('appeal_reason');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('feeding_evidence') && Schema::hasColumn('feeding_evidence', 'phash')) {
            Schema::table('feeding_evidence', function (Blueprint $table) {
                $table->dropIndex(['phash']);
                $table->dropColumn('phash');
            });
        }

        if (Schema::hasTable('feeding_activities')) {
            Schema::table('feeding_activities', function (Blueprint $table) {
                $cols = [];
                foreach (['appeal_status', 'appeal_reason', 'appealed_at'] as $col) {
                    if (Schema::hasColumn('feeding_activities', $col)) {
                        $cols[] = $col;
                    }
                }
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
