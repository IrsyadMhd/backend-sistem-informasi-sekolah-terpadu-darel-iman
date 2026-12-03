<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dormitory_permits')) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE dormitory_permits DROP CONSTRAINT IF EXISTS dormitory_permits_permit_type_check');
            DB::statement("ALTER TABLE dormitory_permits ADD CONSTRAINT dormitory_permits_permit_type_check CHECK (permit_type::text = ANY (ARRAY['pulang_terjadwal','sakit_berobat','pesiar_mingguan','kunjungan_ortu','pulang_berkala','izin_khusus','libur_semester','kegiatan_luar']::text[]))");
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('dormitory_permits')) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE dormitory_permits DROP CONSTRAINT IF EXISTS dormitory_permits_permit_type_check');
            DB::statement("ALTER TABLE dormitory_permits ADD CONSTRAINT dormitory_permits_permit_type_check CHECK (permit_type::text = ANY (ARRAY['pesiar_mingguan','kunjungan_ortu','pulang_berkala','izin_khusus']::text[]))");
        }
    }
};

