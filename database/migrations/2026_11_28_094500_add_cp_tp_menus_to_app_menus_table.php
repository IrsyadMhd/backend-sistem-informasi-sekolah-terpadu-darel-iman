<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('app_menus')) {
            return;
        }

        $now = now();

        // Geser sort_order menu LMS yang sudah ada agar CP & TP tampil paling atas di grup LMS
        $hasCp = DB::table('app_menus')->where('id', 'lms-capaian-pembelajaran')->exists();
        if (! $hasCp) {
            DB::table('app_menus')
                ->where('module_id', 'lms')
                ->whereNotIn('id', ['lms-capaian-pembelajaran', 'lms-tujuan-pembelajaran'])
                ->increment('sort_order', 2);
        }

        $items = [
            [
                'id' => 'lms-capaian-pembelajaran',
                'module_id' => 'lms',
                'name' => 'Capaian Pembelajaran',
                'path' => '/dashboard/lms/capaian-pembelajaran',
                'icon' => 'Target',
                'required_permissions' => json_encode(['academic.curriculum.view', 'academic.manage', 'lms.view', 'sistem.master_data']),
                'sort_order' => 1,
                'platform' => 'both',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => 'lms-tujuan-pembelajaran',
                'module_id' => 'lms',
                'name' => 'Tujuan Pembelajaran',
                'path' => '/dashboard/lms/tujuan-pembelajaran',
                'icon' => 'CheckSquare',
                'required_permissions' => json_encode(['academic.curriculum.view', 'academic.manage', 'lms.view', 'sistem.master_data']),
                'sort_order' => 2,
                'platform' => 'both',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($items as $item) {
            DB::table('app_menus')->updateOrInsert(['id' => $item['id']], $item);
        }
    }

    public function down(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('app_menus')) {
            return;
        }

        DB::table('app_menus')->whereIn('id', ['lms-capaian-pembelajaran', 'lms-tujuan-pembelajaran'])->delete();
    }
};
