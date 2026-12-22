<?php

namespace App\Console\Commands;

use App\Models\DormitoryPermit;
use App\Models\Employee;
use App\Models\Notification;
use App\Services\ParentStudentNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class MonitorDormitoryPermitDeadlines extends Command
{
    protected $signature = 'dormitory:monitor-permit-deadlines';

    protected $description = 'Pantau batas jam kembali izin asrama (near_deadline 30 menit & overdue) lalu kirim notifikasi otomatis ke Orang Tua dan Musyrif.';

    public function handle(ParentStudentNotificationService $parentNotif): int
    {
        $now = now();
        $nearWindowEnd = $now->copy()->addMinutes(30);

        $activePermits = DormitoryPermit::query()
            ->with(['student:id,full_name,nama_lengkap'])
            ->whereNull('actual_return_at')
            ->whereNotNull('scheduled_return_at')
            ->whereNotIn('status', ['kembali', 'returned', 'ditolak', 'rejected', 'cancelled'])
            ->where(function ($q) {
                $q->where('status', 'keluar')
                    ->orWhereIn('presence_status', ['di_luar', 'berobat', 'pulang']);
            })
            ->where('scheduled_return_at', '<=', $nearWindowEnd)
            ->get();

        $nearNotified = 0;
        $overdueNotified = 0;

        foreach ($activePermits as $permit) {
            $scheduledReturn = Carbon::parse($permit->scheduled_return_at);
            $studentName = $permit->student?->full_name ?: ($permit->student?->nama_lengkap ?: 'Santri');
            $deadlineKey = $scheduledReturn->format('YmdHi');
            $formattedJam = $scheduledReturn->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB';

            if ($now->greaterThanOrEqualTo($scheduledReturn)) {
                $lateMinutes = (int) round(abs($scheduledReturn->diffInMinutes($now)));
                if ($permit->deadline_status !== 'overdue' || (int) $permit->late_minutes !== $lateMinutes) {
                    $permit->update([
                        'deadline_status' => 'overdue',
                        'late_minutes' => $lateMinutes,
                    ]);
                }

                $cacheKey = "dormitory_permit_overdue:{$permit->id}:{$deadlineKey}";
                if (Cache::add($cacheKey, true, now()->addHours(24))) {
                    $body = "Ananda {$studentName} (#{$permit->permit_number}) telah melewati batas jam kembali asrama ({$formattedJam}). Mohon segera konfirmasi kepulangan atau ajukan perpanjangan.";

                    if ($permit->student_id) {
                        $parentNotif->notifyForStudent(
                            studentId: (string) $permit->student_id,
                            title: 'Batas Jam Kembali Asrama Terlewati',
                            body: $body,
                            channel: 'dormitory_permit',
                            metadata: [
                                'type' => 'dormitory_overdue',
                                'permit_id' => (string) $permit->id,
                                'permit_number' => (string) $permit->permit_number,
                                'late_minutes' => $lateMinutes,
                            ],
                            includeStudent: false
                        );
                    }

                    foreach ($this->resolveMusyrifUserIds($permit) as $musyrifUserId) {
                        try {
                            Notification::deliver(
                                userId: $musyrifUserId,
                                title: 'Santri Terlambat Kembali Asrama',
                                body: "{$studentName} (#{$permit->permit_number}) melewati batas jam kembali ({$formattedJam}, terlambat +{$lateMinutes} menit).",
                                channel: 'dormitory_permit',
                                metadata: [
                                    'type' => 'dormitory_overdue_musyrif',
                                    'permit_id' => (string) $permit->id,
                                    'student_id' => (string) $permit->student_id,
                                    'late_minutes' => $lateMinutes,
                                ]
                            );
                        } catch (\Throwable) {
                            // Jangan hentikan loop jika satu penerima gagal
                        }
                    }

                    $overdueNotified++;
                }
            } else {
                if ($permit->deadline_status !== 'near_deadline') {
                    $permit->update(['deadline_status' => 'near_deadline']);
                }

                $cacheKey = "dormitory_permit_near:{$permit->id}:{$deadlineKey}";
                if (Cache::add($cacheKey, true, now()->addHours(12))) {
                    $remainingMin = max(1, (int) round($now->diffInMinutes($scheduledReturn)));
                    if ($permit->student_id) {
                        $parentNotif->notifyForStudent(
                            studentId: (string) $permit->student_id,
                            title: 'Pengingat Jam Kembali Asrama',
                            body: "Sekitar {$remainingMin} menit lagi menuju batas jam kembali asrama ananda {$studentName} (#{$permit->permit_number}) pada {$formattedJam}.",
                            channel: 'dormitory_permit',
                            metadata: [
                                'type' => 'dormitory_near_deadline',
                                'permit_id' => (string) $permit->id,
                                'permit_number' => (string) $permit->permit_number,
                            ],
                            includeStudent: false
                        );
                    }
                    $nearNotified++;
                }
            }
        }

        $this->info("Selesai memantau {$activePermits->count()} izin aktif: {$nearNotified} pengingat mendekati batas, {$overdueNotified} peringatan terlambat.");

        return self::SUCCESS;
    }

    /**
     * Kumpulkan user_id Musyrif/PIC terkait izin untuk menerima peringatan keterlambatan.
     *
     * @return array<int, string>
     */
    private function resolveMusyrifUserIds(DormitoryPermit $permit): array
    {
        $employeeIds = array_values(array_unique(array_filter([
            $permit->approved_by_musyrif_id,
            $permit->pic_employee_id,
        ])));

        $userIds = [];
        if (! empty($employeeIds)) {
            $userIds = Employee::query()
                ->whereIn('id', $employeeIds)
                ->whereNotNull('user_id')
                ->pluck('user_id')
                ->map(fn ($id) => (string) $id)
                ->all();
        }

        if ($permit->checked_out_by) {
            $userIds[] = (string) $permit->checked_out_by;
        }

        return array_values(array_unique(array_filter($userIds)));
    }
}

