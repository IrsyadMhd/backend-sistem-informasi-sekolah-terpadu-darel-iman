<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_modules') || ! Schema::hasTable('app_menus')) {
            return;
        }

        $now = now();

        DB::table('app_modules')->updateOrInsert(
            ['id' => 'keuangan'],
            [
                'name' => 'Keuangan & Koperasi',
                'icon' => 'Wallet',
                'sort_order' => 8,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        DB::table('app_menus')->updateOrInsert(
            ['id' => 'keuangan-dompet-belanja'],
            [
                'module_id' => 'keuangan',
                'name' => 'Dompet & Batas Belanja',
                'path' => '/dashboard/keuangan/dompet-belanja',
                'icon' => 'Wallet',
                'required_permissions' => json_encode([
                    'dashboard.view',
                    'academic.view',
                    'sistem.master_data',
                    'tata_usaha.dashboard.view',
                    'kepala_sekolah.dashboard.view',
                    'wali_kelas.dashboard.view',
                ]),
                'target_roles' => json_encode([
                    'super_admin',
                    'admin',
                    'kepala_sekolah',
                    'tata_usaha',
                    'wali_kelas',
                    'guru',
                    'operator',
                ]),
                'sort_order' => 1,
                'platform' => 'web',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('app_menus')) {
            DB::table('app_menus')->where('id', 'keuangan-dompet-belanja')->delete();
        }
        if (Schema::hasTable('app_modules')) {
            DB::table('app_modules')->where('id', 'keuangan')->delete();
        }
    }
};

