<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('class_schedule_teachers')) {
            Schema::create('class_schedule_teachers', function (Blueprint $table) {
                $table->uuid('class_schedule_id');
                $table->uuid('employee_id');
                $table->boolean('is_primary')->default(false);
                $table->timestamps();

                $table->primary(['class_schedule_id', 'employee_id']);
                $table->foreign('class_schedule_id')
                    ->references('id')
                    ->on('class_schedules')
                    ->onDelete('cascade');
                $table->foreign('employee_id')
                    ->references('id')
                    ->on('employees')
                    ->onDelete('cascade');
                $table->index('employee_id');
            });
        }

        // Backfill guru pengampu utama yang sudah ada pada class_schedules
        $now = now();
        DB::table('class_schedules')
            ->whereNotNull('employee_id')
            ->select('id', 'employee_id')
            ->orderBy('id')
            ->chunk(200, function ($rows) use ($now) {
                $inserts = [];
                foreach ($rows as $row) {
                    $inserts[] = [
                        'class_schedule_id' => $row->id,
                        'employee_id' => $row->employee_id,
                        'is_primary' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                if (! empty($inserts)) {
                    DB::table('class_schedule_teachers')->insertOrIgnore($inserts);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_schedule_teachers');
    }
};

