<?php

namespace App\Console\Commands;

use App\Services\LegacyCalendarMigrationService;
use Illuminate\Console\Command;

class MigrateLegacyCalendarCommand extends Command
{
    protected $signature = 'simsit:migrate-legacy-calendar {--dry-run : Simulasikan pemetaan tanpa menulis ke database}';

    protected $description = 'Migrasi idempoten agenda kalender lama dari pengumuman_sekolahs ke academic_calendar_events';

    public function handle(LegacyCalendarMigrationService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->info($dryRun ? 'Menjalankan simulasi migrasi kalender (DRY-RUN)...' : 'Menjalankan migrasi kalender ke Central Calendar...');

        $result = $service->migrateFromPengumumanSekolahs($dryRun);

        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Diperiksa', $result['inspected']],
                ['Berhasil Dimigrasikan', $result['migrated']],
                ['Dilewati (Bukan Kalender)', $result['skipped_non_calendar']],
                ['Dilewati (Sudah Dimigrasi)', $result['skipped_already_migrated']],
                ['Perlu Tinjauan (needs_review)', $result['needs_review']],
                ['Error', $result['errors']],
            ]
        );

        return $result['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}

