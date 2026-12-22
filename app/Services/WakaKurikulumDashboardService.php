<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\CapaianPembelajaran;
use App\Models\ClassSchedule;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\LmsBankSoal;
use App\Models\LmsKisiKisi;
use App\Models\LmsModulAjar;
use App\Models\LmsUjian;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TujuanPembelajaran;
use App\Services\AccessScopeService;
use App\Support\RoleName;
use Illuminate\Support\Str;

class WakaKurikulumDashboardService
{
    public function getDashboardOverview($user, array $filters = []): array
    {
        $employee = Employee::where('user_id', $user->id)->first();
        $accessScope = app(AccessScopeService::class);

        $canSeeAllUnits = $accessScope->hasGlobalScope($user) || RoleName::userHasAny($user, [
            'Super Admin', 'super_admin', 'super-admin', 'superadmin',
            'Admin', 'admin', 'Admin Sistem', 'admin_sistem', 'Administrator',
            'Yayasan', 'Ketua Yayasan', 'ketua_yayasan', 'Pengurus Yayasan', 'pengurus_yayasan',
            'Divisi Pendidikan', 'divisi_pendidikan', 'divisipendidikan', 'Kepala Bidang Pendidikan',
        ]);

        $unitIds = [];
        if (! $canSeeAllUnits) {
            $employeeUnitId = $employee?->unit_id ?? $user->unit_id ?? $user->unit_pendidikan_id ?? null;
            if ($employeeUnitId) {
                $unitIds = [(string) $employeeUnitId];
            } else {
                $unitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->map(fn ($id) => (string) $id)->all();
            }
        }

        $applyDirectUnit = function ($query, string $column = 'unit_pendidikan_id') use ($canSeeAllUnits, $unitIds) {
            if ($canSeeAllUnits) {
                return $query;
            }
            if (empty($unitIds)) {
                return $query->whereRaw('1 = 0');
            }
            return $query->whereIn($column, $unitIds);
        };

        $applyRelationUnit = function ($query, string $relation, string $column = 'unit_pendidikan_id') use ($canSeeAllUnits, $unitIds) {
            if ($canSeeAllUnits) {
                return $query;
            }
            if (empty($unitIds)) {
                return $query->whereRaw('1 = 0');
            }
            return $query->whereHas($relation, fn ($q) => $q->whereIn($column, $unitIds));
        };

        $academicPeriodService = app(\App\Services\AcademicPeriodService::class);
        $activeAcademicYear = $academicPeriodService->getActiveYear();
        $activeSemester = $academicPeriodService->getActiveSemester($activeAcademicYear?->id);

        // Build unit-scoped base queries (reused for both KPIs and tables)
        $subjectQuery = fn () => $applyDirectUnit(Subject::query(), 'unit_pendidikan_id');
        $scheduleQuery = fn () => $applyRelationUnit(ClassSchedule::query(), 'kelas', 'unit_pendidikan_id');
        $cpQuery = fn () => $applyDirectUnit(CapaianPembelajaran::query(), 'unit_pendidikan_id');
        $tpQuery = fn () => $applyRelationUnit(TujuanPembelajaran::query(), 'capaianPembelajaran', 'unit_pendidikan_id');
        $modulQuery = fn () => $applyDirectUnit(LmsModulAjar::query(), 'unit_pendidikan_id');
        $kisiQuery = function () use ($canSeeAllUnits, $unitIds) {
            $q = LmsKisiKisi::query();
            if ($canSeeAllUnits) {
                return $q;
            }
            if (empty($unitIds)) {
                return $q->whereRaw('1 = 0');
            }
            return $q->where(function ($sub) use ($unitIds) {
                $sub->whereHas('kelas', fn ($kq) => $kq->whereIn('unit_pendidikan_id', $unitIds))
                    ->orWhereHas('subject', fn ($sq) => $sq->whereIn('unit_pendidikan_id', $unitIds));
            });
        };
        $bankSoalQuery = fn () => $applyRelationUnit(LmsBankSoal::query(), 'subject', 'unit_pendidikan_id');
        $ujianQuery = fn () => $applyRelationUnit(LmsUjian::query(), 'kelas', 'unit_pendidikan_id');

        // Curriculum KPIs (scoped to unit unless global role)
        $totalSubjects = $subjectQuery()->count();
        $totalSchedules = $scheduleQuery()->count();
        $totalCP = $cpQuery()->count();
        $totalTP = $tpQuery()->count();

        $totalModulAjar = $modulQuery()->count();
        $totalKisiKisi = $kisiQuery()->count();
        $totalBankSoal = $bankSoalQuery()->count();
        $totalUjianCbt = $ujianQuery()->count();

        $kpis = [
            'total_subjects' => ['total' => $totalSubjects, 'growth' => 0],
            'total_schedules' => ['total' => $totalSchedules, 'growth' => 0],
            'total_cp' => ['total' => $totalCP, 'growth' => 0],
            'total_tp' => ['total' => $totalTP, 'growth' => 0],
            'total_modul_ajar' => ['total' => $totalModulAjar, 'growth' => 0],
            'total_kisi_kisi' => ['total' => $totalKisiKisi, 'growth' => 0],
            'total_bank_soal' => ['total' => $totalBankSoal, 'growth' => 0],
            'total_ujian_cbt' => ['total' => $totalUjianCbt, 'growth' => 0],
        ];

        $unit = (! $canSeeAllUnits && ! empty($unitIds)) ? EducationUnit::find($unitIds[0]) : null;

        $formatStatusLabel = function ($raw, string $default = 'Draf'): string {
            if (is_bool($raw)) {
                return $raw ? 'Terbit' : 'Draf';
            }
            $s = strtolower(trim((string) ($raw ?? '')));
            return match ($s) {
                'published', 'terbit' => 'Terbit',
                'active', 'aktif', '1', 'true' => 'Aktif',
                'draft', 'draf', '0', 'false', '' => $default,
                'inactive', 'nonaktif' => 'Nonaktif',
                'scheduled', 'terjadwal' => 'Terjadwal',
                'completed', 'selesai' => 'Selesai',
                'ongoing', 'berlangsung' => 'Berlangsung',
                'archived', 'arsip' => 'Diarsipkan',
                default => ucwords(str_replace('_', ' ', $s)),
            };
        };

        $formatQuestionType = function ($raw): string {
            $s = strtolower(trim((string) ($raw ?? '')));
            return match ($s) {
                'pg', 'pilihan_ganda', 'multiple_choice' => 'Pilihan Ganda',
                'pilihan_ganda_kompleks', 'pg_kompleks' => 'Pilihan Ganda Kompleks',
                'isian_singkat', 'short_answer' => 'Isian Singkat',
                'esai', 'essay', 'uraian' => 'Esai / Uraian',
                'benar_salah', 'true_false' => 'Benar / Salah',
                'menjodohkan', 'matching' => 'Menjodohkan',
                '' => '-',
                default => ucwords(str_replace('_', ' ', $s)),
            };
        };

        $formatDifficulty = function ($raw): string {
            $s = strtolower(trim((string) ($raw ?? '')));
            return match ($s) {
                'mudah', 'easy' => 'Mudah',
                'sedang', 'medium' => 'Sedang',
                'sulit', 'hard' => 'Sulit',
                'hots' => 'HOTS',
                '' => '-',
                default => ucwords(str_replace('_', ' ', $s)),
            };
        };

        $subjectRows = $subjectQuery()->with(['unitPendidikan:id,name,code,level', 'guruPengampu:id,nama_lengkap'])
            ->latest()
            ->limit(100)
            ->get();

        $subjectIds = $subjectRows->pluck('id')->all();
        $scheduleGuruBySubject = [];
        if (! empty($subjectIds)) {
            ClassSchedule::query()
                ->whereIn('subject_id', $subjectIds)
                ->with(['employee:id,nama_lengkap', 'teacher:id,full_name'])
                ->get()
                ->each(function ($sc) use (&$scheduleGuruBySubject) {
                    $name = $sc->employee?->nama_lengkap ?: $sc->teacher?->full_name;
                    if ($sc->subject_id && $name && ! isset($scheduleGuruBySubject[(string) $sc->subject_id])) {
                        $scheduleGuruBySubject[(string) $sc->subject_id] = $name;
                    }
                });
        }

        $tables = [
            'subjects' => $subjectRows
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'kode' => $s->kode_mapel ?: $s->code ?: '-',
                    'nama' => $s->nama_mapel ?: $s->name ?: '-',
                    'kategori' => $s->kategori ?: $s->kelompok_mapel ?: '-',
                    'jenjang' => $s->unitPendidikan?->name ?: ($s->jenjang ?: '-'),
                    'guru' => $s->guruPengampu?->nama_lengkap ?: ($scheduleGuruBySubject[(string) $s->id] ?? '-'),
                    'kkm' => $s->kkm ?? 75,
                    'jp' => $s->jam_pelajaran ?? '-',
                ])->values(),
            'schedules' => $scheduleQuery()->with(['subject:id,nama_mapel,name', 'employee:id,nama_lengkap', 'teacher:id,full_name', 'kelas:id,nama_kelas'])
                ->orderBy('day_of_week')
                ->orderBy('time_start')
                ->limit(250)
                ->get()
                ->map(function ($sc) {
                    $tStart = $sc->time_start ? substr((string) $sc->time_start, 0, 5) : '-';
                    $tEnd = $sc->time_end ? substr((string) $sc->time_end, 0, 5) : '-';
                    return [
                        'id' => $sc->id,
                        'hari' => [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Ahad'][$sc->day_of_week] ?? '-',
                        'waktu' => trim($tStart . ' - ' . $tEnd),
                        'mapel' => $sc->subject?->nama_mapel ?: $sc->subject?->name ?: $sc->activity_name ?: '-',
                        'kelas' => $sc->kelas?->nama_kelas ?: '-',
                        'guru' => $sc->employee?->nama_lengkap ?: ($sc->teacher?->full_name ?: '-'),
                        'status' => $sc->is_active ? 'Aktif' : 'Nonaktif',
                    ];
                })->values(),
            'cp' => $cpQuery()->with(['subject:id,nama_mapel,name', 'unitPendidikan:id,name'])
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'kode' => $c->kode_cp ?: '-',
                    'nama' => $c->nama_cp ?: '-',
                    'mapel' => $c->subject?->nama_mapel ?: $c->subject?->name ?: '-',
                    'fase' => $c->fase ?: '-',
                    'unit' => $c->unitPendidikan?->name ?: '-',
                    'status' => $c->status ? 'Aktif' : 'Draf',
                ])->values(),
            'tp' => $tpQuery()->with(['capaianPembelajaran:id,kode_cp,nama_cp'])
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn ($t) => [
                    'id' => $t->id,
                    'kode' => $t->kode_tp ?: '-',
                    'nama' => $t->nama_tp ?: '-',
                    'cp' => $t->capaianPembelajaran ? ($t->capaianPembelajaran->kode_cp . ' - ' . $t->capaianPembelajaran->nama_cp) : '-',
                    'jp' => $t->alokasi_waktu_jp ?? '-',
                    'status' => $t->status ? 'Aktif' : 'Draf',
                ])->values(),
            'modul_ajar' => $modulQuery()->with(['subject:id,nama_mapel,name', 'guru:id,nama_lengkap', 'kelas:id,nama_kelas'])
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn ($m) => [
                    'id' => $m->id,
                    'kode' => $m->kode_modul ?: '-',
                    'judul' => $m->judul_modul ?: '-',
                    'mapel' => $m->subject?->nama_mapel ?: $m->subject?->name ?: '-',
                    'kelas' => $m->kelas?->nama_kelas ?: '-',
                    'guru' => $m->guru?->nama_lengkap ?: '-',
                    'jp' => $m->alokasi_waktu_jp ?? '-',
                    'status' => $formatStatusLabel($m->status, 'Draf'),
                ])->values(),
            'kisi_kisi' => $kisiQuery()->with(['subject:id,nama_mapel,name', 'guru:id,nama_lengkap', 'kelas:id,nama_kelas'])
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn ($k) => [
                    'id' => $k->id,
                    'judul' => $k->judul_kisi ?: '-',
                    'jenis_ujian' => $k->jenis_ujian ?: '-',
                    'mapel' => $k->subject?->nama_mapel ?: $k->subject?->name ?: '-',
                    'kelas' => $k->kelas?->nama_kelas ?: '-',
                    'jumlah_soal' => $k->jumlah_soal ?? 0,
                    'status' => $formatStatusLabel($k->status, 'Draf'),
                ])->values(),
            'bank_soal' => $bankSoalQuery()->with(['subject:id,nama_mapel,name'])
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn ($b) => [
                    'id' => $b->id,
                    'kode' => $b->kode_soal ?: '-',
                    'pertanyaan' => Str::limit(strip_tags((string) $b->pertanyaan), 90),
                    'mapel' => $b->subject?->nama_mapel ?: $b->subject?->name ?: '-',
                    'tipe' => $formatQuestionType($b->tipe_soal),
                    'kesulitan' => $formatDifficulty($b->tingkat_kesulitan),
                    'poin' => $b->poin ?? 0,
                ])->values(),
            'ujian_cbt' => $ujianQuery()->with(['guru:id,nama_lengkap', 'kelas:id,nama_kelas'])
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'judul' => $u->judul_ujian ?: '-',
                    'kelas' => $u->kelas?->nama_kelas ?: '-',
                    'guru' => $u->guru?->nama_lengkap ?: '-',
                    'durasi' => ($u->durasi_menit ?? 60) . ' Menit',
                    'kkm' => $u->nilai_kkm ?? 75,
                    'status' => $formatStatusLabel($u->status, 'Draf'),
                ])->values(),
        ];

        return [
            'context' => [
                'role' => 'Waka Kurikulum',
                'is_global_scope' => $canSeeAllUnits,
                'unit_ids' => $canSeeAllUnits ? [] : $unitIds,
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
            'charts' => [],
            'tables' => $tables,
        ];
    }
}
