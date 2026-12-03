<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('dormitory_permits', function (Blueprint $table) {
            if (! Schema::hasColumn('dormitory_permits', 'pic_employee_id')) {
                $table->uuid('pic_employee_id')->nullable()->after('approved_by_musyrif_id');
            }
            if (! Schema::hasColumn('dormitory_permits', 'pic_name')) {
                $table->string('pic_name', 150)->nullable()->after('pic_employee_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dormitory_permits', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('dormitory_permits', 'pic_employee_id') ? 'pic_employee_id' : null,
                Schema::hasColumn('dormitory_permits', 'pic_name') ? 'pic_name' : null,
            ]);
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
