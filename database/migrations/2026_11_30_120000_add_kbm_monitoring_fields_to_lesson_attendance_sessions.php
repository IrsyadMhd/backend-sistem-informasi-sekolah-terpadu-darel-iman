<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lesson_attendance_sessions')) {
            return;
        }

        Schema::table('lesson_attendance_sessions', function (Blueprint $table): void {
            if (! Schema::hasColumn('lesson_attendance_sessions', 'substitute_employee_id')) {
                $table->uuid('substitute_employee_id')->nullable()->after('teaching_session_status');
                $table->foreign('substitute_employee_id')
                    ->references('id')
                    ->on('employees')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('lesson_attendance_sessions', 'kbm_status')) {
                $table->string('kbm_status', 30)->nullable()->after('substitute_employee_id');
            }

            if (! Schema::hasColumn('lesson_attendance_sessions', 'late_minutes')) {
                $table->integer('late_minutes')->default(0)->after('kbm_status');
            }

            if (! Schema::hasColumn('lesson_attendance_sessions', 'substitute_reason')) {
                $table->string('substitute_reason', 255)->nullable()->after('late_minutes');
            }

            if (! Schema::hasColumn('lesson_attendance_sessions', 'assigned_by')) {
                $table->uuid('assigned_by')->nullable()->after('substitute_reason');
                $table->foreign('assigned_by')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('lesson_attendance_sessions', 'assigned_at')) {
                $table->timestampTz('assigned_at')->nullable()->after('assigned_by');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lesson_attendance_sessions')) {
            return;
        }

        Schema::table('lesson_attendance_sessions', function (Blueprint $table): void {
            if (Schema::hasColumn('lesson_attendance_sessions', 'substitute_employee_id')) {
                $table->dropForeign(['substitute_employee_id']);
                $table->dropColumn('substitute_employee_id');
            }
            if (Schema::hasColumn('lesson_attendance_sessions', 'assigned_by')) {
                $table->dropForeign(['assigned_by']);
                $table->dropColumn('assigned_by');
            }
            foreach (['kbm_status', 'late_minutes', 'substitute_reason', 'assigned_at'] as $col) {
                if (Schema::hasColumn('lesson_attendance_sessions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

