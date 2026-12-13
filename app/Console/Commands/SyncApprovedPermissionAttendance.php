<?php

namespace App\Console\Commands;

use App\Models\StudentAttendancePermission;
use App\Services\PermissionAttendanceSyncService;
use Illuminate\Console\Command;

class SyncApprovedPermissionAttendance extends Command
{
    protected $signature = 'attendance:sync-approved-permissions
        {--from= : Hanya izin yang berakhir pada/setelah tanggal ini (YYYY-MM-DD)}
        {--student= : Hanya untuk student_id tertentu}
        {--dry-run : Tampilkan izin yang akan diproses tanpa menulis data}';

    protected $description = 'Backfill: tulis status IZIN/SAKIT ke presensi harian & mapel untuk pengajuan izin siswa yang sudah disetujui.';

    public function handle(PermissionAttendanceSyncService $sync): int
    {
        $query = StudentAttendancePermission::query()
            ->where('status', 'approved')
            ->whereNotNull('start_date')
            ->when($this->option('from'), fn ($q, $from) => $q->whereDate('end_date', '>=', $from))
            ->when($this->option('student'), fn ($q, $sid) => $q->where('student_id', $sid))
            ->orderBy('start_date');

        $total = ['permissions' => 0, 'daily' => 0, 'lessons' => 0];

        foreach ($query->cursor() as $permission) {
            $total['permissions']++;
            $range = $permission->start_date?->format('Y-m-d') . ' s/d ' . ($permission->end_date?->format('Y-m-d') ?? '-');

            if ($this->option('dry-run')) {
                $this->line("[dry-run] {$permission->id} student={$permission->student_id} {$permission->type} {$range}");
                continue;
            }

            $res = $sync->apply($permission);
            $total['daily'] += $res['daily'] ?? 0;
            $total['lessons'] += $res['lessons'] ?? 0;
            $this->line("{$permission->id} {$permission->type} {$range} -> harian: {$res['daily']}, mapel: {$res['lessons']}");
        }

        $this->info("Selesai. Izin diproses: {$total['permissions']}, baris harian: {$total['daily']}, baris mapel: {$total['lessons']}.");

        return self::SUCCESS;
    }
}

