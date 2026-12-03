<?php

namespace App\Services;

use App\Models\AcademicCalendarEvent;
use App\Models\AcademicCalendarPeriod;
use App\Models\DormitoryPermit;
use App\Models\EducationUnit;
use App\Models\Student;
use Carbon\Carbon;

class CalendarOperationalResolverService
{
    /**
     * Tentukan status operasional kalender (KBM, Sekolah Fullday, Asrama Boarding, Hari Efektif)
     * dan mode lokasi Mutabaah ('home' | 'school' | 'boarding') untuk unit dan tanggal tertentu.
     *
     * Hanya memperhitungkan periode & agenda berstatus approval_status = 'approved'.
     */
    public function resolveForUnitAndDate(
        string|Carbon $date,
        ?EducationUnit $unit = null,
        ?string $programTypeOverride = null,
        ?Student $student = null
    ): array {
        $dt = $date instanceof Carbon
            ? $date->copy()->timezone('Asia/Jakarta')
            : Carbon::parse($date, 'Asia/Jakarta');
        $dateStr = $dt->toDateString();

        $programType = $programTypeOverride
            ?: ($unit?->program_type === 'boarding' ? 'boarding' : 'fullday');
        $isWeekend = $dt->isWeekend();

        $isInstructionalDay = ! $isWeekend;
        $isSchoolOperationalDay = ! $isWeekend;
        $isBoardingOperationalDay = true;
        $isEffectiveDay = ! $isWeekend;

        $reason = $isWeekend ? 'Libur Akhir Pekan' : 'Hari Operasional Reguler';
        $sourceType = $isWeekend ? 'weekend' : 'regular';
        $sourceTitle = $reason;

        // 1. Terapkan aturan Periode Operasional yang approved (foundation dulu, lalu unit & priority tertinggi)
        $periods = AcademicCalendarPeriod::query()
            ->where('approval_status', 'approved')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->whereIn('program_type', [$programType, 'all'])
            ->where(function ($q) use ($unit) {
                $q->where('scope', 'foundation');
                if ($unit) {
                    $q->orWhere(function ($u) use ($unit) {
                        $u->where('scope', 'unit')->where('education_unit_id', $unit->id);
                    });
                }
            })
            ->orderByRaw("CASE WHEN scope = 'unit' THEN 1 ELSE 0 END ASC")
            ->orderBy('priority', 'asc')
            ->get();

        foreach ($periods as $period) {
            if ($period->is_boarding_operational_day !== null) {
                $isBoardingOperationalDay = (bool) $period->is_boarding_operational_day;
            }

            // Periode KBM/Ramadan berjangka panjang tidak mengaktifkan hari Sabtu/Minggu menjadi hari masuk Fullday
            if (! $isWeekend || $period->period_type === 'holiday') {
                if ($period->is_instructional_day !== null) {
                    $isInstructionalDay = (bool) $period->is_instructional_day;
                }
                if ($period->is_school_operational_day !== null) {
                    $isSchoolOperationalDay = (bool) $period->is_school_operational_day;
                }
                if ($period->is_effective_day !== null) {
                    $isEffectiveDay = (bool) $period->is_effective_day;
                }
                $reason = $period->name;
                $sourceType = 'period';
                $sourceTitle = $period->name;
            }
        }

        // 2. Terapkan override Event Kalender yang approved (foundation dulu, lalu unit; terbaru menang)
        $events = AcademicCalendarEvent::query()
            ->where('approval_status', 'approved')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->whereIn('program_type', [$programType, 'all'])
            ->where(function ($q) use ($unit) {
                $q->where('scope', 'foundation');
                if ($unit) {
                    $q->orWhere(function ($u) use ($unit) {
                        $u->where('scope', 'unit')->where('education_unit_id', $unit->id);
                    });
                }
            })
            ->where(function ($q) {
                $q->whereNotNull('is_instructional_day')
                    ->orWhereNotNull('is_school_operational_day')
                    ->orWhereNotNull('is_boarding_operational_day')
                    ->orWhereNotNull('is_effective_day')
                    ->orWhereIn('event_kind', ['national_holiday', 'semester_holiday']);
            })
            ->orderByRaw("CASE WHEN scope = 'unit' THEN 1 ELSE 0 END ASC")
            ->orderBy('created_at', 'asc')
            ->get();

        foreach ($events as $event) {
            $hasExplicitFlags = $event->is_instructional_day !== null
                || $event->is_school_operational_day !== null
                || $event->is_boarding_operational_day !== null
                || $event->is_effective_day !== null;

            if ($event->is_instructional_day !== null) {
                $isInstructionalDay = (bool) $event->is_instructional_day;
            }
            if ($event->is_school_operational_day !== null) {
                $isSchoolOperationalDay = (bool) $event->is_school_operational_day;
            }
            // Untuk Boarding, hanya event unit Ponpes (atau program_type = boarding) yang dapat meliburkan asrama
            if ($event->is_boarding_operational_day !== null && ($event->scope === 'unit' || $event->program_type === 'boarding')) {
                $isBoardingOperationalDay = (bool) $event->is_boarding_operational_day;
            }
            if ($event->is_effective_day !== null) {
                $isEffectiveDay = (bool) $event->is_effective_day;
            }

            if (! $hasExplicitFlags && in_array($event->event_kind, ['national_holiday', 'semester_holiday'], true)) {
                $isInstructionalDay = false;
                $isSchoolOperationalDay = false;
                $isEffectiveDay = false;
                if ($event->scope === 'unit' && $event->program_type === 'boarding') {
                    $isBoardingOperationalDay = false;
                }
            }

            $reason = $event->title;
            $sourceType = $event->scope === 'unit' ? 'unit_event' : 'foundation_event';
            $sourceTitle = $event->title;
        }

        // 3. Khusus santri Boarding: cek status Perpulangan / Izin Pulang aktual (DormitoryPermit)
        // Santri berubah ke mode Di Rumah saat sudah checkout pulang dan belum return-checkin ke Ponpes.
        if ($programType === 'boarding' && $student) {
            $activeLeave = DormitoryPermit::query()
                ->where('student_id', $student->id)
                ->whereIn('permit_type', ['pulang_terjadwal', 'pulang_berkala', 'libur_semester'])
                ->whereIn('status', ['disetujui', 'approved', 'keluar', 'sedang_pulang'])
                ->whereNotNull('actual_departure_at')
                ->whereDate('actual_departure_at', '<=', $dateStr)
                ->where(function ($q) use ($dateStr) {
                    $q->whereNull('actual_return_at')
                        ->orWhereDate('actual_return_at', '>', $dateStr);
                })
                ->latest('actual_departure_at')
                ->first();

            if ($activeLeave) {
                $isBoardingOperationalDay = false;
                $reason = $activeLeave->destination
                    ? "Sedang Pulang / Izin Asrama ({$activeLeave->destination})"
                    : 'Sedang Pulang / Izin Asrama';
                $sourceType = 'dormitory_permit';
                $sourceTitle = $reason;
            }
        }

        // Pada akhir pekan, jika tidak ada event eksplisit yang mengaktifkan sekolah, fullday tetap non-operasional
        $isOperationalForProgram = $programType === 'boarding'
            ? $isBoardingOperationalDay
            : $isSchoolOperationalDay;

        $mutabaahMode = $isOperationalForProgram
            ? ($programType === 'boarding' ? 'boarding' : 'school')
            : 'home';

        return [
            'date' => $dateStr,
            'program_type' => $programType,
            'is_weekend' => $isWeekend,
            'is_instructional_day' => $isInstructionalDay,
            'is_school_operational_day' => $isSchoolOperationalDay,
            'is_boarding_operational_day' => $isBoardingOperationalDay,
            'is_effective_day' => $isEffectiveDay,
            'mutabaah_mode' => $mutabaahMode,
            'is_full_home' => $mutabaahMode === 'home',
            'is_holiday' => $mutabaahMode === 'home',
            'reason' => $reason,
            'source_type' => $sourceType,
            'source_title' => $sourceTitle,
        ];
    }
}

