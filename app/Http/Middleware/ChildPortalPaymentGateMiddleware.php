<?php

namespace App\Http\Middleware;

use App\Models\ParentModel;
use App\Models\Student;
use App\Services\ChildPortalGateService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ChildPortalPaymentGateMiddleware
{
    public function __construct(
        private readonly ChildPortalGateService $gateService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!config('portal_gate.enabled', true)) {
            return $next($request);
        }

        $user = $request->user();
        if (!$user) {
            return $next($request);
        }

        // Privileged staff (Super Admin, Admin, TU, etc.) and Parents are not gated
        // Penguncian hanya berlaku untuk halaman Menu Siswa
        if ($user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin', 'Yayasan', 'yayasan', 'Tata Usaha', 'tu', 'Operator', 'operator', 'Orang Tua', 'orang_tua', 'orang-tua', 'Orangtua', 'Wali Murid', 'parent'])) {
            return $next($request);
        }

        if (ParentModel::query()->where('user_id', $user->id)->exists() && !Student::query()->where('user_id', $user->id)->exists()) {
            return $next($request);
        }

        $student = $this->resolveStudent($request);
        if (!$student) {
            return $next($request);
        }

        $access = $this->gateService->evaluatePortalAccess($student);
        if (!empty($access['allowed'])) {
            return $next($request);
        }

        // Jika menu yang diakses dibuka kuncinya melalui Pengaturan (saat SPP tertunggak)
        if ($this->isRequestMenuUnlocked($request, $access)) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'gate_blocked' => true,
            'gate_code' => $access['gate_code'] ?? 'CHILD_PAYMENT_UNPAID',
            'sipdei_status' => $access['sipdei_status'],
            'payment_status' => $access['payment_status'],
            'current_period' => $access['current_period'],
            'message' => $access['reason'] ?? 'Akses menu anak dibatasi karena status pembayaran atau NIS SIPDEI.',
            'student' => $access['student'],
        ], 403);
    }

    private function resolveStudent(Request $request): ?Student
    {
        $user = $request->user();
        $childId = $request->header('X-Child-Id') ?? $request->query('child_id') ?? $request->route('studentId');

        $parent = ParentModel::query()->where('user_id', $user->id)->first();
        if ($parent) {
            if ($childId) {
                return $parent->students()->with('educationUnit')->where('students.id', $childId)->first();
            }
            return $parent->students()->with('educationUnit')->first();
        }

        return Student::query()->with('educationUnit')->where('user_id', $user->id)->first();
    }

    private function isRequestMenuUnlocked(Request $request, array $access): bool
    {
        if (empty($access['manual_partial_unlock']) && in_array($access['gate_code'] ?? '', ['CHILD_NIS_NOT_FOUND', 'CHILD_NIS_AMBIGUOUS'], true)) {
            return false;
        }

        $unlocked = $access['unlocked_menus'] ?? [];
        if (!is_array($unlocked) || empty($unlocked)) {
            return false;
        }

        $path = ltrim($request->path(), '/');
        $map = [
            'schedules' => 'api/portal/schedules',
            'ringkasan' => 'api/portal/today-live-timeline',
            'materials' => 'api/portal/materials',
            'assignments' => 'api/portal/assignments',
            'grades' => 'api/portal/grades',
            'tahfizh' => 'api/portal/tahfizh',
            'mutabaah' => 'api/portal/mutabaah',
            'attendance' => 'api/portal/attendance',
            'student-notes' => 'api/portal/student-notes',
            'discipline' => 'api/portal/discipline-summary',
            'kisi' => 'api/portal/exam-grids',
            'ujian' => 'api/portal/cbt',
            'hasil' => 'api/portal/exam-results',
        ];

        foreach ($unlocked as $menuKey) {
            if (isset($map[$menuKey]) && str_starts_with($path, $map[$menuKey])) {
                return true;
            }
        }

        return false;
    }
}

