<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\ClassSchedule;
use App\Models\LessonAttendanceSession;
use App\Models\TeachingAttendance;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class KbmLiveStatusService
{
    public function toleranceMinutes(): int
    {
        return max(1, (int) config('attendance.kbm_no_show_tolerance_minutes', 15));
    }

    /**
     * Evaluate real-time KBM status for a single schedule on a given reference date.
     */
    public function evaluateScheduleStatus(
        ClassSchedule $sch,
        ?TeachingAttendance $att,
        ?LessonAttendanceSession $sess,
        bool $gateCheckedIn,
        Carbon $refDate,
        string $timeNow,
        bool $isToday = true
    ): array {
        $tolerance = $this->toleranceMinutes();
        $timeStart = $sch->time_start ? substr((string) $sch->time_start, 0, 5) : '07:30';
        $timeEnd = $sch->time_end ? substr((string) $sch->time_end, 0, 5) : '09:00';
        $startStr = strlen((string) $sch->time_start) === 5 ? $sch->time_start.':00' : (string) ($sch->time_start ?: '07:30:00');
        $endStr = strlen((string) $sch->time_end) === 5 ? $sch->time_end.':00' : (string) ($sch->time_end ?: '09:00:00');

        $startDt = Carbon::parse($refDate->toDateString().' '.$startStr);
        $nowDt = Carbon::parse($refDate->toDateString().' '.$timeNow);
        $elapsedMinutes = $nowDt->greaterThan($startDt) ? (int) $startDt->diffInMinutes($nowDt) : 0;

        $hasSessionStarted = (bool) ($sess && (
            in_array($sess->teaching_session_status, ['active', 'ready', 'completed'], true)
            || $sess->session_started_at !== null
            || in_array($sess->status, ['draft', 'final', 'locked', 'revised'], true)
        ));
        $hasCheckIn = (bool) ($att && in_array(strtolower((string) ($att->status ?? '')), ['hadir', 'tepat_waktu', 'terlambat'], true));
        $isCompleted = (bool) ($sess && ($sess->teaching_session_status === 'completed' || $sess->status === 'final' || $sess->status === 'locked'));
        $isSubstituted = (bool) ($sess && ($sess->kbm_status === 'substituted' || ! empty($sess->substitute_employee_id)));
        $isExcused = (bool) ($sess && $sess->kbm_status === 'excused');

        $lateMinutes = (int) ($sess?->late_minutes ?? ($att?->metadata['late_minutes'] ?? 0));
        if ($lateMinutes === 0 && ($hasSessionStarted || $hasCheckIn)) {
            $actualStart = $sess?->session_started_at ?? $att?->check_in_at;
            if ($actualStart) {
                $actualCarbon = $actualStart instanceof Carbon ? $actualStart : Carbon::parse($actualStart);
                if ($actualCarbon->greaterThan($startDt)) {
                    $lateMinutes = (int) $startDt->diffInMinutes($actualCarbon);
                }
            }
        }

        $isOngoing = false;
        $isLateNoShow = false;
        $status = 'scheduled';
        $kbmStatus = 'scheduled';

        if ($isExcused) {
            $status = 'excused';
            $kbmStatus = 'excused';
        } elseif ($isCompleted) {
            $status = 'completed';
            $kbmStatus = $isSubstituted ? 'substituted' : ($lateMinutes >= $tolerance ? 'late_check_in' : 'completed');
        } elseif ($isSubstituted) {
            $status = ($timeNow > $endStr && $isToday) ? 'completed' : 'substituted';
            $kbmStatus = 'substituted';
            $isOngoing = ($timeNow >= $startStr && $timeNow <= $endStr);
        } elseif ($hasSessionStarted || $hasCheckIn) {
            if ($isToday && $timeNow > $endStr) {
                $status = 'completed';
                $kbmStatus = $lateMinutes >= $tolerance ? 'late_check_in' : 'completed';
            } else {
                $status = 'ongoing';
                $kbmStatus = $lateMinutes >= $tolerance ? 'late_check_in' : 'ongoing';
                $isOngoing = true;
            }
        } elseif ($isToday && $timeNow > $endStr) {
            $status = 'missed';
            $kbmStatus = 'absent';
        } elseif ($isToday && $timeNow >= $startStr && $timeNow <= $endStr) {
            if ($elapsedMinutes >= $tolerance) {
                $status = 'late_no_show';
                $kbmStatus = 'late_no_show';
                $isLateNoShow = true;
            } else {
                $status = 'waiting_checkin';
                $kbmStatus = 'waiting_checkin';
            }
        }

        $subEmp = $sess?->substituteEmployee;
        $subName = $subEmp?->nama_lengkap ?? $subEmp?->user?->name ?? null;

        return [
            'status' => $status,
            'kbm_status' => $kbmStatus,
            'is_ongoing' => $isOngoing,
            'is_late_no_show' => $isLateNoShow,
            'gate_checked_in' => $gateCheckedIn,
            'elapsed_minutes' => $elapsedMinutes,
            'late_minutes' => $lateMinutes,
            'tolerance_minutes' => $tolerance,
            'substitute_employee_id' => $sess?->substitute_employee_id ? (string) $sess->substitute_employee_id : null,
            'substitute_teacher_name' => $subName,
            'substitute_reason' => $sess?->substitute_reason,
            'time_start' => $timeStart,
            'time_end' => $timeEnd,
        ];
    }

    /**
     * Get live KBM schedules and summary for a set of education unit IDs.
     */
    public function getLiveSummaryAndSessions(array $unitIds = [], ?Carbon $refDate = null, array $filters = []): array
    {
        $refCarbon = $refDate ? $refDate->copy() : now();
        $dateStr = $refCarbon->toDateString();
        $isToday = $dateStr === now()->toDateString();
        $timeNow = $isToday ? now()->format('H:i:s') : '23:59:59';
        $dayOfWeek = ! empty($filters['day_of_week']) && $filters['day_of_week'] !== 'all'
            ? (int) $filters['day_of_week']
            : (int) $refCarbon->dayOfWeekIso;

        if (! Schema::hasTable('class_schedules')) {
            return ['summary' => $this->emptySummary(), 'sessions' => []];
        }

        $schedQuery = ClassSchedule::query()
            ->with(['subject', 'kelas.unitPendidikan', 'employee.user'])
            ->where(fn ($q) => $q->where('is_active', true)->orWhereNull('is_active'));

        if (! empty($unitIds)) {
            $schedQuery->where(function ($q) use ($unitIds) {
                $q->whereHas('kelas', fn ($kq) => $kq->whereIn('unit_pendidikan_id', $unitIds))
                    ->orWhere(function ($q2) use ($unitIds) {
                        $q2->whereNull('kelas_id')
                            ->whereHas('employee', fn ($eq) => $eq->whereIn('unit_id', $unitIds));
                    });
            });
        }

        if (($filters['day_of_week'] ?? null) !== 'all') {
            $schedQuery->where('day_of_week', $dayOfWeek);
        }

        $schedList = $schedQuery->orderBy('day_of_week')->orderBy('time_start')->limit(150)->get();
        if ($schedList->isEmpty()) {
            return ['summary' => $this->emptySummary(), 'sessions' => []];
        }

        $sIds = $schedList->pluck('id');
        $empIds = $schedList->pluck('employee_id')->filter()->unique()->values();

        $attMap = Schema::hasTable('teaching_attendances')
            ? TeachingAttendance::whereIn('schedule_id', $sIds)
                ->whereDate('attendance_date', $dateStr)
                ->get()
                ->keyBy('schedule_id')
            : collect();

        $sessMap = Schema::hasTable('lesson_attendance_sessions')
            ? LessonAttendanceSession::with('substituteEmployee.user')
                ->whereIn('schedule_id', $sIds)
                ->whereDate('attendance_date', $dateStr)
                ->get()
                ->keyBy('schedule_id')
            : collect();

        $gateMap = ($empIds->isNotEmpty() && Schema::hasTable('attendances'))
            ? Attendance::whereIn('employee_id', $empIds)
                ->whereDate('attendance_date', $dateStr)
                ->whereIn('status', ['hadir', 'Hadir', 'terlambat', 'Terlambat', 'tepat_waktu'])
                ->pluck('employee_id')
                ->flip()
            : collect();

        $sessions = $schedList->map(function (ClassSchedule $sch) use ($attMap, $sessMap, $gateMap, $refCarbon, $timeNow, $isToday) {
            $att = $attMap->get($sch->id);
            $sess = $sessMap->get($sch->id);
            $gateCheckedIn = $sch->employee_id ? $gateMap->has($sch->employee_id) : false;

            $eval = $this->evaluateScheduleStatus($sch, $att, $sess, $gateCheckedIn, $refCarbon, $timeNow, $isToday);

            $subjectName = $sch->subject?->name ?? $sch->subject?->nama_mapel ?? 'Mata Pelajaran';
            $teacherName = $sch->employee?->nama_lengkap ?? $sch->employee?->user?->name ?? 'Guru Pengampu';
            $className = $sch->kelas?->nama_kelas ?? $sch->kelas?->kode_kelas ?? 'Kelas';
            $unitName = $sch->kelas?->unitPendidikan?->name ?? $sch->kelas?->unitPendidikan?->nama ?? '-';
            $room = $sch->ruangan ?? $sch->room ?? 'Ruang KBM';
            $hasJournal = ! empty(trim((string) ($sess?->meeting_notes ?? $att?->meeting_notes ?? '')));

            return array_merge($eval, [
                'id' => (string) $sch->id,
                'schedule_id' => (string) $sch->id,
                'session_id' => $sess?->id ? (string) $sess->id : null,
                'attendance_date' => $refCarbon->toDateString(),
                'day_of_week' => (int) ($sch->day_of_week ?? 1),
                'day_name' => ClassSchedule::DAY_NAMES[$sch->day_of_week] ?? 'Hari',
                'start_time' => $eval['time_start'],
                'end_time' => $eval['time_end'],
                'subject_name' => $subjectName,
                'teacher_name' => $teacherName,
                'teacher_employee_id' => $sch->employee_id ? (string) $sch->employee_id : null,
                'teacher_user_id' => $sch->employee?->user_id ? (string) $sch->employee->user_id : null,
                'class_name' => $className,
                'unit_id' => $sch->kelas?->unit_pendidikan_id ? (string) $sch->kelas->unit_pendidikan_id : null,
                'unit_name' => $unitName,
                'room' => $room,
                'has_journal' => $hasJournal,
                'requires_journal' => ($eval['status'] === 'completed') && ! $hasJournal,
                'attendance_status' => $att?->status ?? 'belum_presensi',
                'session_status' => $sess?->teaching_session_status ?? ($eval['status'] === 'completed' ? 'completed' : 'belum_mulai'),
                'topic' => $sess?->topic ?? $att?->topic,
                'meeting_notes' => $sess?->meeting_notes,
            ]);
        });

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $statusFilter = $filters['status'];
            $sessions = $sessions->filter(fn ($row) => $row['status'] === $statusFilter || $row['kbm_status'] === $statusFilter);
        }

        $sessionsArr = $sessions->values()->toArray();
        $total = count($sessionsArr);
        $ongoing = collect($sessionsArr)->where('status', 'ongoing')->count();
        $completed = collect($sessionsArr)->where('status', 'completed')->count();
        $lateNoShow = collect($sessionsArr)->where('status', 'late_no_show')->count();
        $waitingCheckin = collect($sessionsArr)->where('status', 'waiting_checkin')->count();
        $missed = collect($sessionsArr)->where('status', 'missed')->count();
        $substituted = collect($sessionsArr)->where('kbm_status', 'substituted')->count();
        $excused = collect($sessionsArr)->where('status', 'excused')->count();
        $effectiveDoneOrActive = $ongoing + $completed + $substituted;

        return [
            'summary' => [
                'total_scheduled' => $total,
                'ongoing' => $ongoing,
                'completed' => $completed,
                'late_no_show' => $lateNoShow,
                'waiting_checkin' => $waitingCheckin,
                'missed' => $missed,
                'substituted' => $substituted,
                'excused' => $excused,
                'tolerance_minutes' => $this->toleranceMinutes(),
                'kbm_compliance_rate' => $total > 0 ? round(($effectiveDoneOrActive / $total) * 100, 1) : 100.0,
            ],
            'sessions' => $sessionsArr,
        ];
    }

    private function emptySummary(): array
    {
        return [
            'total_scheduled' => 0,
            'ongoing' => 0,
            'completed' => 0,
            'late_no_show' => 0,
            'waiting_checkin' => 0,
            'missed' => 0,
            'substituted' => 0,
            'excused' => 0,
            'tolerance_minutes' => $this->toleranceMinutes(),
            'kbm_compliance_rate' => 100.0,
        ];
    }
}

