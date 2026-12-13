<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\ClassSchedule;
use App\Models\LmsPresensi;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentAttendancePermission;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Menyinkronkan pengajuan Izin/Sakit siswa yang DISETUJUI ke data presensi:
 *  - Presensi harian (tabel attendances) -> status IZIN / SAKIT
 *  - Presensi mapel (tabel lms_presensi) -> status izin / sakit untuk setiap jadwal di rentang tanggal
 *
 * Aturan aman:
 *  - Tidak pernah menimpa catatan hadir/terlambat nyata (scan gerbang / presensi guru).
 *  - Baris hasil sinkron ditandai (attendance_method=PERMISSION / recorded_method=permission_sync)
 *    sehingga bisa dihapus kembali bila izin ditolak / direvisi / dibatalkan.
 */
class PermissionAttendanceSyncService
{
    public const DAILY_METHOD = 'PERMISSION';

    public const LESSON_METHOD = 'permission_sync';

    /**
     * Terapkan / cabut sinkron sesuai status izin saat ini.
     */
    public function syncForPermission(StudentAttendancePermission $permission): array
    {
        if ($permission->status === 'approved' && ! $permission->trashed()) {
            return $this->apply($permission);
        }

        return ['removed' => $this->revoke($permission)];
    }

    public function apply(StudentAttendancePermission $permission): array
    {
        $student = Student::query()->with(['kelas', 'schoolClass'])->find($permission->student_id);
        if (! $student || ! $permission->start_date) {
            return ['daily' => 0, 'lessons' => 0];
        }

        $isSick = str_contains(strtolower((string) $permission->type), 'sakit');
        $dailyStatus = $isSick ? Attendance::STATUS_SAKIT : Attendance::STATUS_IZIN;
        $lessonStatus = $isSick ? 'sakit' : 'izin';
        $typeLabel = $isSick ? 'Sakit' : 'Izin';
        $note = "{$typeLabel} disetujui (pengajuan orang tua): " . trim((string) $permission->reason);

        $start = Carbon::parse($permission->start_date)->startOfDay();
        $end = Carbon::parse($permission->end_date ?: $permission->start_date)->startOfDay();
        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }
        // Batasi rentang yang wajar agar data salah input tidak membanjiri tabel
        if ($start->diffInDays($end) > 62) {
            $end = $start->copy()->addDays(62);
        }

        $schedules = $this->studentSchedules($student);
        $academic = $this->academicContext($student);
        $unitId = $student->unit_id ?: ($student->kelas?->unit_pendidikan_id ?? null);

        $daily = 0;
        $lessons = 0;

