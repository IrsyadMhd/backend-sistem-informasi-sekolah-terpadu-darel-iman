<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (! Schema::hasColumn('students', 'portal_gate_unlocked')) {
                $table->boolean('portal_gate_unlocked')->default(false)->after('is_active');
            }
            if (! Schema::hasColumn('students', 'portal_gate_unlocked_until')) {
                $table->timestamp('portal_gate_unlocked_until')->nullable()->after('portal_gate_unlocked');
            }
            if (! Schema::hasColumn('students', 'portal_gate_unlock_reason')) {
                $table->string('portal_gate_unlock_reason', 500)->nullable()->after('portal_gate_unlocked_until');
            }
            if (! Schema::hasColumn('students', 'portal_gate_unlocked_by')) {
                $table->uuid('portal_gate_unlocked_by')->nullable()->after('portal_gate_unlock_reason');
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            foreach ([
                'portal_gate_unlocked_by',
                'portal_gate_unlock_reason',
                'portal_gate_unlocked_until',
                'portal_gate_unlocked',
            ] as $col) {
                if (Schema::hasColumn('students', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

