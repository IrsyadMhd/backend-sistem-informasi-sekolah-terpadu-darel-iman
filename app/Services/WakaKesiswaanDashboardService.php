<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WakaKesiswaanDashboardService
{
    public function getDashboardOverview($user, array $filters = []): array
    {
        $employee = Employee::where('user_id', $user->id)->first();
        $unitId = $employee ? $employee->unit_id : null;
        $unit = $unitId ? EducationUnit::find($unitId) : null;

        $academicPeriodService = app(\App\Services\AcademicPeriodService::class);
        $activeAcademicYear = $academicPeriodService->getActiveYear();
        $activeSemester = $academicPeriodService->getActiveSemester($activeAcademicYear?->id);

        $studentQuery = Student::query();
        if ($unitId) {
            $studentQuery->where('unit_id', $unitId);
        }

        $totalSiswa = (clone $studentQuery)->count();
        $siswaAktif = (clone $studentQuery)->where('is_active', true)->count();

        $today = now()->toDateString();
        $terlambat = 0;
        $tidakHadir = 0;
        $attendanceRows = [];
        $studentIds = (clone $studentQuery)->pluck('id');

        if (Schema::hasTable('attendances')) {
            $attQuery = DB::table('attendances')
                ->join('students', 'attendances.student_id', '=', 'students.id')
                ->leftJoin('tbl_kelas', 'students.kelas_id', '=', 'tbl_kelas.id')
                ->whereDate('attendances.attendance_date', $today)
                ->when($unitId, fn ($q) => $q->where('students.unit_id', $unitId))
                ->select(
                    'attendances.id',
                    'students.full_name as siswa',
                    'students.nis',
                    'tbl_kelas.nama_kelas as kelas',
                    'attendances.status',
                    'attendances.check_in_time',
                    'attendances.keterangan'
                );

            $terlambat = (clone $attQuery)->whereIn('attendances.status', ['late', 'terlambat'])->count();
            $tidakHadir = (clone $attQuery)->whereIn('attendances.status', ['absent', 'alpha', 'alpa', 'sick', 'sakit', 'permission', 'izin'])->count();

            $attendanceRows = $attQuery
                ->orderByDesc('attendances.check_in_time')
                ->limit(100)
                ->get()
                ->map(fn ($a) => [
                    'id' => (string) $a->id,
                    'siswa' => $a->siswa ?: '-',
                    'nis' => $a->nis ?: '-',
                    'kelas' => $a->kelas ?: '-',
                    'waktu' => $a->check_in_time ? substr((string) $a->check_in_time, 0, 5) . ' WIB' : '-',
                    'status' => match (strtolower((string) ($a->status ?? ''))) {
                        'present', 'hadir' => 'Hadir',
                        'late', 'terlambat' => 'Terlambat',
                        'sick', 'sakit' => 'Sakit',
                        'permission', 'izin' => 'Izin',
                        'absent', 'alpha', 'alpa' => 'Alpa',
                        default => ucfirst((string) ($a->status ?: '-')),
                    },
                    'keterangan' => $a->keterangan ?: '-',
                ])
                ->values()
                ->all();
        }

        // Catatan Pembinaan & BK (StudentNote real di unit)
        $notesList = StudentNote::with(['student:id,full_name,nis,kelas_id', 'student.kelas:id,nama_kelas', 'teacher:id,full_name'])
            ->when($unitId, fn ($q) => $q->whereIn('student_id', $studentIds))
            ->orderByDesc('date')
            ->limit(100)
            ->get()
            ->map(fn ($n) => [
                'id' => (string) $n->id,
                'tanggal' => $n->date ? $n->date->format('Y-m-d') : '-',
                'siswa' => $n->student?->full_name ?: '-',
                'nis' => $n->student?->nis ?: '-',
                'kelas' => $n->student?->kelas?->nama_kelas ?: '-',
                'kategori' => $n->category ?: 'Pembinaan',
                'judul' => $n->title ?: '-',
                'isi' => $n->content ?: ($n->note ?: '-'),
                'prioritas' => match (strtolower((string) ($n->priority ?? 'normal'))) {
                    'high', 'tinggi', 'urgent' => 'Tinggi',
                    'medium', 'sedang' => 'Sedang',
                    'low', 'rendah' => 'Rendah',
                    default => 'Normal',
                },
                'tindak_lanjut' => $n->follow_up ?: 'Terpantau Wali Kelas / BK',
                'guru' => $n->teacher?->full_name ?: 'Guru BK / Wali Kelas',
            ])
            ->values()
            ->all();

        $totalCatatan = count($notesList);

        // Pelanggaran Tata Tertib (student_point_transactions)
        $violationRows = [];
        if (Schema::hasTable('student_point_transactions')) {
            $violationRows = DB::table('student_point_transactions')
                ->join('students', 'student_point_transactions.student_id', '=', 'students.id')
                ->leftJoin('tbl_kelas', 'students.kelas_id', '=', 'tbl_kelas.id')
                ->leftJoin('discipline_categories', 'student_point_transactions.category_id', '=', 'discipline_categories.id')
                ->when($unitId, fn ($q) => $q->where('students.unit_id', $unitId))
                ->orderByDesc('student_point_transactions.created_at')
                ->limit(100)
                ->select(
                    'student_point_transactions.id',
                    'students.full_name as siswa',
                    'students.nis',
                    'tbl_kelas.nama_kelas as kelas',
                    'discipline_categories.name as pelanggaran',
                    'student_point_transactions.points',
                    'student_point_transactions.created_at'
                )
                ->get()
                ->map(fn ($v) => [
                    'id' => (string) $v->id,
                    'tanggal' => $v->created_at ? substr((string) $v->created_at, 0, 10) : '-',
                    'siswa' => $v->siswa ?: '-',
                    'nis' => $v->nis ?: '-',
                    'kelas' => $v->kelas ?: '-',
                    'pelanggaran' => $v->pelanggaran ?: '-',
                    'poin' => (int) ($v->points ?? 0),
                ])
                ->values()
                ->all();
        }

        $totalPrestasi = 0;
        $prestasiRows = [];
        if (Schema::hasTable('rekap_prestasi_siswas')) {
            $prestasiQuery = DB::table('rekap_prestasi_siswas')
                ->join('students', 'rekap_prestasi_siswas.id_siswa', '=', 'students.id')
                ->leftJoin('tbl_kelas', 'students.kelas_id', '=', 'tbl_kelas.id')
                ->when($unitId, fn ($q) => $q->where('students.unit_id', $unitId));

            $totalPrestasi = (clone $prestasiQuery)->count();
            $prestasiRows = (clone $prestasiQuery)
                ->orderByDesc('rekap_prestasi_siswas.tanggal_prestasi')
                ->limit(100)
                ->select(
                    'rekap_prestasi_siswas.id',
                    'students.full_name as siswa',
                    'students.nis',
                    'tbl_kelas.nama_kelas as kelas',
                    'rekap_prestasi_siswas.nama_prestasi as prestasi',
                    'rekap_prestasi_siswas.jenis_prestasi as kategori',
                    'rekap_prestasi_siswas.tingkat_prestasi as tingkat',
                    'rekap_prestasi_siswas.tanggal_prestasi as tanggal'
                )
                ->get()
                ->map(fn ($p) => [
                    'id' => (string) $p->id,
                    'siswa' => $p->siswa ?: '-',
                    'nis' => $p->nis ?: '-',
                    'kelas' => $p->kelas ?: '-',
                    'prestasi' => $p->prestasi ?: '-',
                    'kategori' => $p->kategori ?: 'Prestasi',
                    'tingkat' => $p->tingkat ?: 'Internal',
                    'tanggal' => $p->tanggal ?: '-',
                ])
                ->values()
                ->all();
        }

        $kpis = [
            'total_siswa' => ['total' => $totalSiswa, 'growth' => 0],
            'siswa_aktif' => ['total' => $siswaAktif, 'growth' => 0],
            'siswa_terlambat' => ['total' => $terlambat, 'growth' => 0],
            'siswa_tidak_hadir' => ['total' => $tidakHadir, 'growth' => 0],
            'catatan_siswa' => ['total' => $totalCatatan, 'growth' => 0],
            'prestasi_siswa' => ['total' => $totalPrestasi, 'growth' => 0],
        ];

        return [
            'context' => [
                'role' => 'Waka Kesiswaan',
                'unit' => $unit ? [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'nama' => $unit->name,
                    'code' => $unit->code,
                ] : null,
                'tahun_ajaran' => $activeAcademicYear ? ['id' => $activeAcademicYear->id, 'nama' => $activeAcademicYear->name ?? $activeAcademicYear->year_name ?? $activeAcademicYear->nama] : null,
                'semester' => $activeSemester ? ['id' => $activeSemester->id, 'nama' => $activeSemester->name ?? $activeSemester->nama] : null,
            ],
            'kpis' => $kpis,
            'charts' => [
                'ringkasan_siswa' => [
                    ['name' => 'Siswa Aktif', 'total' => $siswaAktif],
                    ['name' => 'Nonaktif / Lainnya', 'total' => max(0, $totalSiswa - $siswaAktif)],
                    ['name' => 'Catatan BK', 'total' => $totalCatatan],
                    ['name' => 'Prestasi', 'total' => $totalPrestasi],
                ],
            ],
            'tables' => [
                'catatan_pembinaan' => $notesList,
                'pelanggaran' => $violationRows,
                'absensi_hari_ini' => $attendanceRows,
                'prestasi' => $prestasiRows,
            ],
        ];
    }
}
