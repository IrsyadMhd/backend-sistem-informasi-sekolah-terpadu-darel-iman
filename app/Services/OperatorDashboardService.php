<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;

class OperatorDashboardService
{
    public function getDashboardOverview($user, array $filters = []): array
    {
        $academicPeriodService = app(\App\Services\AcademicPeriodService::class);
        $activeAcademicYear = $academicPeriodService->getActiveYear();
        $activeSemester = $academicPeriodService->getActiveSemester($activeAcademicYear?->id);

        // Operator melekat pada unit via data Employee; bila ada unit, scope data ke unit tsb.
        $employee = Employee::where('user_id', $user->id)->first();
        $unitId = $employee ? $employee->unit_id : null;
        $unit = $unitId ? EducationUnit::find($unitId) : null;

        $studentQuery = Student::query();
        $userQuery = User::query()->where('is_active', true);
        $classQuery = Kelas::query()->where('status', 'Aktif');
        if ($unitId) {
            $studentQuery->where('unit_id', $unitId);
            $userQuery->whereHas('employee', fn ($query) => $query->where('unit_id', $unitId));
            $classQuery->where('unit_pendidikan_id', $unitId);
        }

        $totalSiswa = (clone $studentQuery)->where('is_active', true)->count();
        $empStats = app(EmployeeService::class)->getDashboardStats([
            'unit_id' => $unitId ?: null,
            'exclude_restricted_roles' => true,
        ]);
        $totalPegawai = (int) ($empStats['total_pegawai'] ?? 0);
        $totalUsers = $userQuery->count();
        $totalKelasAktif = $classQuery->count();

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
            'kpis' => $kpis,
            'charts' => [
                'data_density' => [
                    ['name' => 'Siswa', 'total' => $totalSiswa],
                    ['name' => 'Pegawai', 'total' => $totalPegawai],
                    ['name' => 'Kelas Aktif', 'total' => $totalKelasAktif],
                ],
            ],
            'tables' => [
                'recent_activities' => [],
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
            ->with(['roles:id,name', 'employee:id,user_id,unit_id,nama_lengkap,niy'])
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
            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'is_active' => (bool) $u->is_active,
                'roles' => $u->roles->pluck('name')->values()->all(),
                'employee' => $u->employee,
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
