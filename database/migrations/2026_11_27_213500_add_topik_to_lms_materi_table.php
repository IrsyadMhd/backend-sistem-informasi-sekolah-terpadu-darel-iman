<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lms_materi')) {
            Schema::table('lms_materi', function (Blueprint $table) {
                if (! Schema::hasColumn('lms_materi', 'topik')) {
                    $table->string('topik', 200)->nullable()->after('judul');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('lms_materi')) {
            Schema::table('lms_materi', function (Blueprint $table) {
                if (Schema::hasColumn('lms_materi', 'topik')) {
                    $table->dropColumn('topik');
                }
            });
        }
    }
};

