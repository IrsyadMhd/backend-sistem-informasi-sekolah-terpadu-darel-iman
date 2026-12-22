<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OperatorDashboardService
{
    public function getDashboardOverview($user, array $filters = []): array
    {
        $academicPeriodService = app(\App\Services\AcademicPeriodService::class);
        $activeAcademicYear = $academicPeriodService->getActiveYear();
        $activeSemester = $academicPeriodService->getActiveSemester($activeAcademicYear?->id);

        // Operator melekat pada unit via data Employee; bila ada unit, scope data ke unit tsb.
        $employee = Employee::where('user_id', $user->id)->first();
        $unitId = ! empty($filters['unit_id']) && $filters['unit_id'] !== 'all'
            ? $filters['unit_id']
            : ($employee ? $employee->unit_id : null);
        $unit = $unitId ? EducationUnit::find($unitId) : null;
        $kelasId = ! empty($filters['kelas_id']) && $filters['kelas_id'] !== 'all' ? $filters['kelas_id'] : null;

        $studentQuery = Student::query();
        $userQuery = User::query()->where('is_active', true);
        $classQuery = Kelas::query()->where('status', 'Aktif');
        if ($unitId) {
            $studentQuery->where('unit_id', $unitId);
            $userQuery->whereHas('employee', fn ($query) => $query->where('unit_id', $unitId));
            $classQuery->where('unit_pendidikan_id', $unitId);
        }
        if ($kelasId) {
            $studentQuery->where('kelas_id', $kelasId);
        }

        $totalSiswa = (clone $studentQuery)->where('is_active', true)->count();
        $empStats = app(EmployeeService::class)->getSummaryCounts([
            'unit_id' => $unitId ?: null,
            'exclude_restricted_roles' => true,
        ]);
        $totalPegawai = (int) ($empStats['total_pegawai'] ?? 0);
        $totalUsers = $userQuery->count();
        $totalKelasAktif = (clone $classQuery)->count();

        $kelasOptions = (clone $classQuery)
            ->orderBy('nama_kelas')
            ->get(['id', 'nama_kelas'])
            ->map(fn ($k) => ['id' => (string) $k->id, 'name' => $k->nama_kelas])
            ->values()
            ->all();

        $recentActivities = [];
        if (Schema::hasTable('login_events')) {
            $logQuery = DB::table('login_events')
                ->leftJoin('users', 'login_events.user_id', '=', 'users.id')
                ->leftJoin('employees', 'users.id', '=', 'employees.user_id')
                ->select(
                    'login_events.id',
                    'login_events.status as login_status',
                    'login_events.portal_type',
                    'login_events.ip_address',
                    'login_events.created_at',
                    'users.name as user_name',
                    'users.metadata as user_metadata',
                    'employees.nama_lengkap as emp_name',
                    'employees.jenis_kelamin as emp_gender',
                    'employees.foto as emp_foto'
                );

            if ($unitId) {
                $logQuery->where('employees.unit_id', $unitId);
            }

            if (! empty($filters['period']) && $filters['period'] === 'today') {
                $logQuery->whereDate('login_events.created_at', now()->toDateString());
            } elseif (! empty($filters['period']) && $filters['period'] === 'week') {
                $logQuery->where('login_events.created_at', '>=', now()->startOfWeek());
            }

            if (! empty($filters['activity_status']) && $filters['activity_status'] !== 'all') {
                $logQuery->where('login_events.status', $filters['activity_status']);
            }

            $recentActivities = $logQuery
                ->orderByDesc('login_events.created_at')
                ->limit(40)
                ->get()
                ->map(function ($log) {
                    $cTime = Carbon::parse($log->created_at);
                    $portal = ucfirst((string) ($log->portal_type ?: 'Portal'));
                    $userMeta = is_string($log->user_metadata) ? (json_decode($log->user_metadata, true) ?: []) : (is_array($log->user_metadata) ? $log->user_metadata : []);
                    $rawGender = strtolower(trim((string) ($log->emp_gender ?? $userMeta['gender'] ?? $userMeta['jenis_kelamin'] ?? '')));
                    $gender = in_array($rawGender, ['p', 'female', 'perempuan', 'wanita'], true)
                        ? 'female'
                        : (in_array($rawGender, ['l', 'male', 'laki-laki', 'laki', 'pria'], true) ? 'male' : null);

                    return [
                        'id' => (string) $log->id,
                        'action' => ($log->login_status === 'success' ? 'Login Berhasil ke ' : 'Percobaan Akses ') . $portal . ($log->ip_address ? " ({$log->ip_address})" : ''),
                        'module' => $portal,
                        'user' => $log->emp_name ?: ($log->user_name ?: 'Pengguna Sistem'),
                        'gender' => $gender,
                        'avatar_url' => $log->emp_foto ?? ($userMeta['avatar_url'] ?? $userMeta['photo_url'] ?? $userMeta['foto'] ?? null),
                        'status' => $log->login_status === 'success' ? 'Sukses' : 'Gagal',
                        'timestamp' => $cTime->locale('id')->translatedFormat('d M Y, H:i') . ' WIB',
                    ];
                })
                ->values()
                ->all();
        }

        $kpis = [
            'total_users' => ['total' => $totalUsers, 'growth' => 0],
            'total_students' => ['total' => $totalSiswa, 'growth' => 0],
            'total_employees' => ['total' => $totalPegawai, 'growth' => 0],
            'active_classes' => ['total' => $totalKelasAktif, 'growth' => 0],
        ];

        return [
            'context' => [
                'role' => 'Operator Sekolah',
                'unit' => $unit ? [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'nama' => $unit->name,
                    'code' => $unit->code,
                ] : null,
                'tahun_ajaran' => $activeAcademicYear ? ['id' => $activeAcademicYear->id, 'nama' => $activeAcademicYear->name ?? $activeAcademicYear->year_name ?? $activeAcademicYear->nama] : null,
                'semester' => $activeSemester ? ['id' => $activeSemester->id, 'nama' => $activeSemester->name ?? $activeSemester->nama] : null,
            ],
            'filter_options' => [
                'kelas' => $kelasOptions,
            ],
            'kpis' => $kpis,
            'charts' => [
                'data_density' => [
                    ['name' => 'Siswa', 'total' => $totalSiswa],
                    ['name' => 'Pegawai', 'total' => $totalPegawai],
                    ['name' => 'Kelas Aktif', 'total' => $totalKelasAktif],
                ],
            ],
            'tables' => [
                'recent_activities' => $recentActivities,
            ],
        ];
    }

    public function getUnitUsers($user, array $filters = []): array
    {
        $employee = Employee::where('user_id', $user->id)->first();
        $unitId = $employee ? $employee->unit_id : null;
        $perPage = min(max((int) ($filters['per_page'] ?? 10), 1), 100);
        $search = trim((string) ($filters['search'] ?? ''));

        $baseQuery = User::query()
            ->with(['roles:id,name', 'employee:id,user_id,unit_id,nama_lengkap,niy,jenis_kelamin,foto'])
            ->where('is_active', true);

        if ($unitId) {
            $baseQuery->whereHas('employee', fn ($query) => $query->where('unit_id', $unitId));
        }

        if ($search !== '') {
            $baseQuery->where(function ($query) use ($search) {
                $query->where('name', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%");
            });
        }

        $total = (clone $baseQuery)->count();
        $withRole = (clone $baseQuery)->whereHas('roles')->count();
        $paginator = (clone $baseQuery)->orderBy('name')->paginate($perPage);
        $paginator->getCollection()->transform(function (User $u) {
            $userMeta = is_array($u->metadata) ? $u->metadata : [];
            $rawGender = strtolower(trim((string) ($u->employee?->jenis_kelamin ?? $userMeta['gender'] ?? $userMeta['jenis_kelamin'] ?? '')));
            $gender = in_array($rawGender, ['p', 'female', 'perempuan', 'wanita'], true)
                ? 'female'
                : (in_array($rawGender, ['l', 'male', 'laki-laki', 'laki', 'pria'], true) ? 'male' : null);

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'is_active' => (bool) $u->is_active,
                'roles' => $u->roles->pluck('name')->values()->all(),
                'employee' => $u->employee,
                'gender' => $gender,
                'avatar_url' => $u->employee?->foto ?? ($userMeta['avatar_url'] ?? $userMeta['photo_url'] ?? $userMeta['foto'] ?? null),
                'created_at' => $u->created_at,
            ];
        });

        return [
            'paginator' => $paginator,
            'summary' => [
                'total' => $total,
                'with_role' => $withRole,
            ],
        ];
    }
}
