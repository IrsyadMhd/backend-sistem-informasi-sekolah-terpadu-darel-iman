<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_calendar_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('academic_year_id');
            $table->uuid('semester_id')->nullable();
            $table->uuid('education_unit_id')->nullable();
            $table->uuid('parent_period_id')->nullable();

            $table->string('scope', 20)->default('foundation');
            $table->string('program_type', 20)->default('all');
            $table->string('period_type', 40);
            $table->string('name', 150);
            $table->date('start_date');
            $table->date('end_date');
            $table->smallInteger('priority')->default(0);

            $table->boolean('is_instructional_day')->nullable();
            $table->boolean('is_school_operational_day')->nullable();
            $table->boolean('is_boarding_operational_day')->nullable();
            $table->boolean('is_effective_day')->nullable();

            $table->string('approval_status', 30)->default('draft');
            $table->timestampTz('submitted_at')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->jsonb('metadata')->nullable();
            $table->uuid('created_by');
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->timestampsTz();

            $table->foreign('academic_year_id')->references('id')->on('academic_years')->restrictOnDelete();
            $table->foreign('semester_id')->references('id')->on('semesters')->restrictOnDelete();
            $table->foreign('education_unit_id')->references('id')->on('education_units')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

            $table->index(
                ['academic_year_id', 'scope', 'education_unit_id', 'program_type', 'approval_status'],
                'cal_periods_scope_idx'
            );
            $table->index(['start_date', 'end_date'], 'cal_periods_date_idx');
        });

        Schema::table('academic_calendar_periods', function (Blueprint $table) {
            $table->foreign('parent_period_id')->references('id')->on('academic_calendar_periods')->restrictOnDelete();
        });

        Schema::create('academic_calendar_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('academic_year_id');
            $table->uuid('semester_id')->nullable();
            $table->uuid('period_id')->nullable();
            $table->uuid('education_unit_id')->nullable();
            $table->uuid('parent_event_id')->nullable();

            $table->string('scope', 20)->default('foundation');
            $table->string('program_type', 20)->default('all');
            $table->string('event_kind', 40);
            $table->string('category_code', 50)->default('kegiatan');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->time('time_start')->nullable();
            $table->time('time_end')->nullable();

            $table->boolean('is_instructional_day')->nullable();
            $table->boolean('is_school_operational_day')->nullable();
            $table->boolean('is_boarding_operational_day')->nullable();
            $table->boolean('is_effective_day')->nullable();

            $table->string('color', 30)->default('emerald');
            $table->string('audience', 60)->default('Semua Civitas');
            $table->string('target_module', 120)->nullable();
            $table->string('location', 150)->nullable();

            $table->string('approval_status', 30)->default('draft');
            $table->uuid('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->string('legacy_source_type', 50)->nullable();
            $table->string('legacy_source_id', 160)->nullable();
            $table->jsonb('metadata')->nullable();

            $table->uuid('created_by');
            $table->uuid('updated_by')->nullable();
            $table->softDeletesTz();
            $table->timestampsTz();

            $table->foreign('academic_year_id')->references('id')->on('academic_years')->restrictOnDelete();
            $table->foreign('semester_id')->references('id')->on('semesters')->restrictOnDelete();
            $table->foreign('period_id')->references('id')->on('academic_calendar_periods')->restrictOnDelete();
            $table->foreign('education_unit_id')->references('id')->on('education_units')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

            $table->index(
                ['scope', 'education_unit_id', 'program_type', 'start_date', 'end_date'],
                'cal_events_scope_date_idx'
            );
            $table->index(
                ['academic_year_id', 'semester_id', 'event_kind', 'approval_status'],
                'cal_events_year_kind_idx'
            );
        });

        Schema::table('academic_calendar_events', function (Blueprint $table) {
            $table->foreign('parent_event_id')->references('id')->on('academic_calendar_events')->restrictOnDelete();
        });

        Schema::create('academic_calendar_audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('entity_type', 40);
            $table->uuid('entity_id');
            $table->uuid('academic_year_id')->nullable();
            $table->uuid('education_unit_id')->nullable();
            $table->string('action', 40);
            $table->uuid('actor_id');
            $table->jsonb('before_data')->nullable();
            $table->jsonb('after_data')->nullable();
            $table->text('reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('actor_id')->references('id')->on('users')->restrictOnDelete();

            $table->index(['entity_type', 'entity_id', 'created_at'], 'cal_audit_entity_idx');
            $table->index(['academic_year_id', 'education_unit_id', 'created_at'], 'cal_audit_scope_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE academic_calendar_periods ADD CONSTRAINT chk_cal_periods_dates CHECK (end_date >= start_date)");
            DB::statement("ALTER TABLE academic_calendar_periods ADD CONSTRAINT chk_cal_periods_scope CHECK (scope IN ('foundation', 'unit'))");
            DB::statement("ALTER TABLE academic_calendar_periods ADD CONSTRAINT chk_cal_periods_program CHECK (program_type IN ('all', 'fullday', 'boarding'))");
            DB::statement("ALTER TABLE academic_calendar_periods ADD CONSTRAINT chk_cal_periods_status CHECK (approval_status IN ('draft', 'pending_approval', 'approved', 'rejected', 'archived'))");
            DB::statement("ALTER TABLE academic_calendar_periods ADD CONSTRAINT chk_cal_periods_scope_unit CHECK ((scope = 'foundation' AND education_unit_id IS NULL) OR (scope = 'unit' AND education_unit_id IS NOT NULL))");

            DB::statement("ALTER TABLE academic_calendar_events ADD CONSTRAINT chk_cal_events_dates CHECK (end_date >= start_date)");
            DB::statement("ALTER TABLE academic_calendar_events ADD CONSTRAINT chk_cal_events_scope CHECK (scope IN ('foundation', 'unit'))");
            DB::statement("ALTER TABLE academic_calendar_events ADD CONSTRAINT chk_cal_events_program CHECK (program_type IN ('all', 'fullday', 'boarding'))");
            DB::statement("ALTER TABLE academic_calendar_events ADD CONSTRAINT chk_cal_events_status CHECK (approval_status IN ('draft', 'pending_approval', 'approved', 'rejected', 'archived'))");
            DB::statement("ALTER TABLE academic_calendar_events ADD CONSTRAINT chk_cal_events_scope_unit CHECK ((scope = 'foundation' AND education_unit_id IS NULL) OR (scope = 'unit' AND education_unit_id IS NOT NULL))");

            DB::statement("CREATE UNIQUE INDEX uniq_calendar_legacy_source ON academic_calendar_events (legacy_source_type, legacy_source_id) WHERE legacy_source_type IS NOT NULL AND legacy_source_id IS NOT NULL");
        } else {
            DB::statement("CREATE UNIQUE INDEX uniq_calendar_legacy_source ON academic_calendar_events (legacy_source_type, legacy_source_id) WHERE legacy_source_type IS NOT NULL AND legacy_source_id IS NOT NULL");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_calendar_audit_logs');
        Schema::dropIfExists('academic_calendar_events');
        Schema::dropIfExists('academic_calendar_periods');
    }
};

