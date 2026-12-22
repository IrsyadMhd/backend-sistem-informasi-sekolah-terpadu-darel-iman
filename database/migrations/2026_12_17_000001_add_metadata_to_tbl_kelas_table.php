<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_kelas') && ! Schema::hasColumn('tbl_kelas', 'metadata')) {
            Schema::table('tbl_kelas', function (Blueprint $table) {
                $table->jsonb('metadata')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tbl_kelas') && Schema::hasColumn('tbl_kelas', 'metadata')) {
            Schema::table('tbl_kelas', function (Blueprint $table) {
                $table->dropColumn('metadata');
            });
        }
    }
};

