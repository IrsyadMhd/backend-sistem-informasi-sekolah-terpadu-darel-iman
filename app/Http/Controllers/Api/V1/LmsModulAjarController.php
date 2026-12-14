<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SimpanModulAjarRequest;
use App\Http\Requests\V1\UbahModulAjarRequest;
use App\Http\Resources\V1\LmsModulAjarResource;
use App\Models\AcademicYear;
use App\Models\CapaianPembelajaran;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\MasterKurikulum;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TujuanPembelajaran;
use App\Models\User;
use App\Services\AccessScopeService;
use App\Services\LmsModulAjarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LmsModulAjarController extends Controller
{
    public function __construct(
        protected LmsModulAjarService $modulAjarService,
        protected AccessScopeService $accessScope
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorizeView($request->user());

        $filters = [
            'search' => $request->query('search'),
            'unit_pendidikan_id' => $request->query('unit_pendidikan_id'),
            'tahun_ajaran_id' => $request->query('tahun_ajaran_id'),
            'semester_id' => $request->query('semester_id'),
            'kurikulum_id' => $request->query('kurikulum_id'),
            'mata_pelajaran_id' => $request->query('mata_pelajaran_id'),
            'guru_id' => $request->query('guru_id'),
            'kelas_id' => $request->query('kelas_id'),
            'fase' => $request->query('fase'),
            'status' => $request->query('status'),
            'dengan_sampah' => $request->query('dengan_sampah'),
        ];

        $user = $request->user();
        if ($this->isTeacher($user)) {
            $filters['guru_id'] = $this->teacherEmployeeId($user);
            $employee = Employee::query()->where('user_id', $user->id)->first();
            if ($employee && $employee->unit_id) {
                if (! empty($filters['unit_pendidikan_id']) && $filters['unit_pendidikan_id'] !== $employee->unit_id) {
                    abort(403, 'Akses ditolak: Unit pendidikan di luar cakupan wewenang Anda.');
                }
                $filters['unit_pendidikan_id'] = $employee->unit_id;
            }
        } elseif (! $this->canAccessAllUnits($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if (! empty($filters['unit_pendidikan_id'])) {
                abort_unless(in_array($filters['unit_pendidikan_id'], $allowedUnitIds, true), 403, 'Akses ditolak: Unit pendidikan di luar cakupan wewenang Anda.');
            } else {
                $filters['unit_ids'] = $allowedUnitIds;
            }
        }

        $perPage = (int) $request->query('per_page', 15);
        $orderBy = (string) $request->query('order_by', 'created_at');
        $orderDir = (string) $request->query('order_dir', 'desc');

        $moduls = $this->modulAjarService->dapatkanDaftar($filters, $perPage, $orderBy, $orderDir);

        $statsFilters = [];
        if ($this->isTeacher($user)) {
            $statsFilters['guru_id'] = $this->teacherEmployeeId($user);
            $employee = Employee::query()->where('user_id', $user->id)->first();
            if ($employee && $employee->unit_id) {
                $statsFilters['unit_pendidikan_id'] = $employee->unit_id;
            }
        } elseif (! empty($filters['unit_pendidikan_id'])) {
            $statsFilters['unit_pendidikan_id'] = $filters['unit_pendidikan_id'];
        } elseif (! empty($filters['unit_ids'])) {
            $statsFilters['unit_ids'] = $filters['unit_ids'];
        }
        if (! empty($filters['tahun_ajaran_id'])) {
            $statsFilters['tahun_ajaran_id'] = $filters['tahun_ajaran_id'];
        }
        if (! empty($filters['semester_id'])) {
            $statsFilters['semester_id'] = $filters['semester_id'];
        }
        if (! empty($filters['mata_pelajaran_id'])) {
            $statsFilters['mata_pelajaran_id'] = $filters['mata_pelajaran_id'];
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar data Modul Ajar berhasil dimuat.',
            'data' => LmsModulAjarResource::collection($moduls),
            'meta' => [
                'current_page' => $moduls->currentPage(),
                'from' => $moduls->firstItem(),
                'last_page' => $moduls->lastPage(),
                'per_page' => $moduls->perPage(),
                'to' => $moduls->lastItem(),
                'total' => $moduls->total(),
            ],
            'statistik' => $this->modulAjarService->dapatkanStatistik($statsFilters),
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeView($user);

        $filters = [];
        $requestedUnitId = $request->query('unit_pendidikan_id');
        if ($this->isTeacher($user)) {
            $filters['guru_id'] = $this->teacherEmployeeId($user);
            $employee = Employee::query()->where('user_id', $user->id)->first();
            if ($employee && $employee->unit_id) {
                if (! empty($requestedUnitId) && $requestedUnitId !== $employee->unit_id) {
                    abort(403, 'Akses ditolak: Unit pendidikan di luar cakupan wewenang Anda.');
                }
                $filters['unit_pendidikan_id'] = $employee->unit_id;
            }
        } elseif (! $this->canAccessAllUnits($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if (! empty($requestedUnitId)) {
                abort_unless(in_array($requestedUnitId, $allowedUnitIds, true), 403, 'Akses ditolak: Unit pendidikan di luar cakupan wewenang Anda.');
                $filters['unit_pendidikan_id'] = $requestedUnitId;
            } else {
                $filters['unit_ids'] = $allowedUnitIds;
            }
        } elseif (! empty($requestedUnitId)) {
            $filters['unit_pendidikan_id'] = $requestedUnitId;
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Statistik Modul Ajar berhasil dimuat.',
            'data' => $this->modulAjarService->dapatkanStatistik($filters),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $this->authorizeView($request->user());

        $learningContext = $request->only([
            'unit_pendidikan_id',
            'tahun_ajaran_id',
            'kurikulum_id',
            'mata_pelajaran_id',
        ]);

        $user = $request->user();
        $isTeacher = $this->isTeacher($user);
        $canAccessAll = $this->canAccessAllUnits($user);

        if ($isTeacher) {
            $employeeId = $this->teacherEmployeeId($user);
            $employee = Employee::query()->where('id', $employeeId)->first();
            $teacherUnitId = $employee?->unit_id;
            if (empty($learningContext['unit_pendidikan_id']) && $teacherUnitId) {
                $learningContext['unit_pendidikan_id'] = $teacherUnitId;
            }

            $units = EducationUnit::where('id', $teacherUnitId)->select('id', 'name', 'code')->get();
            if ($units->isEmpty()) {
                $units = $this->accessScope->accessibleEducationUnits($user)->select('id', 'name', 'code')->get();
            }

            $kurikulums = MasterKurikulum::query()
                ->select('id', 'nama_kurikulum', 'kode_kurikulum')
                ->where('status', true)
                ->when($teacherUnitId, fn ($query, $uId) => $query->where('unit_pendidikan_id', $uId))
                ->when($learningContext['tahun_ajaran_id'] ?? null, fn ($query, $yearId) => $query->where('tahun_ajaran_id', $yearId))
                ->get();

            $scheduleMapelIds = $this->accessScope->accessibleSchedules($user)
                ->pluck('subject_id')
                ->filter()
                ->unique()
                ->all();
            $assignedMapelIds = Subject::query()
                ->where('guru_pengampu_id', $employeeId)
                ->pluck('id')
                ->all();
            $allowedMapelIds = array_values(array_unique(array_merge($scheduleMapelIds, $assignedMapelIds)));

            if (! empty($allowedMapelIds)) {
                $subjects = Subject::query()
                    ->with('unitPendidikan:id,name,code')
                    ->select('id', 'nama_mapel', 'kode_mapel', 'name', 'code', 'unit_pendidikan_id')
                    ->where('status', true)
                    ->whereIn('id', $allowedMapelIds)
                    ->get();
            } elseif ($teacherUnitId) {
                $subjects = Subject::query()
                    ->with('unitPendidikan:id,name,code')
                    ->select('id', 'nama_mapel', 'kode_mapel', 'name', 'code', 'unit_pendidikan_id')
                    ->where('status', true)
                    ->where('unit_pendidikan_id', $teacherUnitId)
                    ->get();
            } else {
                $subjects = collect([]);
            }

            $teachers = Employee::query()
                ->select('id', 'nama_lengkap', 'niy', 'nik')
                ->where('id', $employeeId)
                ->get();

            $classes = $this->accessScope->accessibleRombels($user)
                ->select('id', 'nama_kelas', 'kode_kelas')
                ->get();
        } elseif (! $canAccessAll) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            $targetUnitId = $learningContext['unit_pendidikan_id'] ?? null;
            $effectiveUnitIds = ($targetUnitId && in_array($targetUnitId, $allowedUnitIds, true))
                ? [$targetUnitId]
                : $allowedUnitIds;

            $units = EducationUnit::whereIn('id', $allowedUnitIds)->select('id', 'name', 'code')->get();

            $kurikulums = MasterKurikulum::query()
                ->select('id', 'nama_kurikulum', 'kode_kurikulum')
                ->where('status', true)
                ->whereIn('unit_pendidikan_id', $effectiveUnitIds)
                ->when($learningContext['tahun_ajaran_id'] ?? null, fn ($query, $yearId) => $query->where('tahun_ajaran_id', $yearId))
                ->get();

            $subjects = Subject::query()
                ->with('unitPendidikan:id,name,code')
                ->select('id', 'nama_mapel', 'kode_mapel', 'name', 'code', 'unit_pendidikan_id')
                ->where('status', true)
                ->whereIn('unit_pendidikan_id', $effectiveUnitIds)
                ->when($learningContext['kurikulum_id'] ?? null, fn ($query, $curriculumId) => $query->where('kurikulum_id', $curriculumId))
                ->get();

            $teachers = Employee::query()
                ->select('id', 'nama_lengkap', 'niy', 'nik')
                ->whereIn('unit_id', $effectiveUnitIds)
                ->get();

            $classes = Kelas::query()
                ->select('id', 'nama_kelas', 'kode_kelas')
                ->whereIn('unit_pendidikan_id', $effectiveUnitIds)
                ->when($learningContext['tahun_ajaran_id'] ?? null, fn ($query, $yearId) => $query->where('tahun_ajaran_id', $yearId))
                ->when($request->query('semester_id'), fn ($query, $semesterId) => $query->where('semester_id', $semesterId))
                ->get();
        } else {
            $targetUnitId = $learningContext['unit_pendidikan_id'] ?? null;
            $units = EducationUnit::select('id', 'name', 'code')->get();

            $kurikulums = MasterKurikulum::query()
                ->select('id', 'nama_kurikulum', 'kode_kurikulum')
                ->where('status', true)
                ->when($targetUnitId, fn ($query, $unitId) => $query->where('unit_pendidikan_id', $unitId))
                ->when($learningContext['tahun_ajaran_id'] ?? null, fn ($query, $yearId) => $query->where('tahun_ajaran_id', $yearId))
                ->get();

            $subjects = Subject::query()
                ->with('unitPendidikan:id,name,code')
                ->select('id', 'nama_mapel', 'kode_mapel', 'name', 'code', 'unit_pendidikan_id')
                ->where('status', true)
                ->when($targetUnitId, fn ($query, $unitId) => $query->where('unit_pendidikan_id', $unitId))
                ->when($learningContext['kurikulum_id'] ?? null, fn ($query, $curriculumId) => $query->where('kurikulum_id', $curriculumId))
                ->get();

            $teachers = Employee::query()
                ->select('id', 'nama_lengkap', 'niy', 'nik')
                ->when($targetUnitId, fn ($query, $unitId) => $query->where('unit_id', $unitId))
                ->get();
            if ($teachers->isEmpty()) {
                $teachers = Teacher::select('id', 'full_name as nama_lengkap', 'employee_number as niy')->get();
            }

            $classes = Kelas::query()
                ->select('id', 'nama_kelas', 'kode_kelas')
                ->when($targetUnitId, fn ($query, $unitId) => $query->where('unit_pendidikan_id', $unitId))
                ->when($learningContext['tahun_ajaran_id'] ?? null, fn ($query, $yearId) => $query->where('tahun_ajaran_id', $yearId))
                ->when($request->query('semester_id'), fn ($query, $semesterId) => $query->where('semester_id', $semesterId))
                ->get();
        }

        $years = AcademicYear::select('id', 'name')->get()->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
                'tahun' => $item->name,
            ];
        });

        $semesters = Semester::query()
            ->select('id', 'name')
            ->when($learningContext['tahun_ajaran_id'] ?? null, fn ($query, $yearId) => $query->where('academic_year_id', $yearId))
            ->get()
            ->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
                'nama' => $item->name,
            ];
        });

        $cps = CapaianPembelajaran::query()
            ->select('id', 'kode_cp', 'nama_cp', 'fase')
            ->filter($learningContext)
            ->where('status', true)
            ->get();
        $tps = TujuanPembelajaran::query()
            ->select('id', 'kode_tp', 'nama_tp')
            ->where('status', true)
            ->whereHas('capaianPembelajaran', function ($query) use ($learningContext) {
                $query->filter($learningContext)->where('status', true);
            })
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'education_units' => $units,
                'kurikulums' => $kurikulums,
                'subjects' => $subjects,
                'teachers' => $teachers,
                'classes' => $classes,
                'academic_years' => $years,
                'semesters' => $semesters,
                'capaian_pembelajaran' => $cps,
                'tujuan_pembelajaran' => $tps,
                'fases' => ['Fase A', 'Fase B', 'Fase C', 'Fase D', 'Fase E', 'Fase F'],
                'statuses' => ['Draft', 'Review', 'Publish', 'Arsip'],
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorizeView(request()->user());

        $modul = $this->modulAjarService->cariBerdasarkanId($id);
        if (! $modul) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data Modul Ajar tidak ditemukan.',
            ], 404);
        }

        $this->assertCanViewModule(request()->user(), $modul);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail data Modul Ajar berhasil dimuat.',
            'data' => new LmsModulAjarResource($modul),
        ]);
    }

    public function store(SimpanModulAjarRequest $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeManage($user, 'create');
        $data = $request->validated();

        if ($this->isTeacher($user)) {
            $employeeId = $this->teacherEmployeeId($user);
            if (! empty($request->input('guru_id')) && $request->input('guru_id') !== $employeeId) {
                abort(403, 'Akses ditolak: Anda tidak dapat membuat Modul Ajar untuk guru lain.');
            }
            $data['guru_id'] = $employeeId;

            $employee = Employee::query()->where('id', $employeeId)->first();
            if ($employee && $employee->unit_id) {
                $data['unit_pendidikan_id'] = $employee->unit_id;
            }

            $this->assertTeacherAssignment($user, $data['kelas_id'] ?? null, $data['mata_pelajaran_id'] ?? null, $data['unit_pendidikan_id'] ?? null);
        }

        $modul = $this->modulAjarService->simpan($data);

        return response()->json([
            'status' => 'success',
            'message' => 'Modul Ajar berhasil dibuat.',
            'data' => new LmsModulAjarResource($modul),
        ], 201);
    }

    public function update(UbahModulAjarRequest $request, string $id): JsonResponse
    {
        $user = $request->user();
        $this->authorizeManage($user, 'edit');

        $modul = $this->modulAjarService->cariBerdasarkanId($id);
        if (! $modul) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data Modul Ajar tidak ditemukan.',
            ], 404);
        }

        $data = $request->validated();

        if ($this->isTeacher($user)) {
            $employeeId = $this->teacherEmployeeId($user);
            abort_unless($modul->guru_id === $employeeId, 403, 'Akses ditolak: Modul Ajar milik guru lain.');
            if (! empty($request->input('guru_id')) && $request->input('guru_id') !== $employeeId) {
                abort(403, 'Akses ditolak: Anda tidak dapat mengubah kepemilikan guru Modul Ajar.');
            }
            $data['guru_id'] = $employeeId;
            $kelasId = $data['kelas_id'] ?? $modul->kelas_id;
            $mapelId = $data['mata_pelajaran_id'] ?? $modul->mata_pelajaran_id;
            $this->assertTeacherAssignment($user, $kelasId, $mapelId);
        } elseif (! $this->canAccessAllUnits($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if ($modul->unit_pendidikan_id) {
                abort_unless(in_array($modul->unit_pendidikan_id, $allowedUnitIds, true), 403, 'Akses ditolak: Modul Ajar berada di luar cakupan unit Anda.');
            }
            if (! empty($data['unit_pendidikan_id'])) {
                abort_unless(in_array($data['unit_pendidikan_id'], $allowedUnitIds, true), 403, 'Akses ditolak: Unit pendidikan tujuan di luar cakupan wewenang Anda.');
            }
        }

        $modul = $this->modulAjarService->ubah($id, $data);

        return response()->json([
            'status' => 'success',
            'message' => 'Modul Ajar berhasil diperbarui.',
            'data' => new LmsModulAjarResource($modul),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $user = request()->user();
        $this->authorizeManage($user, 'delete');

        $modul = $this->modulAjarService->cariBerdasarkanId($id);
        if (! $modul) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data Modul Ajar tidak ditemukan.',
            ], 404);
        }

        if ($this->isTeacher($user)) {
            $employeeId = $this->teacherEmployeeId($user);
            abort_unless($modul->guru_id === $employeeId, 403, 'Akses ditolak: Modul Ajar milik guru lain.');
        } elseif (! $this->canAccessAllUnits($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if ($modul->unit_pendidikan_id) {
                abort_unless(in_array($modul->unit_pendidikan_id, $allowedUnitIds, true), 403, 'Akses ditolak: Modul Ajar berada di luar cakupan unit Anda.');
            }
        }

        $deleted = $this->modulAjarService->hapus($id);
        if (! $deleted) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data Modul Ajar gagal dihapus atau tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Modul Ajar berhasil dihapus (soft delete).',
        ]);
    }

    public function restore(string $id): JsonResponse
    {
        $user = request()->user();
        $this->authorizeManage($user, 'restore');

        $modul = $this->modulAjarService->cariBerdasarkanIdDenganSampah($id);
        if (! $modul) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memulihkan Modul Ajar atau data tidak ditemukan.',
            ], 404);
        }

        if ($this->isTeacher($user)) {
            $employeeId = $this->teacherEmployeeId($user);
            abort_unless($modul->guru_id === $employeeId, 403, 'Akses ditolak: Modul Ajar milik guru lain.');
        }

        $restored = $this->modulAjarService->pulihkan($id);
        if (! $restored) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memulihkan Modul Ajar atau data tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Modul Ajar berhasil dipulihkan.',
        ]);
    }

    public function publish(string $id): JsonResponse
    {
        $user = request()->user();
        $this->authorizeManage($user, 'edit');

        $modul = $this->modulAjarService->cariBerdasarkanId($id);
        if (! $modul) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mempublikasikan Modul Ajar.',
            ], 404);
        }

        if ($this->isTeacher($user)) {
            $employeeId = $this->teacherEmployeeId($user);
            abort_unless($modul->guru_id === $employeeId, 403, 'Akses ditolak: Modul Ajar milik guru lain.');
        }

        $modul = $this->modulAjarService->publikasikan($id);
        if (! $modul) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mempublikasikan Modul Ajar.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Modul Ajar berhasil dipublikasikan.',
            'data' => new LmsModulAjarResource($modul),
        ]);
    }

    public function duplicate(string $id): JsonResponse
    {
        $user = request()->user();
        $this->authorizeManage($user, 'create');

        $modul = $this->modulAjarService->cariBerdasarkanId($id);
        if (! $modul) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menduplikasi Modul Ajar.',
            ], 404);
        }

        if ($this->isTeacher($user)) {
            $employeeId = $this->teacherEmployeeId($user);
            abort_unless($modul->guru_id === $employeeId, 403, 'Akses ditolak: Modul Ajar milik guru lain.');
        }

        $modul = $this->modulAjarService->duplikasi($id);
        if (! $modul) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menduplikasi Modul Ajar.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Modul Ajar berhasil diduplikasi.',
            'data' => new LmsModulAjarResource($modul),
        ], 201);
    }

    public function revisions(string $id): JsonResponse
    {
        $this->authorizeView(request()->user());
        $modul = $this->modulAjarService->cariBerdasarkanId($id);
        if (! $modul) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data Modul Ajar tidak ditemukan.',
            ], 404);
        }

        $this->assertCanViewModule(request()->user(), $modul);

        return response()->json([
            'status' => 'success',
            'message' => 'Riwayat revisi Modul Ajar berhasil dimuat.',
            'data' => $modul->revisions,
        ]);
    }

    public function exportExcel(Request $request)
    {
        $this->authorizeView($request->user());
        $filters = $this->isTeacher($request->user())
            ? ['guru_id' => $this->teacherEmployeeId($request->user())]
            : [];
        $moduls = $this->modulAjarService->dapatkanDaftar($filters, 500);
        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename=Modul_Ajar_'.date('Y-m-d').'.csv',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $columns = ['Kode Modul', 'Judul Modul', 'Mata Pelajaran', 'Guru Pengampu', 'Kelas', 'Fase', 'Status', 'Versi'];

        $callback = function () use ($moduls, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($moduls as $m) {
                fputcsv($file, [
                    $m->kode_modul,
                    $m->judul_modul,
                    $m->subject->nama_mapel ?? $m->subject->name ?? '',
                    $m->guru->nama_lengkap ?? $m->guru->name ?? '',
                    $m->kelas->nama_kelas ?? $m->kelas->name ?? '',
                    $m->fase,
                    $m->status,
                    $m->versi,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function exportPdf(Request $request, string $id)
    {
        $this->authorizeView($request->user());
        $modul = $this->modulAjarService->cariBerdasarkanId($id);
        if (! $modul) {
            return response()->json(['status' => 'error', 'message' => 'Modul Ajar tidak ditemukan.'], 404);
        }

        $this->assertCanViewModule($request->user(), $modul);

        return response()->json([
            'status' => 'success',
            'message' => 'Dokumen PDF Modul Ajar berhasil dicetak.',
            'data' => [
                'document_title' => 'MODUL AJAR (RPP DIGITAL) - '.$modul->judul_modul,
                'modul' => new LmsModulAjarResource($modul),
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        $this->authorizeManage($request->user(), 'import');

        return response()->json([
            'status' => 'error',
            'message' => 'Import data Modul Ajar belum tersedia.',
        ], 501);
    }

    private function authorizeView(User $user): void
    {
        abort_unless(
            $this->canAccessAllUnits($user)
            || $user->hasAnyPermission([
                'academic.view',
                'academic.view_any',
                'pembelajaran.kurikulum.view',
                'pembelajaran.materi',
                'teacher.material.view',
            ])
            || $user->hasAnyRole([
                'Guru',
                'guru',
                'Guru Mata Pelajaran',
                'guru_mata_pelajaran',
                'Kepala Sekolah',
                'kepala_sekolah',
                'Waka Kurikulum',
                'waka_kurikulum',
                'Waka Kesiswaan',
                'waka_kesiswaan',
                'Wakil Kesiswaan',
                'wakil_kesiswaan',
                'Tata Usaha',
                'tata_usaha',
            ]),
            403
        );
    }

    private function authorizeManage(User $user, string $action): void
    {
        if ($this->canAccessAllUnits($user) || $user->hasAnyPermission(["pembelajaran.kurikulum.{$action}"])) {
            return;
        }

        if ($this->isTeacher($user)) {
            $teacherPermMap = [
                'create' => 'teacher.material.create',
                'edit' => 'teacher.material.update',
                'delete' => 'teacher.material.delete',
                'restore' => 'teacher.material.update',
                'force_delete' => 'teacher.material.delete',
            ];
            $perm = $teacherPermMap[$action] ?? null;
            if ($user->hasRole(['Guru', 'guru', 'Guru Mata Pelajaran', 'guru_mata_pelajaran']) || ($perm && $user->hasPermissionTo($perm))) {
                return;
            }
        }

        abort(403, 'Akses ditolak: Anda tidak memiliki izin untuk mengelola Modul Ajar.');
    }

    private function assertTeacherAssignment(User $user, ?string $kelasId, ?string $mataPelajaranId, ?string $unitId = null): void
    {
        if ($this->canAccessAllUnits($user)) {
            return;
        }

        if ($unitId) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if (! empty($allowedUnitIds)) {
                abort_unless(in_array($unitId, $allowedUnitIds, true), 403, 'Akses ditolak: Unit pendidikan di luar cakupan akses Anda.');
            }
        }

        if ($kelasId) {
            $allowedKelasIds = $this->accessScope->accessibleRombels($user)->pluck('id')->all();
            abort_unless(in_array($kelasId, $allowedKelasIds, true), 403, 'Akses ditolak: Rombel di luar penugasan mengajar Anda.');
        }

        if ($mataPelajaranId) {
            $allowedMapelIds = $this->accessScope->accessibleSchedules($user)->pluck('subject_id')->filter()->unique()->all();
            if (! empty($allowedMapelIds)) {
                abort_unless(in_array($mataPelajaranId, $allowedMapelIds, true), 403, 'Akses ditolak: Mata pelajaran di luar penugasan mengajar Anda.');
            }
        }
    }

    private function canAccessAllUnits(User $user): bool
    {
        return $user->hasAnyRole([
            'Super Admin',
            'super_admin',
            'Yayasan',
            'Ketua Yayasan',
            'ketua_yayasan',
            'sekretaris_yayasan',
            'Sekretaris Yayasan',
            'bendahara_yayasan',
            'Bendahara Yayasan',
            'pengurus_yayasan',
            'Pengurus Yayasan',
            'Kepala Bidang Pendidikan',
            'Divisi Pendidikan',
            'divisi_pendidikan',
            'Divisi Kurikulum',
            'Admin',
            'admin',
        ]);
    }

    private function isTeacher(User $user): bool
    {
        if ($this->canAccessAllUnits($user) || $user->hasAnyRole(['Admin Unit', 'admin_unit', 'Admin Sekolah', 'admin_sekolah', 'Kepala Sekolah', 'kepala_sekolah', 'Waka Kurikulum', 'waka_kurikulum', 'Waka Kesiswaan', 'waka_kesiswaan', 'Wakil Kesiswaan', 'wakil_kesiswaan', 'Tata Usaha', 'tata_usaha'])) {
            return false;
        }

        return $user->hasAnyRole([
            'Guru',
            'guru',
            'Guru Mata Pelajaran',
            'guru_mata_pelajaran',
            'Wali Kelas',
            'wali_kelas',
            'Guru Tahfizh',
            'guru_tahfizh',
        ]);
    }

    private function teacherEmployeeId(User $user): string
    {
        $employeeId = Employee::query()
            ->where('user_id', $user->id)
            ->value('id');

        abort_unless($employeeId, 403);

        return $employeeId;
    }

    private function assertCanViewModule(User $user, $modul): void
    {
        if ($this->isTeacher($user)) {
            $employee = Employee::query()->where('user_id', $user->id)->first();
            abort_unless($employee && $modul->guru_id === $employee->id, 403);
            if ($employee->unit_id && $modul->unit_pendidikan_id) {
                abort_unless($modul->unit_pendidikan_id === $employee->unit_id, 403, 'Akses ditolak: Modul Ajar berada di luar cakupan unit Anda.');
            }
        } elseif (! $this->canAccessAllUnits($user)) {
            $allowedUnitIds = $this->accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if ($modul->unit_pendidikan_id) {
                abort_unless(in_array($modul->unit_pendidikan_id, $allowedUnitIds, true), 403, 'Akses ditolak: Modul Ajar berada di luar cakupan unit Anda.');
            }
        }
    }
}
