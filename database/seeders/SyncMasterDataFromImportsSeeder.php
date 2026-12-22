<?php

namespace Database\Seeders;

use App\Services\Imports\MasterDataFolderSyncService;
use Illuminate\Database\Seeder;

class SyncMasterDataFromImportsSeeder extends Seeder
{
    /**
     * Sinkronisasi master data riil (Pegawai, Kelas, Mapel, Penugasan, Ruangan, Jadwal PBM)
     * secara dinamis dari direktori spreadsheet terkonfigurasi.
     * Menjaga data dummy staging tetap utuh (seluruh hasil sync ditandai metadata.is_dummy = false).
     */
    public function run(): void
    {
        $dir = config('imports.master_dir', storage_path('app/imports/master_data'));
        if (! is_dir($dir)) {
            $this->command?->warn("Direktori master import belum tersedia ({$dir}), melewati SyncMasterDataFromImportsSeeder.");

            return;
        }

        $sourceTag = config('imports.source_tag', MasterDataFolderSyncService::DEFAULT_SOURCE_TAG);
        $this->command?->info("=== MENYINKRONKAN MASTER DATA DINAMIS DARI: {$dir} ===");

        $stats = app(MasterDataFolderSyncService::class)->sync($dir, false, true, $sourceTag);

        $this->command?->info(sprintf(
            'Pegawai: %d baru, %d diperbarui (unik NIY: %d) | Kelas: %d baru, %d diperbarui | Mapel: %d baru, %d diperbarui | Penugasan: %d dibuat | Rombel Siswa: %d dipetakan (%d sudah real, %d belum cocok) | Jadwal: %d baru, %d diperbarui, %d dilewati, %d gagal.',
            $stats['pegawai']['created'],
            $stats['pegawai']['updated'],
            $stats['pegawai']['unique_niy'],
            $stats['kelas']['created'],
            $stats['kelas']['updated'],
            $stats['mapel']['created'],
            $stats['mapel']['updated'],
            $stats['teachings']['created'],
            $stats['student_rombels']['updated'] ?? 0,
            $stats['student_rombels']['already_real'] ?? 0,
            $stats['student_rombels']['unmatched'] ?? 0,
            $stats['jadwal']['created'],
            $stats['jadwal']['updated'],
            $stats['jadwal']['skipped'],
            $stats['jadwal']['failed'],
        ));

        if (! empty($stats['errors'])) {
            $this->command?->warn('Peringatan baris jadwal (maks 10): ' . implode(' | ', array_slice($stats['errors'], 0, 10)));
        }
    }
}

