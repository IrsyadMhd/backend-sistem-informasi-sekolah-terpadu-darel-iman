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
                            {--unit_id= : Sinkronkan hanya siswa pada unit pendidikan tertentu}';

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

        $total = 0;
        $updated = 0;
        $failed = 0;

        $query->chunkById(50, function ($students) use ($gateService, &$total, &$updated, &$failed) {
            foreach ($students as $student) {
                $total++;
                try {
                    $state = $gateService->resolveBillingState($student, ['limit' => 50], true);
                    if (in_array($state['sipdei_status'] ?? '', [
                        ChildPortalGateService::STATUS_OK,
                        ChildPortalGateService::STATUS_NO_BILLS,
                        ChildPortalGateService::STATUS_NIS_NOT_FOUND,
                        ChildPortalGateService::STATUS_AMBIGUOUS_NIS,
                    ], true)) {
                        $updated++;
                    } else {
                        $failed++;
                    }
                } catch (\Throwable $e) {
                    $failed++;
                }
            }
        });

        // Clear cached /api/portal/children payloads if student_id was specified
        if ($studentId = $this->option('student_id')) {
            $student = Student::with('parent')->find($studentId);
            if ($student?->parent?->user_id) {
                Cache::forget("portal_children_user_{$student->parent->user_id}");
            }
        }

        $this->info("SIPDEI sync selesai. Total: {$total}, Tersimpan ke DB: {$updated}, Gagal/Tertunda: {$failed}.");

        return self::SUCCESS;
    }
}

