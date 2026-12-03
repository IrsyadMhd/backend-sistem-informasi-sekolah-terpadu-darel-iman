<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('master_kurikulum', function (Blueprint $table) {
            if (! Schema::hasColumn('master_kurikulum', 'program_type')) {
                $table->string('program_type', 30)->default('fullday')->after('jenjang');
            }
            if (! Schema::hasColumn('master_kurikulum', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('program_type');
            }
            if (! Schema::hasColumn('master_kurikulum', 'parent_kurikulum_id')) {
                $table->uuid('parent_kurikulum_id')->nullable()->after('version');
                $table->foreign('parent_kurikulum_id')
                    ->references('id')
                    ->on('master_kurikulum')
                    ->onDelete('set null');
            }
            if (! Schema::hasColumn('master_kurikulum', 'approval_status')) {
                $table->string('approval_status', 30)->default('approved')->after('status');
            }
            if (! Schema::hasColumn('master_kurikulum', 'approved_by')) {
                $table->uuid('approved_by')->nullable()->after('approval_status');
            }
            if (! Schema::hasColumn('master_kurikulum', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
            if (! Schema::hasColumn('master_kurikulum', 'approval_notes')) {
                $table->text('approval_notes')->nullable()->after('approved_at');
            }
        });

        // Sinkronkan program_type dari education_units secara dinamis
        $units = DB::table('education_units')->pluck('program_type', 'id');
        foreach ($units as $unitId => $programType) {
            if (! empty($programType)) {
                DB::table('master_kurikulum')
                    ->where('unit_pendidikan_id', $unitId)
                    ->update(['program_type' => strtolower((string) $programType)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('master_kurikulum', function (Blueprint $table) {
            if (Schema::hasColumn('master_kurikulum', 'parent_kurikulum_id')) {
                $table->dropForeign(['parent_kurikulum_id']);
            }
            $cols = array_filter([
                Schema::hasColumn('master_kurikulum', 'program_type') ? 'program_type' : null,
                Schema::hasColumn('master_kurikulum', 'version') ? 'version' : null,
                Schema::hasColumn('master_kurikulum', 'parent_kurikulum_id') ? 'parent_kurikulum_id' : null,
                Schema::hasColumn('master_kurikulum', 'approval_status') ? 'approval_status' : null,
                Schema::hasColumn('master_kurikulum', 'approved_by') ? 'approved_by' : null,
                Schema::hasColumn('master_kurikulum', 'approved_at') ? 'approved_at' : null,
                Schema::hasColumn('master_kurikulum', 'approval_notes') ? 'approval_notes' : null,
            ]);
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};

