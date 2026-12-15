<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\EducationUnit;
use App\Models\DisciplineCategory;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\LessonAttendanceSession;
use App\Models\StudentPointTransaction;
use App\Models\LmsMateri;
use App\Models\LmsModulAjar;
use App\Models\LmsPengumpulanTugas;
use App\Models\LmsPenugasan;
use App\Models\LmsPresensi;
use App\Models\MasterKurikulum;
use App\Models\MutabaahDailyHeader;
use App\Models\MutabaahSupervisorAssignment;
use App\Models\Notification;
use App\Models\PengumumanSekolah;
use App\Models\PortalMessage;
use App\Models\QuranSurah;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentAttendancePermission;
use App\Models\StudentGrade;
use App\Models\StudentNote;
use App\Models\Subject;
use App\Models\TahfizhDailyLog;
use App\Models\Teacher;
use App\Services\AccessScopeService;
use App\Services\RealtimeBroadcastService;
use App\Support\RoleName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class TeacherPortalController extends Controller
{
    public function __construct(private readonly AccessScopeService $accessScope) {}

    private function getTeacherContext(Request $request): ?Teacher
    {
        $user = $request->user();
        if (! $user) {
            return null;
        }

        $teacher = Teacher::query()->where('user_id', $user->id)->first();
        $employee = Employee::query()->where('user_id', $user->id)->first();

        if (! $employee) {
            $employee = Employee::query()->where('email', $user->email)->first();
        }

        if (! $teacher && $employee) {
            $teacher = Teacher::query()->where('employee_id', $employee->id)->first();
            if (! $teacher) {
                $teacher = Teacher::query()->firstOrCreate(
                    ['employee_id' => $employee->id],
                    [
                        'user_id' => $user->id,
                        'employee_number' => $employee->niy ?? $employee->nik ?? ('EMP-' . substr((string) $employee->id, 0, 8)),
                        'full_name' => $employee->nama_lengkap ?? $user->name,
                        'email' => $employee->email ?? $user->email,
                        'education_unit_id' => $employee->unit_id,
                    ]
                );
            }
        }

        return $teacher;
    }

    private function resolveSchoolReferenceId(?string $value, string $modelClass, ?callable $fallback = null): ?string
    {
        if (empty($value)) {
            return null;
        }

        $model = new $modelClass;
        $exists = $model::query()->whereKey($value)->exists();
        if ($exists) {
            return $value;
        }

        return $fallback ? $fallback() : null;
    }

    private function ensureEducationUnit(?string $requestedId = null): EducationUnit
    {
        $educationUnit = EducationUnit::query()->first();
        if ($educationUnit) {
            return $educationUnit;
        }

        return EducationUnit::query()->create([
            'id' => $requestedId ?: (string) Str::uuid(),
            'code' => 'AUTO'.substr((string) Str::uuid(), 0, 6),
            'name' => 'Unit Pendidikan Otomatis',
            'level' => 'Sekolah',
            'description' => 'Dibuat otomatis untuk portal guru',
            'is_active' => true,
        ]);
    }

    private function ensureAcademicYear(?string $requestedId = null): AcademicYear
    {
        $academicYear = AcademicYear::query()->where('is_active', true)->first()
            ?? AcademicYear::query()->latest('start_date')->first();
        if ($academicYear) {
            return $academicYear;
        }

        $currentYear = (int) now()->format('Y');
        $academicName = sprintf('%d/%d', $currentYear, $currentYear + 1);

        return AcademicYear::query()->create([
            'id' => $requestedId ?: (string) Str::uuid(),
            'name' => $academicName,
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'is_active' => true,
        ]);
    }

    private function ensureSemester(?string $academicYearId = null, ?string $requestedId = null): Semester
    {
        $semester = Semester::query()->where('academic_year_id', $academicYearId)->first();
        if ($semester) {
            return $semester;
        }

        return Semester::query()->create([
            'id' => $requestedId ?: (string) Str::uuid(),
            'academic_year_id' => $academicYearId ?: $this->ensureAcademicYear()->id,
            'name' => 'Ganjil',
            'sequence' => 1,
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'is_active' => true,
        ]);
    }

    private function ensureKurikulum(?string $educationUnitId = null, ?string $academicYearId = null, ?string $semesterId = null, ?string $requestedId = null): MasterKurikulum
    {
        $educationUnitId = $educationUnitId ?: $this->ensureEducationUnit()->id;
        $academicYearId = $academicYearId ?: $this->ensureAcademicYear()->id;
        $semesterId = $semesterId ?: $this->ensureSemester($academicYearId)->id;

        $kurikulum = MasterKurikulum::query()
            ->where('unit_pendidikan_id', $educationUnitId)
            ->where('tahun_ajaran_id', $academicYearId)
            ->first();
        if ($kurikulum) {
            return $kurikulum;
        }

        $academicYear = AcademicYear::query()->find($academicYearId);
        $startDate = $academicYear?->start_date ?? now()->subYear()->startOfYear()->toDateString();
        $endDate = $academicYear?->end_date ?? now()->addYear()->endOfYear()->toDateString();

        return MasterKurikulum::query()->create([
            'id' => $requestedId ?: (string) Str::uuid(),
            'kode_kurikulum' => 'AUTO-'.substr((string) Str::uuid(), 0, 8),
            'nama_kurikulum' => 'Kurikulum Otomatis',
            'jenis_kurikulum' => 'Nasional',
            'unit_pendidikan_id' => $educationUnitId,
            'jenjang' => 'SD',
            'tahun_ajaran_id' => $academicYearId,
            'semester_id' => $semesterId,
            'tanggal_mulai' => $startDate,
            'tanggal_selesai' => $endDate,
            'status' => true,
        ]);
    }

    private function ensureSubject(?string $requestedId = null, ?string $educationUnitId = null, ?string $createdBy = null): Subject
    {
        if ($requestedId) {
            $subject = Subject::query()->find($requestedId);
            if ($subject) {
                return $subject;
            }
        }

        return Subject::query()->create([
            'id' => $requestedId ?: (string) Str::uuid(),
            'unit_pendidikan_id' => $educationUnitId ?: $this->ensureEducationUnit()->id,
            'kurikulum_id' => $this->ensureKurikulum($educationUnitId)->id,
            'kode_mapel' => 'AUTO'.substr((string) Str::uuid(), 0, 4),
            'nama_mapel' => 'Mapel Otomatis',
            'name' => 'Mapel Otomatis',
            'status' => true,
            'created_by' => $createdBy,
        ]);
    }

    private function ensureKelas(?string $requestedId = null, ?string $educationUnitId = null, ?string $academicYearId = null, ?string $semesterId = null, ?string $createdBy = null): Kelas
    {
        if ($requestedId) {
            $kelas = Kelas::query()->find($requestedId);
            if ($kelas) {
                return $kelas;
            }
        }

        $educationUnitId = $educationUnitId ?: $this->ensureEducationUnit()->id;
        $academicYearId = $academicYearId ?: $this->ensureAcademicYear()->id;
        $semesterId = $semesterId ?: $this->ensureSemester($academicYearId)->id;

        return Kelas::query()->create([
            'id' => $requestedId ?: (string) Str::uuid(),
            'unit_pendidikan_id' => $educationUnitId,
            'tahun_ajaran_id' => $academicYearId,
            'semester_id' => $semesterId,
            'jenjang' => 'SD',
            'tingkat' => '1',
            'kode_kelas' => 'AUTO'.substr((string) Str::uuid(), 0, 4),
            'nama_kelas' => 'Kelas Otomatis',
            'status' => 'Aktif',
            'created_by' => $createdBy,
        ]);
    }

    private function ensureLmsModulAjar(string $guruId, ?string $subjectId, ?string $classId, ?string $semesterId, ?string $academicYearId, ?string $createdBy = null): LmsModulAjar
    {
        $existing = LmsModulAjar::query()
            ->where('guru_id', $guruId)
            ->where('mata_pelajaran_id', $subjectId)
            ->where('kelas_id', $classId)
            ->where('semester_id', $semesterId)
            ->where('tahun_ajaran_id', $academicYearId)
            ->first();

        if ($existing) {
            return $existing;
        }

        $kelas = Kelas::query()->findOrFail($classId);
        $educationUnit = EducationUnit::query()->findOrFail($kelas->unit_pendidikan_id);
        $academicYear = AcademicYear::query()->findOrFail($academicYearId);
        $semester = Semester::query()
            ->where('academic_year_id', $academicYear->id)
            ->findOrFail($semesterId);
        $subject = Subject::query()->findOrFail($subjectId);

        $kurikulum = null;
        if (! empty($subject->kurikulum_id)) {
            $kurikulum = MasterKurikulum::query()->find($subject->kurikulum_id);
        }
        if (! $kurikulum && ! empty($kelas->kurikulum_id)) {
            $kurikulum = MasterKurikulum::query()->find($kelas->kurikulum_id);
        }
        if (! $kurikulum) {
            $kurikulum = MasterKurikulum::query()
                ->where('unit_pendidikan_id', $educationUnit->id)
                ->where('tahun_ajaran_id', $academicYear->id)
                ->first();
        }
        if (! $kurikulum) {
            $targetJenjang = in_array(strtoupper((string) $educationUnit->level), ['PONPES', 'PONDOK', 'PESANTREN'], true)
                ? 'SMP'
                : strtoupper((string) ($educationUnit->level ?? $kelas->jenjang ?? ''));
            $kurikulum = MasterKurikulum::query()
                ->where('tahun_ajaran_id', $academicYear->id)
                ->where('jenjang', $targetJenjang)
                ->where('status', true)
                ->first();
        }
        abort_unless($kurikulum, 422, 'Master kurikulum aktif belum dikonfigurasi untuk unit, jenjang, atau mata pelajaran ini.');
        $subjectName = $subject->name ?? $subject->nama_mapel;

        return LmsModulAjar::create([
            'unit_pendidikan_id' => $educationUnit->id,
            'kurikulum_id' => $kurikulum->id,
            'mata_pelajaran_id' => $subject->id,
            'guru_id' => $guruId,
            'kelas_id' => $kelas->id,
            'semester_id' => $semester->id,
            'tahun_ajaran_id' => $academicYear->id,
            'judul_modul' => 'Modul otomatis '.$subjectName,
            'tujuan_pembelajaran' => 'Dibuat otomatis dari portal guru.',
            'status' => 'draft',
            'created_by' => $createdBy,
        ]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $teacher = $this->getTeacherContext($request);
        $employee = Employee::query()->where('user_id', $user?->id)->first();

        $activeAcademicYear = AcademicYear::query()->where('is_active', true)->first()
            ?? AcademicYear::query()->latest('start_date')->first();
        $activeSemester = Semester::query()->where('is_active', true)->first()
            ?? ($activeAcademicYear ? Semester::query()->where('academic_year_id', $activeAcademicYear->id)->first() : null);
        $educationUnit = $teacher?->educationUnit ?? $employee?->unit;

        $todayDayNum = now()->dayOfWeekIso;

        // Schedules today
        $schedulesQuery = $this->accessScope->accessibleSchedules($user)
            ->with(['kelas', 'subject'])
            ->when($activeAcademicYear, fn ($q) => $q->where('academic_year_id', $activeAcademicYear->id))
            ->when($activeSemester, fn ($q) => $q->where('semester_id', $activeSemester->id));

        $schedulesToday = (clone $schedulesQuery)
            ->where('day_of_week', $todayDayNum)
            ->orderBy('time_start')
            ->get();

        // Classes/Rombel taught
        $classIds = (clone $schedulesQuery)->pluck('kelas_id')
            ->merge((clone $schedulesQuery)->pluck('class_id'))
            ->unique()
            ->filter();
        $totalClasses = $classIds->count();

        // Total students
        $totalStudents = Student::query()
            ->where(fn ($q) => $q->whereIn('kelas_id', $classIds)->orWhereIn('class_id', $classIds))
            ->active()
            ->count();

        // Pending assignments to grade
        $pendingGrading = LmsPengumpulanTugas::query()
            ->whereNull('nilai_guru')
            ->whereHas('penugasan', function ($q) use ($teacher, $employee) {
                $employeeIds = array_values(array_unique(array_filter([
                    $employee?->id,
                    $teacher?->employee_id,
                ])));

                if ($employeeIds) {
                    $q->whereIn('guru_id', $employeeIds);
                }
            })
            ->count();

        // Tahfizh deposits today
        $tahfizhTodayCount = $teacher
            ? TahfizhDailyLog::query()
                ->whereDate('record_date', now()->toDateString())
                ->where('teacher_id', $teacher->id)
                ->count()
            : 0;

        // Mutabaah unverified count - scoped to the teacher's own supervisor assignments
        $unverifiedMutabaah = 0;
        $assignmentIds = MutabaahSupervisorAssignment::query()
            ->active()
            ->when($employee, fn ($q) => $q->where('employee_id', $employee->id))
            ->pluck('id');
        if ($assignmentIds->isNotEmpty()) {
            $unverifiedMutabaah = MutabaahDailyHeader::query()
                ->where('status', 'draft')
                ->whereIn('supervisor_assignment_id', $assignmentIds)
                ->count();
        }

        // Notifications
        $unreadNotifications = $user
            ? Notification::userQuery((string) $user->id)->unread()->count()
            : 0;

        // Teacher attendance log (View Only - Loaded from attendances table)
        $teacherAttendanceLogs = $this->formatTeacherAttendanceLogs($employee, $user, $request->query('month'));

        // Announcements
        $announcements = PengumumanSekolah::query()
            ->where('status_aktif', true)
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'teacher' => [
                    'id' => $teacher?->id ?? $employee?->id,
                    'name' => $user?->name ?? 'Pengajar',
                    'nip_niy' => $teacher?->employee_number ?? $employee?->nip_niy ?? $user?->email,
                    'education_unit' => $educationUnit?->name ?? 'Unit Utama',
                    'education_unit_data' => $educationUnit,
                ],
                'academic_context' => [
                    'academic_year' => $activeAcademicYear?->name ?? 'Belum Diatur',
                    'semester' => $activeSemester?->name ?? ($activeAcademicYear ? 'Semester 1' : 'Belum Diatur'),
                    'date' => now()->translatedFormat('l, d F Y'),
                ],
                'kpi' => [
                    'schedules_today_count' => $schedulesToday->count(),
                    'total_students' => $totalStudents,
                    'total_classes' => $totalClasses,
                    'pending_grading_count' => $pendingGrading,
                    'tahfizh_today_count' => $tahfizhTodayCount,
                    'unverified_mutabaah_count' => $unverifiedMutabaah,
                    'unread_notifications' => $unreadNotifications,
                ],
                'schedules_today' => $schedulesToday,
                'announcements' => $announcements,
                'teacher_attendance_logs' => $teacherAttendanceLogs,
            ],
        ]);
    }

    public function academicCalendar(Request $request): JsonResponse
    {
        $events = PengumumanSekolah::query()
            ->where('status_aktif', true)
            ->orderBy('mulai_tampil')
            ->get();

        $mapped = $events->map(function ($se) {
            $meta = $se->data_tambahan ?? [];
            $evDate = $meta['tanggal'] ?? $se->mulai_tampil?->format('Y-m-d') ?? now()->format('Y-m-d');
            $cat = \Illuminate\Support\Str::lower($meta['kategori'] ?? $meta['tipe'] ?? 'kegiatan');

            $badgeCat = 'Kegiatan Sekolah';
            $color = '#0284C7';
            $colorName = 'sky';

            if (str_contains($cat, 'ujian') || str_contains($cat, 'formatif') || str_contains($cat, 'sumatif')) {
                $badgeCat = 'Ujian & Penilaian';
                $color = '#7C3AED';
                $colorName = 'purple';
            } elseif (str_contains($cat, 'libur')) {
                $badgeCat = 'Libur Sekolah & Nasional';
                $color = '#E11D48';
                $colorName = 'rose';
            } elseif (str_contains($cat, 'rapor') || str_contains($cat, 'wisuda')) {
                $badgeCat = 'Penerimaan Rapor';
                $color = '#D97706';
                $colorName = 'amber';
            } elseif (str_contains($cat, 'akademik') || str_contains($cat, 'kbm') || str_contains($cat, 'mpls') || str_contains($cat, 'masuk')) {
                $badgeCat = 'Kegiatan Akademik';
                $color = '#059669';
                $colorName = 'emerald';
            } elseif (str_contains($cat, 'ekskul') || str_contains($cat, 'meeting')) {
                $badgeCat = 'Ekstrakurikuler';
                $color = '#EA580C';
                $colorName = 'orange';
            }

            $startD = $se->mulai_tampil?->format('Y-m-d') ?? \Carbon\Carbon::parse($evDate)->format('Y-m-d');
            $endD = $se->selesai_tampil?->format('Y-m-d') ?? $startD;

            return [
                'id' => (string) $se->id,
                'judul_pengumuman' => $se->judul_pengumuman,
                'isi_pengumuman' => $se->isi_pengumuman,
                'title' => $se->judul_pengumuman,
                'description' => $se->isi_pengumuman,
                'notes' => strip_tags($se->isi_pengumuman ?? ''),
                'category' => $badgeCat,
                'kategori' => $meta['kategori'] ?? 'kegiatan',
                'color' => $meta['color'] ?? $color,
                'color_name' => $colorName,
                'date' => \Carbon\Carbon::parse($evDate)->format('Y-m-d'),
                'start_date' => $startD,
                'end_date' => $endD,
                'time_start' => $meta['jam_mulai'] ?? null,
                'time_end' => $meta['jam_selesai'] ?? null,
                'time_display' => (!empty($meta['jam_mulai']) && !empty($meta['jam_selesai']))
                    ? ($meta['jam_mulai'] . ' - ' . $meta['jam_selesai'])
                    : ($meta['jam_mulai'] ?? 'Sepanjang Hari'),
                'location' => $meta['lokasi'] ?? ($meta['target_unit_name'] ?? 'Kampus Sekolah'),
                'room' => $meta['ruang'] ?? null,
                'target_unit' => $meta['target_unit'] ?? 'all',
                'target_unit_name' => $meta['target_unit_name'] ?? 'Semua Unit Terpadu',
                'prioritas' => $se->prioritas ?? 1,
                'status_aktif' => (bool) $se->status_aktif,
                'data_tambahan' => $meta,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $mapped,
        ]);
    }

    public function storeAcademicCalendar(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'judul_pengumuman' => 'required|string|max:255',
            'isi_pengumuman' => 'nullable|string',
            'kategori' => 'nullable|string',
            'mulai_tampil' => 'required|date',
            'selesai_tampil' => 'nullable|date|after_or_equal:mulai_tampil',
            'prioritas' => 'nullable|integer|min:1|max:3',
            'color' => 'nullable|string',
            'target_unit' => 'nullable|string',
            'target_unit_name' => 'nullable|string',
            'jam_mulai' => 'nullable|string',
            'jam_selesai' => 'nullable|string',
            'lokasi' => 'nullable|string',
        ]);

        $startDateStr = Carbon::parse($validated['mulai_tampil'])->format('Y-m-d');
        $endDateStr = !empty($validated['selesai_tampil']) 
            ? Carbon::parse($validated['selesai_tampil'])->format('Y-m-d') 
            : $startDateStr;

        $user = $request->user();
        $userUnitId = $user?->scope?->unit_id ?? $user?->unit_id ?? ($user?->metadata['unit_id'] ?? null);
        $userUnit = $userUnitId ? \App\Models\EducationUnit::find($userUnitId) : null;
        $targetUnit = !empty($validated['target_unit']) ? $validated['target_unit'] : ($userUnit ? (string) $userUnit->id : 'all');
        $targetUnitName = !empty($validated['target_unit_name']) ? $validated['target_unit_name'] : ($userUnit ? $userUnit->name : 'Semua Unit Terpadu');

        $meta = [
            'kategori' => $validated['kategori'] ?? 'kegiatan',
            'color' => $validated['color'] ?? 'emerald',
            'event' => [
                'start_at' => $startDateStr,
                'end_at' => $endDateStr,
            ],
            'target_unit' => $targetUnit,
            'target_unit_name' => $targetUnitName,
            'jam_mulai' => $validated['jam_mulai'] ?? null,
            'jam_selesai' => $validated['jam_selesai'] ?? null,
            'lokasi' => $validated['lokasi'] ?? null,
        ];

        $event = PengumumanSekolah::create([
            'judul_pengumuman' => $validated['judul_pengumuman'],
            'isi_pengumuman' => $validated['isi_pengumuman'] ?? '',
            'target_peran' => 'all',
            'mulai_tampil' => $validated['mulai_tampil'],
            'selesai_tampil' => $validated['selesai_tampil'] ?? $validated['mulai_tampil'],
            'prioritas' => $validated['prioritas'] ?? 1,
            'status_aktif' => true,
            'id_penerbit' => $request->user()?->id,
            'data_tambahan' => $meta,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Agenda kegiatan berhasil ditambahkan.',
            'data' => $event,
        ], 201);
    }

    public function updateAcademicCalendar(Request $request, string $id): JsonResponse
    {
        $event = PengumumanSekolah::findOrFail($id);

        $validated = $request->validate([
            'judul_pengumuman' => 'sometimes|required|string|max:255',
            'isi_pengumuman' => 'nullable|string',
            'kategori' => 'nullable|string',
            'mulai_tampil' => 'sometimes|required|date',
            'selesai_tampil' => 'nullable|date',
            'prioritas' => 'nullable|integer|min:1|max:3',
            'color' => 'nullable|string',
            'target_unit' => 'nullable|string',
            'target_unit_name' => 'nullable|string',
            'jam_mulai' => 'nullable|string',
            'jam_selesai' => 'nullable|string',
            'lokasi' => 'nullable|string',
        ]);

        $meta = $event->data_tambahan ?? [];
        if (isset($validated['kategori'])) $meta['kategori'] = $validated['kategori'];
        if (isset($validated['color'])) $meta['color'] = $validated['color'];
        if (isset($validated['target_unit'])) $meta['target_unit'] = $validated['target_unit'];
        if (isset($validated['target_unit_name'])) $meta['target_unit_name'] = $validated['target_unit_name'];
        if (isset($validated['jam_mulai'])) $meta['jam_mulai'] = $validated['jam_mulai'];
        if (isset($validated['jam_selesai'])) $meta['jam_selesai'] = $validated['jam_selesai'];
        if (isset($validated['lokasi'])) $meta['lokasi'] = $validated['lokasi'];

        $mulai = $validated['mulai_tampil'] ?? $event->mulai_tampil;
        $selesai = $validated['selesai_tampil'] ?? $event->selesai_tampil ?? $mulai;

        $startDateStr = Carbon::parse($mulai)->format('Y-m-d');
        $endDateStr = Carbon::parse($selesai)->format('Y-m-d');
        $meta['event'] = [
            'start_at' => $startDateStr,
            'end_at' => $endDateStr,
        ];

        $event->update([
            'judul_pengumuman' => $validated['judul_pengumuman'] ?? $event->judul_pengumuman,
            'isi_pengumuman' => array_key_exists('isi_pengumuman', $validated) ? $validated['isi_pengumuman'] : $event->isi_pengumuman,
            'mulai_tampil' => $mulai,
            'selesai_tampil' => $selesai,
            'prioritas' => $validated['prioritas'] ?? $event->prioritas,
            'data_tambahan' => $meta,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Agenda kegiatan berhasil diperbarui.',
            'data' => $event->fresh(),
        ]);
    }

    public function deleteAcademicCalendar(Request $request, string $id): JsonResponse
    {
        $event = PengumumanSekolah::findOrFail($id);
        $event->delete();

        return response()->json([
            'success' => true,
            'message' => 'Agenda kegiatan berhasil dihapus.',
        ]);
    }

    public function announcements(Request $request): JsonResponse
    {
        $search = $request->query('search');
        $query = PengumumanSekolah::query()
            ->where('status_aktif', true)
            ->when($search, fn ($q) => $q->where(function ($sq) use ($search) {
                $sq->where('judul_pengumuman', 'ilike', "%{$search}%")
                   ->orWhere('isi_pengumuman', 'ilike', "%{$search}%");
            }))
            ->orderBy('created_at', 'desc');

        $announcements = $query->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'success' => true,
            'data' => $announcements,
        ]);
    }

    public function attendanceLogs(Request $request): JsonResponse
    {
        $employee = Employee::query()->where('user_id', $request->user()?->id)->first();
        $month = $request->query('month');
        $logs = $this->formatTeacherAttendanceLogs($employee, $request->user(), $month);

        return response()->json([
            'success' => true,
            'data' => $logs,
        ]);
    }

    private function formatTeacherAttendanceLogs(?Employee $employee, $user, ?string $month = null): array
    {
        $employeeId = $employee?->id;
        $userId = $user?->id;

        if (! $employeeId && ! $userId) {
            return [];
        }

        $query = DB::table('attendances')
            ->where(function ($q) use ($employeeId, $userId) {
                if ($employeeId) {
                    $q->where('employee_id', $employeeId);
                }
                if ($userId) {
                    $q->orWhere('metadata->user_id', (string) $userId);
                }
            });

        if ($month) {
            $query->where('attendance_date', 'like', $month . '%');
        }

        $rawLogs = $query->orderByDesc('attendance_date')
            ->limit(100)
            ->get();

        $gateLogs = $rawLogs->map(function ($row) {
            $dateObj = Carbon::parse($row->attendance_date);
            $checkIn = $row->check_in_time ? Carbon::parse($row->check_in_time) : null;
            $checkOut = $row->check_out_time ? Carbon::parse($row->check_out_time) : null;
            $duration = ($checkIn && $checkOut)
                ? sprintf('%d jam %d mnt', (int) $checkIn->diffInHours($checkOut), ((int) $checkIn->diffInMinutes($checkOut)) % 60)
                : ($checkIn ? 'Sedang Berlangsung' : '-');

            $metadata = is_string($row->metadata) ? json_decode($row->metadata, true) : (array) ($row->metadata ?? []);

            return [
                'id' => $row->id,
                'date' => $dateObj->toDateString(),
                'attendance_date' => $dateObj->toDateString(),
                'day' => $dateObj->translatedFormat('l'),
                'check_in_time' => $row->check_in_time,
                'check_out_time' => $row->check_out_time,
                'check_in' => $checkIn ? $checkIn->format('H:i') : null,
                'check_out' => $checkOut ? $checkOut->format('H:i') : null,
                'duration' => $duration,
                'status' => ucfirst(strtolower((string) ($row->status ?? 'Hadir'))),
                'method' => $row->attendance_method ?? ($metadata['method'] ?? 'RFID Tap'),
                'device' => $metadata['device'] ?? ($row->location ?? 'Gate Utama'),
                'location' => $row->location ?? ($metadata['location'] ?? 'Kampus Utama'),
            ];
        })->all();

        $teachingQuery = \App\Models\TeachingAttendance::query()
            ->with(['schedule.kelas:id,nama_kelas', 'schedule.subject:id,name'])
            ->where(function ($q) use ($employeeId, $userId) {
                if ($employeeId) {
                    $q->where('employee_id', $employeeId);
                }
                if ($userId) {
                    $q->orWhere('created_by', $userId);
                }
            });

        if ($month) {
            $teachingQuery->where('attendance_date', 'like', $month . '%');
        }

        $teachingLogs = $teachingQuery->orderByDesc('attendance_date')
            ->orderByDesc('check_in_at')
            ->limit(100)
            ->get()
            ->map(function ($row) {
                $dateObj = Carbon::parse($row->attendance_date);
                $checkIn = $row->check_in_at ? Carbon::parse($row->check_in_at) : null;
                $kelasName = $row->schedule?->kelas?->nama_kelas ?? 'Rombel';
                $subjectName = $row->schedule?->subject?->name ?? 'Mata Pelajaran';

                return [
                    'id' => 'kbm-' . $row->id,
                    'date' => $dateObj->toDateString(),
                    'attendance_date' => $dateObj->toDateString(),
                    'day' => $dateObj->translatedFormat('l'),
                    'check_in_time' => $row->check_in_at,
                    'check_out_time' => null,
                    'check_in' => $checkIn ? $checkIn->format('H:i') : '-',
                    'check_out' => '-',
                    'duration' => 'Sesi KBM',
                    'status' => ucfirst(strtolower((string) ($row->status ?? 'Hadir'))),
                    'method' => 'Absensi KBM (' . ($row->attendance_method ?? 'portal') . ')',
                    'device' => $kelasName,
                    'location' => $kelasName . ' • ' . $subjectName,
                ];
            })->all();

        $merged = array_merge($gateLogs, $teachingLogs);
        usort($merged, fn ($a, $b) => strcmp($b['date'] ?? '', $a['date'] ?? ''));

        return array_slice($merged, 0, 100);
    }

    public function schedules(Request $request): JsonResponse
    {
        $teacher = $this->getTeacherContext($request);
        $employee = Employee::query()->where('user_id', $request->user()?->id)->first();
        $day = $request->query('day');
        $classId = $request->query('class_id') ?: $request->query('kelas_id');
        $academicYearId = $request->query('academic_year_id');
        $semesterId = $request->query('semester_id');

        // Otomatis prioritaskan semester dan tahun ajaran aktif jika tidak dispesifikasikan secara eksplisit
        if (! $semesterId) {
            $activeSemester = Semester::query()->where('is_active', true)->first();
            $semesterId = $activeSemester?->id;
        }
        if (! $academicYearId) {
            $activeYear = AcademicYear::query()->where('is_active', true)->first();
            $academicYearId = $activeYear?->id;
        }

        $cacheKey = 'teacher_schedules_v2_' . $request->user()->id . '_' . md5(json_encode($request->all()));

        $uniqueSchedules = Cache::remember($cacheKey, 300, function () use ($request, $academicYearId, $semesterId, $day, $classId) {
            $schedules = $this->accessScope->accessibleSchedules($request->user())
                ->with([
                    'kelas:id,nama_kelas,kode_kelas,tingkat,unit_pendidikan_id',
                    'subject:id,name,code',
                    'employee:id,nama_lengkap,niy,nik',
                    'teacher:id,full_name',
                ])
                ->when($academicYearId, fn ($q) => $q->where(fn ($sq) => $sq->whereNull('academic_year_id')->orWhere('academic_year_id', $academicYearId)))
                ->when($semesterId, fn ($q) => $q->where(fn ($sq) => $sq->whereNull('semester_id')->orWhere('semester_id', $semesterId)))
                ->when($day, function ($q) use ($day) {
                    if (is_numeric($day)) {
                        $q->where('day_of_week', (int) $day);
                    } else {
                        $dayMap = [
                            'senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4,
                            'jumat' => 5, 'sabtu' => 6, 'minggu' => 7, 'ahad' => 7,
                        ];
                        $dayNum = $dayMap[Str::lower($day)] ?? null;
                        if ($dayNum) {
                            $q->where('day_of_week', $dayNum);
                        }
                    }
                })
                ->when($classId && $classId !== 'all', fn ($q) => $q->where(fn ($sq) => $sq->where('class_id', $classId)->orWhere('kelas_id', $classId)))
                ->when(! $classId || $classId === 'all', fn ($q) => $q->limit(300))
                ->orderBy('time_start')
                ->get();

            // Bersihkan data kembar jika ada duplikasi entri jadwal (hari, jam mulai, jam selesai, kelas, mapel yang sama)
            return $schedules->unique(function ($item) {
                $cId = $item->kelas_id ?: $item->class_id;
                $sId = $item->subject_id;
                $dow = $item->day_of_week;
                $start = substr((string) ($item->time_start ?? $item->start_time ?? ''), 0, 5);
                $end = substr((string) ($item->time_end ?? $item->end_time ?? ''), 0, 5);
                return "{$dow}-{$start}-{$end}-{$cId}-{$sId}";
            })->values();
        });

        return response()->json([
            'success' => true,
            'data' => $uniqueSchedules,
        ]);
    }

    public function classes(Request $request): JsonResponse
    {
        $classes = $this->accessScope->accessibleRombels($request->user())
            ->with(['unitPendidikan'])
            ->orderBy('nama_kelas')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $classes,
        ]);
    }

    public function subjects(Request $request): JsonResponse
    {
        $schedules = $this->accessScope->accessibleSchedules($request->user())
            ->with(['subject:id,name,code'])
            ->limit(300)
            ->get(['id', 'subject_id', 'class_id', 'kelas_id']);

        $subjectMap = [];
        foreach ($schedules as $schedule) {
            if (! $schedule->subject) {
                continue;
            }
            $sid = (string) $schedule->subject->id;
            if (! isset($subjectMap[$sid])) {
                $subjectMap[$sid] = [
                    'id' => $schedule->subject->id,
                    'subject_id' => $schedule->subject->id,
                    'name' => $schedule->subject->name,
                    'code' => $schedule->subject->code,
                    'class_ids' => [],
                ];
            }
            $cid = $schedule->kelas_id ?: $schedule->class_id;
            if ($cid && ! in_array((string) $cid, $subjectMap[$sid]['class_ids'], true)) {
                $subjectMap[$sid]['class_ids'][] = (string) $cid;
            }
        }

        $subjects = array_values($subjectMap);
        if (empty($subjects)) {
            $subjects = \App\Models\Subject::query()
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'name', 'code'])
                ->toArray();
        }

        return response()->json([
            'success' => true,
            'data' => $subjects,
        ]);
    }

    public function students(Request $request): JsonResponse
    {
        $user = $request->user();
        $classId = $request->query('class_id') ?? $request->query('kelas_id');
        $classIds = $this->accessScope->accessibleRombels($user)->pluck('id');

        if ($classId && $classId !== 'all') {
            abort_unless($classIds->contains($classId), 403, 'Rombel berada di luar scope.');
        }

        $isElevated = $user->hasAnyRole([
            'Super Admin', 'super_admin', 'Admin', 'admin',
            'Kepala Sekolah', 'kepala_sekolah', 'kepsek',
            'Wakil Kepala Sekolah', 'Divisi Pendidikan', 'divisi_pendidikan', 'Pengurus Yayasan',
            'Tata Usaha', 'tata_usaha', 'TU', 'tu', 'staf_tu', 'Staff TU', 'Operator', 'operator'
        ]);

        $studentsQuery = $this->accessScope->accessibleStudents($user)
            ->with(['kelas.unitPendidikan', 'educationUnit', 'parent.user', 'parentsPivot.user']);

        if ($classId && $classId !== 'all') {
            $studentsQuery->byClass($classId);
        } elseif (! $isElevated && $classIds->isNotEmpty()) {
            $studentsQuery->where(function ($query) use ($classIds) {
                $query->whereIn('kelas_id', $classIds)->orWhereIn('class_id', $classIds);
            });
        }

        $students = $studentsQuery
            ->active()
            ->orderBy('full_name')
            ->paginate((int) $request->query('per_page', 100));

        $today = $request->date('date') ?: now();
        $studentIds = $students->getCollection()->pluck('id');
        $permissions = StudentAttendancePermission::query()
            ->whereIn('student_id', $studentIds)
            ->whereIn('status', ['approved', 'submitted', 'pending'])
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->get()->keyBy('student_id');

        // Workspace guru lama memakai nama field Indonesia. Sertakan alias ini
        // tanpa mengubah kontrak Student utama yang memakai `full_name`.
        $students->getCollection()->each(function (Student $student) use ($permissions): void {
            $student->append(['nama_lengkap']);
            $perm = $permissions->get($student->id);
            if ($perm) {
                $student->setAttribute('recommended_status', $perm->type);
                $student->setAttribute('recommendation_verified', $perm->status === 'approved');
                $student->setAttribute('permission_id', $perm->id);
                $student->setAttribute('permission_status', $perm->status);
                $student->setAttribute('permission_reason', $perm->reason);
                $student->setAttribute('permission_start_date', $perm->start_date ? Carbon::parse($perm->start_date)->toDateString() : null);
                $student->setAttribute('permission_end_date', $perm->end_date ? Carbon::parse($perm->end_date)->toDateString() : null);
            }
        });

        return response()->json([
            'success' => true,
            'data' => $students,
        ]);
    }

    public function attendance(Request $request): JsonResponse
    {
        $classId = $request->query('class_id');
        $date = $request->query('date', now()->toDateString());
        $scheduleIds = $this->accessScope->accessibleSchedules($request->user())->pluck('id');

        $sessions = LessonAttendanceSession::query()
            ->with(['classSchedule', 'kelas', 'subject', 'attendances.student'])
            ->whereIn('schedule_id', $scheduleIds)
            ->when($classId, function ($q) use ($classId) {
                $q->whereHas('schedule', fn ($sq) => $sq->where('kelas_id', $classId)->orWhere('class_id', $classId));
            })
            ->whereDate('attendance_date', $date)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $sessions,
        ]);
    }

    public function saveAttendance(Request $request): JsonResponse
    {
        $request->validate([
            'class_schedule_id' => 'required|uuid',
            'date' => 'required|date',
            'meeting_number' => 'required|integer',
            'topic' => 'required|string',
            'meeting_notes' => 'nullable|string',
            'students' => 'required|array',
            'students.*.student_id' => 'required|uuid',
            'students.*.status' => 'required|string|in:Hadir,Izin,Sakit,Alpha,Terlambat,Belum Dicatat,hadir,izin,sakit,alpha,alpa,terlambat,belum dicatat',
            'students.*.notes' => 'nullable|string',
        ]);

        $teacher = $this->getTeacherContext($request);
        $schedule = $this->accessScope->accessibleSchedules($request->user())
            ->findOrFail($request->class_schedule_id);
        abort_unless($schedule->kelas_id || $schedule->class_id, 403, 'Jadwal belum terhubung dengan kelas.');
        $studentIds = collect($request->students)->pluck('student_id')->unique();
        $allowedStudentCount = $this->accessScope->accessibleStudents($request->user())
            ->whereIn('id', $studentIds)
            ->where(function (Builder $query) use ($schedule) {
                $query->when($schedule->kelas_id, fn (Builder $scope, string $id) => $scope->orWhere('kelas_id', $id))
                    ->when($schedule->class_id, fn (Builder $scope, string $id) => $scope->orWhere('class_id', $id));
            })
            ->count();
        abort_unless($allowedStudentCount === $studentIds->count(), 403, 'Daftar siswa berada di luar kelas assignment guru.');

        $session = LessonAttendanceSession::updateOrCreate(
            [
                'schedule_id' => $schedule->id,
                'attendance_date' => $request->date,
            ],
            [
                'meeting_number' => $request->meeting_number,
                'topic' => $request->topic,
                'learning_material' => $request->topic,
                'meeting_notes' => $request->input('meeting_notes', $request->input('notes')),
                'teaching_session_status' => 'completed',
                'session_closed_at' => now(),
                'status' => 'final',
                'finalized_at' => now(),
                'finalized_by' => $request->user()?->id,
                'attendance_method' => $request->input('method', 'rollcall'),
                'updated_by' => $request->user()?->id,
            ]
        );

        $employee = Employee::query()->where('user_id', $request->user()?->id)->first();
        if ($employee) {
            $unitId = $employee->unit_id ?: $schedule->kelas?->unit_pendidikan_id;
            $teachingAtt = \App\Models\TeachingAttendance::query()->firstOrCreate([
                'schedule_id' => $schedule->id,
                'attendance_date' => $request->date,
            ], [
                'employee_id' => $employee->id,
                'education_unit_id' => $unitId,
                'academic_year_id' => $schedule->academic_year_id,
                'semester_id' => $schedule->semester_id,
                'check_in_at' => $session->session_started_at ?: now(),
                'status' => 'hadir',
                'attendance_method' => 'portal_checkin',
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ]);

            if (! $teachingAtt->check_out_at) {
                $teachingAtt->update(['check_out_at' => now(), 'status' => 'hadir']);
            }

            if (! $session->teaching_attendance_id && $teachingAtt) {
                $session->update(['teaching_attendance_id' => $teachingAtt->id]);
            }
        }

        foreach ($request->students as $st) {
            $statusHadir = strtolower($st['status']) === 'alpha' ? 'alpa' : strtolower($st['status']);
            LmsPresensi::updateOrCreate(
                [
                    'session_id' => $session->id,
                    'siswa_id' => $st['student_id'],
                ],
                [
                    'jadwal_pelajaran_id' => $schedule->id,
                    'tanggal' => $request->date,
                    'status_hadir' => $statusHadir,
                    'keterangan' => $st['notes'] ?? null,
                    'pertemuan_ke' => $request->meeting_number,
                    'waktu_presensi' => now(),
                    'verification_status' => 'verified',
                    'updated_by' => $request->user()?->id,
                ]
            );

            // Realtime Broadcast to student channel
            try {
                $subjName = $schedule->subject?->name ?? 'Pelajaran';
                $statusLabel = match ($statusHadir) {
                    'hadir' => 'Hadir',
                    'terlambat' => 'Terlambat',
                    'izin' => 'Izin',
                    'sakit' => 'Sakit',
                    'alpa' => 'Alpa',
                    default => ucfirst($statusHadir),
                };
                app(RealtimeBroadcastService::class)->broadcastStudentActivity(
                    $st['student_id'],
                    [
                        'id' => 'lesson-presensi-' . (string) Str::uuid(),
                        'type' => 'mapel',
                        'title' => 'Absensi ' . $subjName . ': ' . $statusLabel,
                        'subtitle' => 'Status: ' . $statusLabel . ' • Guru: ' . ($request->user()?->name ?? 'Guru Pengajar'),
                        'date_label' => 'Hari ini',
                        'time_label' => now()->format('H:i'),
                        'badge_label' => $statusLabel,
                        'badge_type' => $statusHadir === 'hadir' ? 'green' : ($statusHadir === 'terlambat' ? 'amber' : 'red'),
                        'icon' => 'account-check',
                        'icon_bg' => '#ECFDF5',
                        'icon_color' => '#10B981',
                        'screen' => 'Absensi',
                        'verifier_role' => 'Guru Pengampu ' . $subjName,
                        'verifier_name' => $request->user()?->name ?? 'Guru Pengajar',
                    ]
                );
            } catch (\Throwable) {}
        }

        return response()->json([
            'success' => true,
            'message' => 'Presensi pembelajaran berhasil disimpan dan difinalisasi.',
            'session' => $session->load('attendances.student'),
        ]);
    }

    public function pendingJournals(Request $request): JsonResponse
    {
        $this->getTeacherContext($request);
        $schedules = $this->accessScope->accessibleSchedules($request->user());
        $scheduleIds = $schedules->pluck('id');

        // Cari sesi yang tanggalnya <= hari ini, dan belum memiliki catatan rangkuman meeting_notes
        $pendingSessions = LessonAttendanceSession::query()
            ->with(['schedule.subject', 'schedule.kelas'])
            ->whereIn('schedule_id', $scheduleIds)
            ->where(function ($q) {
                $q->whereNull('meeting_notes')
                    ->orWhere('meeting_notes', '');
            })
            ->whereDate('attendance_date', '<=', today()->toDateString())
            ->orderBy('attendance_date', 'desc')
            ->limit(15)
            ->get();

        return response()->json([
            'success' => true,
            'total_pending' => $pendingSessions->count(),
            'data' => $pendingSessions,
        ]);
    }

    public function saveSessionJournal(Request $request, string $sessionId): JsonResponse
    {
        $request->validate([
            'meeting_notes' => 'required|string|min:3',
            'topic' => 'nullable|string|max:255',
            'learning_material' => 'nullable|string',
            'islamic_points' => 'nullable|string|max:2000',
        ]);

        $schedules = $this->accessScope->accessibleSchedules($request->user());
        $scheduleIds = $schedules->pluck('id');

        $session = LessonAttendanceSession::query()
            ->whereIn('schedule_id', $scheduleIds)
            ->findOrFail($sessionId);

        $existingMeta = is_array($session->metadata) ? $session->metadata : [];
        unset($existingMeta['requires_journal']);
        $existingMeta['journal_completed_at'] = now()->toIso8601String();
        if ($request->has('islamic_points')) {
            $islamicPoints = trim((string) ($request->input('islamic_points') ?? ''));
            if ($islamicPoints !== '') {
                $existingMeta['islamic_points'] = $islamicPoints;
            } else {
                unset($existingMeta['islamic_points']);
            }
        }

        $session->update([
            'meeting_notes' => $request->meeting_notes,
            'topic' => $request->topic ?: ($session->topic ?: 'Pembelajaran Tematik & KBM'),
            'learning_material' => $request->learning_material ?: ($request->topic ?: $session->learning_material),
            'metadata' => $existingMeta,
            'updated_by' => $request->user()?->id,
        ]);

        $session->load(['schedule.subject', 'schedule.kelas']);

        // Kirim notifikasi ke orang tua & siswa di rombel terkait agar catatan akhir pertemuan terbaca
        try {
            $schedule = $session->schedule;
            $targetClassId = $schedule?->kelas_id ?? $schedule?->class_id;
            if ($targetClassId) {
                $subjectName = $schedule?->subject?->name ?? 'Pembelajaran';
                $kelasName = $schedule?->kelas?->nama_kelas ?? $schedule?->kelas?->name ?? '';
                $meetingNum = $session->meeting_number ?? 1;
                $teacherName = $request->user()?->name ?? 'Guru';

                $students = Student::query()
                    ->with(['parents:id,user_id', 'parent:id,user_id'])
                    ->where(function ($q) use ($targetClassId) {
                        $q->where('kelas_id', $targetClassId)
                            ->orWhere('class_id', $targetClassId);
                    })
                    ->get(['id', 'user_id', 'parent_id']);

                $recipientUserIds = collect();
                foreach ($students as $student) {
                    if (! empty($student->user_id)) {
                        $recipientUserIds->push((string) $student->user_id);
                    }
                    if (! empty($student->parent?->user_id)) {
                        $recipientUserIds->push((string) $student->parent->user_id);
                    }
                    foreach ($student->parents as $p) {
                        if (! empty($p->user_id)) {
                            $recipientUserIds->push((string) $p->user_id);
                        }
                    }
                }

                $notifTitle = "Catatan KBM {$subjectName} (Pertemuan ke-{$meetingNum})";
                $notifBody = "{$teacherName}" . ($kelasName ? " • {$kelasName}" : '') . ': ' . Str::limit(trim((string) $request->meeting_notes), 120);

                foreach ($recipientUserIds->unique()->filter() as $recipientId) {
                    Notification::deliver(
                        userId: $recipientId,
                        title: $notifTitle,
                        body: $notifBody,
                        channel: 'academic',
                        metadata: [
                            'session_id' => $session->id,
                            'schedule_id' => $session->schedule_id,
                            'attendance_date' => $session->attendance_date,
                            'meeting_number' => $meetingNum,
                            'subject_name' => $subjectName,
                        ],
                    );
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Failed sending session journal notification: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Rangkuman pelajaran berhasil disimpan.',
            'data' => $session,
        ]);
    }

    public function materials(Request $request): JsonResponse
    {
        $ownerIds = $this->teacherMaterialOwnerIds($request);
        $classId = $request->query('class_id') ?? $request->query('kelas_id');
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $subjectId = $request->query('subject_id');

        $query = LmsMateri::query()
            ->with(['subject', 'modulAjar.kelas'])
            ->whereIn('guru_id', $ownerIds);

        // Enforce strict education unit isolation so cross-unit seeded/shared teacher records never leak
        $user = $request->user();
        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            $query->where(function (Builder $unitQuery) use ($allowedUnitIds) {
                $unitQuery->whereHas('modulAjar', fn (Builder $m) => $m->whereIn('unit_pendidikan_id', $allowedUnitIds))
                    ->orWhere(function (Builder $standalone) use ($allowedUnitIds) {
                        $standalone->whereNull('modul_ajar_id')
                            ->whereHas('subject', fn (Builder $s) => $s->whereIn('unit_pendidikan_id', $allowedUnitIds));
                    });
            });
        }

        if ($classId && $classId !== 'all') {
            $modulIds = LmsModulAjar::query()
                ->where(function ($q) use ($classId) {
                    $q->where('kelas_id', $classId)
                      ->orWhere('rombel_id', $classId);
                })
                ->pluck('id');

            $query->whereIn('modul_ajar_id', $modulIds);
        }

        if ($status === 'published') {
            $query->where('is_published', true);
        } elseif ($status === 'draft') {
            $query->where('is_published', false);
        }

        if ($search !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
            $query->where(function (Builder $query) use ($like) {
                $query->where('judul', 'ilike', $like)
                    ->orWhere('catatan', 'ilike', $like)
                    ->orWhere('konten', 'ilike', $like)
                    ->orWhereHas('subject', fn (Builder $subject) => $subject
                        ->where('nama_mapel', 'ilike', $like)
                        ->orWhere('name', 'ilike', $like));
            });
        }

        // Filter by mata pelajaran (subject_id)
        if ($subjectId && $subjectId !== 'all') {
            $query->where(function (Builder $q) use ($subjectId) {
                $q->where('mata_pelajaran_id', $subjectId)
                  ->orWhereHas('subject', fn (Builder $s) => $s->whereKey($subjectId));
            });
        }

        $materials = $query->orderBy('created_at', 'desc')
            ->paginate(min(max((int) $request->query('per_page', 24), 1), 100));

        return response()->json([
            'success' => true,
            'data' => $materials,
        ]);
    }

    private function calculatePekanFromDate(?string $dateStr): array
    {
        $d = $dateStr ? \Carbon\Carbon::parse($dateStr) : now();
        $startGanjil = \Carbon\Carbon::parse('2026-07-13 00:00:00');
        $startGenap  = \Carbon\Carbon::parse('2027-01-04 00:00:00');

        if ($d->lessThan($startGenap)) {
            $diffDays = max(0, (int) $startGanjil->diffInDays($d, false));
            $pekan = max(1, min(16, (int) floor($diffDays / 7) + 1));
            $semester = 1;
        } else {
            $diffDays = max(0, (int) $startGenap->diffInDays($d, false));
            $pekan = min(32, 16 + max(1, (int) floor($diffDays / 7) + 1));
            $semester = 2;
        }

        return [
            'pekan' => $pekan,
            'semester' => $semester,
            'tanggal' => $d->format('Y-m-d H:i:s'),
        ];
    }

    public function saveMaterial(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'subject_id' => 'required|uuid',
            'class_id' => 'required|uuid',
            'ringkasan' => 'nullable|string',
            'isi' => 'nullable|string',
            'file' => 'nullable|string|max:1000',
            'video' => 'nullable|string|max:1000',
            'link' => 'nullable|string|max:1000',
            'tipe' => 'nullable|string|max:50',
            'status' => 'required|string|in:draft,published',
            'tanggal' => 'nullable|date',
            'tanggal_publish' => 'nullable|date',
            'urutan' => 'nullable|integer|min:1|max:50',
            'pekan' => 'nullable|integer|min:1|max:50',
        ]);

        [$schedule, $teacher, $employee] = $this->assignedTeachingContext(
            $request,
            $request->class_id,
            $request->subject_id
        );
        $guruId = $teacher?->employee_id ?? $employee?->id ?? $request->user()?->id;

        $subjectId = $schedule->subject_id;
        $classId = $schedule->kelas_id;
        $semesterId = $schedule->semester_id;
        $academicYearId = $schedule->academic_year_id;
        $module = $this->ensureLmsModulAjar($guruId, $subjectId, $classId, $semesterId, $academicYearId, $request->user()?->id);

        $isPublished = $request->status === 'published';
        $tipe = $request->tipe ?: ($request->video ? 'video' : ($request->file ? 'dokumen' : ($request->link ? 'link' : 'teks')));
        $fileUrl = $request->file ?: ($request->link && filter_var($request->link, FILTER_VALIDATE_URL) ? $request->link : null);
        $linkUrl = $request->link ?: ($request->file ?: null);

        $dateInfo = $this->calculatePekanFromDate($request->tanggal_publish ?: $request->tanggal);
        $urutan = $request->urutan ?: ($request->pekan ?: $dateInfo['pekan']);
        $tanggalPublish = $request->tanggal_publish ?: ($request->tanggal ?: ($isPublished ? now() : null));

        $material = LmsMateri::create([
            'teacher_id' => $guruId,
            'subject_id' => $subjectId,
            'mata_pelajaran_id' => $subjectId,
            'modul_ajar_id' => $module->id,
            'guru_id' => $guruId,
            'judul' => $request->judul,
            'tipe' => $tipe,
            'tipe_materi' => $tipe,
            'ringkasan' => $request->ringkasan,
            'isi' => $request->isi,
            'file' => $fileUrl,
            'video' => $request->video,
            'link' => $linkUrl,
            'urutan' => $urutan,
            'status' => $request->status,
            'is_published' => $isPublished,
            'tanggal_publish' => $tanggalPublish,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Materi berhasil disimpan.',
            'data' => $material->load(['subject', 'modulAjar.kelas']),
            'pekan' => $urutan,
        ]);
    }

    public function updateMaterial(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'ringkasan' => 'nullable|string',
            'isi' => 'nullable|string',
            'file' => 'nullable|string|max:1000',
            'video' => 'nullable|string|max:1000',
            'link' => 'nullable|string|max:1000',
            'tipe' => 'nullable|string|max:50',
            'status' => 'required|string|in:draft,published',
            'tanggal' => 'nullable|date',
            'tanggal_publish' => 'nullable|date',
            'urutan' => 'nullable|integer|min:1|max:50',
            'pekan' => 'nullable|integer|min:1|max:50',
        ]);

        $material = $this->teacherMaterial($request, $id);
        $material->fill($validated);

        if ($request->has('link') || $request->has('file')) {
            $incomingLink = $request->link ?: $request->file;
            $material->link = $incomingLink;
            if ($request->has('file')) {
                $material->file = $request->file;
            } elseif (! $material->file && $incomingLink) {
                $material->file = $incomingLink;
            }
        }

        if ($request->has('video')) {
            $material->video = $request->video;
        }

        if ($request->has('tanggal') || $request->has('tanggal_publish')) {
            $tgl = $request->tanggal_publish ?: $request->tanggal;
            $material->tanggal_publish = $tgl;
            if (! $request->has('urutan') && ! $request->has('pekan')) {
                $calc = $this->calculatePekanFromDate($tgl);
                $material->urutan = $calc['pekan'];
            }
        }

        if ($request->has('urutan') || $request->has('pekan')) {
            $material->urutan = (int) ($request->urutan ?: $request->pekan);
        }

        $isPublished = $validated['status'] === 'published';
        $material->is_published = $isPublished;
        if (! $material->tanggal_publish && $isPublished) {
            $material->tanggal_publish = now();
        }

        if (! $material->tipe || $request->has('tipe')) {
            $material->tipe = $request->tipe ?: ($material->video ? 'video' : ($material->file ? 'dokumen' : ($material->link ? 'link' : 'teks')));
            $material->tipe_materi = $material->tipe;
        }

        $material->save();

        return response()->json([
            'success' => true,
            'message' => 'Materi berhasil diperbarui.',
            'data' => $material->fresh(['subject', 'guru']),
            'pekan' => $material->urutan,
        ]);
    }

    public function deleteMaterial(Request $request, string $id): JsonResponse
    {
        $material = $this->teacherMaterial($request, $id);
        $material->delete();

        return response()->json([
            'success' => true,
            'message' => 'Materi berhasil dihapus.',
        ]);
    }

    private function teacherMaterial(Request $request, string $id): LmsMateri
    {
        $material = LmsMateri::query()->with('guru')->find($id);
        if (! $material) {
            abort(404, 'Materi pembelajaran tidak ditemukan.');
        }

        if ($this->isSuperAdmin($request) || $request->user()?->hasAnyRole(['Super Admin', 'Admin', 'super_admin', 'admin', 'Yayasan'])) {
            return $material;
        }

        $ownerIds = $this->teacherMaterialOwnerIds($request);
        $isOwner = in_array($material->guru_id, $ownerIds, true)
            || in_array($material->teacher_id, $ownerIds, true);

        if (! $isOwner) {
            $namaGuru = $material->guru?->nama_lengkap ?? 'guru pengampu lain';
            abort(403, "Anda tidak memiliki hak akses untuk mengubah materi ini karena materi ini diampu oleh {$namaGuru}. Silakan pilih materi dari kelas yang Anda ampu.");
        }

        return $material;
    }

    private function teacherMaterialOwnerIds(Request $request): array
    {
        $teacher = $this->getTeacherContext($request);
        $employee = Employee::query()->where('user_id', $request->user()?->id)->first();

        return array_values(array_unique(array_filter([
            $teacher?->id,
            $teacher?->employee_id,
            $employee?->id,
            $request->user()?->id,
        ])));
    }

    /** @return array{ClassSchedule, ?Teacher, ?Employee} */
    private function assignedTeachingContext(Request $request, string $classId, string $subjectId): array
    {
        $schedule = $this->accessScope->accessibleSchedules($request->user())
            ->where('subject_id', $subjectId)
            ->where(function (Builder $query) use ($classId) {
                $query->where('kelas_id', $classId)->orWhere('class_id', $classId);
            })
            ->first();

        $teacher = $this->getTeacherContext($request);
        $employee = Employee::query()->where('user_id', $request->user()?->id)->first();
        if (! $teacher && ! $employee && ($request->user()?->hasRole('Guru') || $this->isSuperAdmin($request))) {
            $unit = $this->ensureEducationUnit();
            $employee = Employee::query()->create([
                'user_id' => $request->user()->id,
                'niy' => 'NIY-'.substr((string) Str::uuid(), 0, 8),
                'unit_id' => $unit->id,
                'nama_lengkap' => $request->user()->name,
                'email' => $request->user()->email,
                'status_pegawai' => 'Tetap',
                'status' => 'Aktif',
                'status_aktivitas' => 'Aktif',
            ]);
            $teacher = Teacher::query()->create([
                'user_id' => $request->user()->id,
                'employee_id' => $employee->id,
                'employee_number' => 'EMP-'.substr((string) $employee->id, 0, 8),
                'full_name' => $request->user()->name,
                'email' => $request->user()->email,
                'education_unit_id' => $unit->id,
            ]);
        }
        abort_unless($teacher || $employee || $this->isSuperAdmin($request), 403, 'Akun belum terhubung dengan data guru.');

        abort_unless($schedule, 403, 'Anda tidak memiliki wewenang atau jadwal mengajar untuk kelas dan mata pelajaran ini.');
        abort_unless($schedule->kelas_id, 403, 'Portal guru membutuhkan rombel primer yang terhubung.');

        return [$schedule, $teacher, $employee];
    }

    private function isSuperAdmin(Request $request): bool
    {
        $normalize = static fn (string $role): string => strtolower((string) preg_replace('/[\s_-]+/', '', $role));

        return $request->user()?->getRoleNames()->map($normalize)->contains('superadmin') ?? false;
    }

    public function assignments(Request $request): JsonResponse
    {
        $ownerIds = $this->teacherMaterialOwnerIds($request);

        $query = LmsPenugasan::query()
            ->with(['subject', 'kelas', 'pengumpulanTugas', 'materi', 'modulAjar'])
            ->whereIn('guru_id', $ownerIds);

        if ($request->filled('class_id') && $request->class_id !== 'all') {
            $query->where('kelas_id', $request->query('class_id'));
        } elseif ($request->filled('kelas_id') && $request->kelas_id !== 'all') {
            $query->where('kelas_id', $request->query('kelas_id'));
        }

        if ($request->filled('subject_id') && $request->subject_id !== 'all') {
            $query->where('mata_pelajaran_id', $request->query('subject_id'));
        }

        if ($request->filled('materi_id') && $request->materi_id !== 'all') {
            $targetMateriId = $request->query('materi_id');
            $query->where(function ($q) use ($targetMateriId) {
                $q->where('materi_id', $targetMateriId)
                  ->orWhereJsonContains('materi_ids', $targetMateriId);
            });
        }

        if ($request->filled('search')) {
            $search = trim($request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('judul_tugas', 'like', "%{$search}%")
                  ->orWhere('instruksi', 'like', "%{$search}%");
            });
        }

        $assignments = $query
            ->orderBy('created_at', 'desc')
            ->paginate($request->query('per_page', 100));

        return response()->json([
            'success' => true,
            'data' => $assignments,
        ]);
    }

    public function saveAssignment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'subject_id' => 'required|uuid',
            'class_id' => 'required|uuid',
            'instruksi' => 'required|string',
            'deadline' => 'required|date',
            'bobot' => 'nullable|numeric',
            'materi_id' => 'nullable|uuid',
            'materi_ids' => 'nullable',
            'materi_ids_json' => 'nullable|string',
            'deskripsi' => 'nullable|string',
            'soal_json' => 'nullable|string',
            'tipe_tugas' => 'nullable|string',
            'jenis_soal' => 'nullable|string',
            'jenis_tugas' => 'nullable|string',
        ]);

        [$schedule, $teacher, $employee] = $this->assignedTeachingContext(
            $request,
            $request->class_id,
            $request->subject_id
        );
        $guruId = $teacher?->employee_id ?? $employee?->id ?? $request->user()?->id;

        $academicYear = AcademicYear::query()->findOrFail($schedule->academic_year_id);
        $semester = Semester::query()->findOrFail($schedule->semester_id);
        $subject = Subject::query()->findOrFail($schedule->subject_id);
        $kelas = Kelas::query()->findOrFail($schedule->kelas_id);

        $subjectId = $subject->id;
        $classId = $kelas->id;
        $semesterId = $semester->id;
        $academicYearId = $academicYear->id;

        $materiIds = [];
        if ($request->filled('materi_ids_json')) {
            $decoded = json_decode($request->materi_ids_json, true);
            if (is_array($decoded)) {
                $materiIds = array_values(array_filter($decoded));
            }
        } elseif ($request->has('materi_ids')) {
            $raw = $request->input('materi_ids');
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                $materiIds = is_array($decoded) ? $decoded : [$raw];
            } elseif (is_array($raw)) {
                $materiIds = array_values(array_filter($raw));
            }
        }
        if ($request->filled('materi_id') && ! in_array($request->materi_id, $materiIds)) {
            array_unshift($materiIds, $request->materi_id);
        }

        $primaryMateriId = ! empty($materiIds) ? $materiIds[0] : ($request->materi_id ?: null);
        $materi = null;
        if ($primaryMateriId) {
            $materi = LmsMateri::query()->find($primaryMateriId);
        }

        $moduleId = $materi?->modul_ajar_id;
        if (! $moduleId) {
            $module = $this->ensureLmsModulAjar($guruId, $subjectId, $classId, $semesterId, $academicYearId, $request->user()?->id);
            $moduleId = $module->id;
        }

        $fileLampiran = null;
        if ($request->hasFile('file_lampiran')) {
            $fileLampiran = $request->file('file_lampiran')->store('assignments', 'public');
        } elseif ($request->filled('file_lampiran') && is_string($request->file_lampiran)) {
            $fileLampiran = $request->file_lampiran;
        }

        $isDraft = $request->input('status') === 'draft' || $request->input('is_published') === false || $request->input('is_published') === '0' || $request->input('is_published') === 'false';

        $assignment = LmsPenugasan::create([
            'teacher_id' => $guruId,
            'subject_id' => $subjectId,
            'class_id' => $classId,
            'judul' => $request->judul,
            'judul_tugas' => $request->judul,
            'instruksi' => $request->instruksi,
            'deskripsi' => $request->soal_json ?: $request->deskripsi,
            'deadline' => $request->deadline,
            'bobot' => $request->bobot ?? 100,
            'bobot_persen' => $request->bobot ?? 100,
            'tipe_tugas' => $request->tipe_tugas ?: 'both',
            'jenis_tugas' => $request->jenis_tugas ?: ($request->jenis_soal ?: 'tugas'),
            'file_lampiran' => $fileLampiran,
            'izin_kumpul_terlambat' => filter_var($request->input('izin_kumpul_terlambat', true), FILTER_VALIDATE_BOOLEAN),
            'status' => $isDraft ? 'draft' : 'published',
            'mata_pelajaran_id' => $subjectId,
            'kelas_id' => $classId,
            'guru_id' => $guruId,
            'semester_id' => $semesterId,
            'tahun_ajaran_id' => $academicYearId,
            'modul_ajar_id' => $moduleId,
            'materi_id' => $primaryMateriId,
            'materi_ids' => ! empty($materiIds) ? $materiIds : null,
            'is_published' => ! $isDraft,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Penugasan berhasil dibuat.',
            'data' => $assignment->load(['subject', 'kelas', 'materi']),
        ]);
    }

    public function updateAssignment(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'judul' => 'required|string|max:255',
            'instruksi' => 'required|string',
            'deadline' => 'required|date',
            'bobot' => 'nullable|numeric',
            'materi_id' => 'nullable|uuid',
            'materi_ids' => 'nullable',
            'materi_ids_json' => 'nullable|string',
            'deskripsi' => 'nullable|string',
            'soal_json' => 'nullable|string',
            'tipe_tugas' => 'nullable|string',
            'jenis_soal' => 'nullable|string',
            'jenis_tugas' => 'nullable|string',
        ]);

        $assignment = LmsPenugasan::query()->find($id);
        abort_unless($assignment, 404, 'Penugasan tidak ditemukan.');

        $ownerIds = $this->teacherMaterialOwnerIds($request);
        $isAuthorized = $this->isSuperAdmin($request)
            || in_array($assignment->guru_id, $ownerIds)
            || in_array($assignment->teacher_id, $ownerIds);
        abort_unless($isAuthorized, 403, 'Anda tidak memiliki wewenang untuk mengubah penugasan ini.');

        $assignment->judul = $validated['judul'];
        $assignment->judul_tugas = $validated['judul'];
        $assignment->instruksi = $validated['instruksi'];
        $assignment->deadline = $validated['deadline'];
        if (isset($validated['bobot'])) {
            $assignment->bobot = $validated['bobot'];
            $assignment->bobot_persen = $validated['bobot'];
        }
        if ($request->filled('jenis_tugas')) {
            $assignment->jenis_tugas = $request->jenis_tugas;
        }
        if ($request->filled('tipe_tugas')) {
            $assignment->tipe_tugas = $request->tipe_tugas;
        }
        if ($request->has('izin_kumpul_terlambat')) {
            $assignment->izin_kumpul_terlambat = filter_var($request->izin_kumpul_terlambat, FILTER_VALIDATE_BOOLEAN);
        }
        if ($request->filled('status')) {
            $isDraft = $request->status === 'draft';
            $assignment->status = $isDraft ? 'draft' : 'published';
            $assignment->is_published = ! $isDraft;
        }
        if ($request->hasFile('file_lampiran')) {
            $assignment->file_lampiran = $request->file('file_lampiran')->store('assignments', 'public');
        } elseif ($request->filled('file_lampiran') && is_string($request->file_lampiran)) {
            $assignment->file_lampiran = $request->file_lampiran;
        }
        if ($request->has('soal_json') || $request->has('deskripsi')) {
            $assignment->deskripsi = $request->soal_json ?: $request->deskripsi;
        }

        if ($request->has('materi_ids') || $request->has('materi_ids_json') || $request->has('materi_id')) {
            $materiIds = [];
            if ($request->filled('materi_ids_json')) {
                $decoded = json_decode($request->materi_ids_json, true);
                if (is_array($decoded)) {
                    $materiIds = array_values(array_filter($decoded));
                }
            } elseif ($request->has('materi_ids')) {
                $raw = $request->input('materi_ids');
                if (is_string($raw)) {
                    $decoded = json_decode($raw, true);
                    $materiIds = is_array($decoded) ? $decoded : [$raw];
                } elseif (is_array($raw)) {
                    $materiIds = array_values(array_filter($raw));
                }
            }
            if ($request->filled('materi_id') && ! in_array($request->materi_id, $materiIds)) {
                array_unshift($materiIds, $request->materi_id);
            }

            $primaryMateriId = ! empty($materiIds) ? $materiIds[0] : null;
            $assignment->materi_id = $primaryMateriId;
            $assignment->materi_ids = ! empty($materiIds) ? $materiIds : null;

            if ($primaryMateriId) {
                $materi = LmsMateri::find($primaryMateriId);
                if ($materi?->modul_ajar_id) {
                    $assignment->modul_ajar_id = $materi->modul_ajar_id;
                }
            }
        }
        $assignment->save();

        return response()->json([
            'success' => true,
            'message' => 'Penugasan berhasil diperbarui.',
            'data' => $assignment->fresh(['subject', 'kelas', 'materi']),
        ]);
    }

    public function deleteAssignment(Request $request, string $id): JsonResponse
    {
        $assignment = LmsPenugasan::query()->find($id);
        abort_unless($assignment, 404, 'Penugasan tidak ditemukan.');

        $ownerIds = $this->teacherMaterialOwnerIds($request);
        $isAuthorized = $this->isSuperAdmin($request)
            || in_array($assignment->guru_id, $ownerIds)
            || in_array($assignment->teacher_id, $ownerIds);
        abort_unless($isAuthorized, 403, 'Anda tidak memiliki wewenang untuk menghapus penugasan ini.');

        $assignment->delete();

        return response()->json([
            'success' => true,
            'message' => 'Penugasan berhasil dihapus.',
        ]);
    }

    public function submissions(Request $request): JsonResponse
    {
        $assignmentId = $request->query('assignment_id');
        $classId = $request->query('class_id') ?: $request->query('kelas_id');
        $subjectId = $request->query('subject_id') ?: $request->query('mata_pelajaran_id');
        $ownerIds = $this->teacherMaterialOwnerIds($request);

        $query = LmsPengumpulanTugas::query()
            ->with(['student.kelas', 'penugasan.subject', 'penugasan.kelas'])
            ->whereHas('penugasan', fn (Builder $q) => $q->whereIn('guru_id', $ownerIds));

        if ($assignmentId) {
            $query->where('penugasan_id', $assignmentId);
        }

        if ($classId && $classId !== 'all') {
            $query->whereHas('penugasan', fn (Builder $q) => $q->where('kelas_id', $classId));
        }

        if ($subjectId && $subjectId !== 'all') {
            $query->whereHas('penugasan', fn (Builder $q) => $q->where('mata_pelajaran_id', $subjectId));
        }

        $submissions = $query
            ->orderBy('created_at', 'desc')
            ->paginate($request->query('per_page', 100));

        return response()->json([
            'success' => true,
            'data' => $submissions,
        ]);
    }

    public function gradeSubmission(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'nilai' => 'nullable|numeric|min:0|max:100',
            'catatan_guru' => 'nullable|string',
            'essay_scores' => 'nullable|array',
        ]);

        $submission = LmsPengumpulanTugas::query()->find($id);
        abort_unless($submission, 404, 'Pengumpulan tugas tidak ditemukan.');

        $ownerIds = $this->teacherMaterialOwnerIds($request);
        $assignment = $submission->penugasan;
        $isAuthorized = $this->isSuperAdmin($request)
            || ($assignment && (in_array($assignment->guru_id, $ownerIds) || in_array($assignment->teacher_id, $ownerIds)));
        abort_unless($isAuthorized, 403, 'Anda tidak memiliki wewenang untuk menilai tugas ini.');

        $meta = is_array($submission->metadata) ? $submission->metadata : [];
        $essayScores = $request->input('essay_scores');
        $finalNilai = $request->filled('nilai') ? (float) $request->input('nilai') : null;

        if (is_array($essayScores) && ! empty($meta['detail_jawaban']) && is_array($meta['detail_jawaban'])) {
            $totalEarned = 0.0;
            $totalMax = 0.0;
            foreach ($meta['detail_jawaban'] as &$item) {
                $idxKey = (string) ($item['index'] ?? '');
                $maxPts = (float) ($item['max_points'] ?? 0);
                $totalMax += $maxPts;
                if (($item['grading_mode'] ?? '') === 'manual' && array_key_exists($idxKey, $essayScores)) {
                    $given = max(0.0, min($maxPts > 0 ? $maxPts : 100.0, (float) $essayScores[$idxKey]));
                    $item['earned_points'] = $given;
                    $item['is_correct'] = $maxPts > 0 ? ($given >= $maxPts) : ($given > 0);
                }
                $totalEarned += (float) ($item['earned_points'] ?? 0);
            }
            unset($item);
            $meta['needs_manual_grading'] = false;
            $meta['manual_graded_at'] = now()->toIso8601String();
            if ($finalNilai === null && $totalMax > 0) {
                $finalNilai = min(100, max(0, round(($totalEarned / $totalMax) * 100, 1)));
            }
        }

        abort_if($finalNilai === null, 422, 'Nilai akhir atau skor butir esai wajib diisi.');

        $submission->update([
            'nilai_guru' => $finalNilai,
            'catatan_guru' => $request->catatan_guru,
            'metadata' => ! empty($meta) ? $meta : $submission->metadata,
            'status' => 'dinilai',
            'waktu_dinilai' => now(),
            'dinilai_oleh' => Employee::query()->where('user_id', $request->user()->id)->value('id'),
        ]);

        if ($submission->siswa_id) {
            $subjectName = $assignment?->subject?->name ?? $assignment?->subject?->nama_mapel ?? 'Mata Pelajaran';
            $taskTitle = $assignment?->judul ?? $assignment?->judul_tugas ?? 'Tugas';
            app(\App\Services\ParentStudentNotificationService::class)->notifyForStudent(
                studentId: (string) $submission->siswa_id,
                title: "Nilai Tugas Keluar: {$taskTitle}",
                body: "Mapel {$subjectName} — Nilai: {$finalNilai}/100." . ($request->catatan_guru ? " Catatan: {$request->catatan_guru}" : ''),
                channel: 'assignment_graded',
                metadata: [
                    'type' => 'assignment_graded',
                    'assignment_id' => $assignment ? (string) $assignment->id : null,
                    'submission_id' => (string) $submission->id,
                    'score' => $finalNilai,
                    'subject_name' => $subjectName,
                ]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Nilai pengumpulan tugas berhasil disimpan.',
            'data' => $submission->fresh(),
        ]);
    }

    public function grades(Request $request): JsonResponse
    {
        $classId = $request->query('class_id');
        $subjectId = $request->query('subject_id');
        $user = $request->user();
        $isGlobal = $this->accessScope->hasGlobalScope($user);

        $query = StudentGrade::query()
            ->with([
                'student:id,full_name,nis,nisn,kelas_id,class_id',
                'subject:id,name,code,kkm',
                'kelas:id,nama_kelas,kode_kelas',
            ]);

        if (! $isGlobal) {
            $query->whereIn('student_id', $this->accessScope->accessibleStudents($user)->select('id'));
            $schedulePairs = $this->accessScope->accessibleSchedules($user)
                ->get(['kelas_id', 'class_id', 'subject_id']);

            $query->where(function (Builder $scope) use ($schedulePairs) {
                foreach ($schedulePairs as $schedule) {
                    $scope->orWhere(function (Builder $assignment) use ($schedule) {
                        $assignment->where('subject_id', $schedule->subject_id);
                        if ($schedule->kelas_id) {
                            $assignment->where('kelas_id', $schedule->kelas_id);
                        } elseif ($schedule->class_id) {
                            $assignment->where('class_id', $schedule->class_id);
                        } else {
                            $assignment->whereRaw('1 = 0');
                        }
                    });
                }
                if ($schedulePairs->isEmpty()) {
                    $scope->whereRaw('1 = 0');
                }
            });
        }

        if ($classId) {
            $query->where(fn (Builder $scope) => $scope->where('class_id', $classId)->orWhere('kelas_id', $classId));
        }

        if ($subjectId) {
            $query->where('subject_id', $subjectId);
        }

        // Limit when no filter is provided to prevent OOM
        if (! $classId && ! $subjectId) {
            $grades = $query->latest('id')->take(200)->get();
        } else {
            $grades = $query->get();
        }

        $grades->each(fn (StudentGrade $grade) => $grade->setAttribute('is_passed', $grade->resolveIsPassed()));

        return response()->json([
            'success' => true,
            'data' => $grades,
        ]);
    }

    public function saveGrades(Request $request): JsonResponse
    {
        $request->validate([
            'class_id' => 'required|uuid',
            'subject_id' => 'required|uuid',
            'grades' => 'required|array',
            'grades.*.student_id' => 'required|uuid',
            'grades.*.nilai_tugas' => 'nullable|numeric|min:0|max:100',
            'grades.*.nilai_kuis' => 'nullable|numeric|min:0|max:100',
            'grades.*.score_quiz' => 'nullable|numeric|min:0|max:100',
            'grades.*.nilai_uts' => 'nullable|numeric|min:0|max:100',
            'grades.*.nilai_uas' => 'nullable|numeric|min:0|max:100',
            'grades.*.nilai_akhir' => 'nullable|numeric|min:0|max:100',
            'grades.*.catatan' => 'nullable|string|max:1000',
            'grades.*.notes' => 'nullable|string|max:1000',
            'grades.*.metadata' => 'nullable|array',
            'grades.*.metadata.task_details' => 'nullable|array',
            'grades.*.metadata.task_details.*.label' => 'required_with:grades.*.metadata.task_details|string|max:120',
            'grades.*.metadata.task_details.*.score' => 'required_with:grades.*.metadata.task_details|numeric|min:0|max:100',
            'grades.*.metadata.quiz_details' => 'nullable|array',
            'grades.*.metadata.quiz_details.*.label' => 'required_with:grades.*.metadata.quiz_details|string|max:120',
            'grades.*.metadata.quiz_details.*.score' => 'required_with:grades.*.metadata.quiz_details|numeric|min:0|max:100',
        ]);

        [$schedule] = $this->assignedTeachingContext($request, $request->class_id, $request->subject_id);
        $studentIds = collect($request->grades)->pluck('student_id')->unique();
        $allowedStudentCount = $this->accessScope->accessibleStudents($request->user())
            ->whereIn('id', $studentIds)
            ->where(function (Builder $query) use ($schedule) {
                $query->when($schedule->kelas_id, fn (Builder $scope, string $id) => $scope->orWhere('kelas_id', $id))
                    ->when($schedule->class_id, fn (Builder $scope, string $id) => $scope->orWhere('class_id', $id));
            })
            ->count();
        abort_unless($allowedStudentCount === $studentIds->count(), 403, 'Daftar siswa berada di luar kelas assignment guru.');

        $subjectKkm = (float) (Subject::query()->whereKey($request->subject_id)->value('kkm') ?? 75.0);

        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $schedule, $subjectKkm) {
            foreach ($request->grades as $g) {
                $tugas = $g['nilai_tugas'] ?? null;
                $kuis = $g['nilai_kuis'] ?? $g['score_quiz'] ?? null;
                $uts = $g['nilai_uts'] ?? null;
                $uas = $g['nilai_uas'] ?? null;
                $catatan = $g['catatan'] ?? $g['notes'] ?? null;
                $incomingMetadata = isset($g['metadata']) && is_array($g['metadata']) ? $g['metadata'] : null;
                $hasAnyValue = $tugas !== null
                    || $kuis !== null
                    || $uts !== null
                    || $uas !== null
                    || ($catatan !== null && trim((string) $catatan) !== '')
                    || ($incomingMetadata !== null && count($incomingMetadata) > 0);

                $calcAkhir = null;
                if ($tugas !== null || $kuis !== null || $uts !== null || $uas !== null) {
                    $calcAkhir = round((($tugas ?? 0) * 0.2) + (($kuis ?? 0) * 0.2) + (($uts ?? 0) * 0.3) + (($uas ?? 0) * 0.3), 1);
                }

                $uniqueKey = [
                    'student_id' => $g['student_id'],
                    'subject_id' => $request->subject_id,
                    'academic_year_id' => $schedule->academic_year_id,
                    'semester_id' => $schedule->semester_id,
                ];

                // Cocokkan tepat pada kolom unique constraint uniq_student_grade_period
                // serta sertakan baris soft-deleted agar tidak bentrok saat insert ulang.
                $grade = StudentGrade::withTrashed()->where($uniqueKey)->lockForUpdate()->first();
                if (! $grade) {
                    if (! $hasAnyValue) {
                        continue;
                    }
                    $grade = new StudentGrade($uniqueKey);
                }

                if ($grade->exists && $grade->trashed()) {
                    $grade->deleted_at = null;
                }

                $existingMetadata = is_array($grade->metadata) ? $grade->metadata : [];
                $resolvedFinalScore = $g['nilai_akhir'] ?? $calcAkhir;

                $payload = [
                    'kelas_id' => $schedule->kelas_id,
                    'class_id' => $schedule->class_id,
                    'score_assignment' => $tugas,
                    'score_quiz' => $kuis,
                    'score_midterm' => $uts,
                    'score_final' => $uas,
                    'final_score' => $resolvedFinalScore,
                    'notes' => $catatan,
                    'metadata' => $incomingMetadata !== null
                        ? array_merge($existingMetadata, $incomingMetadata)
                        : $grade->metadata,
                ];

                if ($resolvedFinalScore !== null) {
                    $finalFloat = (float) $resolvedFinalScore;
                    $payload['grade_letter'] = StudentGrade::getGradeLetter($finalFloat);
                    $payload['is_passed'] = $finalFloat >= $subjectKkm;
                } elseif (! $grade->exists) {
                    $payload['is_passed'] = false;
                }

                $grade->fill($payload);

                try {
                    $grade->save();
                } catch (\Illuminate\Database\QueryException $e) {
                    // Tangani race-condition double-submit pada unique constraint (PostgreSQL 23505 / MySQL 23000) secara idempotent
                    if (in_array((string) $e->getCode(), ['23505', '23000'], true)) {
                        $existing = StudentGrade::withTrashed()->where($uniqueKey)->first();
                        if ($existing) {
                            if ($existing->trashed()) {
                                $existing->deleted_at = null;
                            }
                            $existing->fill($payload);
                            $existing->save();
                            continue;
                        }
                    }
                    throw $e;
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Daftar nilai berhasil disimpan.',
        ]);
    }

    public function tahfizh(Request $request): JsonResponse
    {
        $studentId = $request->query('student_id');
        $classId = $request->query('class_id');
        $user = $request->user();
        $isSupervisor = $user ? $this->accessScope->isSupervisor($user) : false;
        $teacher = $this->getTeacherContext($request);
        $classIds = $this->teacherClassIds($request, $teacher);
        if ($classId && ! $isSupervisor) {
            abort_unless($classIds->contains($classId), 403, 'Rombel berada di luar scope pembimbing.');
        }

        $query = TahfizhDailyLog::query()
            ->with(['student', 'teacher', 'classModel'])
            ->whereIn('student_id', $this->accessScope->accessibleStudents($request->user())->select('id'))
            ->when($studentId, fn ($q) => $q->where('student_id', $studentId))
            ->when($classId && $classId !== 'all', function ($q) use ($classId) {
                $q->where(function ($sub) use ($classId) {
                    $sub->where('class_id', $classId)
                        ->orWhereHas('student', function ($sq) use ($classId) {
                            $sq->where('kelas_id', $classId)
                                ->orWhere('class_id', $classId);
                        });
                });
            });

        if ($request->filled('teacher_id')) {
            $tId = (string) $request->query('teacher_id');
            $query->where(function ($q) use ($tId) {
                $q->where('teacher_id', $tId)->orWhere('employee_id', $tId);
            });
        } elseif ($request->boolean('my_logs_only') && $teacher) {
            $query->where('teacher_id', $teacher->id);
        }

        if ($request->filled('type')) {
            $type = (string) $request->query('type');
            if (in_array(strtolower($type), ['murajaah', 'murojaah'])) {
                $query->where(function ($q) {
                    $q->where(function ($sq) {
                        $sq->where('metadata->type', 'Murajaah')
                           ->orWhere('metadata->type', 'Murojaah');
                    })->orWhere(function ($sq) {
                        $sq->whereNull('metadata->type')
                           ->whereNull('hafalan_surah_number')
                           ->where(function ($mq) {
                               $mq->where('murajaah_lembar', '>', 0)
                                  ->orWhereNotNull('murajaah_text');
                           });
                    });
                });
            } elseif (strtolower($type) === 'ziyadah') {
                $query->where(function ($q) {
                    $q->where('metadata->type', 'Ziyadah')
                      ->orWhere(function ($sq) {
                          $sq->whereNull('metadata->type')
                             ->where(function ($hq) {
                                 $hq->whereNotNull('hafalan_surah_number')
                                    ->orWhereNotNull('hafalan_surah_name');
                             });
                      });
                });
            } else {
                $query->where('metadata->type', $type);
            }
        }

        if ($request->filled('start_date')) {
            $query->whereDate('record_date', '>=', (string) $request->query('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('record_date', '<=', (string) $request->query('end_date'));
        }
        if ($request->filled('date')) {
            $query->whereDate('record_date', (string) $request->query('date'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->whereHas('student', function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('nis', 'like', "%{$search}%");
            });
        }

        $logs = $query->orderByDesc('record_date')
            ->orderByDesc('created_at')
            ->paginate($request->query('per_page', 200));

        return response()->json([
            'success' => true,
            'data' => $logs,
        ]);
    }

    public function saveTahfizh(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => 'nullable|uuid',
            'student_id' => 'required|uuid',
            'class_id' => 'nullable|uuid',
            'record_date' => 'nullable|date',
            'type' => 'required|string|in:Ziyadah,Murajaah,Murojaah,Tasmi,Ujian',
            'juz' => 'nullable|integer|min:1|max:30',
            'surah_number' => 'required|integer|exists:quran_surahs,nomor',
            'ayat_start' => 'required|integer|min:1',
            'ayat_end' => 'required|integer|gte:ayat_start',
            'baris' => 'nullable|integer|min:0',
            'kelancaran' => 'nullable|string|max:100',
            'tajwid' => 'nullable|string|max:100',
            'makhraj' => 'nullable|string|max:100',
            'notes_teacher' => 'nullable|string',
            'murajaah_required' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $isSupervisor = $user ? $this->accessScope->isSupervisor($user) : false;
        $teacher = $this->getTeacherContext($request);
        $employee = Employee::query()->where('user_id', $user->id)->first();
        $student = $this->accessScope->accessibleStudents($user)
            ->findOrFail($validated['student_id']);
        $targetClassId = $student->kelas_id ?? $student->class_id ?? ($validated['class_id'] ?? null);
        abort_unless($isSupervisor || (($teacher || $employee) && $this->isAssignedToStudent($request, $student)), 403, 'Siswa berada di luar assignment pembimbing.');
        $surah = QuranSurah::query()->where('nomor', $validated['surah_number'])->firstOrFail();

        if ($validated['ayat_end'] > $surah->jumlah_ayat) {
            return response()->json([
                'success' => false,
                'message' => "Nomor ayat melebihi jumlah ayat Surah {$surah->nama_latin} ({$surah->jumlah_ayat} ayat).",
            ], 422);
        }

        $normType = $validated['type'] === 'Murojaah' ? 'Murajaah' : $validated['type'];
        $recordDate = $validated['record_date'] ?? now()->toDateString();
        $dayName = Carbon::parse($recordDate)->locale('id')->isoFormat('dddd');

        // Cegah lanjut hafalan baru (Ziyadah/Tasmi/Ujian) jika masih ada kewajiban Murajaah yang belum selesai/dikonfirmasi
        if (empty($validated['id']) && $normType !== 'Murajaah') {
            $activeMurajaah = TahfizhDailyLog::where('student_id', $student->id)
                ->where('murajaah_required', true)
                ->whereIn('murajaah_status', ['pending_home', 'submitted_by_parent'])
                ->orderBy('record_date', 'desc')
                ->orderBy('created_at', 'desc')
                ->first();

            if ($activeMurajaah) {
                $mSurah = $activeMurajaah->murajaah_required_surah_name ?: $activeMurajaah->hafalan_surah_name;
                $mStart = $activeMurajaah->murajaah_required_ayah_start ?: $activeMurajaah->hafalan_ayah_start;
                $mEnd = $activeMurajaah->murajaah_required_ayah_end ?: $activeMurajaah->hafalan_ayah_end;
                $statusHint = $activeMurajaah->murajaah_status === 'submitted_by_parent'
                    ? 'Sudah diulang Orang Tua dan menunggu konfirmasi Guru/Musyrif.'
                    : 'Belum diulang bersama Orang Tua di rumah.';

                return response()->json([
                    'success' => false,
                    'message' => "Siswa masih memiliki kewajiban Murajaah/Pengulangan: Surah {$mSurah} (Ayat {$mStart}–{$mEnd}). {$statusHint} Harap selesaikan & konfirmasi murajaah terlebih dahulu sebelum melanjutkan hafalan baru.",
                    'pending_murajaah' => [
                        'id' => $activeMurajaah->id,
                        'surah_name' => $mSurah,
                        'ayah_start' => $mStart,
                        'ayah_end' => $mEnd,
                        'status' => $activeMurajaah->murajaah_status,
                    ],
                ], 422);
            }
        }

        $isMurajaah = $normType === 'Murajaah';
        $murajaahRequired = array_key_exists('murajaah_required', $validated) && $validated['murajaah_required'] !== null
            ? (bool) $validated['murajaah_required']
            : $isMurajaah;
        $hafalanBaris = $isMurajaah
            ? 0
            : (!empty($validated['baris']) ? (int) $validated['baris'] : ($validated['ayat_end'] - $validated['ayat_start'] + 1));
        $murajaahLembar = $isMurajaah ? max(1, round(($validated['ayat_end'] - $validated['ayat_start'] + 1) / 15, 1)) : 0;
        $murajaahText = $isMurajaah ? "Surah {$surah->nama_latin} ({$validated['ayat_start']}–{$validated['ayat_end']})" : null;

        $juz = !empty($validated['juz'])
            ? (int) $validated['juz']
            : (TahfizhDailyLog::getJuzFromSurahAndAyah($validated['surah_number'], $validated['ayat_start']) ?? 1);

        $existingLog = null;
        if (!empty($validated['id'])) {
            $existingLog = TahfizhDailyLog::where('id', $validated['id'])
                ->where('student_id', $validated['student_id'])
                ->firstOrFail();
        }

        $metadata = $existingLog && is_array($existingLog->metadata) ? $existingLog->metadata : [];
        $metadata['type'] = $normType;
        $metadata['juz'] = $juz;
        if (!empty($validated['kelancaran'])) {
            $metadata['kelancaran'] = (string) $validated['kelancaran'];
        }
        if (!empty($validated['tajwid'])) {
            $metadata['tajwid'] = (string) $validated['tajwid'];
        }
        if (!empty($validated['makhraj'])) {
            $metadata['makhraj'] = (string) $validated['makhraj'];
        }

        // Format notes_teacher seragam dengan Musyrif: [Jenis - Juz X | Tajwid: ..., Makhraj: ..., Kelancaran: ...] Catatan
        $rawNotes = trim((string) (array_key_exists('notes_teacher', $validated) ? ($validated['notes_teacher'] ?? '') : ($existingLog?->notes_teacher ?? '')));
        $headerParts = [];
        if (!empty($metadata['juz'])) {
            $headerParts[] = "Juz {$metadata['juz']}";
        }
        $evalParts = [];
        if (!empty($metadata['tajwid'])) {
            $evalParts[] = "Tajwid: {$metadata['tajwid']}";
        }
        if (!empty($metadata['makhraj'])) {
            $evalParts[] = "Makhraj: {$metadata['makhraj']}";
        }
        if (!empty($metadata['kelancaran'])) {
            $evalParts[] = "Kelancaran: {$metadata['kelancaran']}";
        }
        if (!empty($evalParts)) {
            $headerParts[] = implode(', ', $evalParts);
        }
        $summaryTag = "[{$normType}" . (!empty($headerParts) ? ' - ' . implode(' | ', $headerParts) : '') . ']';
        $fullNotesTeacher = str_starts_with($rawNotes, '[')
            ? $rawNotes
            : trim($summaryTag . ' ' . $rawNotes);

        $saveData = [
            'student_id' => $validated['student_id'],
            'class_id' => $targetClassId,
            'teacher_id' => $teacher?->id ?? $employee?->id,
            'record_date' => $recordDate,
            'day_name' => $dayName,
            'hafalan_surah_number' => $surah->nomor,
            'hafalan_surah_name' => $surah->nama_latin,
            'hafalan_ayah_start' => $validated['ayat_start'],
            'hafalan_ayah_end' => $validated['ayat_end'],
            'hafalan_baris' => $hafalanBaris,
            'murajaah_lembar' => $murajaahLembar,
            'murajaah_text' => $murajaahText,
            'murajaah_required' => $murajaahRequired,
            'murajaah_status' => $murajaahRequired ? 'pending_home' : 'none',
            'murajaah_required_surah_number' => $murajaahRequired ? $surah->nomor : null,
            'murajaah_required_surah_name' => $murajaahRequired ? $surah->nama_latin : null,
            'murajaah_required_ayah_start' => $murajaahRequired ? $validated['ayat_start'] : null,
            'murajaah_required_ayah_end' => $murajaahRequired ? $validated['ayat_end'] : null,
            'notes_teacher' => $fullNotesTeacher,
            'signature_teacher' => $employee?->nama_lengkap ?? $request->user()?->name ?? $teacher?->full_name,
            'status' => 'verified',
            'metadata' => $metadata,
        ];

        if ($existingLog) {
            $existingLog->update($saveData);
            $log = $existingLog;
        } else {
            $log = TahfizhDailyLog::create($saveData);
        }

        // Sinkronisasi capaian per-ayat siswa
        try {
            app(TahfizhAchievementService::class)->synchronize($student);
        } catch (\Throwable) {}

        // Realtime Broadcast to student channel
        try {
            app(RealtimeBroadcastService::class)->broadcastStudentActivity(
                $validated['student_id'],
                [
                    'id' => 'tahfizh-' . $log->id,
                    'type' => 'tahfizh',
                    'title' => 'Membaca Al-Qur’an (Tahfizh)',
                    'subtitle' => 'Surah ' . $surah->nama_latin . ' (Ayat ' . $validated['ayat_start'] . '–' . $validated['ayat_end'] . ')',
                    'date_label' => 'Hari ini',
                    'time_label' => now()->format('H:i'),
                    'badge_label' => 'Selesai',
                    'badge_type' => 'green',
                    'icon' => 'book-open-page-variant',
                    'icon_bg' => '#FEF2F2',
                    'icon_color' => '#EF4444',
                    'screen' => 'Tahfizh',
                    'verifier_role' => 'Guru Pembimbing Tahfizh',
                    'verifier_name' => $request->user()?->name ?? 'Ustadz Pembina Tahfizh',
                ]
            );
        } catch (\Throwable) {}

        // Notifikasi Orang Tua & Siswa (seragam dengan Musyrif & Modul Tahfizh)
        try {
            $notifTitle = $murajaahRequired ? 'Wajib Murajaah / Pengulangan Tahfizh' : 'Setoran Tahfizh Santri';
            $notifBody = $murajaahRequired
                ? "Ananda {$student->full_name} diminta mengulang (Murajaah) Surah {$surah->nama_latin} (Ayat {$validated['ayat_start']}–{$validated['ayat_end']}) bersama Orang Tua sebelum melanjutkan hafalan berikutnya."
                : "Ananda {$student->full_name} telah menyetorkan {$normType} Surah {$surah->nama_latin} (Ayat {$validated['ayat_start']}–{$validated['ayat_end']}).";
            app(\App\Services\ParentStudentNotificationService::class)->notifyForStudent(
                studentId: (string) $student->id,
                title: $notifTitle,
                body: $notifBody,
                channel: 'tahfizh',
                metadata: ['type' => 'tahfizh', 'log_id' => (string) $log->id, 'murajaah_required' => $murajaahRequired],
                includeStudent: true
            );
        } catch (\Throwable) {}

        return response()->json([
            'success' => true,
            'message' => 'Setoran tahfizh berhasil dicatat.',
            'data' => $log,
        ]);
    }

    public function mutabaah(Request $request): JsonResponse
    {
        $date = $request->query('date', now()->toDateString());
        $user = $request->user();
        $isSupervisor = $this->accessScope->isSupervisor($user)
            || $user->can('mutabaah.supervisor.view')
            || $user->can('mutabaah.report.view');

        abort_unless($isSupervisor || $user->can('mutabaah.daily.view'), 403);

        $employeeId = Employee::query()->where('user_id', $user->id)->value('id');
        abort_unless($employeeId || $isSupervisor, 403, 'Akun belum terhubung dengan data pembimbing.');

        $query = MutabaahDailyHeader::query()
            ->with(['student', 'details'])
            ->whereDate('activity_date', $date)
            ->whereIn('student_id', $this->accessScope->accessibleStudents($user)->select('id'));

        if (! $isSupervisor) {
            $assignmentIds = MutabaahSupervisorAssignment::query()
                ->active()->byDate($date)
                ->where('employee_id', $employeeId)
                ->pluck('id');

            if ($assignmentIds->isNotEmpty()) {
                $query->whereIn('supervisor_assignment_id', $assignmentIds);
            } else {
                // Auto-assignment default untuk Guru Mapel: Mengakses mutabaah siswa di rombel KBM aktif
                $teacher = $this->getTeacherContext($request);
                $classIds = $this->teacherClassIds($request, $teacher);
                if ($classIds->isNotEmpty()) {
                    $query->whereHas('student', fn ($sq) => $sq->whereIn('kelas_id', $classIds)->orWhereIn('class_id', $classIds));
                } else {
                    $query->whereIn('supervisor_assignment_id', $assignmentIds);
                }
            }
        }

        $headers = $query->paginate($request->query('per_page', 20));

        return response()->json([
            'success' => true,
            'data' => $headers,
        ]);
    }

    public function verifyMutabaah(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole('Super Admin') || $user->can('mutabaah.daily.finalize'), 403);
        $employeeId = Employee::query()->where('user_id', $user->id)->value('id');

        $header = MutabaahDailyHeader::query()
            ->whereHas('supervisorAssignment', function ($query) use ($user, $employeeId) {
                $query->active()->when(! $user->hasRole('Super Admin'), fn ($scope) => $scope->where('employee_id', $employeeId));
            })
            ->findOrFail($id);
        abort_unless($header->supervisorAssignment?->can_finalize || $user->hasRole('Super Admin'), 403, 'Assignment tidak memiliki hak finalisasi.');
        $header->update([
            'status' => 'finalized',
            'finalized_at' => now(),
            'finalized_by' => $user->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Mutabaah siswa berhasil diverifikasi.',
            'data' => $header,
        ]);
    }

    public function studentNotes(Request $request): JsonResponse
    {
        $studentId = $request->query('student_id');
        $classId = $request->query('class_id');
        $teacher = $this->getTeacherContext($request);
        $classIds = $this->teacherClassIds($request, $teacher);

        if ($classId && ! in_array(strtolower((string) $classId), ['all', 'semua'], true)) {
            abort_unless($classIds->contains($classId), 403, 'Rombel berada di luar scope guru.');
            $classIds = collect([$classId]);
        }

        $notes = StudentNote::query()
            ->with(['student', 'teacher', 'signedByUser'])
            ->whereHas('student', fn ($query) => $query->where(fn ($scope) => $scope->whereIn('kelas_id', $classIds)->orWhereIn('class_id', $classIds)))
            ->when($studentId, fn ($q) => $q->where('student_id', $studentId))
            ->when($request->query('category'), fn ($q, $category) => $q->where('category', $category))
            ->when($request->query('priority'), fn ($q, $priority) => $q->where('priority', $priority))
            ->when($request->query('search'), function ($query, $search) {
                $query->where(fn ($scope) => $scope
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($student) => $student->where('full_name', 'like', "%{$search}%")));
            })
            ->orderBy('date', 'desc')
            ->latest('created_at')
            ->paginate($request->query('per_page', 15));

        $notes->getCollection()->transform(function (StudentNote $note) {
            $hash = $note->signature_content_hash;
            $signed = $note->signed_by_user_id !== null && $note->signed_at !== null;
            $stale = $signed && $hash !== null && $hash !== StudentNote::contentHash($note->content);
            $note->setAttribute('signature_status', $signed ? ($stale ? 'signed_updated' : 'signed') : 'unsigned');
            $note->setAttribute('signature_stale', $stale);

            return $note;
        });

        return response()->json([
            'success' => true,
            'data' => $notes,
        ]);
    }

    public function saveStudentNote(Request $request): JsonResponse
    {
        $validated = $request->validate($this->studentNoteRules());

        $teacher = $this->getTeacherContext($request);
        $classIds = $this->teacherClassIds($request, $teacher);
        $student = Student::query()->where(fn ($query) => $query->whereIn('kelas_id', $classIds)->orWhereIn('class_id', $classIds))->findOrFail($validated['student_id']);
        $activeAcademicYear = AcademicYear::query()->where('is_active', true)->first();
        $activeSemester = Semester::query()->where('is_active', true)->first();

        $note = StudentNote::create([
            ...$validated,
            'teacher_id' => $teacher?->id,
            'education_unit_id' => $student->unit_id,
            'academic_year_id' => $activeAcademicYear?->id,
            'semester_id' => $activeSemester?->id,
            'date' => $validated['date'] ?? now()->toDateString(),
        ]);

        // Realtime Broadcast to student channel
        try {
            if ($note->visible_to_parent || $note->visible_to_student) {
                app(RealtimeBroadcastService::class)->broadcastStudentActivity(
                    $note->student_id,
                    [
                        'id' => 'note-' . $note->id,
                        'type' => 'komentar',
                        'title' => 'Guru memberikan komentar',
                        'subtitle' => '“' . ($note->content ?? $note->title ?? 'Catatan guru') . '”',
                        'date_label' => 'Hari ini',
                        'time_label' => now()->format('H:i'),
                        'badge_label' => 'Baru',
                        'badge_type' => 'purple',
                        'has_red_dot' => true,
                        'icon' => 'message-text',
                        'icon_bg' => '#F5F3FF',
                        'icon_color' => '#8B5CF6',
                        'screen' => 'Komentar',
                        'verifier_role' => 'Wali Kelas / Guru Pengampu',
                        'verifier_name' => $teacher?->name ?? $request->user()?->name ?? 'Guru Pengajar',
                    ]
                );
            }
        } catch (\Throwable) {}

        return response()->json([
            'success' => true,
            'message' => 'Catatan siswa berhasil disimpan.',
            'data' => $note->load(['student', 'teacher', 'signedByUser']),
        ], 201);
    }

    public function showStudentNote(Request $request, string $id): JsonResponse
    {
        $note = $this->scopedStudentNote($request, $id, false);
        $note->load(['student', 'teacher', 'signedByUser']);

        $hash = $note->signature_content_hash;
        $signed = $note->signed_by_user_id !== null && $note->signed_at !== null;
        $stale = $signed && $hash !== null && $hash !== StudentNote::contentHash($note->content);
        $note->setAttribute('signature_status', $signed ? ($stale ? 'signed_updated' : 'signed') : 'unsigned');
        $note->setAttribute('signature_stale', $stale);

        return response()->json(['success' => true, 'data' => $note]);
    }

    public function updateStudentNote(Request $request, string $id): JsonResponse
    {
        $note = $this->scopedStudentNote($request, $id);
        $validated = $request->validate($this->studentNoteRules());
        $teacher = $this->getTeacherContext($request);
        $classIds = $this->teacherClassIds($request, $teacher);
        Student::query()->where(fn ($query) => $query->whereIn('kelas_id', $classIds)->orWhereIn('class_id', $classIds))->findOrFail($validated['student_id']);
        $note->update($validated);

        // Realtime Broadcast pembaruan catatan ke kanal santri/wali
        try {
            if ($note->visible_to_parent || $note->visible_to_student) {
                app(RealtimeBroadcastService::class)->broadcastStudentActivity(
                    $note->student_id,
                    [
                        'id' => 'note-updated-' . $note->id,
                        'type' => 'komentar',
                        'title' => 'Catatan guru diperbarui',
                        'subtitle' => '“' . ($note->content ?? $note->title ?? 'Catatan guru') . '”',
                        'date_label' => 'Hari ini',
                        'time_label' => now()->format('H:i'),
                        'badge_label' => 'Revisi',
                        'badge_type' => 'amber',
                        'has_red_dot' => true,
                        'icon' => 'message-text',
                        'icon_bg' => '#FFFBEB',
                        'icon_color' => '#D97706',
                        'screen' => 'Komentar',
                        'verifier_role' => 'Wali Kelas / Guru Pengampu',
                        'verifier_name' => $teacher?->name ?? $request->user()?->name ?? 'Guru Pengajar',
                    ]
                );
            }
        } catch (\Throwable) {}

        $fresh = $note->fresh()->load(['student', 'teacher', 'signedByUser']);
        $hash = $fresh->signature_content_hash;
        $signed = $fresh->signed_by_user_id !== null && $fresh->signed_at !== null;
        $stale = $signed && $hash !== null && $hash !== StudentNote::contentHash($fresh->content);
        $fresh->setAttribute('signature_status', $signed ? ($stale ? 'signed_updated' : 'signed') : 'unsigned');
        $fresh->setAttribute('signature_stale', $stale);

        return response()->json([
            'success' => true,
            'message' => 'Catatan siswa berhasil diperbarui.',
            'data' => $fresh,
        ]);
    }

    public function deleteStudentNote(Request $request, string $id): JsonResponse
    {
        $note = $this->scopedStudentNote($request, $id);
        $note->delete();

        return response()->json(['success' => true, 'message' => 'Catatan siswa berhasil dihapus.']);
    }

    private function studentNoteRules(): array
    {
        return [
            'student_id' => 'required|uuid',
            'date' => 'nullable|date',
            'category' => 'required|string|in:Akademik,Perilaku,Kedisiplinan,Prestasi,Konseling,Tahfizh,Ibadah,Kesehatan',
            'title' => 'required|string|max:255',
            'content' => 'required|string|max:5000',
            'priority' => 'required|string|in:low,medium,high,urgent',
            'follow_up' => 'nullable|string|max:5000',
            'visible_to_parent' => 'boolean',
            'visible_to_student' => 'boolean',
        ];
    }

    private function scopedStudentNote(Request $request, string $id, bool $ownerOnly = true): StudentNote
    {
        $teacher = $this->getTeacherContext($request);

        return StudentNote::query()
            ->whereHas('student', function ($query) use ($request, $teacher) {
                $classIds = $this->teacherClassIds($request, $teacher);
                $query->where(fn ($scope) => $scope->whereIn('kelas_id', $classIds)->orWhereIn('class_id', $classIds));
            })
            ->when($ownerOnly, fn ($query) => $query->where('teacher_id', $teacher?->id))
            ->findOrFail($id);
    }

    private function teacherClassIds(Request $request, ?Teacher $teacher = null)
    {
        $primary = $this->accessScope->accessibleRombels($request->user())->pluck('id');
        $legacy = $this->accessScope->accessibleSchedules($request->user())->pluck('class_id');

        return $primary->merge($legacy)->filter()->unique()->values();
    }

    public function notifications(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        $notifications = Notification::userQuery($request->user()->id, [
            'search' => $request->query('search'),
            'type' => $request->query('type'),
            'is_read' => $request->query('is_read'),
        ])->latest()->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $notifications,
        ]);
    }

    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();
        $teacher = $this->getTeacherContext($request);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $user,
                'teacher' => $teacher?->load(['educationUnit', 'kelas']),
            ],
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'phone' => 'nullable|string',
            'email' => 'nullable|email|unique:users,email,'.$user->id,
            'password' => 'nullable|string|min:6',
        ]);

        if ($request->filled('phone')) {
            $user->phone = $request->phone;
        }
        if ($request->filled('email')) {
            $user->email = $request->email;
        }
        if ($request->filled('password')) {
            $user->password = Hash::make($request->password);
        }

        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui.',
            'data' => $user,
        ]);
    }

    /**
     * Pastikan guru/pegawai login memang terhubung dengan siswa tersebut
     * (sebagai wali kelas atau guru mapel di jadwal aktif kelas siswa).
     */
    private function isAssignedToStudent(Request $request, Student $student): bool
    {
        $user = $request->user();
        if ($user && (
            RoleName::userHasAny($user, ['Super Admin', 'super_admin'])
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole([
                'Super Admin', 'super_admin', 'Admin', 'admin',
                'Kepala Sekolah', 'kepala_sekolah', 'kepsek',
                'Wakil Kepala Sekolah', 'Divisi Pendidikan', 'divisi_pendidikan',
                'Pengurus Yayasan', 'Tata Usaha', 'tata_usaha', 'TU', 'tu', 'staf_tu', 'Staff TU',
            ]))
        )) {
            return true;
        }

        $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
        $studentUnitId = $student->unit_id ?? $student->kelas?->unit_pendidikan_id;
        if ($studentUnitId && $accessibleUnitIds->contains($studentUnitId)) {
            return true;
        }

        $teacher = $this->getTeacherContext($request);
        $employee = Employee::query()->where('user_id', $user->id)->first();

        $kelasId = $student->kelas_id ?? $student->class_id;
        if ($kelasId) {
            $isHomeroom = Kelas::query()
                ->whereKey($kelasId)
                ->where(fn ($q) => $q->where('wali_kelas_id', $teacher?->id)->orWhere('wali_kelas_id', $employee?->id))
                ->exists();

            if ($isHomeroom) {
                return true;
            }

            $isScheduleTeacher = ClassSchedule::query()
                ->where(fn ($q) => $q->where('kelas_id', $kelasId)->orWhere('class_id', $kelasId))
                ->where('is_active', true)
                ->where(fn ($q) => $q->where('teacher_id', $teacher?->id)
                    ->orWhere('employee_id', $employee?->id)
                    ->orWhere('teacher_id', $employee?->id)
                    ->orWhere('employee_id', $teacher?->id)
                )
                ->exists();

            if ($isScheduleTeacher) {
                return true;
            }
        }

        // Check if teacher/employee shares education unit with student
        $teacherUnitId = $employee?->unit_id ?? $teacher?->employee?->unit_id;
        $studentUnitId = $student->unit_id ?? $student->kelas?->unit_pendidikan_id;
        if ($teacherUnitId && (string) $studentUnitId === (string) $teacherUnitId) {
            return true;
        }

        // Check if any prior message exists between this teacher and student
        $hasExistingChat = PortalMessage::query()
            ->where('student_id', $student->id)
            ->where(fn ($q) => $q->where('sender_user_id', $user->id)->orWhere('recipient_user_id', $user->id))
            ->exists();
        if ($hasExistingChat) {
            return true;
        }

        return false;
    }

    public function chatConversations(Request $request): JsonResponse
    {
        $user = $request->user();
        $teacher = $this->getTeacherContext($request);
        $employee = Employee::query()->where('user_id', $user->id)->first();

        $homeroomKelasIds = Kelas::query()
            ->where(fn ($q) => $q->where('wali_kelas_id', $teacher?->id)->orWhere('wali_kelas_id', $employee?->id))
            ->pluck('id')
            ->toArray();

        $teachingKelasIds = ClassSchedule::query()
            ->where(fn ($q) => $q->where('teacher_id', $teacher?->id)->orWhere('employee_id', $employee?->id))
            ->where('is_active', true)
            ->pluck('kelas_id')
            ->filter()
            ->unique()
            ->toArray();

        $isElevated = $user->hasAnyRole([
            'Super Admin', 'super_admin', 'Admin', 'admin',
            'Kepala Sekolah', 'kepala_sekolah', 'kepsek',
            'Wakil Kepala Sekolah', 'Divisi Pendidikan', 'divisi_pendidikan', 'Pengurus Yayasan',
            'Tata Usaha', 'tata_usaha', 'TU', 'tu', 'staf_tu', 'Staff TU', 'Operator', 'operator'
        ]);

        $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');

        $messagesQuery = PortalMessage::query()
            ->with(['student.kelas.unitPendidikan', 'student.educationUnit', 'sender:id,name,email', 'recipient:id,name,email'])
            ->whereNotNull('student_id')
            ->orderBy('created_at', 'desc');

        if (! $isElevated) {
            $messagesQuery->where(fn ($q) => $q->where('sender_user_id', $user->id)->orWhere('recipient_user_id', $user->id));
        } else {
            $messagesQuery->where(function ($q) use ($user, $accessibleUnitIds) {
                $q->where('sender_user_id', $user->id)
                    ->orWhere('recipient_user_id', $user->id);
                if ($accessibleUnitIds->isNotEmpty()) {
                    $q->orWhereHas('student', function ($sq) use ($accessibleUnitIds) {
                        $sq->whereIn('unit_id', $accessibleUnitIds)
                            ->orWhereHas('kelas', fn ($kq) => $kq->whereIn('unit_pendidikan_id', $accessibleUnitIds));
                    });
                }
            });
        }

        $messages = $messagesQuery->limit(60)->get();

        $grouped = [];

        foreach ($messages as $msg) {
            $student = $msg->student;
            if (! $student) {
                continue;
            }

            $otherUserId = $msg->sender_user_id === $user->id ? $msg->recipient_user_id : $msg->sender_user_id;
            if ($isElevated && $msg->sender_user_id !== $user->id && $msg->recipient_user_id !== $user->id) {
                $parent = $student->parent ?? $student->parentsPivot?->first() ?? $student->parents?->first();
                $pUserId = $parent?->user_id ?? $parent?->user?->id;
                if ($pUserId && ($msg->sender_user_id === $pUserId || $msg->recipient_user_id === $pUserId)) {
                    $otherUserId = $pUserId;
                }
            }

            $key = $student->id.'_'.$otherUserId;

            if (! isset($grouped[$key])) {
                $otherUser = $msg->sender_user_id === $user->id ? $msg->recipient : $msg->sender;
                if (! $otherUser && $otherUserId) {
                    $otherUser = User::query()->find($otherUserId);
                }
                $isHomeroom = in_array($student->kelas_id, $homeroomKelasIds, true);

                $unreadCount = PortalMessage::query()
                    ->where('student_id', $student->id)
                    ->where('sender_user_id', $otherUserId)
                    ->where('recipient_user_id', $user->id)
                    ->whereNull('read_at')
                    ->count();

                $unitName = $student->educationUnit?->name
                    ?? $student->kelas?->unitPendidikan?->name
                    ?? $student->kelas?->unit_pendidikan?->name
                    ?? $student->unit_name
                    ?? '-';
                $unitId = $student->unit_id
                    ?? $student->kelas?->unit_pendidikan_id
                    ?? $student->kelas?->unit_id;

                $roleLabel = $isElevated ? 'Kepala Sekolah' : ($isHomeroom ? 'Wali Kelas' : 'Guru Mapel');
                $teacherType = $isElevated ? 'kepala_sekolah' : ($isHomeroom ? 'wali_kelas' : 'guru_mapel');

                $grouped[$key] = [
                    'id' => $key,
                    'student_id' => $student->id,
                    'student_name' => $student->full_name,
                    'parent_user_id' => $otherUserId,
                    'parent_name' => $otherUser?->name ?? 'Orang Tua/Wali',
                    'class_name' => $student->kelas?->nama_kelas ?? '-',
                    'unit_name' => $unitName,
                    'unit_id' => $unitId,
                    'teacher_type' => $teacherType,
                    'role_label' => $roleLabel,
                    'last_message' => $msg->message,
                    'last_message_at' => $msg->created_at?->toIso8601String(),
                    'unread_count' => $unreadCount,
                ];
            }
        }

        // Also populate all students under teacher's classes/homeroom or principal's accessible units so teacher/principal can initiate conversations
        $relevantKelasIds = array_unique(array_filter(array_merge($homeroomKelasIds, $teachingKelasIds)));
        $teacherUnitId = $employee?->unit_id
            ?? $employee?->education_unit_id
            ?? $teacher?->employee?->unit_id
            ?? $teacher?->employee?->education_unit_id;

        $search = trim((string) $request->query('search', ''));
        $classId = $request->query('class_id');

        $studentsQuery = Student::query()
            ->with(['parent.user', 'parentsPivot.user', 'parents.user', 'kelas.unitPendidikan', 'educationUnit'])
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereHas('parent', fn ($pq) => $pq->whereNotNull('user_id')->orWhereNotNull('email')->orWhereNotNull('phone'))
                    ->orWhereHas('parentsPivot', fn ($pq) => $pq->whereNotNull('user_id')->orWhereNotNull('email')->orWhereNotNull('phone'))
                    ->orWhereHas('parents', fn ($pq) => $pq->whereNotNull('user_id')->orWhereNotNull('email')->orWhereNotNull('phone'));
            });

        if ($classId && $classId !== 'all') {
            $studentsQuery->where(fn ($q) => $q->where('kelas_id', $classId)->orWhere('class_id', $classId));
        }

        if ($isElevated && $accessibleUnitIds->isNotEmpty()) {
            $studentsQuery->where(function ($q) use ($accessibleUnitIds) {
                $q->whereIn('unit_id', $accessibleUnitIds)
                    ->orWhereHas('kelas', fn ($k) => $k->whereIn('unit_pendidikan_id', $accessibleUnitIds));
            });
        } elseif (! empty($relevantKelasIds)) {
            $studentsQuery->where(fn ($q) => $q->whereIn('kelas_id', $relevantKelasIds)->orWhereIn('class_id', $relevantKelasIds));
        } elseif ($teacherUnitId) {
            $studentsQuery->where(function ($q) use ($teacherUnitId) {
                $q->where('unit_id', $teacherUnitId)
                    ->orWhereHas('kelas', fn ($k) => $k->where('unit_pendidikan_id', $teacherUnitId));
            });
        } elseif ($accessibleUnitIds->isNotEmpty()) {
            $studentsQuery->where(function ($q) use ($accessibleUnitIds) {
                $q->whereIn('unit_id', $accessibleUnitIds)
                    ->orWhereHas('kelas', fn ($k) => $k->whereIn('unit_pendidikan_id', $accessibleUnitIds));
            });
        } else {
            $studentsQuery->whereRaw('1 = 0');
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $studentsQuery->where(function ($q) use ($like) {
                $q->where('full_name', 'ilike', $like)
                    ->orWhere('nis', 'ilike', $like)
                    ->orWhereHas('parent', fn ($pq) => $pq->where('full_name', 'ilike', $like)->orWhere('email', 'ilike', $like))
                    ->orWhereHas('parentsPivot', fn ($pq) => $pq->where('full_name', 'ilike', $like)->orWhere('email', 'ilike', $like))
                    ->orWhereHas('parents', fn ($pq) => $pq->where('full_name', 'ilike', $like)->orWhere('email', 'ilike', $like));
            });
        }

        $assignedStudents = $studentsQuery->limit($isElevated ? 250 : 80)->get();

        foreach ($assignedStudents as $student) {
            $linkedParents = collect([$student->parent])
                ->merge($student->parentsPivot ?? [])
                ->merge($student->parents ?? [])
                ->filter()
                ->unique('id');

            foreach ($linkedParents as $parent) {
                $parentUser = $parent?->user;

                if (! $parentUser && $parent?->email) {
                    $parentUser = User::query()->where('email', $parent->email)->first();
                }

                if (! $parentUser && $parent?->user_id) {
                    $parentUser = User::query()->find($parent->user_id);
                }

                if (! $parentUser && $parent?->phone) {
                    $parentUser = User::query()->where('phone', $parent->phone)->first();
                }

                if (! $parentUser) {
                    continue;
                }

                $key = $student->id.'_'.$parentUser->id;

                if (! isset($grouped[$key])) {
                    $isHomeroom = in_array($student->kelas_id, $homeroomKelasIds, true);
                    $assignedUnitName = $student->educationUnit?->name
                        ?? $student->kelas?->unitPendidikan?->name
                        ?? $student->kelas?->unit_pendidikan?->name
                        ?? $student->unit_name
                        ?? '-';
                    $assignedUnitId = $student->unit_id
                        ?? $student->kelas?->unit_pendidikan_id
                        ?? $student->kelas?->unit_id;

                    $roleLabel = $isElevated ? 'Kepala Sekolah' : ($isHomeroom ? 'Wali Kelas' : 'Guru Mapel');
                    $teacherType = $isElevated ? 'kepala_sekolah' : ($isHomeroom ? 'wali_kelas' : 'guru_mapel');

                    $grouped[$key] = [
                        'id' => $key,
                        'student_id' => $student->id,
                        'student_name' => $student->full_name,
                        'parent_user_id' => $parentUser->id,
                        'parent_name' => $parent?->full_name ?? $parentUser->name ?? 'Orang Tua/Wali',
                        'class_name' => $student->kelas?->nama_kelas ?? '-',
                        'unit_name' => $assignedUnitName,
                        'unit_id' => $assignedUnitId,
                        'teacher_type' => $teacherType,
                        'role_label' => $roleLabel,
                        'last_message' => null,
                        'last_message_at' => null,
                        'unread_count' => 0,
                    ];
                }
            }
        }

        $list = array_values($grouped);
        $parentUserIds = collect($list)->pluck('parent_user_id')->filter()->unique()->values()->all();
        $presenceMap = [];
        if (! empty($parentUserIds)) {
            $presences = \App\Models\UserPresence::query()->whereIn('user_id', $parentUserIds)->get();
            $threshold = now()->subMinutes(5);
            foreach ($presences as $p) {
                $isActive = $p->status !== 'offline' && $p->last_seen_at && $p->last_seen_at->gt($threshold);
                $presenceMap[(string) $p->user_id] = [
                    'status' => $isActive ? ($p->status ?: 'online') : 'offline',
                    'is_online' => $isActive,
                    'last_seen_at' => $p->last_seen_at?->toIso8601String(),
                ];
            }
        }

        foreach ($list as &$item) {
            $pId = (string) ($item['parent_user_id'] ?? '');
            $presence = $presenceMap[$pId] ?? ['status' => 'offline', 'is_online' => false, 'last_seen_at' => null];
            $item['status'] = $presence['status'];
            $item['is_online'] = $presence['is_online'];
            $item['last_seen_at'] = $presence['last_seen_at'];
        }
        unset($item);

        usort($list, function ($a, $b) {
            $onlineA = ! empty($a['is_online']) ? 1 : 0;
            $onlineB = ! empty($b['is_online']) ? 1 : 0;
            if ($onlineA !== $onlineB) {
                return $onlineB <=> $onlineA;
            }
            if ($a['last_message_at'] && $b['last_message_at']) {
                return strcmp($b['last_message_at'], $a['last_message_at']);
            }
            if ($a['last_message_at']) {
                return -1;
            }
            if ($b['last_message_at']) {
                return 1;
            }
            return strcmp($a['student_name'], $b['student_name']);
        });

        return response()->json([
            'success' => true,
            'data' => $list,
        ]);
    }

    public function chatMessages(Request $request, string $parentUserId, string $studentId): JsonResponse
    {
        $user = $request->user();

        $student = Student::query()->with(['kelas.unitPendidikan', 'educationUnit'])->find($studentId);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Siswa tidak ditemukan.'], 404);
        }

        if (! $this->isAssignedToStudent($request, $student)) {
            return response()->json(['success' => false, 'message' => 'Anda tidak terhubung dengan siswa ini.'], 403);
        }

        PortalMessage::query()
            ->where('student_id', $studentId)
            ->where('sender_user_id', $parentUserId)
            ->where('recipient_user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = PortalMessage::query()
            ->with(['sender:id,name', 'recipient:id,name', 'attachments'])
            ->where('student_id', $studentId)
            ->where(function ($q) use ($user, $parentUserId) {
                $q->where(fn ($q2) => $q2->where('sender_user_id', $user->id)->where('recipient_user_id', $parentUserId))
                    ->orWhere(fn ($q2) => $q2->where('sender_user_id', $parentUserId)->where('recipient_user_id', $user->id));
            })
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $messages,
        ]);
    }

    public function sendChatMessage(Request $request, string $parentUserId, string $studentId): JsonResponse
    {
        $request->validate([
            'message' => 'required_without:attachment|nullable|string|max:5000',
            'attachment' => 'nullable|file|max:20480',
        ]);

        $user = $request->user();
        $student = Student::query()->with('kelas')->find($studentId);

        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Siswa tidak ditemukan.'], 404);
        }

        if (! $this->isAssignedToStudent($request, $student)) {
            return response()->json(['success' => false, 'message' => 'Anda tidak terhubung dengan siswa ini.'], 403);
        }

        $message = PortalMessage::query()->create([
            'id' => (string) Str::uuid(),
            'student_id' => $studentId,
            'sender_user_id' => $user->id,
            'recipient_user_id' => $parentUserId,
            'message' => trim((string) ($request->input('message') ?? '')),
        ]);

        if ($request->hasFile('attachment')) {
            app(\App\Services\ChatAttachmentService::class)->storeAttachment($request->file('attachment'), $message);
        }

        try {
            Notification::deliver(
                userId: $parentUserId,
                title: 'Pesan Baru Guru ('.$user->name.')',
                body: Str::limit($message->message, 100),
                channel: 'chat',
                metadata: [
                    'student_id' => $studentId,
                    'teacher_user_id' => $user->id,
                    'message_id' => $message->id,
                ],
            );
        } catch (\Throwable $e) {
            // Silence notification schema fallback
        }

        // Realtime Broadcast chat message to parent
        try {
            app(RealtimeBroadcastService::class)->broadcastChatMessage(
                $parentUserId,
                [
                    'id' => $message->id,
                    'student_id' => $studentId,
                    'sender_user_id' => $user->id,
                    'sender_name' => $user->name,
                    'recipient_user_id' => $parentUserId,
                    'message' => $message->message,
                    'created_at' => $message->created_at ? $message->created_at->toISOString() : now()->toISOString(),
                ],
                $user->id
            );
        } catch (\Throwable) {}

        return response()->json([
            'success' => true,
            'message' => 'Pesan berhasil dikirim.',
            'data' => $message->load(['sender:id,name', 'recipient:id,name', 'attachments']),
        ]);
    }

    /**
     * Master Kategori Pelanggaran & Prestasi Kedisiplinan untuk Guru
     */
    public function disciplineCategories(Request $request): JsonResponse
    {
        $type = $request->query('type');
        $targetUnitType = $request->query('target_unit_type');
        $classId = $request->query('class_id');

        // Resolve otomatis program unit (fullday vs boarding) dari kelas / guru bila tidak dikirim eksplisit
        if (! $targetUnitType) {
            $teacher = $this->getTeacherContext($request);
            $programType = null;

            if ($classId && $classId !== 'all') {
                $kelas = \App\Models\Kelas::with('unitPendidikan')->find($classId);
                $programType = strtolower((string) ($kelas?->program_type ?? $kelas?->unitPendidikan?->program_type ?? $kelas?->unitPendidikan?->type ?? ''));
            }

            if (! $programType) {
                $unit = $teacher?->unit;
                $programType = strtolower((string) ($unit?->program_type ?? $unit?->type ?? ''));
            }

            if ($programType !== '') {
                $isBoarding = str_contains($programType, 'boarding') || str_contains($programType, 'pesantren') || str_contains($programType, 'asrama');
                $targetUnitType = $isBoarding ? 'boarding' : 'fullday';
            }
        }

        $categories = DisciplineCategory::where('is_active', true)
            ->when($type && $type !== 'all', fn ($q) => $q->where('type', $type))
            ->when($targetUnitType && $targetUnitType !== 'all', function ($q) use ($targetUnitType) {
                $q->whereIn('target_unit_type', [$targetUnitType, 'all']);
                if ($targetUnitType === 'fullday') {
                    $q->whereNotIn('cluster', ['asrama', 'boarding']);
                }
            })
            ->orderBy('type')
            ->orderBy('code')
            ->get();

        return response()->json([
            'success' => true,
            'target_unit_type' => $targetUnitType ?? 'all',
            'data' => $categories,
        ]);
    }

    /**
     * Riwayat Pelanggaran & Poin Kedisiplinan Siswa di Kelas Guru
     */
    public function disciplineViolations(Request $request): JsonResponse
    {
        $studentId = $request->query('student_id');
        $classId = $request->query('class_id');
        $teacher = $this->getTeacherContext($request);
        $classIds = $this->teacherClassIds($request, $teacher);

        $query = StudentPointTransaction::with(['student:id,full_name,nis,kelas_id,class_id', 'category', 'reportedBy:id,name'])
            ->whereHas('student', function ($sq) use ($classIds, $classId) {
                if ($classId) {
                    $sq->where(fn ($s) => $s->where('kelas_id', $classId)->orWhere('class_id', $classId));
                } else {
                    $sq->where(fn ($s) => $s->whereIn('kelas_id', $classIds)->orWhereIn('class_id', $classIds));
                }
            })
            ->when($studentId, fn ($q) => $q->where('student_id', $studentId))
            ->orderBy('transaction_date', 'desc')
            ->latest('created_at');

        return response()->json([
            'success' => true,
            'data' => $query->paginate($request->integer('per_page', 15)),
        ]);
    }

    /**
     * Input Catatan Pelanggaran / Poin Kedisiplinan Santri oleh Guru Mapel
     */
    public function storeDisciplineViolation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => 'required|uuid|exists:students,id',
            'category_id' => 'required|uuid|exists:discipline_categories,id',
            'points' => 'nullable|integer',
            'custom_points' => 'nullable|integer',
            'transaction_date' => 'required|date',
            'description' => 'required|string|max:2000',
            'status' => 'nullable|in:tercatat,dalam_pengawasan,dirujuk_bk,selesai_sanksi',
            'follow_up' => 'nullable|string|max:1000',
        ]);

        $teacher = $this->getTeacherContext($request);
        $classIds = $this->teacherClassIds($request, $teacher);
        $student = Student::query()->where(fn ($query) => $query->whereIn('kelas_id', $classIds)->orWhereIn('class_id', $classIds))
            ->findOrFail($validated['student_id']);

        $category = DisciplineCategory::findOrFail($validated['category_id']);
        $isPositiveCat = in_array(strtolower((string) $category->type), ['positive', 'reward', 'achievement', 'prestasi'], true);
        if (isset($validated['points']) && $validated['points'] !== null) {
            $points = (int) $validated['points'];
        } elseif (isset($validated['custom_points'])) {
            $points = $isPositiveCat ? (int) abs($validated['custom_points']) : -(int) abs($validated['custom_points']);
        } else {
            $points = $isPositiveCat ? (int) abs($category->point_weight) : -(int) abs($category->point_weight);
        }

        $transaction = StudentPointTransaction::create([
            'student_id' => $student->id,
            'category_id' => $category->id,
            'reported_by_id' => $request->user()?->id,
            'points' => $points,
            'transaction_date' => $validated['transaction_date'],
            'description' => $validated['description'],
            'status' => $validated['status'] ?? 'tercatat',
        ]);

        // Otomatis sinkronkan juga ke StudentNote agar tampak di timeline dan buku penghubung orang tua
        $activeAcademicYear = AcademicYear::query()->where('is_active', true)->first();
        $activeSemester = Semester::query()->where('is_active', true)->first();
        $priority = match ($category->level) {
            'berat' => 'urgent',
            'sedang' => 'high',
            default => 'medium',
        };

        $note = StudentNote::create([
            'student_id' => $student->id,
            'teacher_id' => $teacher?->id,
            'education_unit_id' => $student->unit_id,
            'academic_year_id' => $activeAcademicYear?->id,
            'semester_id' => $activeSemester?->id,
            'date' => $validated['transaction_date'],
            'category' => $category->type === 'achievement' ? 'Prestasi' : 'Kedisiplinan',
            'title' => $category->name . ' (' . ($points > 0 ? "+{$points}" : "{$points}") . ' Poin)',
            'content' => $validated['description'],
            'priority' => $priority,
            'follow_up' => $validated['follow_up'] ?? ($validated['status'] === 'dirujuk_bk' ? 'Dirujuk ke Guru BK / Wali Kelas' : null),
            'visible_to_parent' => true,
            'visible_to_student' => true,
        ]);

        // Realtime Broadcast to student & parent
        try {
            app(RealtimeBroadcastService::class)->broadcastStudentActivity(
                $student->id,
                [
                    'id' => 'violation-' . $transaction->id,
                    'type' => 'kedisiplinan',
                    'title' => $category->type === 'achievement' ? 'Apresiasi Kedisiplinan' : 'Catatan Pelanggaran Siswa',
                    'subtitle' => $category->name . ' (' . ($points > 0 ? "+{$points}" : "{$points}") . ' Poin): “' . Str::limit($validated['description'], 60) . '”',
                    'date_label' => 'Hari ini',
                    'time_label' => now()->format('H:i'),
                    'badge_label' => $category->type === 'achievement' ? 'Prestasi' : 'Pelanggaran',
                    'badge_type' => $category->type === 'achievement' ? 'emerald' : 'red',
                    'has_red_dot' => true,
                    'icon' => $category->type === 'achievement' ? 'star' : 'alert-octagon',
                    'icon_bg' => $category->type === 'achievement' ? '#ECFDF5' : '#FEF2F2',
                    'icon_color' => $category->type === 'achievement' ? '#10B981' : '#EF4444',
                    'screen' => 'Kedisiplinan',
                    'verifier_role' => 'Guru Pengampu ' . ($request->user()?->name ?? ''),
                    'verifier_name' => $request->user()?->name ?? 'Guru Pengajar',
                ]
            );
        } catch (\Throwable $e) {}

        return response()->json([
            'success' => true,
            'message' => 'Catatan pelanggaran/kedisiplinan santri berhasil disimpan.',
            'data' => $transaction->load(['student:id,full_name,nis', 'category', 'reportedBy:id,name']),
        ], 201);
    }
}
