<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (! Schema::hasColumn('students', 'portal_gate_snapshot')) {
                $table->json('portal_gate_snapshot')->nullable()->after('portal_gate_unlocked_by');
            }
            if (! Schema::hasColumn('students', 'portal_gate_synced_at')) {
                $table->timestamp('portal_gate_synced_at')->nullable()->after('portal_gate_snapshot');
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            foreach (['portal_gate_synced_at', 'portal_gate_snapshot'] as $col) {
                if (Schema::hasColumn('students', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

