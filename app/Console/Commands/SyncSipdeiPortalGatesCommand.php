<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\ChildPortalGateService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncSipdeiPortalGatesCommand extends Command
{
    protected $signature = 'sipdei:sync-portal-gates
                            {--student_id= : Sinkronkan hanya satu ID siswa tertentu}
                            {--unit_id= : Sinkronkan hanya siswa pada unit pendidikan tertentu}
                            {--limit= : Batasi jumlah siswa per eksekusi (default dari config services.sipdei.sync_batch_limit)}
                            {--delay-ms= : Jeda antar permintaan ke SIPDEI dalam milidetik}';

    protected $description = 'Sinkronkan data tagihan & status SIPDEI siswa ke database (portal_gate_snapshot) secara berkala.';

    public function handle(ChildPortalGateService $gateService): int
    {
        $query = Student::query()
            ->with('educationUnit')
            ->where('is_active', true);

        if ($studentId = $this->option('student_id')) {
            $query->where('id', $studentId);
        }
        if ($unitId = $this->option('unit_id')) {
            $query->where('unit_id', $unitId);
        }

        // Prioritaskan siswa yang belum pernah tersinkron, lalu yang paling lama tidak disinkronkan
        $query->orderByRaw('CASE WHEN portal_gate_synced_at IS NULL THEN 0 ELSE 1 END ASC')
            ->orderBy('portal_gate_synced_at', 'asc')
            ->orderBy('id', 'asc');

        $delayMs = $this->option('delay-ms') !== null
            ? max(0, (int) $this->option('delay-ms'))
            : max(0, (int) config('services.sipdei.sync_delay_ms', 250));
        $batchLimit = $this->option('limit') !== null
            ? max(0, (int) $this->option('limit'))
            : ($this->option('student_id') ? 0 : max(0, (int) config('services.sipdei.sync_batch_limit', 150)));
        $maxConsecutive429 = max(1, (int) config('services.sipdei.sync_max_consecutive_rate_limits', 5));

        if ($batchLimit > 0) {
            $query->limit($batchLimit);
        }

        $total = 0;
        $updated = 0;
        $failed = 0;
        $consecutive429 = 0;
        $stoppedByRateLimit = false;

        foreach ($query->cursor() as $student) {
            $total++;
            try {
                $state = $gateService->resolveBillingState($student, ['limit' => 50], true);
                $statusCode = (int) ($state['sipdei_meta']['status_code'] ?? $state['http_status'] ?? 0);

                if (in_array($state['sipdei_status'] ?? '', [
                    ChildPortalGateService::STATUS_OK,
                    ChildPortalGateService::STATUS_NO_BILLS,
                    ChildPortalGateService::STATUS_NIS_NOT_FOUND,
                    ChildPortalGateService::STATUS_AMBIGUOUS_NIS,
                ], true)) {
                    $updated++;
                    $consecutive429 = 0;
                } else {
                    $failed++;
                    if ($statusCode === 429) {
                        $consecutive429++;
                        if ($consecutive429 >= $maxConsecutive429) {
                            $stoppedByRateLimit = true;
                            $this->warn("Dihentikan lebih awal karena SIPDEI mengembalikan HTTP 429 berturut-turut ({$consecutive429}x).");
                            break;
                        }
                    } else {
                        $consecutive429 = 0;
                    }
                }
            } catch (\Throwable $e) {
                $failed++;
            }

            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }
        }

        // Clear cached /api/portal/children payloads if student_id was specified
        if ($studentId = $this->option('student_id')) {
            $student = Student::with('parent')->find($studentId);
            if ($student?->parent?->user_id) {
                Cache::forget("portal_children_user_{$student->parent->user_id}");
            }
        }

        $suffix = $stoppedByRateLimit ? ' (berhenti sementara karena rate limit 429)' : '';
        $this->info("SIPDEI sync selesai{$suffix}. Total: {$total}, Tersimpan ke DB: {$updated}, Gagal/Tertunda: {$failed}.");

        return self::SUCCESS;
    }
}

