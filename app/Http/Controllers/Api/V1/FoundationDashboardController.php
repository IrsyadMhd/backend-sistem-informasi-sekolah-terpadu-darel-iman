<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\ParentModel;
use App\Models\PengumumanSekolah;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AccessScopeService;
use App\Services\FoundationDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FoundationDashboardController extends Controller
{
    public function __construct(
        protected FoundationDashboardService $service,
        protected AccessScopeService $accessScope,
    ) {}

    /**
     * Kembalikan daftar unit ID terikat untuk user non-global/non-cross-unit, atau null jika bebas melihat semua unit.
     */
    private function resolveRestrictedUnitIds(Request $request): ?array
    {
        $user = $request->user();
        if (! $user || $this->accessScope->hasCrossUnitScope($user)) {
            return null;
        }

        return $this->accessScope->getAccessibleUnitIds($user);
    }

    /**
     * Pastikan filter unit_id dari query (bila ada) berada dalam cakupan unit user.
     */
    private function resolveValidatedUnitFilters(Request $request): array
    {
        $restrictedIds = $this->resolveRestrictedUnitIds($request);
        $requestedUnit = (string) $request->query('unit_id', 'all');

        if ($requestedUnit !== '' && $requestedUnit !== 'all') {
            $this->assertResourceUnitAccess($requestedUnit);
        } elseif ($restrictedIds !== null && count($restrictedIds) === 1) {
            $requestedUnit = (string) $restrictedIds[0];
        }

        return [
            'unit_id' => $requestedUnit,
            'unit_ids' => $restrictedIds,
        ];
    }

    /**
     * Aggregated main overview for Foundation Dashboard.
     */
    public function index(Request $request): JsonResponse
    {
        $unitScope = $this->resolveValidatedUnitFilters($request);
        $filters = [
            'unit_id' => $unitScope['unit_id'],
            'unit_ids' => $unitScope['unit_ids'],
            'academic_year_id' => $request->query('academic_year_id'),
            'period' => $request->query('period', 'year'),
        ];

        $userId = $request->user()?->id ?? 'guest';
        $cacheKey = 'foundation_dash_' . $userId . '_' . md5(json_encode($filters));
        $forceRefresh = $request->boolean('refresh') || $request->boolean('fresh') || app()->runningUnitTests();

        if ($forceRefresh) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
            $data = $this->service->getDashboardOverview($filters);
        } else {
            $data = \Illuminate\Support\Facades\Cache::remember($cacheKey, 45, function () use ($filters) {
                return $this->service->getDashboardOverview($filters);
            });
        }

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    /**
     * Education units list with aggregate stats.
     */
    public function units(Request $request): JsonResponse
    {
        $unitScope = $this->resolveValidatedUnitFilters($request);
        $filters = array_merge(
            $request->only(['jenis_unit_id', 'status', 'search']),
            [
                'unit_id' => $unitScope['unit_id'],
                'unit_ids' => $unitScope['unit_ids'],
            ]
        );
        $data = $this->service->getUnitSummaries($filters);

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    /**
     * Single unit detail.
     */
    public function unitDetail(string $id): JsonResponse
    {
        $this->assertResourceUnitAccess($id);
        $data = $this->service->getUnitDetail($id);

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    private function applyCanonicalTeacherScope($query, bool $negate = false)
    {
        $likeOp = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $method = $negate ? 'whereNot' : 'where';

        return $query->{$method}(function ($teacher) use ($likeOp) {
            $teacher
                ->whereHas('teacherBridge')
                ->orWhereHas('teachings', fn ($teaching) => $teaching->where('aktif', true))
                ->orWhere('status_pegawai', $likeOp, '%Guru%')
                ->orWhereHas('position', function ($position) use ($likeOp) {
                    $position
                        ->whereIn('level_jabatan', [8, 9])
                        ->orWhere('name', $likeOp, '%Guru%')
                        ->orWhere('name', $likeOp, '%Pendidik%');
                });
        });
    }

    /**
     * Employees & Teachers list (Read-Only).
     */
    public function employees(Request $request): JsonResponse
    {
        $query = Employee::query();

        $user = $request->user();
        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
            $query->whereIn('unit_id', $accessibleUnitIds);
        }

        if ($request->filled('unit_id') && $request->query('unit_id') !== 'all') {
            $unitId = (string) $request->query('unit_id');
            $operator = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($unitId, $operator) {
                $q->where('unit_id', $unitId)
                  ->orWhereHas('unit', function ($u) use ($unitId, $operator) {
                      $u->where('id', $unitId)
                        ->orWhere('name', $operator, "%{$unitId}%")
                        ->orWhere('code', $operator, "%{$unitId}%");
                  });
            });
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $operator = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $operator) {
                $q->where('nama_lengkap', $operator, "%{$search}%")
                  ->orWhere('niy', $operator, "%{$search}%")
                  ->orWhere('nik', $operator, "%{$search}%");
            });
        }

        if ($request->filled('jabatan_id')) {
            $query->where('jabatan_id', $request->query('jabatan_id'));
        }

        if ($request->filled('status')) {
            $statusParam = strtolower((string) $request->query('status'));
            if ($statusParam === 'aktif' || $statusParam === 'active') {
                $query->whereRaw("LOWER(COALESCE(status, 'aktif')) IN ('aktif', 'active')");
            } elseif ($statusParam === 'nonaktif' || $statusParam === 'inactive') {
                $query->whereRaw("LOWER(COALESCE(status, 'aktif')) NOT IN ('aktif', 'active')");
            } else {
                $query->where('status', $request->query('status'));
            }
        }

        if ($request->filled('role_type')) {
            $roleType = strtolower((string) $request->query('role_type'));
            if (in_array($roleType, ['guru_pengajar', 'guru', 'teacher'], true)) {
                $this->applyCanonicalTeacherScope($query, false);
            } elseif (in_array($roleType, ['tendik', 'staff'], true)) {
                $this->applyCanonicalTeacherScope($query, true);
            }
        }

        $summaryRow = (clone $query)->toBase()->selectRaw("
            COUNT(*) as total_emp,
            SUM(CASE WHEN LOWER(COALESCE(status::text, 'aktif')) IN ('aktif', 'active') THEN 1 ELSE 0 END) as active_emp,
            SUM(CASE WHEN LOWER(COALESCE(status::text, '')) LIKE '%cuti%' THEN 1 ELSE 0 END) as cuti_emp,
            SUM(CASE WHEN LOWER(COALESCE(status_pegawai::text, '')) LIKE '%tetap%' THEN 1 ELSE 0 END) as tetap_emp,
            SUM(CASE WHEN LOWER(COALESCE(status_pegawai::text, '')) LIKE '%honorer%' THEN 1 ELSE 0 END) as honorer_emp
        ")->first();
        $totalEmp = (int) ($summaryRow->total_emp ?? 0);
        $activeEmp = (int) ($summaryRow->active_emp ?? 0);
        $cutiEmp = (int) ($summaryRow->cuti_emp ?? 0);
        $nonaktifEmp = max(0, $totalEmp - $activeEmp - $cutiEmp);
        $tetapEmp = (int) ($summaryRow->tetap_emp ?? 0);
        $honorerEmp = (int) ($summaryRow->honorer_emp ?? 0);
        $totalGuru = $this->applyCanonicalTeacherScope(clone $query, false)->count();
        $totalTendik = max(0, $totalEmp - $totalGuru);

        $perPage = min(max((int) $request->query('per_page', 15), 1), 500);
        $employees = $query->with(['unit', 'position', 'division', 'teacherBridge:id,employee_id'])
            ->withCount(['teachings as active_teachings_count' => fn ($t) => $t->where('aktif', true)])
            ->orderBy('nama_lengkap')
            ->paginate($perPage);
        $employees->getCollection()->transform(function (Employee $emp) {
            $posName = strtolower((string) ($emp->position?->name ?? ''));
            $levelJab = (int) ($emp->position?->level_jabatan ?? 0);
            $statusPeg = strtolower((string) ($emp->status_pegawai ?? ''));
            $isGuru = $emp->teacherBridge !== null
                || (int) ($emp->active_teachings_count ?? 0) > 0
                || str_contains($statusPeg, 'guru')
                || in_array($levelJab, [8, 9], true)
                || str_contains($posName, 'guru')
                || str_contains($posName, 'pendidik');
            $emp->setAttribute('is_guru', $isGuru);
            $emp->setAttribute('jabatan', $emp->position?->name ?? 'Staf');
            return $emp;
        });

        return response()->json([
            'status' => 'success',
            'data' => $employees,
            'summary' => [
                'total' => $totalEmp,
                'aktif' => $activeEmp,
                'cuti' => $cutiEmp,
                'nonaktif' => $nonaktifEmp,
                'guru' => $totalGuru,
                'tendik' => $totalTendik,
                'tetap' => $tetapEmp,
                'honorer' => $honorerEmp,
            ],
        ]);
    }

    /**
     * Teachers list, sourced from the same table as the Super Admin KPI.
     */
    public function teachers(Request $request): JsonResponse
    {
        $query = Teacher::with(['employee.unit', 'employee.position']);

        $user = $request->user();
        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
            $query->whereHas('employee', fn ($employee) => $employee->whereIn('unit_id', $accessibleUnitIds));
        }

        if ($request->filled('unit_id') && $request->query('unit_id') !== 'all') {
            $query->whereHas('employee', fn ($employee) => $employee->where('unit_id', $request->query('unit_id')));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $operator = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($teacher) use ($search, $operator) {
                $teacher->where('full_name', $operator, "%{$search}%")
                    ->orWhere('employee_number', $operator, "%{$search}%")
                    ->orWhereHas('employee', fn ($employee) => $employee
                        ->where('nama_lengkap', $operator, "%{$search}%")
                        ->orWhere('niy', $operator, "%{$search}%"));
            });
        }

        $totalTeachers = (clone $query)->count();
        $activeTeachers = (clone $query)->whereHas('employee', fn ($e) => $e->whereRaw("LOWER(COALESCE(status, 'aktif')) IN ('aktif', 'active')"))->count();
        $tetapTeachers = (clone $query)->whereHas('employee', fn ($e) => $e->whereRaw("LOWER(COALESCE(status_pegawai, '')) LIKE '%tetap%'"))->count();
        $honorerTeachers = (clone $query)->whereHas('employee', fn ($e) => $e->whereRaw("LOWER(COALESCE(status_pegawai, '')) LIKE '%honorer%'"))->count();

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $teachers = $query->orderBy('full_name')->paginate($perPage);
        $teachers->through(fn (Teacher $teacher) => $this->serializeTeacher($teacher));

        return response()->json(array_merge($teachers->toArray(), [
            'summary' => [
                'total' => $totalTeachers,
                'aktif' => $activeTeachers,
                'tetap' => $tetapTeachers,
                'honorer' => $honorerTeachers,
            ],
        ]));
    }

    /**
     * Active students list (Read-Only).
     */
    public function students(Request $request): JsonResponse
    {
        $query = Student::with(['educationUnit', 'kelas'])->where('is_active', true);

        $user = $request->user();
        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
            $query->whereIn('unit_id', $accessibleUnitIds);
        }

        if ($request->filled('unit_id') && $request->query('unit_id') !== 'all') {
            $query->where('unit_id', $request->query('unit_id'));
        }

        $classId = $request->query('class_id') ?? $request->query('kelas_id');
        if ($classId && $classId !== 'all') {
            $query->where(function ($q) use ($classId) {
                $q->where('kelas_id', $classId)
                  ->orWhere('class_id', $classId);
            });
        }

        if ($request->filled('academic_year_id') && $request->query('academic_year_id') !== 'all') {
            $ayId = $request->query('academic_year_id');
            $activeYear = AcademicYear::find($ayId);
            $yearNum = $activeYear ? (int) substr($activeYear->name, 0, 4) : (int) $ayId;
            $query->where(function ($q) use ($ayId, $yearNum) {
                $q->where('tahun_masuk', $yearNum)
                  ->orWhereHas('kelas', fn ($k) => $k->where('tahun_ajaran_id', $ayId));
            });
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('nis', 'like', "%{$search}%")
                  ->orWhere('nisn', 'like', "%{$search}%");
            });
        }

        if ($request->filled('gender')) {
            $query->where('gender', $request->query('gender'));
        }

        $summaryRow = (clone $query)->toBase()->selectRaw("
            COUNT(*) as total_students,
            SUM(CASE WHEN gender IN ('male', 'L') THEN 1 ELSE 0 END) as total_male,
            SUM(CASE WHEN gender IN ('female', 'P') THEN 1 ELSE 0 END) as total_female,
            SUM(CASE WHEN is_active = true THEN 1 ELSE 0 END) as total_active
        ")->first();
        $totalStudents = (int) ($summaryRow->total_students ?? 0);
        $totalMale = (int) ($summaryRow->total_male ?? 0);
        $totalFemale = (int) ($summaryRow->total_female ?? 0);
        $totalActive = (int) ($summaryRow->total_active ?? 0);

        $perPage = (int) $request->query('per_page', 15);
        $students = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $students,
            'summary' => [
                'total' => $totalStudents,
                'male' => $totalMale,
                'female' => $totalFemale,
                'active' => $totalActive,
            ],
        ]);
    }

    /**
     * New students list.
     */
    public function newStudents(Request $request): JsonResponse
    {
        $unitScope = $this->resolveValidatedUnitFilters($request);
        $query = Student::with(['educationUnit', 'kelas'])
            ->where(function ($q) {
                $q->where('tahun_masuk', date('Y'))
                  ->orWhere('metadata->is_new_student', true);
            });

        if ($unitScope['unit_ids'] !== null) {
            $query->whereIn('unit_id', $unitScope['unit_ids']);
        }
        if ($request->filled('unit_id') && $request->query('unit_id') !== 'all') {
            $query->where('unit_id', $request->query('unit_id'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $operator = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $operator) {
                $q->where('full_name', $operator, "%{$search}%")
                  ->orWhere('nis', $operator, "%{$search}%")
                  ->orWhere('nisn', $operator, "%{$search}%");
            });
        }

        $summaryRow = (clone $query)->toBase()->selectRaw("
            COUNT(*) as total_new,
            SUM(CASE WHEN gender IN ('male', 'L') THEN 1 ELSE 0 END) as total_male,
            SUM(CASE WHEN gender IN ('female', 'P') THEN 1 ELSE 0 END) as total_female,
            SUM(CASE WHEN kelas_id IS NOT NULL OR class_id IS NOT NULL THEN 1 ELSE 0 END) as total_in_rombel
        ")->first();

        $perPage = min(max((int) $request->query('per_page', 15), 1), 500);
        $newStudents = $query->orderBy('full_name')->paginate($perPage);

        return response()->json(array_merge($newStudents->toArray(), [
            'summary' => [
                'total' => (int) ($summaryRow->total_new ?? 0),
                'male' => (int) ($summaryRow->total_male ?? 0),
                'female' => (int) ($summaryRow->total_female ?? 0),
                'in_rombel' => (int) ($summaryRow->total_in_rombel ?? 0),
            ],
        ]));
    }

    /**
     * Student mutations list.
     */
    public function studentMutations(Request $request): JsonResponse
    {
        $unitScope = $this->resolveValidatedUnitFilters($request);
        $query = Student::with(['educationUnit', 'kelas'])
            ->whereNotNull('metadata->mutasi_type');

        if ($unitScope['unit_ids'] !== null) {
            $query->whereIn('unit_id', $unitScope['unit_ids']);
        }
        if ($request->filled('unit_id') && $request->query('unit_id') !== 'all') {
            $query->where('unit_id', $request->query('unit_id'));
        }

        if ($request->filled('type')) {
            $query->where('metadata->mutasi_type', $request->query('type'));
        }

        $perPage = (int) $request->query('per_page', 15);
        $mutations = $query->paginate($perPage);

        return response()->json($mutations);
    }

    /**
     * Graduations & Alumni list.
     */
    public function graduations(Request $request): JsonResponse
    {
        $unitScope = $this->resolveValidatedUnitFilters($request);
        $query = Student::with(['educationUnit', 'kelas'])
            ->where('is_active', false);

        if ($unitScope['unit_ids'] !== null) {
            $query->whereIn('unit_id', $unitScope['unit_ids']);
        }
        if ($request->filled('unit_id') && $request->query('unit_id') !== 'all') {
            $query->where('unit_id', $request->query('unit_id'));
        }

        $perPage = (int) $request->query('per_page', 15);
        $graduations = $query->paginate($perPage);

        return response()->json($graduations);
    }

    /**
     * Alumni list.
     */
    public function alumni(Request $request): JsonResponse
    {
        $unitScope = $this->resolveValidatedUnitFilters($request);
        $query = Student::with(['educationUnit'])
            ->where(function ($q) {
                $q->where('is_active', false)
                  ->orWhere('metadata->is_alumni', true);
            });

        if ($unitScope['unit_ids'] !== null) {
            $query->whereIn('unit_id', $unitScope['unit_ids']);
        }
        if ($request->filled('unit_id') && $request->query('unit_id') !== 'all') {
            $query->where('unit_id', $request->query('unit_id'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where('full_name', 'like', "%{$search}%");
        }

        $perPage = (int) $request->query('per_page', 15);
        $alumni = $query->paginate($perPage);

        return response()->json($alumni);
    }

    /**
     * School Information & Announcements.
     */
    public function information(Request $request): JsonResponse
    {
        $query = PengumumanSekolah::where('status_aktif', true);
        $this->accessScope->scopeSchoolAnnouncements($query, $request->user(), true);

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $likeOp = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('judul_pengumuman', $likeOp, "%{$search}%");
        }

        $perPage = (int) $request->query('per_page', 12);
        $info = $query->latest()->paginate($perPage);

        return response()->json($info);
    }

    /**
     * Reports aggregation preview data.
     */
    public function reports(Request $request): JsonResponse
    {
        $unitScope = $this->resolveValidatedUnitFilters($request);
        $filters = [
            'unit_id' => $unitScope['unit_id'],
            'unit_ids' => $unitScope['unit_ids'],
            'academic_year_id' => $request->query('academic_year_id'),
            'period' => $request->query('period', 'year'),
        ];
        $overview = $this->service->getDashboardOverview($filters);
        $unitSummaries = $overview['unit_summaries'] ?? [];

        $reportsData = [
            'type' => $request->query('type', 'ringkasan'),
            'unit_id' => $filters['unit_id'],
            'generated_at' => now()->toIso8601String(),
            'total_records' => count($unitSummaries),
            'preview' => array_map(static fn (array $unit) => [
                'column_1' => $unit['name'] ?? '-',
                'column_2' => ($unit['pegawai_count'] ?? 0) . ' Pegawai',
                'column_3' => ($unit['guru_count'] ?? 0) . ' Guru',
                'column_4' => ($unit['siswa_aktif_count'] ?? 0) . ' Siswa',
            ], $unitSummaries),
        ];

        return response()->json([
            'status' => 'success',
            'data' => $reportsData,
        ]);
    }

    /**
     * Parents / Orang Tua list with summary stats.
     */
    public function parents(Request $request): JsonResponse
    {
        $restrictedUnitIds = $this->resolveRestrictedUnitIds($request);
        $baseQuery = ParentModel::query()
            ->when($restrictedUnitIds !== null, function ($q) use ($restrictedUnitIds) {
                $q->where(function ($sub) use ($restrictedUnitIds) {
                    $sub->whereHas('students', fn ($s) => $s->whereIn('unit_id', $restrictedUnitIds))
                        ->orWhereHas('studentsPivot', fn ($s) => $s->whereIn('unit_id', $restrictedUnitIds));
                });
            });

        $query = (clone $baseQuery)->with(['students.educationUnit', 'studentsPivot.educationUnit']);

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search) {
                $operator = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $q->where('full_name', $operator, "%{$search}%")
                  ->orWhere('nik', $operator, "%{$search}%")
                  ->orWhere('phone', $operator, "%{$search}%")
                  ->orWhere('email', $operator, "%{$search}%");
            });
        }

        $perPage = (int) $request->query('per_page', 15);
        $parents = $query->paginate($perPage);
        $parents->through(function (ParentModel $parent) use ($restrictedUnitIds) {
            $children = $parent->students
                ->concat($parent->studentsPivot)
                ->unique('id')
                ->when($restrictedUnitIds !== null, fn ($c) => $c->filter(
                    fn ($s) => in_array($s->unit_id ?? $s->education_unit_id, $restrictedUnitIds, true)
                ))
                ->values();
            $parent->setRelation('students', $children);
            $parent->unsetRelation('studentsPivot');

            return $parent;
        });

        $totalParents = (clone $baseQuery)->count();
        $totalFather = (clone $baseQuery)->whereNotNull('father_nik')->where('father_nik', '!=', '')->count();
        $totalMother = (clone $baseQuery)->whereNotNull('mother_nik')->where('mother_nik', '!=', '')->count();
        $totalGuardian = (clone $baseQuery)->whereNull('father_nik')->whereNull('mother_nik')->count();

        return response()->json([
            'status' => 'success',
            'data' => $parents,
            'summary' => [
                'total' => $totalParents,
                'father' => $totalFather,
                'mother' => $totalMother,
                'guardian' => $totalGuardian,
            ],
        ]);
    }

    /**
     * Kelas list with summary stats.
     */
    public function classes(Request $request): JsonResponse
    {
        $query = Kelas::with(['waliKelas', 'unitPendidikan', 'siswa', 'siswaLegacy']);

        $user = $request->user();
        $scopedUnitIds = null;
        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $scopedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
            $query->whereIn('unit_pendidikan_id', $scopedUnitIds);
        }

        if ($request->filled('unit_id') && $request->query('unit_id') !== 'all') {
            $this->assertResourceUnitAccess($request->query('unit_id'));
            $query->where('unit_pendidikan_id', $request->query('unit_id'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where('nama_kelas', 'like', "%{$search}%");
        }

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $status = strtolower((string) $request->query('status'));
            $query->where(function ($kelas) use ($status) {
                $kelas->whereRaw('LOWER(status) = ?', [$status]);
                if ($status === 'aktif') {
                    $kelas->orWhereNull('status');
                }
            });
        }

        $perPage = (int) $request->query('per_page', 15);
        $classes = $query->paginate($perPage);
        $classes->through(fn (Kelas $kelas) => $this->serializeKelas($kelas));

        $summaryQuery = Kelas::query();
        if ($scopedUnitIds !== null) {
            $summaryQuery->whereIn('unit_pendidikan_id', $scopedUnitIds);
        }
        $totalKelas = (clone $summaryQuery)->count();
        $totalAktif = (clone $summaryQuery)->where(function ($q) {
            $q->whereRaw('LOWER(status) = ?', ['aktif'])->orWhereNull('status');
        })->count();
        $totalNonaktif = max(0, $totalKelas - $totalAktif);

        return response()->json([
            'status' => 'success',
            'data' => $classes,
            'summary' => [
                'total' => $totalKelas,
                'aktif' => $totalAktif,
                'nonaktif' => $totalNonaktif,
            ],
        ]);
    }

    /**
     * Rombel list with summary stats.
     */
    public function rombel(Request $request): JsonResponse
    {
        $query = Kelas::with(['waliKelas', 'unitPendidikan', 'siswa', 'siswaLegacy']);

        $user = $request->user();
        $scopedUnitIds = null;
        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $scopedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
            $query->whereIn('unit_pendidikan_id', $scopedUnitIds);
        }

        if ($request->filled('unit_id') && $request->query('unit_id') !== 'all') {
            $this->assertResourceUnitAccess($request->query('unit_id'));
            $query->where('unit_pendidikan_id', $request->query('unit_id'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where('nama_kelas', 'like', "%{$search}%");
        }

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $status = strtolower((string) $request->query('status'));
            $query->where(function ($kelas) use ($status) {
                $kelas->whereRaw('LOWER(status) = ?', [$status]);
                if ($status === 'aktif') {
                    $kelas->orWhereNull('status');
                }
            });
        }

        $perPage = (int) $request->query('per_page', 15);
        $rombel = $query->paginate($perPage);
        $rombel->through(fn (Kelas $kelas) => $this->serializeKelas($kelas));

        $summaryQuery = Kelas::query();
        if ($scopedUnitIds !== null) {
            $summaryQuery->whereIn('unit_pendidikan_id', $scopedUnitIds);
        }
        $totalRombel = (clone $summaryQuery)->count();
        $totalAktif = (clone $summaryQuery)->where(function ($q) {
            $q->whereRaw('LOWER(status) = ?', ['aktif'])->orWhereNull('status');
        })->count();
        $totalKapasitas = (int) (clone $summaryQuery)->sum('kapasitas');
        $totalTerisi = (int) Student::where('is_active', true)
            ->when($scopedUnitIds !== null, fn ($q) => $q->whereIn('unit_id', $scopedUnitIds))
            ->where(fn ($student) => $student->whereNotNull('kelas_id')->orWhereNotNull('class_id'))
            ->count();

        return response()->json([
            'status' => 'success',
            'data' => $rombel,
            'summary' => [
                'total' => $totalRombel,
                'aktif' => $totalAktif,
                'kapasitas' => $totalKapasitas > 0 ? $totalKapasitas : ($totalRombel * 30),
                'terisi' => $totalTerisi,
            ],
        ]);
    }

    /**
    /**
     * Assert that the authenticated user has authorization to view a resource
     * in the given education unit.
     */
    protected function assertResourceUnitAccess(?string $unitId): void
    {
        $user = request()->user();
        if (! $user || $this->accessScope->hasCrossUnitScope($user)) {
            return;
        }

        if (! $unitId) {
            abort(403, 'Akses ditolak: Unit data tidak valid.');
        }

        $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
        abort_unless(
            $accessibleUnitIds->contains($unitId),
            403,
            'Akses ditolak: Data berada di luar cakupan unit pendidikan Anda.'
        );
    }

    /**
     * Employee detail.
     */
    public function employeeDetail(string $id): JsonResponse
    {
        $employee = Employee::with(['unit', 'position', 'division'])->findOrFail($id);
        $this->assertResourceUnitAccess($employee->unit_id);

        return response()->json(['status' => 'success', 'data' => $employee]);
    }

    /**
     * Teacher detail.
     */
    public function teacherDetail(string $id): JsonResponse
    {
        $teacher = Teacher::with(['employee.unit', 'employee.position'])->findOrFail($id);
        $this->assertResourceUnitAccess($teacher->employee?->unit_id ?? $teacher->education_unit_id);

        return response()->json(['status' => 'success', 'data' => $this->serializeTeacher($teacher)]);
    }

    /**
     * Student detail.
     */
    public function studentDetail(string $id): JsonResponse
    {
        $student = Student::with(['educationUnit', 'kelas.waliKelas', 'parent'])->findOrFail($id);
        $this->assertResourceUnitAccess($student->unit_id ?? $student->education_unit_id);

        return response()->json(['status' => 'success', 'data' => $student]);
    }

    /**
     * Parent detail.
     */
    public function parentDetail(string $id): JsonResponse
    {
        $parent = ParentModel::with([
            'students.educationUnit',
            'students.kelas',
            'studentsPivot.educationUnit',
            'studentsPivot.kelas',
        ])->findOrFail($id);
        $children = $parent->students
            ->concat($parent->studentsPivot)
            ->unique('id')
            ->values();

        $user = request()->user();
        if ($user && ! $this->accessScope->hasGlobalScope($user)) {
            $accessibleUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id');
            $hasCommonUnit = $children->some(fn ($c) => $accessibleUnitIds->contains($c->unit_id ?? $c->education_unit_id));
            abort_unless($hasCommonUnit, 403, 'Akses ditolak: Data wali murid berada di luar cakupan unit Anda.');
        }

        $parent->setRelation('students', $children);
        $parent->unsetRelation('studentsPivot');

        return response()->json(['status' => 'success', 'data' => $parent]);
    }

    /**
     * Alumni detail.
     */
    public function alumniDetail(string $id): JsonResponse
    {
        $alumni = Student::with(['educationUnit', 'kelas'])->findOrFail($id);
        $this->assertResourceUnitAccess($alumni->unit_id ?? $alumni->education_unit_id);

        return response()->json(['status' => 'success', 'data' => $alumni]);
    }

    /**
     * Class detail.
     */
    public function classDetail(string $id): JsonResponse
    {
        $class = Kelas::with(['waliKelas', 'unitPendidikan', 'siswa', 'siswaLegacy'])->findOrFail($id);
        $this->assertResourceUnitAccess($class->unit_pendidikan_id);
        $class = $this->serializeKelas($class);

        return response()->json(['status' => 'success', 'data' => $class]);
    }

    /**
     * Rombel detail.
     */
    public function rombelDetail(string $id): JsonResponse
    {
        $rombel = Kelas::with(['waliKelas', 'unitPendidikan', 'siswa', 'siswaLegacy'])->findOrFail($id);
        $this->assertResourceUnitAccess($rombel->unit_pendidikan_id);
        $rombel = $this->serializeKelas($rombel);

        return response()->json(['status' => 'success', 'data' => $rombel]);
    }

    private function serializeKelas(Kelas $kelas): Kelas
    {
        $students = $kelas->siswa
            ->concat($kelas->siswaLegacy)
            ->unique('id')
            ->values();
        $kelas->setRelation('students', $students);
        $kelas->unsetRelation('siswa');
        $kelas->unsetRelation('siswaLegacy');
        $kelas->setAttribute('students_count', $students->count());

        return $kelas;
    }

    /**
     * Get organizational structure per unit (or all units).
     */
    public function structure(Request $request): JsonResponse
    {
        $unitScope = $this->resolveValidatedUnitFilters($request);
        $data = $this->service->getUnitStructure($unitScope['unit_id'], $unitScope['unit_ids']);

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    /**
     * Get organizational structure for a specific unit.
     */
    public function unitStructure(string $id): JsonResponse
    {
        $this->assertResourceUnitAccess($id);
        $data = $this->service->getUnitStructure($id);

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    private function serializeTeacher(Teacher $teacher): array
    {
        $employee = $teacher->employee;

        return [
            'id' => $teacher->id,
            'niy' => $employee?->niy ?? $teacher->employee_number,
            'nik' => $employee?->nik,
            'nama_lengkap' => $employee?->nama_lengkap ?? $teacher->full_name,
            'jenis_kelamin' => $employee?->jenis_kelamin,
            'unit' => $employee?->unit,
            'position' => $employee?->position,
            'jabatan' => $employee?->position?->name ?? 'Guru',
            'status_pegawai' => $employee?->status_pegawai,
            'status' => $employee?->status ?? 'Aktif',
            'no_hp' => $employee?->no_hp ?? $teacher->phone,
            'email' => $employee?->email ?? $teacher->email,
            'alamat' => $employee?->alamat,
            'tanggal_masuk' => $employee?->tanggal_masuk ?? $teacher->join_date,
        ];
    }
}