        DB::transaction(function () use ($permission, $student, $start, $end, $schedules, $academic, $unitId, $dailyStatus, $lessonStatus, $note, &$daily, &$lessons) {
            foreach (CarbonPeriod::create($start, $end) as $day) {
                $date = $day->toDateString();
                $daySchedules = $schedules->where('day_of_week', $day->dayOfWeekIso);

                // Presensi harian: hari kerja (Senin–Jumat) atau hari yang memiliki jadwal
                if ($day->isWeekday() || $daySchedules->isNotEmpty()) {
                    $existing = Attendance::query()
                        ->where('student_id', $student->id)
                        ->whereDate('attendance_date', $date)
                        ->first();

                    $isRealPresence = $existing && $existing->check_in_time
                        && in_array(strtoupper((string) $existing->status), ['HADIR', 'PRESENT', 'TERLAMBAT'], true);

                    if (! $isRealPresence) {
                        $payload = [
                            'tipe_presensi' => Attendance::TIPE_SISWA,
                            'unit_pendidikan_id' => $unitId,
                            'class_id' => $student->class_id,
                            'status' => $dailyStatus,
                            'attendance_method' => self::DAILY_METHOD,
                            'keterangan' => $note,
                            'approved_by' => $permission->reviewed_by,
                            'metadata' => array_merge(is_array($existing?->metadata) ? $existing->metadata : [], [
                                'source' => 'student_attendance_permission',
                                'permission_id' => (string) $permission->id,
                            ]),
                        ];

                        if ($existing) {
                            $existing->update($payload);
                        } else {
                            Attendance::create($payload + $academic + [
                                'student_id' => $student->id,
                                'attendance_date' => $date,
                            ]);
                        }
                        $daily++;
                    }
                }

                // Presensi mapel: isi hanya jadwal yang belum memiliki catatan
                foreach ($daySchedules as $schedule) {
                    $row = LmsPresensi::withTrashed()
                        ->where('jadwal_pelajaran_id', $schedule->id)
                        ->where('siswa_id', $student->id)
                        ->whereDate('tanggal', $date)
                        ->first();

                    if ($row && ! $row->trashed() && $row->recorded_method !== self::LESSON_METHOD
                        && ! in_array($row->status_hadir, ['belum_diverifikasi', 'belum_diisi', 'alpa', null, ''], true)) {
                        continue; // sudah ada catatan nyata dari guru (hadir/terlambat/izin/sakit)
                    }

                    $values = [
                        'status_hadir' => $lessonStatus,
                        'keterangan' => $note,
                        'verification_status' => 'verified',
                        'recorded_method' => self::LESSON_METHOD,
                        'recorded_at' => now(),
                        'recorded_by' => $permission->reviewed_by,
                        'capture_metadata' => ['permission_id' => (string) $permission->id],
                    ];

                    if ($row) {
                        if ($row->trashed()) {
                            $row->restore();
                        }
                        $row->update($values);
                    } else {
                        LmsPresensi::create($values + [
                            'jadwal_pelajaran_id' => $schedule->id,
                            'siswa_id' => $student->id,
                            'tanggal' => $date,
                            'pertemuan_ke' => 1,
                        ]);
                    }
                    $lessons++;
                }
            }
        });

        return ['daily' => $daily, 'lessons' => $lessons];
    }

    /**
     * Hapus baris presensi yang dibuat oleh sinkron izin ini (dipanggil saat izin ditolak / direvisi / dibatalkan).
     */
    public function revoke(StudentAttendancePermission $permission): int
    {
        $pid = (string) $permission->id;
        $removed = 0;

        try {
            $removed += Attendance::query()
                ->where('student_id', $permission->student_id)
                ->where('attendance_method', self::DAILY_METHOD)
                ->whereNull('check_in_time')
                ->where('metadata->permission_id', $pid)
                ->delete();

            $removed += LmsPresensi::query()
                ->where('siswa_id', $permission->student_id)
                ->where('recorded_method', self::LESSON_METHOD)
                ->where('capture_metadata->permission_id', $pid)
                ->forceDelete();
        } catch (\Throwable $e) {
            Log::warning('PermissionAttendanceSync revoke failed: ' . $e->getMessage());
        }

        return $removed;
    }

    private function studentSchedules(Student $student): Collection
    {
        $classIds = array_values(array_unique(array_filter([$student->kelas_id, $student->class_id])));
        if (empty($classIds)) {
            return collect();
        }

        $base = ClassSchedule::query()
            ->where(fn ($q) => $q->whereIn('class_id', $classIds)->orWhereIn('kelas_id', $classIds))
            ->where(fn ($q) => $q->where('is_active', true)->orWhereNull('is_active'));

        $activeSemesterId = Semester::query()->where('is_active', true)->value('id');
        if ($activeSemesterId) {
            $inSemester = (clone $base)->where('semester_id', $activeSemesterId)->get();
            if ($inSemester->isNotEmpty()) {
                return $inSemester;
            }
        }

        return $base->get();
    }

    private function academicContext(Student $student): array
    {
        $class = $student->kelas ?: $student->schoolClass;
        $academicYearId = $student->academic_year_id ?? $class?->tahun_ajaran_id ?? $class?->academic_year_id;
        $semesterId = $student->semester_id ?? $class?->semester_id;

        return [
            'academic_year_id' => $academicYearId ?: AcademicYear::query()->where('is_active', true)->value('id'),
            'semester_id' => $semesterId ?: Semester::query()->where('is_active', true)->value('id'),
        ];
    }
}

