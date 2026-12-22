<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\ScheduleExport;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\MasterKurikulum;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use App\Services\ScheduleImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

/**
 * ScheduleController
 *
 * CRUD Jadwal Pelajaran.
 * Endpoint: /api/v1/schedules
 */
class ScheduleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeView($request->user());
        $query = $this->scopedQuery($request->user())->with([
            'kelas.unitPendidikan:id,name,code',
            'schoolClass', // classes (legacy)
            'employee',    // employees (primer)
            'employees',   // multi-guru (utama + pendamping)
            'teacher',     // teachers (legacy)
            'subject',
            'academicYear',
            'semester',
        ]);

        if ($request->filled('unit_pendidikan_id') || $request->filled('unit_id')) {
            $unitId = $request->query('unit_pendidikan_id') ?: $request->query('unit_id');
            $query->whereHas('kelas', fn ($q) => $q->where('unit_pendidikan_id', $unitId));
        }

        if ($request->filled('program_type')) {
            $progType = strtolower((string) $request->query('program_type'));
            $query->whereHas('kelas.unitPendidikan', function ($q) use ($progType) {
                if ($progType === 'boarding') {
                    $q->where(function ($sub) {
                        $sub->where('program_type', 'boarding')
                            ->orWhere('metadata->is_boarding', true)
                            ->orWhere('metadata->program_type', 'boarding');
                    });
                } elseif ($progType === 'fullday') {
                    $q->where(function ($sub) {
                        $sub->where(function ($s2) {
                            $s2->where('program_type', 'fullday')
                               ->orWhereNull('program_type');
                        })->where(function ($s2) {
                            $s2->whereNull('metadata->is_boarding')
                               ->orWhere('metadata->is_boarding', false);
                        });
                    });
                }
            });
        }

        if ($request->filled('kelas_id')) {
            $query->where('kelas_id', $request->query('kelas_id'));
        }

        if ($request->filled('class_id')) {
            $query->where('class_id', $request->query('class_id'));
        }

        if ($request->filled('employee_id')) {
            $empId = $request->query('employee_id');
            $query->where(function ($q) use ($empId) {
                $q->where('employee_id', $empId)
                    ->orWhereHas('employees', fn ($eq) => $eq->where('employees.id', $empId));
            });
        }

        if ($request->filled('teacher_id')) {
            $query->where('teacher_id', $request->query('teacher_id'));
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->query('subject_id'));
        }

        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', $request->query('academic_year_id'));
        }

        if ($request->filled('semester_id')) {
            $query->where('semester_id', $request->query('semester_id'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($subQuery) use ($search) {
                $subQuery
                    ->whereHas('employee', fn ($q) => $q->where('nama_lengkap', 'ilike', "%{$search}%"))
                    ->orWhereHas('employees', fn ($q) => $q->where('nama_lengkap', 'ilike', "%{$search}%"))
                    ->orWhereHas('teacher', fn ($q) => $q->where('full_name', 'ilike', "%{$search}%"))
                    ->orWhereHas('subject', fn ($q) => $q
                        ->where('name', 'ilike', "%{$search}%")
                        ->orWhere('nama_mapel', 'ilike', "%{$search}%"))
                    ->orWhereHas('kelas', fn ($q) => $q
                        ->where('nama_kelas', 'ilike', "%{$search}%")
                        ->orWhere('kode_kelas', 'ilike', "%{$search}%"));
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        } elseif ($request->boolean('aktif_only', false)) {
            $query->where('is_active', true);
        }

        // Deteksi ID jadwal yang mengalami bentrok
        $bentrokScheduleIds = DB::table('class_schedules as s1')
            ->join('class_schedules as s2', function ($join) {
                $join->on('s1.id', '!=', 's2.id')
                    ->on('s1.day_of_week', '=', 's2.day_of_week')
                    ->on('s1.academic_year_id', '=', 's2.academic_year_id')
                    ->on('s1.semester_id', '=', 's2.semester_id')
                    ->whereRaw('s1.time_start < s2.time_end')
                    ->whereRaw('s1.time_end > s2.time_start')
                    ->where(function ($q) {
                        $q->whereRaw('s1.employee_id IS NOT NULL AND s1.employee_id = s2.employee_id')
                          ->orWhereRaw('s1.kelas_id IS NOT NULL AND s1.kelas_id = s2.kelas_id');
                    });
            })
            ->whereNull('s1.deleted_at')
            ->whereNull('s2.deleted_at')
            ->where('s1.is_active', true)
            ->where('s2.is_active', true)
            ->distinct()
            ->pluck('s1.id')
            ->toArray();

        $statsQuery = clone $query;

        if ($request->boolean('conflict_only') || $request->boolean('hanya_bentrok')) {
            $query->whereIn('class_schedules.id', $bentrokScheduleIds);
        }

        if ($request->filled('day_of_week')) {
            $query->where('day_of_week', (int) $request->query('day_of_week'));
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 500);
        $data = $query->orderBy('day_of_week')->orderBy('time_start')->paginate($perPage);

        foreach ($data->items() as $item) {
            $item->has_conflict = in_array($item->id, $bentrokScheduleIds, true);
        }

        $perHari = (clone $statsQuery)
            ->select('day_of_week', DB::raw('count(*) as count'))
            ->groupBy('day_of_week')
            ->pluck('count', 'day_of_week')
            ->toArray();

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar jadwal pelajaran berhasil diambil.',
            'data' => $data->items(),
            'meta' => [
                'current_page' => $data->currentPage(),
                'from' => $data->firstItem(),
                'last_page' => $data->lastPage(),
                'per_page' => $data->perPage(),
                'to' => $data->lastItem(),
                'total' => $data->total(),
            ],
            'statistik' => [
                'total' => (clone $statsQuery)->count(),
                'aktif' => (clone $statsQuery)->where('is_active', true)->count(),
                'tidak_aktif' => (clone $statsQuery)->where('is_active', false)->count(),
                'guru_terjadwal' => (clone $statsQuery)->whereNotNull('employee_id')->distinct('employee_id')->count('employee_id'),
                'total_bentrok' => (clone $statsQuery)->whereIn('class_schedules.id', $bentrokScheduleIds)->count(),
                'per_hari' => $perHari,
            ],
        ]);
    }

    public function export(Request $request)
    {
        $this->authorizeView($request->user());
        $query = $this->scopedQuery($request->user())->with([
            'kelas.unitPendidikan',
            'schoolClass',
            'employee',
            'teacher',
            'subject',
            'classroom',
            'academicYear',
            'semester',
        ]);

        if ($request->filled('unit_pendidikan_id') || $request->filled('unit_id')) {
            $unitId = $request->query('unit_pendidikan_id') ?: $request->query('unit_id');
            $query->whereHas('kelas', fn ($q) => $q->where('unit_pendidikan_id', $unitId));
        }

        if ($request->filled('program_type')) {
            $progType = strtolower((string) $request->query('program_type'));
            $query->whereHas('kelas.unitPendidikan', function ($q) use ($progType) {
                if ($progType === 'boarding') {
                    $q->where(function ($sub) {
                        $sub->where('program_type', 'boarding')
                            ->orWhere('metadata->is_boarding', true)
                            ->orWhere('metadata->program_type', 'boarding');
                    });
                } elseif ($progType === 'fullday') {
                    $q->where(function ($sub) {
                        $sub->where(function ($s2) {
                            $s2->where('program_type', 'fullday')
                               ->orWhereNull('program_type');
                        })->where(function ($s2) {
                            $s2->whereNull('metadata->is_boarding')
                               ->orWhere('metadata->is_boarding', false);
                        });
                    });
                }
            });
        }

        if ($request->filled('kelas_id')) {
            $query->where('kelas_id', $request->query('kelas_id'));
        }

        if ($request->filled('class_id')) {
            $query->where('class_id', $request->query('class_id'));
        }

        if ($request->filled('employee_id')) {
            $empId = $request->query('employee_id');
            $query->where(function ($q) use ($empId) {
                $q->where('employee_id', $empId)
                    ->orWhereHas('employees', fn ($eq) => $eq->where('employees.id', $empId));
            });
        }

        if ($request->filled('teacher_id')) {
            $query->where('teacher_id', $request->query('teacher_id'));
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->query('subject_id'));
        }

        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', $request->query('academic_year_id'));
        }

        if ($request->filled('semester_id')) {
            $query->where('semester_id', $request->query('semester_id'));
        }

        if ($request->filled('day_of_week')) {
            $query->where('day_of_week', (int) $request->query('day_of_week'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($subQuery) use ($search) {
                $subQuery
                    ->whereHas('employee', fn ($q) => $q->where('nama_lengkap', 'ilike', "%{$search}%"))
                    ->orWhereHas('employees', fn ($q) => $q->where('nama_lengkap', 'ilike', "%{$search}%"))
                    ->orWhereHas('teacher', fn ($q) => $q->where('full_name', 'ilike', "%{$search}%"))
                    ->orWhereHas('subject', fn ($q) => $q
                        ->where('name', 'ilike', "%{$search}%")
                        ->orWhere('nama_mapel', 'ilike', "%{$search}%"))
                    ->orWhereHas('kelas', fn ($q) => $q
                        ->where('nama_kelas', 'ilike', "%{$search}%")
                        ->orWhere('kode_kelas', 'ilike', "%{$search}%"));
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $schedules = $query->orderBy('day_of_week')->orderBy('time_start')->get();

        $format = strtolower($request->query('format', 'xlsx'));
        if (in_array($format, ['xlsx', 'xls', 'csv'])) {
            $excelFormat = match ($format) {
                'xlsx' => \Maatwebsite\Excel\Excel::XLSX,
                'xls' => \Maatwebsite\Excel\Excel::XLS,
                'csv' => \Maatwebsite\Excel\Excel::CSV,
            };
            $filename = 'jadwal_pelajaran_' . date('Ymd_His') . '.' . $format;
            return Excel::download(new ScheduleExport($schedules), $filename, $excelFormat);
        }

        return response()->json([
            'status' => 'success',
            'data' => $schedules,
        ]);
    }

    public function options(): JsonResponse
    {
        $user = request()->user();
        $this->authorizeView($user);
        $unitIds = $this->accessibleUnitIds($user);

        $scopedEmployeeIds = ! empty($unitIds)
            ? Employee::query()->whereIn('unit_id', $unitIds)->pluck('id')->all()
            : null;

        // Pasangan relasi guru dan mata pelajaran dari jadwal & penugasan mapel (terkunci ke unit akses)
        $pairs = DB::table('class_schedules')
            ->select('employee_id as guru_id', 'subject_id')
            ->whereNotNull('employee_id')
            ->whereNotNull('subject_id')
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->when($scopedEmployeeIds !== null, fn ($q) => $q->whereIn('employee_id', $scopedEmployeeIds))
            ->distinct()
            ->get()
            ->concat(
                DB::table('subject_teachers')
                    ->select('guru_id', 'subject_id')
                    ->when($scopedEmployeeIds !== null, fn ($q) => $q->whereIn('guru_id', $scopedEmployeeIds))
                    ->distinct()
                    ->get()
            )
            ->unique(fn ($i) => $i->guru_id . '-' . $i->subject_id);

        $guruToSubjects = $pairs->groupBy('guru_id')->map->pluck('subject_id')->map->values()->toArray();
        $subjectToGurus = $pairs->groupBy('subject_id')->map->pluck('guru_id')->map->values()->toArray();

        // ID guru yang benar-benar memiliki jadwal pelajaran aktif di database (Zero Dummy/Non-Teaching Staff)
        $scheduledTeacherIds = DB::table('class_schedules')
            ->whereNotNull('employee_id')
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->when($scopedEmployeeIds !== null, fn ($q) => $q->whereIn('employee_id', $scopedEmployeeIds))
            ->distinct()
            ->pluck('employee_id')
            ->concat(
                DB::table('class_schedules')
                    ->whereNotNull('teacher_id')
                    ->whereNull('deleted_at')
                    ->where('is_active', true)
                    ->when($scopedEmployeeIds !== null, fn ($q) => $q->whereIn('employee_id', $scopedEmployeeIds))
                    ->distinct()
                    ->pluck('teacher_id')
            )
            ->unique()
            ->filter()
            ->values()
            ->all();

        $allEmployeesQuery = fn () => Employee::query()
            ->when(!empty($unitIds), fn (Builder $query) => $query->whereIn('unit_id', $unitIds))
            ->where('status', 'Aktif')
            ->orderBy('nama_lengkap');

        // Guru yang benar-benar memiliki jadwal mengajar aktif
        $scheduledGurus = ($this->isGuruRole($user)
            ? Employee::query()->where('user_id', $user->id)->where('status', 'Aktif')->get(['id', 'nama_lengkap', 'niy', 'nik', 'unit_id'])
            : $allEmployeesQuery()
                ->whereIn('id', $scheduledTeacherIds)
                ->get(['id', 'nama_lengkap', 'niy', 'nik', 'unit_id']))
            ->map(function ($g) use ($guruToSubjects) {
                $g->subject_ids = $guruToSubjects[$g->id] ?? [];
                $g->has_schedule = true;
                return $g;
            });

        // Seluruh pegawai aktif (opsional untuk modal tambah jadwal jika dibutuhkan penugasan guru baru)
        $allGurus = ($this->isGuruRole($user)
            ? $scheduledGurus
            : $allEmployeesQuery()
                ->get(['id', 'nama_lengkap', 'niy', 'nik', 'unit_id']))
            ->map(function ($g) use ($guruToSubjects, $scheduledTeacherIds) {
                $g->subject_ids = $guruToSubjects[$g->id] ?? [];
                $g->has_schedule = in_array($g->id, $scheduledTeacherIds);
                return $g;
            });

        $activeKurikulums = MasterKurikulum::query()
            ->where('status', true)
            ->when(!empty($unitIds), fn (Builder $query) => $query->whereIn('unit_pendidikan_id', $unitIds))
            ->get(['id', 'unit_pendidikan_id', 'tahun_ajaran_id', 'nama_kurikulum', 'kode_kurikulum']);

        $activeKurikulumIds = $activeKurikulums->pluck('id')->all();

        $subjects = Subject::query()
            ->when(!empty($unitIds), fn (Builder $query) => $query->whereIn('unit_pendidikan_id', $unitIds))
            ->when(!empty($activeKurikulumIds), fn (Builder $query) => $query->whereIn('kurikulum_id', $activeKurikulumIds))
            ->where(fn ($q) => $q->where('status', true)->orWhereNull('status'))
            ->with(['kurikulum:id,nama_kurikulum,kode_kurikulum,tahun_ajaran_id,status'])
            ->orderByRaw('COALESCE(nama_mapel, name)')
            ->get(['id', 'nama_mapel', 'name', 'kode_mapel', 'code', 'unit_pendidikan_id', 'kurikulum_id', 'kategori', 'kelompok_mapel'])
            ->map(function ($m) use ($subjectToGurus) {
                $m->guru_ids = $subjectToGurus[$m->id] ?? [];
                return $m;
            });

        return response()->json([
            'status' => 'success',
            'message' => 'Opsi jadwal pelajaran berhasil diambil.',
            'data' => [
                'kurikulum_aktif' => $activeKurikulums,
                'kelas' => Kelas::query()
                    ->when(!empty($unitIds), fn (Builder $query) => $query->whereIn('unit_pendidikan_id', $unitIds))
                    ->with(['unitPendidikan:id,name', 'tahunAjaran:id,name', 'semester:id,name'])
                    ->orderBy('nama_kelas')
                    ->get(['id', 'nama_kelas', 'kode_kelas', 'unit_pendidikan_id', 'tahun_ajaran_id', 'semester_id']),
                'guru' => $scheduledGurus,
                'all_guru' => $allGurus,
                'scheduled_guru_ids' => $scheduledTeacherIds,
                'mata_pelajaran' => $subjects,
                'guru_mapel' => $pairs->values(),
                'tahun_ajaran' => AcademicYear::query()
                    ->orderByDesc('start_date')
                    ->get(['id', 'name', 'is_active']),
                'tahunAjaran' => AcademicYear::query()
                    ->orderByDesc('start_date')
                    ->get(['id', 'name', 'is_active']),
                'academic_years' => AcademicYear::query()
                    ->orderByDesc('start_date')
                    ->get(['id', 'name', 'is_active']),
                'semester' => Semester::query()
                    ->with('academicYear:id,name')
                    ->orderByDesc('start_date')
                    ->get(['id', 'academic_year_id', 'name', 'is_active']),
                'hari' => collect(ClassSchedule::DAY_NAMES)
                    ->map(fn ($name, $id) => ['id' => $id, 'name' => $name])
                    ->values(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeManage($request->user(), 'create');
        $activityType = $request->input('activity_type', 'kbm');

        $validated = $request->validate([
            'activity_type' => 'nullable|string|in:kbm,activity,non_kbm,routine,break',
            'activity_name' => $activityType !== 'kbm' ? 'required|string|max:255' : 'nullable|string|max:255',
            'kelas_id' => 'nullable|uuid|exists:tbl_kelas,id',
            'class_id' => 'nullable|uuid|exists:classes,id',
            'employee_id' => 'nullable|uuid|exists:employees,id',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'uuid|exists:employees,id',
            'teacher_id' => 'nullable|uuid|exists:teachers,id',
            'subject_id' => $activityType === 'kbm' ? 'required|uuid|exists:subjects,id' : 'nullable|uuid|exists:subjects,id',
            'classroom_id' => 'nullable|uuid|exists:classrooms,id',
            'academic_year_id' => 'required|uuid|exists:academic_years,id',
            'semester_id' => 'required|uuid|exists:semesters,id',
            'day_of_week' => 'required|integer|min:1|max:7',
            'time_start' => 'required|date_format:H:i',
            'time_end' => 'required|date_format:H:i|after:time_start',
            'week_type' => 'nullable|string|in:all,odd,even',
            'is_active' => 'nullable|boolean',
            'metadata' => 'nullable|array',
        ]);

        $validated['activity_type'] = $activityType;

        // Validasi: harus ada minimal satu referensi kelas
        if (empty($validated['kelas_id']) && empty($validated['class_id'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Harus mengisi salah satu dari kelas_id (tbl_kelas) atau class_id (classes).',
            ], 422);
        }

        $teacherIds = $this->extractTeacherIds($validated);
        if (! empty($teacherIds)) {
            $validated['employee_id'] = $teacherIds[0];
        }
        unset($validated['employee_ids']);

        if ($activityType === 'kbm' && empty($validated['employee_id']) && empty($validated['teacher_id'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Guru pengampu wajib dipilih untuk jadwal KBM.',
            ], 422);
        }

        $contextData = array_merge($validated, ['employee_ids' => $teacherIds]);
        $this->ensureScheduleContext($contextData, $request->user());
        $this->ensureNoConflict($contextData);
        $validated['created_by'] = Auth::id();

        $schedule = DB::transaction(function () use ($validated, $teacherIds) {
            $item = ClassSchedule::create($validated);
            $this->syncScheduleTeachers($item, $teacherIds);

            return $item;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Jadwal pelajaran berhasil ditambahkan.',
            'data' => $schedule->load(['kelas', 'employee', 'employees', 'subject', 'semester']),
        ], 201);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorizeView(request()->user());
        $schedule = $this->scopedQuery(request()->user())->with([
            'kelas', 'schoolClass', 'employee', 'employees', 'teacher',
            'subject', 'classroom', 'academicYear', 'semester',
        ])->find($id);

        if (! $schedule) {
            return response()->json(['status' => 'error', 'message' => 'Jadwal tidak ditemukan.'], 404);
        }

        return response()->json(['status' => 'success', 'data' => $schedule]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->authorizeManage($request->user(), 'update');
        $schedule = $this->scopedQuery($request->user())->find($id);

        if (! $schedule) {
            return response()->json(['status' => 'error', 'message' => 'Jadwal tidak ditemukan.'], 404);
        }

        $activityType = $request->input('activity_type', $schedule->activity_type ?: 'kbm');

        $validated = $request->validate([
            'activity_type' => 'nullable|string|in:kbm,activity,non_kbm,routine,break',
            'activity_name' => $activityType !== 'kbm' ? 'required|string|max:255' : 'nullable|string|max:255',
            'kelas_id' => 'nullable|uuid|exists:tbl_kelas,id',
            'class_id' => 'nullable|uuid|exists:classes,id',
            'employee_id' => 'nullable|uuid|exists:employees,id',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'uuid|exists:employees,id',
            'teacher_id' => 'nullable|uuid|exists:teachers,id',
            'subject_id' => 'nullable|uuid|exists:subjects,id',
            'classroom_id' => 'nullable|uuid|exists:classrooms,id',
            'academic_year_id' => 'sometimes|uuid|exists:academic_years,id',
            'semester_id' => 'sometimes|uuid|exists:semesters,id',
            'day_of_week' => 'sometimes|integer|min:1|max:7',
            'time_start' => 'sometimes|date_format:H:i',
            'time_end' => 'sometimes|date_format:H:i|after:time_start',
            'week_type' => 'nullable|string|in:all,odd,even',
            'is_active' => 'nullable|boolean',
            'metadata' => 'nullable|array',
        ]);

        $hasTeacherPayload = array_key_exists('employee_ids', $validated) || array_key_exists('employee_id', $validated);
        $teacherIds = $hasTeacherPayload
            ? $this->extractTeacherIds($validated)
            : $schedule->employees()->pluck('employees.id')->all();

        if ($hasTeacherPayload) {
            $validated['employee_id'] = $teacherIds[0] ?? null;
        }
        unset($validated['employee_ids']);

        $merged = array_merge($schedule->only([
            'kelas_id', 'class_id', 'employee_id', 'teacher_id', 'academic_year_id',
            'semester_id', 'day_of_week', 'time_start', 'time_end', 'activity_type', 'activity_name', 'subject_id',
        ]), $validated, ['employee_ids' => $teacherIds]);

        if ($activityType === 'kbm' && empty($merged['employee_id']) && empty($merged['teacher_id'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Guru pengampu wajib dipilih untuk jadwal KBM.',
            ], 422);
        }

        $this->ensureScheduleContext($merged, $request->user());
        $this->ensureNoConflict($merged, $schedule->id);
        $validated['updated_by'] = Auth::id();

        DB::transaction(function () use ($schedule, $validated, $hasTeacherPayload, $teacherIds) {
            $schedule->update($validated);
            if ($hasTeacherPayload) {
                $this->syncScheduleTeachers($schedule, $teacherIds);
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Jadwal berhasil diperbarui.',
            'data' => $schedule->fresh(['kelas', 'employee', 'employees', 'subject']),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $this->authorizeManage(request()->user(), 'delete');
        $schedule = $this->scopedQuery(request()->user())->find($id);

        if (! $schedule) {
            return response()->json(['status' => 'error', 'message' => 'Jadwal tidak ditemukan.'], 404);
        }

        $schedule->update(['deleted_by' => Auth::id()]);
        $schedule->delete();

        return response()->json(['status' => 'success', 'message' => 'Jadwal berhasil dihapus.']);
    }

    public function availability(Request $request): JsonResponse
    {
        $this->authorizeView($request->user());

        $academicYearId = $request->query('academic_year_id');
        $semesterId = $request->query('semester_id');
        $kelasId = $request->query('kelas_id') ?: $request->query('class_id');
        $employeeId = $request->query('employee_id') ?: $request->query('teacher_id');
        $ignoreId = $request->query('ignore_id');
        $dayOfWeek = $request->query('day_of_week') ? (int) $request->query('day_of_week') : null;

        $daysMap = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];

        // Sesi standar KBM SIT & umum
        $standardSessions = [
            ['time_start' => '07:30', 'time_end' => '08:15', 'label' => '07:30 - 08:15 (Sesi 1 • 45m)'],
            ['time_start' => '08:15', 'time_end' => '09:00', 'label' => '08:15 - 09:00 (Sesi 2 • 45m)'],
            ['time_start' => '07:30', 'time_end' => '09:00', 'label' => '07:30 - 09:00 (Blok Pagi • 90m)'],
            ['time_start' => '09:15', 'time_end' => '10:00', 'label' => '09:15 - 10:00 (Sesi 3 • 45m)'],
            ['time_start' => '10:00', 'time_end' => '10:45', 'label' => '10:00 - 10:45 (Sesi 4 • 45m)'],
            ['time_start' => '09:15', 'time_end' => '10:45', 'label' => '09:15 - 10:45 (Blok Duha • 90m)'],
            ['time_start' => '10:45', 'time_end' => '11:30', 'label' => '10:45 - 11:30 (Sesi 5 • 45m)'],
            ['time_start' => '13:00', 'time_end' => '13:45', 'label' => '13:00 - 13:45 (Sesi 6 • 45m)'],
            ['time_start' => '13:45', 'time_end' => '14:30', 'label' => '13:45 - 14:30 (Sesi 7 • 45m)'],
            ['time_start' => '13:00', 'time_end' => '14:30', 'label' => '13:00 - 14:30 (Blok Siang • 90m)'],
            ['time_start' => '14:30', 'time_end' => '15:15', 'label' => '14:30 - 15:15 (Sesi 8 • 45m)'],
        ];

        // Query semua jadwal aktif kelas dan/atau guru
        $query = ClassSchedule::query()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->with(['kelas:id,nama_kelas,kode_kelas', 'subject:id,name,nama_mapel,kode_mapel', 'employee:id,nama_lengkap,niy']);

        if ($academicYearId) {
            $query->where('academic_year_id', $academicYearId);
        }
        if ($semesterId) {
            $query->where('semester_id', $semesterId);
        }
        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($kelasId && $employeeId) {
            $query->where(function ($q) use ($kelasId, $employeeId) {
                $q->where('kelas_id', $kelasId)
                  ->orWhere('employee_id', $employeeId)
                  ->orWhere('teacher_id', $employeeId);
            });
        } elseif ($kelasId) {
            $query->where('kelas_id', $kelasId);
        } elseif ($employeeId) {
            $query->where(function ($q) use ($employeeId) {
                $q->where('employee_id', $employeeId)
                  ->orWhere('teacher_id', $employeeId);
            });
        } else {
            $daysResult = [];
            foreach ($daysMap as $dId => $dName) {
                $daysResult[] = [
                    'day_of_week' => $dId,
                    'day_name' => $dName,
                    'total_schedules' => 0,
                    'is_empty' => true,
                    'status' => 'empty',
                    'occupied_slots' => [],
                    'free_slots' => $standardSessions,
                ];
            }
            return response()->json([
                'status' => 'success',
                'data' => [
                    'days' => $daysResult,
                    'selected_day' => $dayOfWeek ? $daysResult[$dayOfWeek - 1] ?? null : null,
                ],
            ]);
        }

        $schedules = $query->orderBy('day_of_week')->orderBy('time_start')->get();

        $daysResult = [];
        foreach ($daysMap as $dId => $dName) {
            $dayScheds = $schedules->filter(fn ($s) => (int) $s->day_of_week === $dId)->values();

            $occupied = [];
            foreach ($dayScheds as $ds) {
                $tStart = substr($ds->time_start, 0, 5);
                $tEnd = substr($ds->time_end, 0, 5);
                $isClassMatch = $kelasId && (string) $ds->kelas_id === (string) $kelasId;
                $isTeachMatch = $employeeId && ((string) $ds->employee_id === (string) $employeeId || (string) $ds->teacher_id === (string) $employeeId);

                $reason = [];
                if ($isClassMatch) $reason[] = 'Kelas ' . ($ds->kelas?->nama_kelas ?? 'ini');
                if ($isTeachMatch) $reason[] = 'Guru ' . ($ds->employee?->nama_lengkap ?? 'ini');

                $occupied[] = [
                    'id' => $ds->id,
                    'time_start' => $tStart,
                    'time_end' => $tEnd,
                    'subject_name' => $ds->subject?->name ?? $ds->subject?->nama_mapel ?? 'Mata Pelajaran',
                    'teacher_name' => $ds->employee?->nama_lengkap ?? '-',
                    'kelas_name' => $ds->kelas?->nama_kelas ?? '-',
                    'conflict_reason' => implode(' & ', $reason),
                    'is_class_occupied' => $isClassMatch,
                    'is_teacher_occupied' => $isTeachMatch,
                ];
            }

            // Hitung free slots yang bebas dari seluruh occupied
            $freeSlots = [];
            foreach ($standardSessions as $std) {
                $collision = false;
                foreach ($occupied as $occ) {
                    if ($std['time_start'] < $occ['time_end'] && $std['time_end'] > $occ['time_start']) {
                        $collision = true;
                        break;
                    }
                }
                if (! $collision) {
                    $freeSlots[] = $std;
                }
            }

            $count = count($occupied);
            $status = $count === 0 ? 'empty' : ($count <= 3 ? 'partial' : 'busy');

            $daysResult[] = [
                'day_of_week' => $dId,
                'day_name' => $dName,
                'total_schedules' => $count,
                'is_empty' => $count === 0,
                'status' => $status,
                'occupied_slots' => $occupied,
                'free_slots' => $freeSlots,
            ];
        }

        $selectedDayDetail = null;
        if ($dayOfWeek) {
            foreach ($daysResult as $dr) {
                if ($dr['day_of_week'] === $dayOfWeek) {
                    $selectedDayDetail = $dr;
                    break;
                }
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'days' => $daysResult,
                'selected_day' => $selectedDayDetail,
            ],
        ]);
    }

    public function checkConflict(Request $request): JsonResponse
    {
        $this->authorizeView($request->user());

        $validated = $request->validate([
            'academic_year_id' => 'required|uuid',
            'semester_id' => 'required|uuid',
            'day_of_week' => 'required|integer|between:1,7',
            'time_start' => 'required',
            'time_end' => 'required|after:time_start',
            'employee_id' => 'nullable|uuid',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'uuid',
            'teacher_id' => 'nullable|uuid',
            'kelas_id' => 'nullable|uuid',
            'class_id' => 'nullable|uuid',
            'room' => 'nullable|string',
            'activity_type' => 'nullable|string|in:kbm,activity,non_kbm,routine,break',
            'ignore_id' => 'nullable|uuid',
        ]);

        $conflicts = $this->detectConflicts($validated, $validated['ignore_id'] ?? null);

        return response()->json([
            'status' => 'success',
            'has_conflict' => ! empty($conflicts),
            'total_conflicts' => count($conflicts),
            'conflicts' => $conflicts,
        ]);
    }

    private function detectConflicts(array $data, ?string $ignoreId = null): array
    {
        $conflicts = [];
        $startTime = strlen($data['time_start']) === 5 ? $data['time_start'] . ':00' : $data['time_start'];
        $endTime = strlen($data['time_end']) === 5 ? $data['time_end'] . ':00' : $data['time_end'];

        $baseQuery = fn () => ClassSchedule::query()
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('semester_id', $data['semester_id'])
            ->where('day_of_week', (int) $data['day_of_week'])
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->where('time_start', '<', $endTime)
            ->where('time_end', '>', $startTime)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId));

        // 1. Cek Bentrok Guru (Employee / Teacher — mendukung multi-guru pengampu)
        // Catatan: Jika jadwal yang diuji ATAU jadwal yang ditemukan adalah kegiatan non-kbm/rutin bersama (misal pendampingan asrama),
        // maka multi-kelas oleh satu pembina/musyrif tidak dianggap bentrok KBM kecuali keduanya merupakan KBM resmi.
        $teacherIds = $this->extractTeacherIds($data);
        $legacyTeacherId = $data['teacher_id'] ?? null;
        $isKbmSchedule = ($data['activity_type'] ?? 'kbm') === 'kbm';
        if (! empty($teacherIds) || $legacyTeacherId) {
            $teacherCollisions = $baseQuery()
                ->where(function ($q) use ($teacherIds, $legacyTeacherId) {
                    if (! empty($teacherIds)) {
                        $q->whereIn('employee_id', $teacherIds)
                            ->orWhereHas('employees', fn ($eq) => $eq->whereIn('employees.id', $teacherIds));
                    }
                    if ($legacyTeacherId) {
                        $q->orWhere('teacher_id', $legacyTeacherId);
                    }
                })
                ->when(! $isKbmSchedule, function ($q) {
                    // Jika jadwal yang diinput/diedit adalah non-kbm/kegiatan/rutin, hanya bentrok jika guru punya KBM mengajar aktif di jam tersebut
                    $q->where('activity_type', 'kbm');
                })
                ->with(['kelas', 'subject', 'employee', 'employees'])
                ->get();

            foreach ($teacherCollisions as $tc) {
                // Jika jadwal bentrok yang ditemukan juga non-kbm/rutin dan jadwal saat ini non-kbm/rutin, abaikan (bukan bentrok)
                if (! $isKbmSchedule && $tc->activity_type !== 'kbm') {
                    continue;
                }

                $matchedTeachers = $tc->employees->whereIn('id', $teacherIds);
                $teacherName = $matchedTeachers->isNotEmpty()
                    ? $matchedTeachers->pluck('nama_lengkap')->implode(', ')
                    : ($tc->employee?->nama_lengkap ?? 'Guru bersangkutan');
                $kelasName = $tc->kelas?->nama_kelas ?? 'Kelas lain';
                $mapelName = $tc->subject?->name ?? $tc->subject?->nama_mapel ?? ($tc->activity_name ?: 'Mata pelajaran');

                $conflicts[] = [
                    'type' => 'teacher',
                    'title' => 'Bentrok Jadwal Guru',
                    'message' => "Guru {$teacherName} sudah memiliki jadwal " . ($tc->activity_type === 'kbm' ? "mengajar ({$mapelName})" : "kegiatan ({$mapelName})") . " di {$kelasName} pada pukul " . substr($tc->time_start, 0, 5) . " - " . substr($tc->time_end, 0, 5) . ".",
                    'schedule_id' => $tc->id,
                    'kelas_name' => $kelasName,
                    'subject_name' => $mapelName,
                    'time_start' => substr($tc->time_start, 0, 5),
                    'time_end' => substr($tc->time_end, 0, 5),
                ];
            }
        }

        // 2. Cek Bentrok Kelas / Rombel
        $kelasId = $data['kelas_id'] ?? $data['class_id'] ?? null;
        if ($kelasId) {
            $kelasCollisions = $baseQuery()
                ->where(function ($q) use ($kelasId) {
                    $q->where('kelas_id', $kelasId)
                      ->orWhere('class_id', $kelasId);
                })
                ->with(['kelas', 'subject', 'employee'])
                ->get();

            foreach ($kelasCollisions as $kc) {
                $teacherName = $kc->employee?->nama_lengkap ?? 'Guru lain';
                $kelasName = $kc->kelas?->nama_kelas ?? 'Kelas bersangkutan';
                $mapelName = $kc->subject?->name ?? $kc->subject?->nama_mapel ?? 'Mata pelajaran';

                $conflicts[] = [
                    'type' => 'class',
                    'title' => 'Bentrok Jadwal Kelas',
                    'message' => "Kelas {$kelasName} sudah memiliki jadwal pelajaran {$mapelName} bersama {$teacherName} pada pukul " . substr($kc->time_start, 0, 5) . " - " . substr($kc->time_end, 0, 5) . ".",
                    'schedule_id' => $kc->id,
                    'teacher_name' => $teacherName,
                    'subject_name' => $mapelName,
                    'time_start' => substr($kc->time_start, 0, 5),
                    'time_end' => substr($kc->time_end, 0, 5),
                ];
            }
        }

        // 3. Cek Bentrok Ruangan
        $room = $data['room'] ?? null;
        if (! empty($room)) {
            $roomCollisions = $baseQuery()
                ->where(function ($q) use ($room) {
                    $q->where('metadata->room', $room)
                      ->orWhereHas('kelas', fn ($k) => $k->where('ruangan', $room));
                })
                ->when($kelasId, function ($q) use ($kelasId) {
                    $q->where('kelas_id', '!=', $kelasId);
                })
                ->with(['kelas', 'subject'])
                ->get();

            foreach ($roomCollisions as $rc) {
                $kelasName = $rc->kelas?->nama_kelas ?? 'Rombel lain';
                $mapelName = $rc->subject?->name ?? 'Pelajaran';

                $conflicts[] = [
                    'type' => 'room',
                    'title' => 'Bentrok Ruangan',
                    'message' => "Ruangan '{$room}' sedang digunakan oleh {$kelasName} ({$mapelName}) pada pukul " . substr($rc->time_start, 0, 5) . " - " . substr($rc->time_end, 0, 5) . ".",
                    'schedule_id' => $rc->id,
                    'room' => $room,
                    'time_start' => substr($rc->time_start, 0, 5),
                    'time_end' => substr($rc->time_end, 0, 5),
                ];
            }
        }

        return $conflicts;
    }

    private function ensureNoConflict(array $data, ?string $ignoreId = null): void
    {
        $conflicts = $this->detectConflicts($data, $ignoreId);

        if (! empty($conflicts)) {
            $messages = array_map(fn ($c) => $c['message'], $conflicts);
            throw ValidationException::withMessages([
                'time_start' => implode(' ', $messages),
            ]);
        }
    }

    private function authorizeView(User $user): void
    {
        abort_unless(
            $this->canAccessAllUnits($user)
            || $user->hasAnyRole([
                'Kepala Sekolah',
                'kepala_sekolah',
                'Divisi Pendidikan',
                'divisi_pendidikan',
                'Guru',
                'guru',
                'Staf',
                'staf',
                'Tata Usaha',
                'tata_usaha',
                'TU',
                'tu',
                'staf_tu',
                'Staff TU',
                'Admin TU',
                'Operator',
                'operator',
            ])
            || $user->hasAnyPermission(['academic.schedule.view', 'pembelajaran.jadwal_pelajaran', 'teacher.schedule.view', 'sistem.master_data']),
            403
        );
    }

    private function authorizeManage(User $user, string $action): void
    {
        $permission = "academic.schedule.{$action}";
        abort_unless(
            $this->canAccessAllUnits($user)
            || $user->hasAnyRole([
                'Kepala Sekolah',
                'kepala_sekolah',
                'Divisi Pendidikan',
                'divisi_pendidikan',
                'Tata Usaha',
                'tata_usaha',
                'TU',
                'tu',
                'staf_tu',
                'Staff TU',
                'Admin TU',
                'Admin',
                'admin',
                'Super Admin',
                'super_admin',
            ])
            || $user->hasAnyPermission([$permission, 'sistem.master_data', 'pembelajaran.jadwal_pelajaran']),
            403
        );
    }

    private function scopedQuery(User $user): Builder
    {
        $query = ClassSchedule::query();
        $unitIds = $this->accessibleUnitIds($user);

        if ($unitIds !== null) {
            if (! empty($unitIds)) {
                $query->whereHas('kelas', fn (Builder $kelasQuery) => $kelasQuery->whereIn('unit_pendidikan_id', $unitIds));
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        // Guru hanya bisa melihat jadwal mengajar mereka sendiri (jika bukan admin/yayasan/divisi)
        if (! $this->canAccessAllUnits($user) && $this->isGuruRole($user)) {
            $employee = Employee::query()->where('user_id', $user->id)->first();
            if ($employee) {
                $query->where(function ($q) use ($employee) {
                    $q->where('employee_id', $employee->id)
                        ->orWhereHas('employees', fn ($eq) => $eq->where('employees.id', $employee->id));
                });
            }
        }

        return $query;
    }

    private function extractTeacherIds(array $data): array
    {
        $ids = [];
        if (! empty($data['employee_ids']) && is_array($data['employee_ids'])) {
            foreach ($data['employee_ids'] as $id) {
                if (! empty($id) && is_string($id)) {
                    $ids[] = $id;
                }
            }
        }
        if (! empty($data['employee_id']) && is_string($data['employee_id'])) {
            array_unshift($ids, $data['employee_id']);
        }

        // Jika employee_ids dikirim eksplisit, jadikan urutannya sebagai prioritas utama
        if (! empty($data['employee_ids']) && is_array($data['employee_ids'])) {
            $ordered = array_values(array_unique(array_filter($data['employee_ids'], fn ($v) => is_string($v) && $v !== '')));
            if (! empty($ordered)) {
                return $ordered;
            }
        }

        return array_values(array_unique($ids));
    }

    private function syncScheduleTeachers(ClassSchedule $schedule, array $teacherIds): void
    {
        $syncData = [];
        foreach (array_values($teacherIds) as $index => $empId) {
            $syncData[$empId] = ['is_primary' => $index === 0];
        }
        $schedule->employees()->sync($syncData);
    }

    private function isGuruRole(User $user): bool
    {
        if ($user->hasAnyRole([
            'Kepala Sekolah', 'kepala_sekolah', 'Kepsek', 'kepsek',
            'Wakil Kepala Sekolah', 'Waka', 'waka_kurikulum', 'waka_kesiswaan',
            'Tata Usaha', 'tu', 'tata_usaha', 'Operator', 'operator',
            'Admin', 'admin', 'Super Admin', 'super_admin',
            'Divisi Pendidikan', 'divisi_pendidikan',
        ])) {
            return false;
        }

        return $user->hasAnyRole([
            'Guru',
            'guru',
            'Guru Mata Pelajaran',
            'guru_mata_pelajaran',
            'Guru PAI',
            'Guru Tahfizh',
            'guru_tahfizh',
            'Guru BK',
            'guru_bk',
            'Wali Kelas',
            'walas',
            'wali_kelas',
            'Musyrif',
            'musyrif',
            'Musyrifah',
            'Musyrif / Musyrifah',
            'Pembimbing',
        ]);
    }

    private function accessibleUnitIds(User $user): ?array
    {
        if ($this->canAccessAllUnits($user)) {
            return null;
        }

        $accessScopeUnitIds = app(\App\Services\AccessScopeService::class)
            ->accessibleEducationUnits($user)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        if (! empty($accessScopeUnitIds)) {
            return $accessScopeUnitIds;
        }

        $unitIds = Employee::query()
            ->where('user_id', $user->id)
            ->whereNotNull('unit_id')
            ->pluck('unit_id')
            ->all();

        $metaUnitId = data_get($user->metadata, 'unit_id')
            ?? data_get($user->metadata, 'unit_pendidikan_id')
            ?? data_get($user->metadata, 'education_unit_id')
            ?? data_get($user->metadata, 'unit_sekolah_id')
            ?? $user->unit_id;

        if ($metaUnitId) {
            $unitIds[] = (string) $metaUnitId;
        }

        return array_values(array_unique(array_filter($unitIds)));
    }

    private function canAccessAllUnits(User $user): bool
    {
        return $user->hasAnyRole([
            'Super Admin',
            'super_admin',
            'Admin',
            'admin',
            'Yayasan',
            'Ketua Yayasan',
            'ketua_yayasan',
            'sekretaris_yayasan',
            'bendahara_yayasan',
            'pengurus_yayasan',
            'Divisi Pendidikan',
            'divisi_pendidikan',
            'divisi-pendidikan',
            'Kepala Bidang Pendidikan',
            'kepala_bidang_pendidikan',
            'Divisi Kurikulum',
            'Divisi Kesiswaan',
        ]);
    }

    private function ensureScheduleContext(array $data, User $user): void
    {
        $semesterMatchesYear = Semester::query()
            ->whereKey($data['semester_id'])
            ->where('academic_year_id', $data['academic_year_id'])
            ->exists();
        abort_unless($semesterMatchesYear, 422, 'Semester tidak termasuk dalam tahun ajaran yang dipilih.');

        if (! empty($data['kelas_id'])) {
            $kelas = Kelas::query()->findOrFail($data['kelas_id']);
            abort_unless(
                $kelas->tahun_ajaran_id === $data['academic_year_id']
                    && $kelas->semester_id === $data['semester_id'],
                422,
                'Kelas tidak sesuai dengan tahun ajaran atau semester yang dipilih.'
            );

            if (! $this->canAccessAllUnits($user)) {
                $allowedUnitIds = $this->accessibleUnitIds($user);
                if (! empty($allowedUnitIds)) {
                    abort_unless(in_array($kelas->unit_pendidikan_id, $allowedUnitIds, true), 403, 'Anda tidak memiliki hak akses mengelola jadwal unit ini.');
                }
            }

            $teacherIds = $this->extractTeacherIds($data);
            if (! empty($teacherIds)) {
                $validCount = Employee::query()->whereIn('id', $teacherIds)->count();
                abort_unless(
                    $validCount === count($teacherIds),
                    422,
                    'Guru pengampu tidak ditemukan atau tidak valid.'
                );
            }

            if (! empty($data['subject_id'])) {
                $subject = Subject::query()->find($data['subject_id']);
                abort_unless(
                    $subject !== null,
                    422,
                    'Mata pelajaran tidak ditemukan atau tidak valid.'
                );
                abort_unless(
                    (string) $subject->unit_pendidikan_id === (string) $kelas->unit_pendidikan_id,
                    422,
                    'Mata pelajaran tidak sesuai dengan unit pendidikan kelas yang dipilih.'
                );
                if (! empty($subject->kurikulum_id)) {
                    $kurikulumValid = MasterKurikulum::query()
                        ->whereKey($subject->kurikulum_id)
                        ->where('unit_pendidikan_id', $kelas->unit_pendidikan_id)
                        ->where('status', true)
                        ->exists();
                    abort_unless(
                        $kurikulumValid,
                        422,
                        'Mata pelajaran tidak termasuk dalam kurikulum aktif unit pendidikan ini.'
                    );
                }
            }
        }
    }

    /**
     * Endpoint Data Cetak Matriks Jadwal Mingguan Resmi (Full Day & Boarding).
     *
     * Menghasilkan struktur matriks grid time-slot mingguan (Senin - Sabtu),
     * lengkap dengan data kop surat yayasan & unit sekolah, identitas rombel,
     * wali kelas, dan pimpinan unit pendidikan.
     *
     * ATURAN: ZERO HARDCODE. Murni data dari database. Jika kosong, dikembalikan null / kosong.
     */
    public function matrix(Request $request): JsonResponse
    {
        $this->authorizeView($request->user());

        $kelasId = $request->query('kelas_id') ?: $request->query('class_id');
        $unitId = $request->query('unit_pendidikan_id') ?: $request->query('unit_id');

        $kelasQuery = Kelas::query()->with(['unitPendidikan', 'waliKelas', 'tahunAjaran', 'semester']);
        if ($unitId) {
            $kelasQuery->where('unit_pendidikan_id', $unitId);
        }
        if ($kelasId) {
            $kelas = $kelasQuery->find($kelasId);
        } else {
            $firstWithSched = ClassSchedule::query()
                ->when($unitId, fn ($q) => $q->whereHas('kelas', fn ($k) => $k->where('unit_pendidikan_id', $unitId)))
                ->first();
            $kelas = $firstWithSched ? $kelasQuery->find($firstWithSched->kelas_id) : $kelasQuery->first();
        }

        if (! $kelas) {
            return response()->json([
                'success' => false,
                'message' => 'Kelas tidak ditemukan untuk dicetak.',
            ], 404);
        }

        $unit = $kelas->unitPendidikan;
        $siteSettings = DB::table('site_settings')->first();

        // Ambil seluruh jadwal untuk kelas ini (HANYA DARI DATABASE, ZERO HARDCODE)
        $schedules = ClassSchedule::query()
            ->where('kelas_id', $kelas->id)
            ->with(['subject', 'employee'])
            ->orderBy('day_of_week')
            ->orderBy('time_start')
            ->get();

        // Kumpulkan slot waktu unik secara berurutan
        $timeSlots = $schedules->map(function ($s) {
            return [
                'start' => substr($s->time_start, 0, 5),
                'end' => substr($s->time_end, 0, 5),
                'label' => substr($s->time_start, 0, 5) . ' - ' . substr($s->time_end, 0, 5),
            ];
        })->unique('label')->sortBy('start')->values()->all();

        // Matriks hari (1 = Senin ... 6 = Sabtu)
        $days = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
        ];

        // Buat grid time_slot x day
        $rows = [];
        foreach ($timeSlots as $slotIdx => $slot) {
            $daySlots = [];
            foreach ($days as $dayNum => $dayName) {
                // Cari jadwal yang cocok dengan hari dan overlap rentang waktu slot ini
                $matching = $schedules->first(function ($s) use ($dayNum, $slot) {
                    if ((int) $s->day_of_week !== $dayNum) return false;
                    $sStart = substr($s->time_start, 0, 5);
                    $sEnd = substr($s->time_end, 0, 5);
                    return $sStart < $slot['end'] && $sEnd > $slot['start'];
                });

                if ($matching) {
                    $daySlots[$dayNum] = [
                        'id' => $matching->id,
                        'subject_name' => $matching->subject?->name ?? $matching->activity_name ?? '-',
                        'subject_code' => $matching->subject?->code ?? null,
                        'teacher_name' => $matching->employee?->nama_lengkap ?? null,
                        'teacher_niy' => $matching->employee?->niy ?? null,
                        'room' => $matching->room ?? $matching->ruangan ?? null,
                        'activity_type' => $matching->activity_type ?? 'kbm',
                        'activity_name' => $matching->activity_name,
                        'is_empty' => false,
                    ];
                } else {
                    $daySlots[$dayNum] = null; // KOSONG JIKA TIDAK ADA JADWAL (ZERO HARDCODE)
                }
            }

            $rows[] = [
                'no' => $slotIdx + 1,
                'time' => $slot,
                'days' => $daySlots,
            ];
        }

        $programType = strtolower($unit?->program_type ?? 'fullday');
        $unitMetadata = is_array($unit?->metadata) ? $unit->metadata : (json_decode($unit?->metadata ?? '{}', true) ?: []);

        $identity = app(\App\Services\DocumentIdentityService::class)->resolve($request->user(), $unit?->id ? (string) $unit->id : null);
        $yayasan = $identity['yayasan'] ?? [];
        $unitInfo = $identity['unit'] ?? [];
        $signatory = $identity['signatory'] ?? null;

        return response()->json([
            'success' => true,
            'data' => [
                'kop' => [
                    'yayasan_nama' => $yayasan['name'] ?? null,
                    'yayasan_alamat' => $yayasan['address'] ?? null,
                    'yayasan_telepon' => $yayasan['phone'] ?? null,
                    'yayasan_email' => $yayasan['email'] ?? null,
                    'yayasan_website' => $yayasan['website'] ?? null,
                    'unit_nama' => $unitInfo['name'] ?? ($unit?->name ?? null),
                    'unit_kode' => $unitInfo['code'] ?? ($unit?->code ?? null),
                    'program_type' => $programType,
                    'is_boarding' => $programType === 'boarding',
                    'npsn' => $unitInfo['npsn'] ?? ($unitMetadata['npsn'] ?? null),
                    'akreditasi' => $unitInfo['accreditation'] ?? ($unitMetadata['accreditation'] ?? null),
                    'unit_alamat' => $unitInfo['address'] ?? ($unitMetadata['address'] ?? null),
                    'unit_telepon' => $unitInfo['phone'] ?? ($unitMetadata['phone'] ?? null),
                    'unit_email' => $unitInfo['email'] ?? ($unitMetadata['email'] ?? null),
                    'kepala_sekolah' => $signatory['name'] ?? ($unitMetadata['principal_name'] ?? null),
                    'logo_yayasan' => $yayasan['logo_url'] ?? null,
                    'logo_unit' => ($identity['policy']['show_unit_logo'] ?? false) ? ($unitInfo['logo_url'] ?? null) : null,
                    'show_unit_logo' => (bool) ($identity['policy']['show_unit_logo'] ?? false),
                    'completeness' => $identity['completeness'] ?? null,
                ],
                'kelas' => [
                    'id' => $kelas->id,
                    'nama_kelas' => $kelas->nama_kelas,
                    'tingkat' => $kelas->tingkat,
                    'jenjang' => $kelas->jenjang,
                    'ruangan' => $kelas->ruangan,
                    'wali_kelas' => $kelas->waliKelas?->nama_lengkap ?? null,
                    'wali_kelas_niy' => $kelas->waliKelas?->niy ?? null,
                    'tahun_ajaran' => $kelas->tahunAjaran?->name ?? null,
                    'semester' => $kelas->semester?->name ?? null,
                ],
                'time_slots' => $timeSlots,
                'days' => $days,
                'matrix_rows' => $rows,
                'total_jadwal' => $schedules->count(),
            ],
        ]);
    }

    public function importTemplate(Request $request)
    {
        $this->authorizeView($request->user());
        $format = strtolower((string) $request->query('format', 'xlsx'));

        $curYear = (int) date('Y');
        $tahunAktif = AcademicYear::where('is_active', true)->value('name') ?? "{$curYear}/" . ($curYear + 1);
        $semesterAktif = Semester::where('is_active', true)->value('name') ?? 'Semester Ganjil';
        $sampleKelas = Kelas::whereNull('deleted_at')->value('nama_kelas') ?? 'Kelas 1A';
        $sampleMapel = Subject::whereNull('deleted_at')->value('nama_mapel') ?? 'Bahasa Arab';
        $sampleGuru = Employee::whereNull('deleted_at')->value('nama_lengkap') ?? 'Nama Guru';

        $headers = ['No', 'Hari', 'Jam Mulai', 'Jam Selesai', 'Mata Pelajaran', 'Kelas', 'Guru Pengampu', 'Tahun Ajaran', 'Semester', 'Ruangan', 'Status'];
        $sample = [1, 'Senin', '07:30', '08:45', $sampleMapel, $sampleKelas, $sampleGuru, $tahunAktif, $semesterAktif, $sampleKelas, 'Aktif'];

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Jadwal Pelajaran');
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray($sample, null, 'A2');

        if ($format === 'csv') {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Csv($spreadsheet);
            $filename = 'template_import_jadwal.csv';
            $contentType = 'text/csv; charset=UTF-8';
        } else {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $filename = 'template_import_jadwal.xlsx';
            $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, ['Content-Type' => $contentType]);
    }

    public function import(Request $request, ScheduleImportService $importer): JsonResponse
    {
        $user = $request->user();
        $this->authorizeManage($user, 'create');

        $overwrite = filter_var($request->input('overwrite', false), FILTER_VALIDATE_BOOLEAN);
        $requestedUnitId = $request->input('unit_pendidikan_id') ?: $request->input('unit_id');

        $accessibleUnitIds = $this->accessibleUnitIds($user);
        if ($accessibleUnitIds !== null) {
            if (empty($accessibleUnitIds)) {
                abort(403, 'Anda tidak memiliki akses unit pendidikan untuk mengimpor jadwal.');
            }
            if ($requestedUnitId && ! in_array($requestedUnitId, $accessibleUnitIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke unit pendidikan yang dipilih.');
            }
            $defaultUnitId = $requestedUnitId ?: $accessibleUnitIds[0];
        } else {
            $defaultUnitId = $requestedUnitId ?: null;
        }

        if ($request->hasFile('file')) {
            $request->validate([
                'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
            ]);

            $file = $request->file('file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
            $tmpDir = storage_path('app/imports');
            if (! is_dir($tmpDir)) {
                @mkdir($tmpDir, 0755, true);
            }
            $tmpPath = $tmpDir . '/import_sched_' . uniqid() . '.' . $ext;
            $file->move($tmpDir, basename($tmpPath));

            try {
                $result = $importer->importFromFile(
                    $tmpPath,
                    $defaultUnitId,
                    (string) $user->id,
                    $overwrite,
                    false,
                    'web_schedule_import'
                );
                @unlink($tmpPath);
            } catch (\Throwable $e) {
                @unlink($tmpPath);

                return response()->json([
                    'status' => 'error',
                    'message' => 'Gagal membaca berkas jadwal: ' . $e->getMessage(),
                ], 422);
            }
        } else {
            $rows = $request->input('data', $request->input('rows', []));
            if (is_string($rows)) {
                $decoded = json_decode($rows, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $rows = $decoded;
                }
            }

            if (! is_array($rows) || empty($rows)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Berkas spreadsheet atau payload data jadwal tidak boleh kosong.',
                ], 422);
            }

            $result = $importer->prosesImport(
                $rows,
                $defaultUnitId,
                (string) $user->id,
                $overwrite,
                false,
                'web_schedule_import'
            );
        }

        $totalSuccess = ($result['berhasil'] ?? 0) + ($result['diperbarui'] ?? 0);

        return response()->json([
            'status' => 'success',
            'message' => "Proses impor jadwal selesai: {$totalSuccess} tersimpan ({$result['berhasil']} baru, {$result['diperbarui']} diperbarui), {$result['duplikat']} dilewati, {$result['gagal']} gagal.",
            'data' => $result,
        ]);
    }
}
