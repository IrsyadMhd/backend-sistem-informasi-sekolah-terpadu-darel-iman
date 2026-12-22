<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\PengumumanSekolah;
use App\Models\RekapPrestasiSiswa;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class KepalaSekolahDashboardService
{
    public function __construct(private readonly AccessScopeService $accessScope) {}

    public function getDashboardData($user, array $filters = []): array
    {
        $unitQuery = $this->accessScope->accessibleEducationUnits($user);
        if (! empty($filters['unit_id']) && $filters['unit_id'] !== 'all') {
            $this->accessScope->assertEducationUnitAccess($user, (string) $filters['unit_id']);
            $unitQuery->whereKey($filters['unit_id']);
        }

        $emp = Employee::where('user_id', $user->id)->first();
        $userUnitId = ! empty($filters['unit_id']) && $filters['unit_id'] !== 'all'
            ? $filters['unit_id']
            : ($emp?->unit_id ?? data_get($user->metadata, 'education_unit_id') ?? data_get($user->metadata, 'unit_id'));

        if ($userUnitId) {
            $unit = $this->accessScope->accessibleEducationUnits($user)->whereKey($userUnitId)->first();
        } else {
            $unit = $unitQuery->first();
        }
        $targetUnitId = $unit ? $unit->id : null;

        // Context
        $academicPeriodService = app(\App\Services\AcademicPeriodService::class);
        $activeAcademicYear = $academicPeriodService->getActiveYear();
        $activeSemester = $academicPeriodService->getActiveSemester($activeAcademicYear?->id);

        // 1. KPIs scoped to Principal's unit
        $studentQuery = Student::query()
            ->where(function ($q) {
                $q->whereNull('metadata->mutasi_type')
                  ->orWhere('metadata->mutasi_type', '!=', 'keluar');
            });
        if ($targetUnitId && $unit) {
            $studentQuery->where(function ($q) use ($targetUnitId) {
                $q->where('unit_id', $targetUnitId)
                  ->orWhereHas('kelas', function ($kq) use ($targetUnitId) {
                      $kq->where('unit_pendidikan_id', $targetUnitId);
                  });
            });
        }

        $like = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
        $employeeQuery = Employee::query();
        if ($targetUnitId && $unit) {
            $employeeQuery->where('unit_id', $targetUnitId);
        }
        // Eksklusi akun pimpinan (Kepala Sekolah yang sedang login) agar tidak muncul di daftar staf/presensi bawahan
        $employeeQuery->where('user_id', '!=', $user->id);
        if ($emp?->id) {
            $employeeQuery->where('id', '!=', $emp->id);
        }
        $employeeQuery->whereDoesntHave('position', function ($q) {
            $q->whereIn('level_jabatan', [1, 2, 7])
                ->orWhere('satuan_kerja', 'Pengurus')
                ->orWhere('satuan_kerja', 'Bidang Pendidikan')
                ->orWhere('satuan_kerja', 'Kepala Sekolah')
                ->orWhereRaw('LOWER(name) LIKE ?', ['%yayasan%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%pembina%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%pengawas%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%bidang pendidikan%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%divisi pendidikan%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%kepala sekolah%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%kepsek%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%operator%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%superadmin%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%super admin%'])
                ->orWhereRaw('LOWER(name) LIKE ?', ['%administrator%']);
        });
        $employeeQuery->whereDoesntHave('user.roles', function ($q) {
            $q->whereIn('name', [
                'Super Admin',
                'super_admin',
                'superadmin',
                'Admin',
                'admin',
                'administrator',
                'Operator',
                'operator',
                'operator_sekolah',
                'Pengurus Yayasan',
                'pengurus_yayasan',
                'Yayasan',
                'yayasan',
                'Ketua Yayasan',
                'ketua_yayasan',
                'Sekretaris Yayasan',
                'sekretaris_yayasan',
                'Bendahara Yayasan',
                'bendahara_yayasan',
                'Divisi Pendidikan',
                'divisi_pendidikan',
                'Kepala Bidang Pendidikan',
                'kepala_bidang_pendidikan',
                'Kepala Sekolah',
                'kepala_sekolah',
                'kepsek',
            ]);
        });
        $employeeQuery->whereDoesntHave('role', function ($q) {
            $q->whereIn('name', [
                'Super Admin',
                'super_admin',
                'superadmin',
                'Admin',
                'admin',
                'administrator',
                'Operator',
                'operator',
                'operator_sekolah',
                'Pengurus Yayasan',
                'pengurus_yayasan',
                'Yayasan',
                'yayasan',
                'Ketua Yayasan',
                'ketua_yayasan',
                'Sekretaris Yayasan',
                'sekretaris_yayasan',
                'Bendahara Yayasan',
                'bendahara_yayasan',
                'Divisi Pendidikan',
                'divisi_pendidikan',
                'Kepala Bidang Pendidikan',
                'kepala_bidang_pendidikan',
                'Kepala Sekolah',
                'kepala_sekolah',
                'kepsek',
            ]);
        });
        $employeeQuery->where(function ($q) {
            $q->whereNull('nama_lengkap')
              ->orWhere(function ($sq) {
                  $sq->whereRaw('LOWER(nama_lengkap) NOT LIKE ?', ['%yayasan%'])
                     ->whereRaw('LOWER(nama_lengkap) NOT LIKE ?', ['%divisi pendidikan%'])
                     ->whereRaw('LOWER(nama_lengkap) NOT LIKE ?', ['%bidang pendidikan%'])
                     ->whereRaw('LOWER(nama_lengkap) NOT LIKE ?', ['%superadmin%'])
                     ->whereRaw('LOWER(nama_lengkap) NOT LIKE ?', ['%super admin%'])
                     ->whereRaw('LOWER(nama_lengkap) NOT LIKE ?', ['%operator%'])
                     ->whereRaw('LOWER(nama_lengkap) NOT LIKE ?', ['%kepala sekolah%']);
              });
        });

        $classQuery = Kelas::query();
        if ($targetUnitId && $unit) {
            $classQuery->where('unit_pendidikan_id', $targetUnitId);
        }

        if (Schema::hasTable('employees')) {
            if (Schema::hasColumn('employees', 'status')) {
                $employeeQuery->where(function ($q) {
                    $q->whereIn('status', ['Aktif', 'aktif', 'active', 'Tetap'])
                      ->orWhereNull('status');
                });
            } elseif (Schema::hasColumn('employees', 'is_active')) {
                $employeeQuery->where(function ($q) {
                    $q->where('is_active', true)->orWhereNull('is_active');
                });
            }
        }

        $totalSiswa = (clone $studentQuery)->where(function ($q) {
            $q->where('is_active', true)->orWhereNull('is_active');
        })->count();

        $like = DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
        $totalGuru = (clone $employeeQuery)->where(function ($q) use ($like) {
            $q->whereHas('teacher')
              ->orWhereHas('teachings')
              ->orWhere('status_pegawai', $like, '%Guru%')
              ->orWhereHas('position', function ($p) use ($like) {
                  $p->where('name', $like, '%Guru%')
                    ->orWhere('name', $like, '%Pendidik%');
              });
        })->count();

        $totalPegawai = (clone $employeeQuery)->count();
        $totalTendik = max(0, $totalPegawai - $totalGuru);

        $totalKelas = (clone $classQuery)->count();

        $totalRombel = Schema::hasTable('rombels') && $targetUnitId
            ? DB::table('rombels')->where('unit_id', $targetUnitId)->count()
            : $totalKelas;
        if ($totalRombel === 0) {
            $totalRombel = $totalKelas;
        }

        // Attendance today
        $today = now()->toDateString();
        $hadirHariIni = 0;
        $terlambat = 0;
        $izin = 0;
        $sakit = 0;
        $alpha = 0;

        $hadirHariIni = 0;
        $terlambat = 0;
        $izin = 0;
        $sakit = 0;
        $alpha = 0;

        $studentIds = (clone $studentQuery)->pluck('id');

        $latestGate = Schema::hasTable('attendances') && $studentIds->isNotEmpty()
            ? DB::table('attendances')->whereIn('student_id', $studentIds)->max('attendance_date')
            : null;
        $latestLms = Schema::hasTable('lms_presensi') && $studentIds->isNotEmpty()
            ? DB::table('lms_presensi')->whereIn('siswa_id', $studentIds)->max('tanggal')
            : null;
        $latestActiveDate = max($latestGate, $latestLms);

        $attDateToUse = ! empty($filters['date']) ? $filters['date'] : (! empty($filters['attendance_date']) ? $filters['attendance_date'] : ($latestActiveDate ?: $today));

        if ($studentIds->isNotEmpty()) {
            $gateMap = Schema::hasTable('attendances')
                ? DB::table('attendances')
                    ->whereIn('student_id', $studentIds)
                    ->whereDate('attendance_date', $attDateToUse)
                    ->get()
                    ->keyBy('student_id')
                : collect();

            $lmsMap = Schema::hasTable('lms_presensi')
                ? DB::table('lms_presensi')
                    ->whereIn('siswa_id', $studentIds)
                    ->whereDate('tanggal', $attDateToUse)
                    ->get()
                    ->groupBy('siswa_id')
                : collect();

            foreach ($studentIds as $sId) {
                $gate = $gateMap->get($sId);
                $lmsList = $lmsMap->get($sId);

                $isGatePresent = $gate && in_array(strtolower($gate->status ?? ''), ['present', 'hadir', 'late', 'terlambat']);
                $isLessonPresent = false;
                $lmsStatus = null;
                if ($lmsList && $lmsList->isNotEmpty()) {
                    foreach ($lmsList as $lms) {
                        $s = strtolower($lms->status_hadir ?? '');
                        if (in_array($s, ['present', 'hadir', 'late', 'terlambat'])) {
                            $isLessonPresent = true;
                        } elseif (! $lmsStatus) {
                            $lmsStatus = $s;
                        }
                    }
                }

                // Status hijau jika siswa absen gerbang maupun absen di pelajaran
                if ($isGatePresent || $isLessonPresent) {
                    $hadirHariIni++;
                } elseif (($gate && in_array(strtolower($gate->status), ['permission', 'izin'])) || ($lmsStatus && in_array($lmsStatus, ['permission', 'izin']))) {
                    $izin++;
                } elseif (($gate && in_array(strtolower($gate->status), ['sick', 'sakit'])) || ($lmsStatus && in_array($lmsStatus, ['sick', 'sakit']))) {
                    $sakit++;
                } elseif (($gate && in_array(strtolower($gate->status), ['absent', 'alpha', 'alpa'])) || ($lmsStatus && in_array($lmsStatus, ['alpa', 'alpha']))) {
                    $alpha++;
                }
            }
        }

        // Tahfizh setoran hari ini / aktif
        $setoranTahfizhHariIni = 0;
        $studentIds = (clone $studentQuery)->pluck('id');
        if (Schema::hasTable('tahfizh_daily_logs')) {
            $tQuery = DB::table('tahfizh_daily_logs')
                ->whereDate('record_date', $attDateToUse);
            if ($studentIds->isNotEmpty()) {
                $tQuery->whereIn('student_id', $studentIds);
            }
            $setoranTahfizhHariIni = $tQuery->count();
            if ($setoranTahfizhHariIni === 0 && empty($filters['date']) && empty($filters['attendance_date']) && $studentIds->isNotEmpty()) {
                $latestTDate = DB::table('tahfizh_daily_logs')->whereIn('student_id', $studentIds)->max('record_date');
                if ($latestTDate) {
                    $setoranTahfizhHariIni = DB::table('tahfizh_daily_logs')->whereIn('student_id', $studentIds)->whereDate('record_date', $latestTDate)->count();
                }
            }
        } elseif (Schema::hasTable('tahfizh_records')) {
            $tQuery = DB::table('tahfizh_records')
                ->whereDate('record_date', $attDateToUse);
            if ($studentIds->isNotEmpty()) {
                $tQuery->whereIn('student_id', $studentIds);
            }
            $setoranTahfizhHariIni = $tQuery->count();
        }

        $totalPrestasi = 0;
        if (Schema::hasTable('rekap_prestasi_siswas')) {
            $totalPrestasiQuery = RekapPrestasiSiswa::query();
            if ($targetUnitId) {
                $totalPrestasiQuery->whereHas('siswa', fn ($sq) => $sq->where('unit_id', $targetUnitId));
            }
            $totalPrestasi = $totalPrestasiQuery->count();
        }

        $kpis = [
            'total_siswa' => ['total' => $totalSiswa, 'growth' => 0],
            'total_guru' => ['total' => $totalGuru, 'growth' => 0],
            'total_tendik' => ['total' => $totalTendik, 'growth' => 0],
            'total_pegawai' => ['total' => $totalPegawai, 'growth' => 0],
            'total_kelas' => ['total' => $totalKelas, 'growth' => 0],
            'total_rombel' => ['total' => $totalRombel, 'growth' => 0],
            'siswa_hadir_hari_ini' => ['total' => $hadirHariIni, 'growth' => 0],
            'siswa_terlambat' => ['total' => $terlambat, 'growth' => 0],
            'siswa_izin' => ['total' => $izin, 'growth' => 0],
            'siswa_sakit' => ['total' => $sakit, 'growth' => 0],
            'siswa_alpha' => ['total' => $alpha, 'growth' => 0],
            'setoran_tahfizh_hari_ini' => ['total' => $setoranTahfizhHariIni, 'growth' => 0],
            'total_prestasi' => ['total' => $totalPrestasi, 'growth' => 0],
        ];

        // 2. Charts Data
        // Attendance Trend: Perbandingan Fullday (Senin - Jumat) vs Pondok Pesantren (Senin - Sabtu)
        $isPesantren = false;
        if ($unit) {
            $uCode = strtoupper($unit->code ?? '');
            $uName = strtolower($unit->name ?? '');
            $isPesantren = str_contains($uCode, 'PONPES') || str_contains($uCode, 'MAHAD') || str_contains($uName, 'pesantren') || str_contains($uName, 'mahad') || str_contains($uName, 'pondok');
        }

        $trendStudentIds = (clone $studentQuery)->pluck('id');
        $totalSiswaCount = $trendStudentIds->count();

        $dayNames = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];

        // Tentukan tanggal acuan minggu aktif dari tanggal presensi yang digunakan
        $refDate = Carbon::parse($attDateToUse);
        $monday = $refDate->copy()->startOfWeek(Carbon::MONDAY);

        $fulldayDates = collect();
        for ($i = 0; $i < 5; $i++) {
            $fulldayDates->push($monday->copy()->addDays($i));
        }

        $pesantrenDates = collect();
        for ($i = 0; $i < 6; $i++) {
            $pesantrenDates->push($monday->copy()->addDays($i));
        }

        $startWeek = $monday->toDateString();
        $endWeek = $monday->copy()->addDays(6)->toDateString();

        $gateTrend = (Schema::hasTable('attendances') && $trendStudentIds->isNotEmpty())
            ? DB::table('attendances')
                ->whereIn('student_id', $trendStudentIds)
                ->whereBetween('attendance_date', [$startWeek, $endWeek])
                ->get()
            : collect();

        $lmsTrend = (Schema::hasTable('lms_presensi') && $trendStudentIds->isNotEmpty())
            ? DB::table('lms_presensi')
                ->whereIn('siswa_id', $trendStudentIds)
                ->whereBetween('tanggal', [$startWeek, $endWeek])
                ->get()
            : collect();

        $buildTrend = function ($dateCollection) use ($gateTrend, $lmsTrend, $trendStudentIds, $dayNames, $totalSiswaCount) {
            return $dateCollection->map(function ($carbonDate) use ($gateTrend, $lmsTrend, $trendStudentIds, $dayNames, $totalSiswaCount) {
                $dStr = $carbonDate->toDateString();
                $dayNum = $carbonDate->dayOfWeekIso;
                $dayName = $dayNames[$dayNum] ?? 'Hari';

                $gateOnDay = $gateTrend->filter(fn ($x) => str_starts_with($x->attendance_date, $dStr))->keyBy('student_id');
                $lmsOnDay = $lmsTrend->filter(fn ($x) => str_starts_with($x->tanggal, $dStr))->groupBy('siswa_id');

                $hadir = 0;
                $terlambat = 0;
                $alpha = 0;

                foreach ($trendStudentIds as $sId) {
                    $g = $gateOnDay->get($sId);
                    $l = $lmsOnDay->get($sId);

                    $isPres = ($g && in_array(strtolower($g->status ?? ''), ['present', 'hadir', 'late', 'terlambat']))
                        || ($l && $l->contains(fn ($x) => in_array(strtolower($x->status_hadir ?? ''), ['present', 'hadir', 'late', 'terlambat'])));

                    if ($isPres) {
                        $hadir++;
                    } elseif (($g && in_array(strtolower($g->status ?? ''), ['absent', 'alpha', 'alpa'])) || ($l && $l->contains(fn ($x) => in_array(strtolower($x->status_hadir ?? ''), ['alpa', 'alpha'])))) {
                        $alpha++;
                    }
                }

                $rate = $totalSiswaCount > 0 ? round(($hadir / $totalSiswaCount) * 100, 1) : null;

                return [
                    'date' => $dStr,
                    'day_name' => $dayName,
                    'label' => $dayName . ' (' . $carbonDate->format('d/m') . ')',
                    'hadir' => $hadir,
                    'terlambat' => $terlambat,
                    'alpha' => $alpha,
                    'total' => $totalSiswaCount,
                    'rate' => $rate,
                ];
            })->values()->toArray();
        };

        $fulldayTrend = $buildTrend($fulldayDates);
        $pesantrenTrend = $buildTrend($pesantrenDates);
        $attendanceTrend = $isPesantren ? $pesantrenTrend : $fulldayTrend;

        $fallbackAnnImages = [
            'https://images.unsplash.com/photo-1577896851231-70ef18881754?w=600&auto=format&fit=crop&q=80',
            'https://images.unsplash.com/photo-1580582932707-520aed937b7b?w=600&auto=format&fit=crop&q=80',
            'https://images.unsplash.com/photo-1509062522246-3755977927d7?w=600&auto=format&fit=crop&q=80',
            'https://images.unsplash.com/photo-1524178232363-1fb2b075b655?w=600&auto=format&fit=crop&q=80',
            'https://images.unsplash.com/photo-1427504494785-3a9ca7044f45?w=600&auto=format&fit=crop&q=80',
        ];

        // 3. Tables & Alerts
        $recentAnnouncementsQuery = PengumumanSekolah::query()
            ->where('status_aktif', true);
        $this->accessScope->scopeSchoolAnnouncements(
            $recentAnnouncementsQuery,
            $user,
            true,
            $targetUnitId ? [(string) $targetUnitId] : null
        );
        $recentAnnouncements = $recentAnnouncementsQuery
            ->latest()
            ->limit(5)
            ->get()
            ->values()
            ->map(function ($announcement, $idx) use ($fallbackAnnImages) {
                $img = data_get($announcement->data_tambahan, 'gambar_url') 
                    ?? data_get($announcement->data_tambahan, 'image_url') 
                    ?? data_get($announcement->data_tambahan, 'thumbnail')
                    ?? $fallbackAnnImages[$idx % count($fallbackAnnImages)];

                return [
                    'id' => $announcement->id,
                    'judul' => $announcement->judul_pengumuman,
                    'isi' => $announcement->isi_pengumuman,
                    'target' => is_array($announcement->target_peran)
                        ? implode(', ', $announcement->target_peran)
                        : ($announcement->target_peran ?: 'Semua Unit'),
                    'prioritas' => $announcement->prioritas,
                    'created_at' => $announcement->created_at,
                    'gambar_url' => $img,
                    'thumbnail_url' => $img,
                    'kategori' => data_get($announcement->data_tambahan, 'kategori') ?? 'Informasi',
                    'ringkasan' => data_get($announcement->data_tambahan, 'ringkasan') ?? null,
                ];
            });

        // 3b. Sesi KBM Hari Ini (Live Supervisi Pembelajaran Guru untuk Kepala Sekolah)
        $todaySessions = [];
        if (Schema::hasTable('class_schedules')) {
            $refCarbon = Carbon::parse($attDateToUse);
            $dayOfWeek = $refCarbon->dayOfWeekIso; // 1 = Senin, ..., 7 = Minggu
            $timeNow = now()->format('H:i:s');

            $schedQuery = \App\Models\ClassSchedule::query()
                ->with(['subject', 'kelas.unitPendidikan', 'employee.user'])
                ->where(function ($q) {
                    $q->where('is_active', true)->orWhereNull('is_active');
                });

            $unitScopeFn = function ($q) use ($targetUnitId) {
                $q->whereHas('kelas', fn ($kq) => $kq->where('unit_pendidikan_id', $targetUnitId))
                    ->orWhere(function ($q2) use ($targetUnitId) {
                        $q2->whereNull('kelas_id')
                            ->whereHas('employee', fn ($eq) => $eq->where('unit_id', $targetUnitId));
                    });
            };

            if ($targetUnitId) {
                $schedQuery->where($unitScopeFn);
            }

            if (!empty($filters['day_of_week']) && $filters['day_of_week'] !== 'all') {
                $schedQuery->where('day_of_week', (int) $filters['day_of_week']);
            }

            $schedList = $schedQuery->orderBy('day_of_week')->orderBy('time_start')->limit(80)->get();

            if ($schedList->isEmpty()) {
                // Jika hari referensi belum memiliki jadwal atau hari libur, ambil jadwal reguler aktif unit tersebut
                $activeDay = \App\Models\ClassSchedule::query()
                    ->where(fn ($q) => $q->where('is_active', true)->orWhereNull('is_active'))
                    ->when($targetUnitId, fn ($q) => $q->where($unitScopeFn))
                    ->min('day_of_week');

                if ($activeDay) {
                    $schedList = \App\Models\ClassSchedule::query()
                        ->with(['subject', 'kelas.unitPendidikan', 'employee.user'])
                        ->where(fn ($q) => $q->where('is_active', true)->orWhereNull('is_active'))
                        ->where('day_of_week', $activeDay)
                        ->when($targetUnitId, fn ($q) => $q->where($unitScopeFn))
                        ->orderBy('time_start')
                        ->limit(30)
                        ->get();
                }
            }

            if ($schedList->isNotEmpty()) {
                $sIds = $schedList->pluck('id');
                $empIds = $schedList->pluck('employee_id')->filter()->unique()->values();
                $todayCarbon = now();
                $todayDateStr = $todayCarbon->toDateString();
                $todayIso = (int) $todayCarbon->dayOfWeekIso;

                $attMap = Schema::hasTable('teaching_attendances')
                    ? \App\Models\TeachingAttendance::whereIn('schedule_id', $sIds)
                        ->whereDate('attendance_date', $todayDateStr)
                        ->get()
                        ->keyBy('schedule_id')
                    : collect();

                $sessMap = Schema::hasTable('lesson_attendance_sessions')
                    ? \App\Models\LessonAttendanceSession::with('substituteEmployee.user')
                        ->whereIn('schedule_id', $sIds)
                        ->whereDate('attendance_date', $todayDateStr)
                        ->get()
                        ->keyBy('schedule_id')
                    : collect();

                $gateMap = ($empIds->isNotEmpty() && Schema::hasTable('attendances'))
                    ? \App\Models\Attendance::whereIn('employee_id', $empIds)
                        ->whereDate('attendance_date', $todayDateStr)
                        ->whereIn('status', ['hadir', 'Hadir', 'terlambat', 'Terlambat', 'tepat_waktu'])
                        ->pluck('employee_id')
                        ->flip()
                    : collect();

                $kbmLiveService = app(\App\Services\KbmLiveStatusService::class);

                $todaySessions = $schedList->map(function ($sch) use ($attMap, $sessMap, $gateMap, $todayCarbon, $todayIso, $timeNow, $kbmLiveService) {
                    $dayNum = (int) ($sch->day_of_week ?? 1);
                    $isTodaySchedule = ($dayNum === $todayIso);
                    $att = $isTodaySchedule ? $attMap->get($sch->id) : null;
                    $sess = $isTodaySchedule ? $sessMap->get($sch->id) : null;
                    $gateCheckedIn = ($isTodaySchedule && $sch->employee_id) ? $gateMap->has($sch->employee_id) : false;

                    $eval = $kbmLiveService->evaluateScheduleStatus($sch, $att, $sess, $gateCheckedIn, $todayCarbon, $timeNow, $isTodaySchedule);

                    $subjectName = $sch->subject?->name ?? $sch->subject?->nama_mapel ?? 'Mata Pelajaran';
                    $teacherName = $sch->employee?->nama_lengkap ?? $sch->employee?->user?->name ?? 'Guru Pengampu';
                    $className = $sch->kelas?->nama_kelas ?? $sch->kelas?->kode_kelas ?? 'Kelas';
                    $room = $sch->ruangan ?? $sch->room ?? 'Ruang KBM';
                    $hasJournal = ! empty(trim((string) ($sess?->meeting_notes ?? $att?->meeting_notes ?? '')));

                    $dayNum = (int) ($sch->day_of_week ?? 1);
                    $dayName = match ($dayNum) {
                        1 => 'Senin',
                        2 => 'Selasa',
                        3 => 'Rabu',
                        4 => 'Kamis',
                        5 => 'Jumat',
                        6 => 'Sabtu',
                        7 => 'Minggu',
                        default => 'Hari',
                    };

                    return array_merge($eval, [
                        'id' => (string) $sch->id,
                        'schedule_id' => (string) $sch->id,
                        'session_id' => $sess?->id ? (string) $sess->id : null,
                        'day_of_week' => $dayNum,
                        'hari' => $dayName,
                        'day_name' => $dayName,
                        'start_time' => $eval['time_start'],
                        'end_time' => $eval['time_end'],
                        'jam_mulai' => $eval['time_start'],
                        'jam_selesai' => $eval['time_end'],
                        'subject_name' => $subjectName,
                        'mata_pelajaran' => $subjectName,
                        'teacher_name' => $teacherName,
                        'guru' => $teacherName,
                        'teacher_employee_id' => $sch->employee_id ? (string) $sch->employee_id : null,
                        'teacher_user_id' => $sch->employee?->user_id ? (string) $sch->employee->user_id : null,
                        'class_name' => $className,
                        'kelas' => $className,
                        'room' => $room,
                        'ruangan' => $room,
                        'has_journal' => $hasJournal,
                        'requires_journal' => ($eval['status'] === 'completed') && ! $hasJournal,
                        'attendance_status' => $att?->status ?? 'belum_presensi',
                        'session_status' => $sess?->teaching_session_status ?? ($eval['status'] === 'completed' ? 'completed' : 'belum_mulai'),
                        'meeting_number' => $sess?->meeting_number,
                        'topic' => $sess?->topic ?? $att?->topic,
                        'meeting_notes' => $sess?->meeting_notes,
                        'session_closed_at' => $sess?->session_closed_at ? Carbon::parse($sess->session_closed_at)->format('H:i') : null,
                        'stats' => [
                            'present_count' => $sess?->present_count ?? 0,
                            'sick_count' => $sess?->sick_count ?? 0,
                            'permit_count' => $sess?->permit_count ?? 0,
                            'absent_count' => $sess?->absent_count ?? 0,
                            'total_students' => $sess?->total_students ?? 0,
                        ],
                    ]);
                })->values()->toArray();
            }
        }

        // 4. Rekapitulasi Prestasi Siswa (Data Riil dari Database)
        $rekapPrestasi = [];
        if (Schema::hasTable('rekap_prestasi_siswas')) {
            $prestasiQuery = RekapPrestasiSiswa::query()
                ->with(['siswa.kelas', 'siswa.educationUnit']);

            if (! empty($targetUnitId)) {
                $prestasiQuery->whereHas('siswa', function ($sq) use ($targetUnitId) {
                    $sq->where('unit_id', $targetUnitId);
                });
            }

            $items = $prestasiQuery->latest('tanggal_prestasi')->limit(50)->get();

            $unitFallback = $unit ? ($unit->name ?? $unit->nama) : '-';

            $rekapPrestasi = $items->map(fn ($p) => [
                'id' => $p->id,
                'id_siswa' => $p->id_siswa,
                'nama_siswa' => $p->siswa?->full_name ?? 'Siswa',
                'nis' => $p->siswa?->nis ?? '-',
                'avatar_url' => $p->siswa?->photo_url ?? $p->siswa?->avatar_url ?? $p->siswa?->foto ?? null,
                'gender' => $this->normalizeGender($p->siswa?->gender ?? $p->siswa?->jenis_kelamin ?? null),
                'unit_nama' => $p->siswa?->educationUnit?->name ?? $p->siswa?->educationUnit?->nama ?? $p->data_tambahan['unit_name'] ?? $unitFallback,
                'kelas_nama' => $p->siswa?->kelas?->nama_kelas ?? $p->data_tambahan['kelas_name'] ?? 'Kelas',
                'jenis_prestasi' => $p->jenis_prestasi,
                'nama_prestasi' => $p->nama_prestasi,
                'tingkat_prestasi' => $p->tingkat_prestasi ?? 'Internal',
                'tanggal_prestasi' => $p->tanggal_prestasi?->format('Y-m-d'),
                'nilai_prestasi' => $p->nilai_prestasi,
                'keterangan' => $p->keterangan,
                'data_tambahan' => $p->data_tambahan,
            ]);
        }

        $siteSetting = \App\Models\SiteSetting::current();
        $unitNama = $unit ? ($unit->name ?? $unit->nama) : ($siteSetting->school_name ?? '-');
        $unitKode = $unit ? ($unit->code ?? $unit->kode ?? null) : null;
        $unitNpsn = $unit?->metadata['npsn'] ?? $unit?->npsn ?? '-';
        $unitAkreditasi = $unit?->metadata['akreditasi'] ?? $unit?->akreditasi ?? '-';
        $unitAlamat = $unit?->metadata['alamat'] ?? $unit?->alamat ?? $unit?->description ?? ($siteSetting->footer_text ?? '-');
        $unitKepalaSekolah = $unit?->metadata['kepala_sekolah'] ?? $user?->name ?? '-';
        $unitKontak = $unit?->metadata['kontak'] ?? '-';
        
        // 5. Civitas Online & Log Keaktifan (Data Riil Database Unit)
        $onlineUsers = [];
        $onlineLogs = [];

        if (Schema::hasTable('employees')) {
            $empQuery = (clone $employeeQuery);

            if (Schema::hasColumn('employees', 'status')) {
                $empQuery->where(function ($q) {
                    $q->whereIn('status', ['Aktif', 'aktif', 'active', 'Tetap'])
                      ->orWhereNull('status');
                });
            } elseif (Schema::hasColumn('employees', 'is_active')) {
                $empQuery->where(function ($q) {
                    $q->where('is_active', true)->orWhereNull('is_active');
                });
            }

            $empList = $empQuery->with(['user.roles', 'position', 'educationUnit', 'teacher', 'teachings'])->get();

            if ($empList->isNotEmpty()) {
                $userIds = $empList->pluck('user_id')->filter()->unique();
                $recentTokens = collect();
                if ($userIds->isNotEmpty() && Schema::hasTable('personal_access_tokens')) {
                    $recentTokens = DB::table('personal_access_tokens')
                        ->whereIn('tokenable_id', $userIds)
                        ->whereNotNull('last_used_at')
                        ->orderByDesc('last_used_at')
                        ->get()
                        ->groupBy('tokenable_id');
                }

                $recentLogins = collect();
                if ($userIds->isNotEmpty() && Schema::hasTable('login_events')) {
                    $recentLogins = DB::table('login_events')
                        ->where('status', 'success')
                        ->whereIn('user_id', $userIds)
                        ->orderByDesc('created_at')
                        ->get()
                        ->groupBy('user_id');
                }

                $now = now();
                $onlineThreshold = $now->copy()->subMinutes(15);

                $onlineUsers = $empList->map(function ($emp) use ($unitNama, $recentTokens, $recentLogins, $now, $onlineThreshold, $user) {
                    $uName = $emp->nama_lengkap ?? $emp->full_name ?? $emp->name ?? $emp->user?->name ?? 'Pegawai';
                    $isGuru = (bool) (
                        $emp->teacher
                        || ($emp->teachings && $emp->teachings->isNotEmpty())
                        || stripos((string) ($emp->status_pegawai ?? ''), 'guru') !== false
                        || stripos((string) ($emp->position?->name ?? ''), 'guru') !== false
                        || stripos((string) ($emp->position?->name ?? ''), 'pendidik') !== false
                    );
                    $posName = $emp->position?->name ?? $emp->user?->roles?->first()?->name ?? ($isGuru ? 'Tenaga Pendidik / Guru' : ($emp->status_pegawai ?? 'Tenaga Kependidikan'));
                    $rawGender = $emp->jenis_kelamin ?? $emp->gender ?? $emp->user?->gender ?? null;
                    $isFemale = $this->isFemaleGender($rawGender);

                    $uid = $emp->user_id;
                    $lastLoginTime = null;

                    if ($uid) {
                        if (isset($recentTokens[$uid])) {
                            $tok = $recentTokens[$uid]->first();
                            $tokTime = \Carbon\Carbon::parse($tok->last_used_at ?? $tok->created_at);
                            if (! $lastLoginTime || $tokTime->gt($lastLoginTime)) {
                                $lastLoginTime = $tokTime;
                            }
                        }
                        if (isset($recentLogins[$uid])) {
                            $le = $recentLogins[$uid]->first();
                            $leTime = \Carbon\Carbon::parse($le->created_at);
                            if (! $lastLoginTime || $leTime->gt($lastLoginTime)) {
                                $lastLoginTime = $leTime;
                            }
                        }
                    }

                    $isCurrentUser = ($uid && $user && $uid === $user->id);
                    $isOnline = $isCurrentUser || ($lastLoginTime && $lastLoginTime->gte($onlineThreshold));

                    if ($isOnline) {
                        $lastSeen = $isCurrentUser ? 'Aktif sekarang' : 'Masuk ' . $lastLoginTime->locale('id')->diffForHumans();
                        $activity = 'Sesi aktif di portal sistem';
                    } elseif ($lastLoginTime) {
                        $lastSeen = 'Tidak Aktif (Masuk ' . $lastLoginTime->locale('id')->diffForHumans() . ')';
                        $activity = 'Terakhir masuk ' . $lastLoginTime->locale('id')->translatedFormat('d M Y, H:i') . ' WIB';
                    } else {
                        $lastSeen = 'Tidak Aktif';
                        $activity = 'Belum pernah masuk ke sistem';
                    }

                    $nipDisplay = $emp->niy ? 'NIY. ' . $emp->niy : ($emp->nik ? 'NIK. ' . $emp->nik : '—');

                    return [
                        'id' => 'emp-' . $emp->id,
                        'employee_id' => (string) $emp->id,
                        'user_id' => $uid ? (string) $uid : null,
                        'name' => $uName,
                        'nama' => $uName,
                        'role' => $posName,
                        'is_guru' => $isGuru,
                        'nip' => $nipDisplay,
                        'dept' => $emp->educationUnit?->name ?? $emp->unit?->name ?? $unitNama,
                        'activity' => $activity,
                        'lastSeen' => $lastSeen,
                        'last_login_at' => $lastLoginTime ? $lastLoginTime->toIso8601String() : null,
                        'is_online' => $isOnline,
                        'email' => $emp->email ?? $emp->user?->email ?? '—',
                        'phone' => $emp->no_hp ?? $emp->phone ?? '—',
                        'avatar_url' => $emp->photo_url ?? $emp->avatar_url ?? $emp->foto ?? $emp->user?->avatar_url ?? null,
                        'gender' => $this->normalizeGender($rawGender),
                    ];
                })
                ->sort(function ($a, $b) {
                    if ($a['is_online'] !== $b['is_online']) {
                        return $b['is_online'] <=> $a['is_online'];
                    }
                    if ($a['last_login_at'] !== $b['last_login_at']) {
                        return strcmp($b['last_login_at'] ?? '', $a['last_login_at'] ?? '');
                    }
                    return strcmp($a['name'], $b['name']);
                })
                ->values()
                ->toArray();
            }
        }

        // Real Activity Logs from login_events
        if (Schema::hasTable('login_events')) {
            $logQuery = DB::table('login_events')
                ->join('users', 'login_events.user_id', '=', 'users.id')
                ->leftJoin('employees', 'employees.user_id', '=', 'users.id')
                ->leftJoin('positions', 'employees.jabatan_id', '=', 'positions.id')
                ->select(
                    'login_events.id',
                    'users.name as user_name',
                    'users.metadata as user_metadata',
                    'employees.nama_lengkap as emp_name',
                    'employees.jenis_kelamin as emp_gender',
                    'employees.foto as emp_foto',
                    'positions.name as role_name',
                    'login_events.portal_type',
                    'login_events.login_method',
                    'login_events.status',
                    'login_events.ip_address',
                    'login_events.created_at'
                )
                ->where('login_events.status', 'success')
                ->where('login_events.user_id', '!=', $user->id)
                ->where(function ($q) {
                    $q->whereNull('positions.name')
                      ->orWhereRaw('LOWER(positions.name) NOT LIKE ?', ['%kepala sekolah%']);
                });

            if (! empty($targetUnitId)) {
                $logQuery->where(function ($q) use ($targetUnitId) {
                    $q->where('employees.unit_id', $targetUnitId)
                      ->orWhere('login_events.education_unit_id', $targetUnitId);
                });
            }

            $rawLogs = $logQuery->latest('login_events.created_at')->limit(15)->get();

            if ($rawLogs->isEmpty()) {
                $rawLogs = DB::table('login_events')
                    ->join('users', 'login_events.user_id', '=', 'users.id')
                    ->leftJoin('employees', 'employees.user_id', '=', 'users.id')
                    ->leftJoin('positions', 'employees.jabatan_id', '=', 'positions.id')
                    ->select(
                        'login_events.id',
                        'users.name as user_name',
                        'users.metadata as user_metadata',
                        'employees.nama_lengkap as emp_name',
                        'employees.jenis_kelamin as emp_gender',
                        'employees.foto as emp_foto',
                        'positions.name as role_name',
                        'login_events.portal_type',
                        'login_events.login_method',
                        'login_events.status',
                        'login_events.ip_address',
                        'login_events.created_at'
                    )
                    ->where('login_events.status', 'success')
                    ->where('login_events.user_id', '!=', $user->id)
                    ->where(function ($q) {
                        $q->whereNull('positions.name')
                          ->orWhereRaw('LOWER(positions.name) NOT LIKE ?', ['%kepala sekolah%']);
                    })
                    ->latest('login_events.created_at')
                    ->limit(15)
                    ->get();
            }

            $onlineLogs = $rawLogs->map(function ($log) {
                $uName = $log->emp_name ?: ($log->user_name ?: 'Pengguna');
                $posName = $log->role_name ?: 'Pengguna Sistem';
                $cTime = \Carbon\Carbon::parse($log->created_at);
                $portalLabel = ucfirst($log->portal_type ?? 'portal');
                $uMeta = is_string($log->user_metadata) ? (json_decode($log->user_metadata, true) ?: []) : (is_array($log->user_metadata) ? $log->user_metadata : []);
                return [
                    'id' => 'log-' . $log->id,
                    'user' => $uName,
                    'nama' => $uName,
                    'role' => $posName,
                    'gender' => $this->normalizeGender($log->emp_gender ?? ($uMeta['gender'] ?? $uMeta['jenis_kelamin'] ?? null)),
                    'avatar_url' => $log->emp_foto ?? ($uMeta['avatar_url'] ?? $uMeta['photo_url'] ?? $uMeta['foto'] ?? null),
                    'type' => 'login',
                    'action' => 'Login sukses ke ' . $portalLabel . ($log->ip_address ? ' (' . $log->ip_address . ')' : ''),
                    'time' => $cTime->diffForHumans(),
                    'created_at' => $cTime->toIso8601String(),
                    'timestamp' => $cTime->timestamp * 1000,
                    'is_online' => $cTime->gte(now()->subMinutes(15)),
                ];
            })->toArray();
        }

        // 6. Presensi Siswa (Gabungan Absen Gerbang & Absen Pelajaran)
        $studentAttendance = [];
        if (Schema::hasTable('students')) {
            $stListQuery = Student::query()
                ->where(function ($q) {
                    $q->where('is_active', true)->orWhereNull('is_active');
                })
                ->where(function ($q) {
                    $q->whereNull('metadata->mutasi_type')
                      ->orWhere('metadata->mutasi_type', '!=', 'keluar');
                });

            if (! empty($targetUnitId)) {
                $stListQuery->where('unit_id', $targetUnitId);
            }
            if (! empty($filters['kelas_id']) && $filters['kelas_id'] !== 'all') {
                $stListQuery->where('kelas_id', $filters['kelas_id']);
            }
            $stList = $stListQuery->with(['educationUnit', 'kelas', 'parent'])->get();

            if ($stList->isNotEmpty()) {
                $studentIds = $stList->pluck('id');

                $gateMap = Schema::hasTable('attendances')
                    ? DB::table('attendances')
                        ->whereIn('student_id', $studentIds)
                        ->whereDate('attendance_date', $attDateToUse)
                        ->get()
                        ->keyBy('student_id')
                    : collect();

                $lmsMap = Schema::hasTable('lms_presensi')
                    ? DB::table('lms_presensi')
                        ->whereIn('siswa_id', $studentIds)
                        ->whereDate('tanggal', $attDateToUse)
                        ->get()
                        ->groupBy('siswa_id')
                    : collect();

                $studentAttendance = $stList->map(function ($st) use ($unitNama, $gateMap, $lmsMap, $attDateToUse) {
                    $sName = $st->full_name ?? $st->name ?? 'Siswa';
                    $gate = $gateMap->get($st->id);
                    $lmsList = $lmsMap->get($st->id);

                    $isGatePresent = false;
                    $gateTime = null;
                    if ($gate) {
                        $gStatus = strtolower($gate->status ?? '');
                        if (in_array($gStatus, ['present', 'hadir', 'late', 'terlambat'])) {
                            $isGatePresent = true;
                            $gateTime = $gate->check_in_time ? \Carbon\Carbon::parse($gate->check_in_time)->format('H:i') : null;
                        }
                    }

                    $isLessonPresent = false;
                    $lessonTime = null;
                    $lmsStatus = null;
                    if ($lmsList && $lmsList->isNotEmpty()) {
                        foreach ($lmsList as $lms) {
                            $lStatus = strtolower($lms->status_hadir ?? '');
                            if (in_array($lStatus, ['present', 'hadir', 'late', 'terlambat'])) {
                                $isLessonPresent = true;
                                $t = $lms->waktu_presensi ?? $lms->arrival_time;
                                if ($t) {
                                    $fmt = \Carbon\Carbon::parse($t)->format('H:i');
                                    if (! $lessonTime || $fmt < $lessonTime) {
                                        $lessonTime = $fmt;
                                    }
                                }
                            } elseif (! $lmsStatus) {
                                $lmsStatus = $lStatus;
                            }
                        }
                    }

                    // Status jika belum/tidak ada presensi (bukan hijau!)
                    $isWeekend = \Carbon\Carbon::parse($attDateToUse)->isWeekend();
                    $status = $isWeekend ? 'Libur (Akhir Pekan)' : 'Belum Presensi';
                    $waktu = '—';
                    $keterangan = $isWeekend ? 'Tidak ada kegiatan KBM (Hari Libur)' : 'Belum ada catatan presensi hari ini';

                    if ($isGatePresent || $isLessonPresent) {
                        $status = 'Hadir'; // STATUS HIJAU HANYA JIKA ADA PRESENSI!
                        $timeVal = $gateTime ?? $lessonTime;
                        $waktu = $timeVal ? $timeVal . ' WIB' : 'Tercatat';
                        if ($isGatePresent && $isLessonPresent) {
                            $keterangan = 'Hadir Lengkap (Absen Gerbang & Pelajaran)';
                        } elseif ($isGatePresent) {
                            $keterangan = 'Hadir (Absen Gerbang)';
                        } else {
                            $keterangan = 'Hadir (Absen Pelajaran)';
                        }
                    } elseif ($gate && in_array(strtolower($gate->status), ['permission', 'izin'])) {
                        $status = 'Izin';
                        $keterangan = $gate->keterangan ?? 'Izin';
                    } elseif ($lmsStatus && in_array($lmsStatus, ['permission', 'izin'])) {
                        $status = 'Izin';
                        $keterangan = 'Izin pada jam pelajaran';
                    } elseif ($gate && in_array(strtolower($gate->status), ['sick', 'sakit'])) {
                        $status = 'Sakit';
                        $keterangan = $gate->keterangan ?? 'Sakit';
                    } elseif ($lmsStatus && in_array($lmsStatus, ['sick', 'sakit'])) {
                        $status = 'Sakit';
                        $keterangan = 'Sakit pada jam pelajaran';
                    } elseif (($gate && in_array(strtolower($gate->status), ['absent', 'alpha', 'alpa'])) || ($lmsStatus && in_array($lmsStatus, ['alpa', 'alpha']))) {
                        $status = 'Alpha';
                        $keterangan = 'Tidak hadir tanpa keterangan';
                    }

                    $parentName = $st->parent?->full_name 
                        ?? data_get($st->metadata, 'orang_tua.nama_ayah') 
                        ?? data_get($st->metadata, 'orang_tua.nama_ibu') 
                        ?? '—';

                    $parentPhone = $st->parent?->phone 
                        ?? data_get($st->metadata, 'orang_tua.no_hp') 
                        ?? '—';

                    return [
                        'id' => 'st-' . $st->id,
                        'nama' => $sName,
                        'nisn' => $st->nisn ?? $st->nis ?? '—',
                        'unit_name' => $st->educationUnit?->name ?? $unitNama,
                        'kelas' => $st->kelas?->nama_kelas ?? '—',
                        'status' => $status,
                        'waktu' => $waktu,
                        'nama_ortu' => $parentName,
                        'no_hp_ortu' => $parentPhone,
                        'keterangan' => $keterangan,
                        'avatar_url' => $st->photo_url ?? $st->avatar_url ?? $st->foto ?? null,
                        'gender' => $this->normalizeGender($st->gender ?? $st->jenis_kelamin ?? null),
                    ];
                })
                ->sortBy(fn ($s) => match ($s['status']) {
                    'Hadir' => 0,
                    'Izin' => 1,
                    'Sakit' => 2,
                    'Alpha' => 3,
                    default => 4,
                })
                ->values()
                ->toArray();
            }
        }

        // 6b. Presensi Realtime Guru & Tendik (Hadir, Izin Dinas Luar, Sakit, Alfa)
        $employeeAttendanceList = [];
        $empHadirCount = 0;
        $empIzinDinasCount = 0;
        $empSakitCount = 0;
        $empAlfaCount = 0;

        $isWeekPeriod = ($filters['period'] ?? '') === 'this_week';
        $hasCustomRange = ! empty($filters['date_from']) && ! empty($filters['date_to']);
        $isRangeMode = $isWeekPeriod || $hasCustomRange;

        $rangeStart = $hasCustomRange 
            ? $filters['date_from'] 
            : ($isWeekPeriod ? now()->startOfWeek()->toDateString() : $attDateToUse);
        $rangeEnd = $hasCustomRange 
            ? $filters['date_to'] 
            : ($isWeekPeriod ? now()->toDateString() : $attDateToUse);

        if (Schema::hasTable('employees')) {
            $empListQuery = (clone $employeeQuery)
                ->with(['position', 'teacher', 'teachings'])
                ->orderBy('nama_lengkap');

            $allEmployees = $empListQuery->get();

            if ($allEmployees->isNotEmpty()) {
                $allEmpIds = $allEmployees->pluck('id');

                $empAttRecords = Schema::hasTable('attendances')
                    ? ($isRangeMode
                        ? DB::table('attendances')
                            ->whereIn('employee_id', $allEmpIds)
                            ->whereBetween('attendance_date', [$rangeStart, $rangeEnd])
                            ->orderByDesc('attendance_date')
                            ->get()
                            ->groupBy('employee_id')
                        : DB::table('attendances')
                            ->whereIn('employee_id', $allEmpIds)
                            ->whereDate('attendance_date', $attDateToUse)
                            ->get()
                            ->keyBy('employee_id'))
                    : collect();

                foreach ($allEmployees as $index => $emp) {
                    $empId = (string) $emp->id;
                    $empName = $emp->nama_lengkap ?? $emp->name ?? 'Pegawai';
                    $nip = $emp->nuptk ? 'NUPTK. ' . $emp->nuptk : ($emp->niy ? 'NIY. ' . $emp->niy : ($emp->nik ? 'NIK. ' . $emp->nik : 'ID: ' . substr($empId, 0, 8)));
                    
                    $isGuru = $emp->teacher || ($emp->teachings && $emp->teachings->isNotEmpty())
                        || stripos($emp->status_pegawai ?? '', 'guru') !== false
                        || stripos($emp->position?->name ?? '', 'guru') !== false
                        || stripos($emp->position?->name ?? '', 'pendidik') !== false;

                    $roleType = $isGuru ? 'Guru' : 'Tendik';
                    $positionName = $emp->position?->name ?? $emp->status_pegawai ?? ($isGuru ? 'Tenaga Pendidik' : 'Tenaga Kependidikan');

                    $status = 'Alfa';
                    $waktu = '—';
                    $keterangan = '—';
                    $lokasi = '—';

                    if ($isRangeMode) {
                        $records = $empAttRecords->get($emp->id, collect());
                        $att = $records->first();
                    } else {
                        $att = $empAttRecords->get($emp->id);
                    }

                    if ($att) {
                        $rawStatus = strtoupper(trim($att->status ?? ''));
                        $rawKet = $att->keterangan ?? '';

                        if (in_array($rawStatus, ['HADIR', 'PRESENT', 'TERLAMBAT', 'LATE'])) {
                            $status = 'Hadir';
                            $timeFmt = $att->check_in_time ? Carbon::parse($att->check_in_time)->format('H:i') : null;
                            $waktu = $timeFmt ? $timeFmt . ' WIB' : 'Tercatat';
                            if ($isRangeMode) {
                                $recordsCount = $records->filter(fn($r) => in_array(strtoupper(trim($r->status ?? '')), ['HADIR', 'PRESENT', 'TERLAMBAT', 'LATE']))->count();
                                $keterangan = $rawKet ?: "Hadir {$recordsCount} hari dalam periode";
                            } else {
                                $keterangan = $rawKet ?: ($rawStatus === 'TERLAMBAT' ? 'Hadir Terlambat' : 'Hadir Tepat Waktu');
                            }
                            $lokasi = $att->location ?: ($unitNama ?: 'Gerbang Utama');
                            $empHadirCount++;
                        } elseif (
                            in_array($rawStatus, ['DINAS_LUAR', 'IZIN_DINAS', 'DINAS']) 
                            || stripos($rawStatus, 'DINAS') !== false 
                            || stripos($rawKet, 'dinas') !== false
                        ) {
                            $status = 'Izin Dinas Luar';
                            $waktu = 'Surat Tugas';
                            $keterangan = $rawKet ?: 'Penugasan Luar / Dinas Pendidikan';
                            $lokasi = $att->location ?? 'Luar Kampus';
                            $empIzinDinasCount++;
                        } elseif (in_array($rawStatus, ['SAKIT', 'SICK'])) {
                            $status = 'Sakit';
                            $waktu = 'Surat Dokter';
                            $keterangan = $rawKet ?: 'Izin sakit / pemulihan kesehatan';
                            $lokasi = 'Kediaman';
                            $empSakitCount++;
                        } elseif (in_array($rawStatus, ['ALPHA', 'ALFA', 'ABSENT'])) {
                            $status = 'Alfa';
                            $waktu = 'Tidak Hadir';
                            $keterangan = $rawKet ?: 'Belum ada konfirmasi kehadiran';
                            $lokasi = '—';
                            $empAlfaCount++;
                        } else {
                            $status = 'Izin Dinas Luar';
                            $waktu = 'Izin Resmi';
                            $keterangan = $rawKet ?: 'Izin dispensasi kegiatan luar';
                            $lokasi = 'Luar Kampus';
                            $empIzinDinasCount++;
                        }
                    } else {
                        // Tidak ada presensi tercatat di database untuk pegawai ini pada tanggal/periode terpilih
                        $status = 'Alfa';
                        $waktu = '—';
                        $keterangan = $isRangeMode ? 'Belum ada catatan presensi pada periode ini' : 'Belum ada catatan presensi hari ini';
                        $lokasi = '—';
                        $empAlfaCount++;
                    }

                    $employeeAttendanceList[] = [
                        'id' => $empId,
                        'nama' => $empName,
                        'nip' => $nip,
                        'role_type' => $roleType,
                        'jabatan' => $positionName,
                        'status' => $status,
                        'waktu' => $waktu,
                        'keterangan' => $keterangan,
                        'lokasi' => $lokasi,
                        'no_hp' => $emp->no_hp ?? $emp->phone_number ?? $emp->telepon ?? null,
                        'avatar_url' => $emp->foto ?? $emp->avatar_url ?? null,
                        'gender' => $emp->jenis_kelamin ?? 'L',
                    ];
                }

                // Sort urutan prioritas: Hadir -> Izin Dinas Luar -> Sakit -> Alfa
                usort($employeeAttendanceList, function ($a, $b) {
                    $order = [
                        'Hadir' => 0,
                        'Izin Dinas Luar' => 1,
                        'Sakit' => 2,
                        'Alfa' => 3,
                    ];
                    return ($order[$a['status']] ?? 9) <=> ($order[$b['status']] ?? 9);
                });
            }
        }

        $empTotalCount = count($employeeAttendanceList);
        $dateLabel = $isRangeMode
            ? (Carbon::parse($rangeStart)->translatedFormat('d M') . ' - ' . Carbon::parse($rangeEnd)->translatedFormat('d M Y'))
            : Carbon::parse($attDateToUse)->translatedFormat('d M Y');

        $employeeAttendanceSummary = [
            'total' => $empTotalCount,
            'hadir' => $empHadirCount,
            'izin_dinas' => $empIzinDinasCount,
            'sakit' => $empSakitCount,
            'alfa' => $empAlfaCount,
            'persentase_hadir' => $empTotalCount > 0 ? round(($empHadirCount / $empTotalCount) * 100, 1) : 0,
            'date_label' => $dateLabel,
            'is_range' => $isRangeMode,
            'date' => $attDateToUse,
            'range_start' => $rangeStart,
            'range_end' => $rangeEnd,
        ];

        // 7. Data Profil Pengurus Yayasan (Ketua, Sekretaris, Bendahara)
        $activeYearLabel = $activeAcademicYear ? ($activeAcademicYear->name ?? $activeAcademicYear->year_name ?? $activeAcademicYear->nama) : null;
        $startYear = $activeAcademicYear && $activeAcademicYear->start_date 
            ? Carbon::parse($activeAcademicYear->start_date)->year 
            : (int) date('Y');
        $startPeriodYear = (int) (floor($startYear / 5) * 5);
        $endPeriodYear = $startPeriodYear + 5;
        $periodeYayasan = "{$startPeriodYear} - {$endPeriodYear}";

        $officeDefinitions = [
            [
                'id' => 'pengurus-1',
                'jabatan' => 'Ketua Yayasan',
                'code' => 'JBT-001',
                'roles' => ['Ketua Yayasan', 'ketua_yayasan', 'Yayasan'],
                'periode' => $periodeYayasan,
                'gender' => 'male',
                'badge_variant' => 'emerald',
                'role_code' => 'KETUA',
            ],
            [
                'id' => 'pengurus-2',
                'jabatan' => 'Sekretaris Yayasan',
                'code' => 'JBT-002',
                'roles' => ['Sekretaris Yayasan', 'sekretaris_yayasan'],
                'periode' => $periodeYayasan,
                'gender' => 'male',
                'badge_variant' => 'blue',
                'role_code' => 'SEKRETARIS',
            ],
            [
                'id' => 'pengurus-3',
                'jabatan' => 'Bendahara Yayasan',
                'code' => 'JBT-015',
                'roles' => ['Bendahara Yayasan', 'bendahara_yayasan'],
                'periode' => $periodeYayasan,
                'gender' => 'male',
                'badge_variant' => 'purple',
                'role_code' => 'BENDAHARA',
            ],
        ];

        $now = now();
        $onlineThreshold = $now->copy()->subMinutes(15);

        $pengurusYayasan = [];
        foreach ($officeDefinitions as $item) {
            $emp = null;
            if (Schema::hasTable('employees')) {
                $emp = Employee::query()
                    ->whereHas('position', function ($q) use ($item) {
                        $q->where('code', $item['code'])->orWhere('name', 'LIKE', '%' . $item['jabatan'] . '%');
                    })
                    ->where('nama_lengkap', 'not like', '%Super Admin%')
                    ->first();
            }

            $userObj = null;
            if (! $emp && Schema::hasTable('users')) {
                $userObj = User::query()
                    ->whereHas('roles', function ($q) use ($item) {
                        $q->whereIn('name', $item['roles']);
                    })
                    ->where('name', 'not like', '%Super Admin%')
                    ->where('name', 'not like', '%Test%')
                    ->first()
                    ?? User::query()
                        ->whereHas('roles', function ($q) use ($item) {
                            $q->whereIn('name', $item['roles']);
                        })
                        ->first();
            }

            $uid = $emp?->user_id ?? $userObj?->id;
            $lastLoginTime = null;

            if ($uid) {
                if (Schema::hasTable('personal_access_tokens')) {
                    $tok = DB::table('personal_access_tokens')
                        ->where('tokenable_id', $uid)
                        ->whereNotNull('last_used_at')
                        ->orderByDesc('last_used_at')
                        ->first();
                    if ($tok) {
                        $tokTime = \Carbon\Carbon::parse($tok->last_used_at ?? $tok->created_at);
                        if (! $lastLoginTime || $tokTime->gt($lastLoginTime)) {
                            $lastLoginTime = $tokTime;
                        }
                    }
                }
                if (Schema::hasTable('login_events')) {
                    $le = DB::table('login_events')
                        ->where('user_id', $uid)
                        ->where('status', 'success')
                        ->orderByDesc('created_at')
                        ->first();
                    if ($le) {
                        $leTime = \Carbon\Carbon::parse($le->created_at);
                        if (! $lastLoginTime || $leTime->gt($lastLoginTime)) {
                            $lastLoginTime = $leTime;
                        }
                    }
                }
            }

            $isCurrentUser = ($uid && $user && $uid === $user->id);
            $isOnline = $isCurrentUser || ($lastLoginTime && $lastLoginTime->gte($onlineThreshold));

            if ($isOnline) {
                $lastSeen = $isCurrentUser ? 'Aktif sekarang' : 'Login ' . $lastLoginTime->diffForHumans();
            } elseif ($lastLoginTime) {
                $lastSeen = 'Luring (Login ' . $lastLoginTime->diffForHumans() . ')';
            } else {
                $lastSeen = 'Luring';
            }

            $nipDisplay = $emp?->niy ? 'NIY. ' . $emp->niy : ($emp?->nik ? 'NIK. ' . $emp->nik : '-');
            $namaPengurus = $emp?->nama_lengkap ?? $userObj?->name ?? $item['jabatan'];
            $emailPengurus = $emp?->email ?? $userObj?->email ?? '-';
            $phonePengurus = $emp?->no_hp ?? $userObj?->phone ?? '-';
            $uMeta = is_array($userObj?->metadata) ? $userObj->metadata : [];

            $pengurusYayasan[] = [
                'id' => $item['id'],
                'jabatan' => $item['jabatan'],
                'nama' => $namaPengurus,
                'nip' => $nipDisplay,
                'email' => $emailPengurus,
                'phone' => $phonePengurus,
                'periode' => $item['periode'],
                'status' => $emp?->status ?? 'Aktif',
                'is_online' => $isOnline,
                'last_seen' => $lastSeen,
                'last_login_at' => $lastLoginTime ? $lastLoginTime->toIso8601String() : null,
                'gender' => $this->normalizeGender($emp?->jenis_kelamin ?? ($uMeta['gender'] ?? $uMeta['jenis_kelamin'] ?? null)),
                'avatar_url' => $emp?->foto ?? ($uMeta['avatar_url'] ?? $uMeta['photo_url'] ?? $uMeta['foto'] ?? null),
                'badge_variant' => $item['badge_variant'],
                'role_code' => $item['role_code'],
            ];
        }

        // 8. Data Tabel Detail Riil untuk Drilldown KPI Kepala Sekolah
        $tableSiswa = [];
        if (Schema::hasTable('students')) {
            $tableSiswa = (clone $studentQuery)
                ->where(function ($q) {
                    $q->where('is_active', true)->orWhereNull('is_active');
                })
                ->where(function ($q) {
                    $q->whereNull('metadata->mutasi_type')
                      ->orWhere('metadata->mutasi_type', '!=', 'keluar');
                })
                ->with(['kelas'])
                ->orderBy('full_name')
                ->get()
                ->map(function ($st) {
                    $name = $st->full_name ?? $st->name ?? 'Siswa';
                    $nisn = $st->nisn ? 'NISN. ' . $st->nisn : ($st->nis ? 'NIS. ' . $st->nis : 'NISN/NIS: -');
                    $kelas = $st->kelas?->nama_kelas ? 'Kelas ' . $st->kelas->nama_kelas : 'Belum Ada Kelas';
                    return [
                        'id' => (string) $st->id,
                        'name' => $name,
                        'id_num' => $nisn,
                        'extra' => $kelas,
                        'kelas_id' => $st->kelas_id ? (string) $st->kelas_id : null,
                        'status' => $st->status ?? 'Aktif',
                        'gender' => $this->normalizeGender($st->gender ?? $st->jenis_kelamin ?? null),
                        'avatar_url' => $st->photo_url ?? $st->avatar_url ?? $st->foto ?? null,
                    ];
                })
                ->values()
                ->all();
        }

        $tableGuru = [];
        if (Schema::hasTable('employees')) {
            $tableGuru = (clone $employeeQuery)
                ->where(function ($q) use ($like) {
                    $q->whereHas('teacher')
                      ->orWhereHas('teachings')
                      ->orWhere('status_pegawai', $like, '%Guru%')
                      ->orWhereHas('position', function ($p) use ($like) {
                          $p->where('name', $like, '%Guru%')
                            ->orWhere('name', $like, '%Pendidik%');
                      });
                })
                ->with(['position', 'user:id,metadata'])
                ->orderBy('nama_lengkap')
                ->get()
                ->map(function ($emp) {
                    $name = $emp->nama_lengkap ?? $emp->name ?? 'Guru';
                    $nip = $emp->nuptk ? 'NUPTK. ' . $emp->nuptk : ($emp->niy ? 'NIY. ' . $emp->niy : ($emp->nik ? 'NIK. ' . $emp->nik : 'ID: -'));
                    $pos = $emp->position?->name ?? $emp->status_pegawai ?? 'Tenaga Pendidik';
                    $uMeta = is_array($emp->user?->metadata) ? $emp->user->metadata : [];
                    return [
                        'id' => (string) $emp->id,
                        'name' => $name,
                        'id_num' => $nip,
                        'extra' => $pos,
                        'status' => $emp->status ?? 'Aktif',
                        'gender' => $this->normalizeGender($emp->jenis_kelamin ?? ($uMeta['gender'] ?? $uMeta['jenis_kelamin'] ?? null)),
                        'avatar_url' => $emp->foto ?? ($uMeta['avatar_url'] ?? $uMeta['photo_url'] ?? $uMeta['foto'] ?? null),
                    ];
                })
                ->values()
                ->all();
        }

        $tableTendik = [];
        if (Schema::hasTable('employees')) {
            $tableTendik = (clone $employeeQuery)
                ->where(function ($q) use ($like) {
                    $q->whereDoesntHave('teacher')
                      ->whereDoesntHave('teachings')
                      ->where(function ($sp) use ($like) {
                          $sp->whereNull('status_pegawai')
                             ->orWhere('status_pegawai', 'NOT ' . $like, '%Guru%');
                      })
                      ->whereDoesntHave('position', function ($p) use ($like) {
                          $p->where('name', $like, '%Guru%')
                            ->orWhere('name', $like, '%Pendidik%');
                      });
                })
                ->with(['position', 'user:id,metadata'])
                ->orderBy('nama_lengkap')
                ->get()
                ->map(function ($emp) {
                    $name = $emp->nama_lengkap ?? $emp->name ?? 'Tendik';
                    $nik = $emp->nik ? 'NIK. ' . $emp->nik : ($emp->niy ? 'NIY. ' . $emp->niy : ($emp->nuptk ? 'NUPTK. ' . $emp->nuptk : 'ID: -'));
                    $pos = $emp->position?->name ?? $emp->status_pegawai ?? 'Tenaga Kependidikan / Administrasi';
                    $uMeta = is_array($emp->user?->metadata) ? $emp->user->metadata : [];
                    return [
                        'id' => (string) $emp->id,
                        'name' => $name,
                        'id_num' => $nik,
                        'extra' => $pos,
                        'status' => $emp->status ?? 'Aktif',
                        'gender' => $this->normalizeGender($emp->jenis_kelamin ?? ($uMeta['gender'] ?? $uMeta['jenis_kelamin'] ?? null)),
                        'avatar_url' => $emp->foto ?? ($uMeta['avatar_url'] ?? $uMeta['photo_url'] ?? $uMeta['foto'] ?? null),
                    ];
                })
                ->values()
                ->all();
        }

        $tablePegawai = [];
        if (Schema::hasTable('employees')) {
            $tablePegawai = (clone $employeeQuery)
                ->with(['position', 'user:id,metadata'])
                ->orderBy('nama_lengkap')
                ->get()
                ->map(function ($emp) {
                    $name = $emp->nama_lengkap ?? $emp->name ?? 'Pegawai';
                    $nik = $emp->nik ? 'NIK. ' . $emp->nik : ($emp->niy ? 'NIY. ' . $emp->niy : ($emp->nuptk ? 'NUPTK. ' . $emp->nuptk : 'ID: -'));
                    $pos = $emp->position?->name ?? $emp->status_pegawai ?? 'Staf / Tenaga Kependidikan';
                    $uMeta = is_array($emp->user?->metadata) ? $emp->user->metadata : [];
                    return [
                        'id' => (string) $emp->id,
                        'name' => $name,
                        'id_num' => $nik,
                        'extra' => $pos,
                        'status' => $emp->status ?? 'Aktif',
                        'gender' => $this->normalizeGender($emp->jenis_kelamin ?? ($uMeta['gender'] ?? $uMeta['jenis_kelamin'] ?? null)),
                        'avatar_url' => $emp->foto ?? ($uMeta['avatar_url'] ?? $uMeta['photo_url'] ?? $uMeta['foto'] ?? null),
                    ];
                })
                ->values()
                ->all();
        }

        $tableKelas = [];
        if (Schema::hasTable('tbl_kelas')) {
            $tableKelas = (clone $classQuery)
                ->with(['waliKelas'])
                ->withCount(['siswa'])
                ->orderBy('nama_kelas')
                ->get()
                ->map(function ($k) {
                    $wali = $k->waliKelas?->nama_lengkap ?? $k->waliKelas?->name ?? 'Belum Ditentukan';
                    $kapasitas = $k->kapasitas ? "Kapasitas: {$k->kapasitas} Siswa" : 'Kapasitas: -';
                    $siswaCount = $k->siswa_count ?? 0;
                    return [
                        'id' => (string) $k->id,
                        'name' => $k->nama_kelas ?? 'Kelas',
                        'id_num' => $kapasitas,
                        'extra' => 'Wali Kelas: ' . $wali,
                        'status' => $siswaCount > 0 ? "{$siswaCount} Terisi" : 'Aktif',
                    ];
                })
                ->values()
                ->all();
        }

        return [
            'context' => [
                'role' => 'Kepala Sekolah',
                'unit' => [
                    'id' => $unit ? $unit->id : null,
                    'nama' => $unitNama,
                    'code' => $unitKode,
                    'npsn' => $unitNpsn,
                    'akreditasi' => $unitAkreditasi,
                    'alamat' => $unitAlamat,
                    'kepala_sekolah' => $unitKepalaSekolah,
                    'kontak' => $unitKontak,
                ],
                'tahun_ajaran' => $activeAcademicYear ? ['id' => $activeAcademicYear->id, 'nama' => $activeAcademicYear->name ?? $activeAcademicYear->year_name ?? $activeAcademicYear->nama] : null,
                'semester' => $activeSemester ? ['id' => $activeSemester->id, 'nama' => $activeSemester->name ?? $activeSemester->nama] : null,
            ],
            'school_info' => [
                'nama' => $unitNama,
                'npsn' => $unitNpsn,
                'kode' => $unitKode,
                'akreditasi' => $unitAkreditasi,
                'alamat' => $unitAlamat,
                'kepala_sekolah' => $unitKepalaSekolah,
                'kontak' => $unitKontak,
                'status' => ($unit?->is_active ?? true) ? 'Aktif / Operasional' : 'Operasional',
            ],
            'online_users' => $onlineUsers,
            'online_logs' => $onlineLogs,
            'student_attendance' => $studentAttendance,
            'employee_attendance' => [
                'summary' => $employeeAttendanceSummary,
                'list' => $employeeAttendanceList,
            ],
            'attendance_meta' => [
                'date' => $attDateToUse,
                'date_label' => Carbon::parse($attDateToUse)->locale('id')->translatedFormat('d M Y'),
                'is_today' => $attDateToUse === $today,
                'is_weekend' => Carbon::parse($attDateToUse)->isWeekend(),
                'has_activity' => ($hadirHariIni + $terlambat + $izin + $sakit + $alpha) > 0,
                'latest_active_date' => $latestActiveDate,
                'latest_active_date_label' => $latestActiveDate ? Carbon::parse($latestActiveDate)->locale('id')->translatedFormat('d M Y') : null,
                'total_evaluated' => count($studentAttendance),
            ],
            'pengurus_yayasan' => $pengurusYayasan,
            'kpis' => array_merge($kpis, [
                'absensi_guru_tendik' => $employeeAttendanceSummary,
            ]),
            'charts' => [
                'attendance_trend' => $attendanceTrend,
                'fullday_trend' => $fulldayTrend,
                'pesantren_trend' => $pesantrenTrend,
                'unit_schedule_type' => $isPesantren ? 'pesantren' : 'fullday',
                'schedule_label' => $isPesantren ? 'Pondok Pesantren (Senin - Sabtu)' : 'Program Reguler (Senin - Jumat)',
            ],
            'tables' => [
                'announcements' => $recentAnnouncements,
                'rekap_prestasi' => $rekapPrestasi,
                'total_siswa' => $tableSiswa,
                'total_guru' => $tableGuru,
                'total_tendik' => $tableTendik,
                'total_pegawai' => $tablePegawai,
                'total_kelas' => $tableKelas,
            ],
            'students_list' => $tableSiswa,
            'teachers_list' => $tableGuru,
            'tendik_list' => $tableTendik,
            'staff_list' => $tablePegawai,
            'rombel_list' => $tableKelas,
            'today_sessions' => $todaySessions,
            'teaching_sessions' => $todaySessions,
            'kbm' => [
                'sessions' => $todaySessions,
                'total_scheduled' => count($todaySessions),
                'ongoing_count' => collect($todaySessions)->where('is_ongoing', true)->count(),
                'completed_count' => collect($todaySessions)->where('status', 'completed')->count(),
                'late_no_show_count' => collect($todaySessions)->where('status', 'late_no_show')->count(),
                'waiting_checkin_count' => collect($todaySessions)->where('status', 'waiting_checkin')->count(),
                'missed_count' => collect($todaySessions)->where('status', 'missed')->count(),
                'substituted_count' => collect($todaySessions)->where('kbm_status', 'substituted')->count(),
            ],
            'filters_meta' => [
                'kelas_options' => collect($tableKelas)->map(fn ($k) => [
                    'id' => $k['id'],
                    'name' => $k['name'],
                ])->values()->all(),
                'selected_kelas_id' => $filters['kelas_id'] ?? 'all',
            ],
            'alerts' => [],
        ];
    }

    private function isFemaleGender(?string $value): bool
    {
        $norm = strtolower(trim((string) $value));
        return in_array($norm, ['p', 'female', 'perempuan', 'wanita', 'f'], true);
    }

    private function normalizeGender(?string $value): ?string
    {
        $norm = strtolower(trim((string) $value));
        if ($norm === '') {
            return null;
        }
        if (in_array($norm, ['p', 'female', 'perempuan', 'wanita', 'f'], true)) {
            return 'female';
        }
        if (in_array($norm, ['l', 'male', 'laki-laki', 'laki', 'pria', 'm'], true)) {
            return 'male';
        }
        return null;
    }
}
