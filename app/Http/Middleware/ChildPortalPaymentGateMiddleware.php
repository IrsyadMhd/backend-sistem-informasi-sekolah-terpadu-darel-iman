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

        // Privileged staff (Super Admin, Admin, TU, etc.) are not gated by child payment status
        if ($user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin', 'Yayasan', 'yayasan', 'Tata Usaha', 'tu', 'Operator', 'operator'])) {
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
}

