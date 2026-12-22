<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EducationUnit;
use App\Models\Kelas;
use App\Models\Student;
use App\Models\StudentWallet;
use App\Models\UnitWalletSetting;
use App\Models\WalletLimitRequest;
use App\Models\WalletTransaction;
use App\Services\StudentWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletGovernanceController extends Controller
{
    public function __construct(
        private readonly StudentWalletService $walletService
    ) {}

    public function unitSettings(Request $request): JsonResponse
    {
        $user = $request->user();
        $accessScope = app(\App\Services\AccessScopeService::class);
        $unitsQuery = EducationUnit::query()->orderBy('name');

        if ($user && ! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            $unitsQuery->whereIn('id', $allowedUnitIds);
        }

        $units = $unitsQuery->get();
        $settings = UnitWalletSetting::query()
            ->whereIn('unit_id', $units->pluck('id'))
            ->get()
            ->keyBy('unit_id');

        $data = $units->map(function (EducationUnit $unit) use ($settings) {
            $setting = $settings->get($unit->id) ?? $this->walletService->getUnitSetting($unit->id);

            return [
                'unit_id' => $unit->id,
                'unit_name' => $unit->name,
                'unit_code' => $unit->code,
                'is_wallet_active' => (bool) ($setting?->is_wallet_active ?? true),
                'default_daily_limit' => (int) ($setting?->default_daily_limit ?? 25000),
                'default_per_tx_limit' => $setting?->default_per_tx_limit !== null ? (int) $setting->default_per_tx_limit : null,
                'max_parent_request_limit' => $setting?->max_parent_request_limit !== null ? (int) $setting->max_parent_request_limit : null,
                'allow_parent_limit_request' => (bool) ($setting?->allow_parent_limit_request ?? true),
                'require_pin' => (bool) ($setting?->require_pin ?? true),
                'pin_free_max_amount' => (int) ($setting?->pin_free_max_amount ?? 0),
                'max_pin_attempts' => (int) ($setting?->max_pin_attempts ?? 5),
                'pin_lock_minutes' => (int) ($setting?->pin_lock_minutes ?? 15),
                'updated_at' => $setting?->updated_at?->toIso8601String(),
            ];
        })->values();

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function updateUnitSetting(Request $request, string $unitId): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin', 'Admin Unit', 'admin_unit', 'Kepala Sekolah', 'kepala_sekolah', 'Tata Usaha', 'tata_usaha', 'Operator', 'operator'])) {
            return response()->json(['success' => false, 'message' => 'Hanya Kepala Sekolah, Admin Unit, Tata Usaha, atau Admin yang dapat mengubah aturan unit.'], 403);
        }

        $accessScope = app(\App\Services\AccessScopeService::class);
        if (! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if (! in_array((string) $unitId, array_map('strval', $allowedUnitIds), true)) {
                return response()->json(['success' => false, 'message' => 'Anda hanya dapat mengatur unit pendidikan Anda sendiri.'], 403);
            }
        }

        $validated = $request->validate([
            'is_wallet_active' => ['required', 'boolean'],
            'default_daily_limit' => ['required', 'integer', 'min:0', 'max:5000000'],
            'default_per_tx_limit' => ['nullable', 'integer', 'min:0', 'max:5000000'],
            'max_parent_request_limit' => ['nullable', 'integer', 'min:0', 'max:5000000'],
            'allow_parent_limit_request' => ['required', 'boolean'],
            'require_pin' => ['sometimes', 'boolean'],
            'pin_free_max_amount' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'max_pin_attempts' => ['sometimes', 'integer', 'min:3', 'max:10'],
            'pin_lock_minutes' => ['sometimes', 'integer', 'min:5', 'max:1440'],
        ]);

        $setting = UnitWalletSetting::updateOrCreate(
            ['unit_id' => $unitId],
            array_merge($validated, ['updated_by' => $user->id])
        );

        return response()->json([
            'success' => true,
            'message' => 'Aturan batas belanja unit pendidikan berhasil disimpan.',
            'data' => $setting,
        ]);
    }

    public function students(Request $request): JsonResponse
    {
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $perPage = min(50, max(10, (int) $request->query('per_page', 15)));

        $query = Student::query()
            ->with(['kelas:id,nama_kelas', 'educationUnit:id,name'])
            ->where('is_active', true)
            ->orderBy('full_name');

        $this->applyScope($query, $user, $request->query('unit_id'), $request->query('kelas_id'));

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('nis', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%");
            });
        }

        $paginated = $query->paginate($perPage);
        $studentModels = collect($paginated->items());
        $studentIds = $studentModels->pluck('id')->all();
        $unitIds = $studentModels->pluck('unit_id')->filter()->unique()->values()->all();

        $walletsByStudent = StudentWallet::query()
            ->whereIn('student_id', $studentIds)
            ->get()
            ->keyBy('student_id');

        $unitSettingsByUnit = UnitWalletSetting::query()
            ->whereIn('unit_id', $unitIds)
            ->get()
            ->keyBy('unit_id');

        $spentTodayByStudent = WalletTransaction::query()
            ->selectRaw('student_id, COALESCE(SUM(amount), 0) as total')
            ->whereIn('student_id', $studentIds)
            ->where('type', 'PURCHASE')
            ->where('status', 'SUCCESS')
            ->where('transacted_at', '>=', now('Asia/Jakarta')->startOfDay()->utc())
            ->groupBy('student_id')
            ->pluck('total', 'student_id');

        $items = $studentModels->map(function (Student $student) use ($walletsByStudent, $unitSettingsByUnit, $spentTodayByStudent) {
            $wallet = $walletsByStudent->get($student->id) ?? $this->walletService->getOrCreateWallet($student);
            $unitSetting = $student->unit_id ? $unitSettingsByUnit->get($student->unit_id) : null;

            $isWalletActive = $unitSetting ? (bool) $unitSetting->is_wallet_active : true;
            $unitDailyLimit = $unitSetting ? (int) $unitSetting->default_daily_limit : 25000;
            $unitPerTxLimit = $unitSetting?->default_per_tx_limit !== null ? (int) $unitSetting->default_per_tx_limit : null;

            $effectiveDailyLimit = $wallet->daily_limit_override !== null
                ? (int) $wallet->daily_limit_override
                : $unitDailyLimit;

            $effectivePerTxLimit = $wallet->per_tx_limit_override !== null
                ? (int) $wallet->per_tx_limit_override
                : $unitPerTxLimit;

            $spentToday = (int) ($spentTodayByStudent->get($student->id) ?? 0);
            $remainingDailyLimit = max(0, $effectiveDailyLimit - $spentToday);

            $limits = [
                'is_wallet_active' => $isWalletActive,
                'is_frozen' => (bool) $wallet->is_frozen,
                'frozen_reason' => $wallet->frozen_reason,
                'unit_daily_limit' => $unitDailyLimit,
                'unit_per_tx_limit' => $unitPerTxLimit,
                'student_daily_limit_override' => $wallet->daily_limit_override !== null ? (int) $wallet->daily_limit_override : null,
                'student_per_tx_limit_override' => $wallet->per_tx_limit_override !== null ? (int) $wallet->per_tx_limit_override : null,
                'effective_daily_limit' => $effectiveDailyLimit,
                'effective_per_tx_limit' => $effectivePerTxLimit,
                'spent_today' => $spentToday,
                'remaining_daily_limit' => $remainingDailyLimit,
                'allow_parent_limit_request' => $unitSetting ? (bool) $unitSetting->allow_parent_limit_request : true,
                'max_parent_request_limit' => $unitSetting?->max_parent_request_limit !== null ? (int) $unitSetting->max_parent_request_limit : null,
            ];

            return [
                'student_id' => $student->id,
                'nis' => $student->nis,
                'full_name' => $student->full_name,
                'class_name' => $student->kelas?->nama_kelas ?? '-',
                'unit_id' => $student->unit_id,
                'unit_name' => $student->educationUnit?->name ?? '-',
                'balance' => (int) $wallet->balance,
                'limits' => $limits,
                'pin_security' => $this->walletService->resolvePinPolicy($student, $wallet),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    public function resetStudentPin(Request $request, string $studentId): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin', 'Admin Unit', 'admin_unit', 'Kepala Sekolah', 'kepala_sekolah', 'Tata Usaha', 'tata_usaha', 'Operator', 'operator', 'Musyrif', 'musyrif'])) {
            return response()->json(['success' => false, 'message' => 'Anda tidak memiliki izin untuk mereset PIN belanja siswa.'], 403);
        }

        $student = Student::query()->find($studentId);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Siswa tidak ditemukan.'], 404);
        }

        $accessScope = app(\App\Services\AccessScopeService::class);
        if (! $accessScope->hasGlobalScope($user)) {
            $allowedUnitIds = $accessScope->accessibleEducationUnits($user)->pluck('id')->all();
            if (! in_array((string) $student->unit_id, array_map('strval', $allowedUnitIds), true)) {
                return response()->json(['success' => false, 'message' => 'Anda hanya dapat mereset PIN siswa pada unit pendidikan Anda sendiri.'], 403);
            }
        }

        $validated = $request->validate([
            'new_pin' => ['nullable', 'digits:6'],
        ]);

        $result = $this->walletService->resetStudentPin($student, $validated['new_pin'] ?? null);

        return response()->json($result, $result['http_status'] ?? 200);
    }

    public function updateStudentLimit(Request $request, string $studentId): JsonResponse
    {
        $user = $request->user();
        $student = Student::where('is_active', true)->find($studentId);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Siswa tidak ditemukan.'], 404);
        }

        if (! $this->canManageStudent($user, $student)) {
            return response()->json(['success' => false, 'message' => 'Anda tidak memiliki akses untuk mengatur batas belanja siswa ini.'], 403);
        }

        $validated = $request->validate([
            'daily_limit_override' => ['nullable', 'integer', 'min:0', 'max:5000000'],
            'per_tx_limit_override' => ['nullable', 'integer', 'min:0', 'max:5000000'],
            'is_frozen' => ['sometimes', 'boolean'],
            'frozen_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $wallet = $this->walletService->getOrCreateWallet($student);
        $wallet->update([
            'daily_limit_override' => $validated['daily_limit_override'],
            'per_tx_limit_override' => $validated['per_tx_limit_override'] ?? null,
            'is_frozen' => $validated['is_frozen'] ?? $wallet->is_frozen,
            'frozen_reason' => ($validated['is_frozen'] ?? $wallet->is_frozen) ? ($validated['frozen_reason'] ?? $wallet->frozen_reason) : null,
            'limit_updated_by' => $user?->id,
            'limit_updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Batas belanja siswa berhasil diperbarui.',
            'data' => $this->walletService->getStudentWalletSummary($student),
        ]);
    }

    public function limitRequests(Request $request): JsonResponse
    {
        $user = $request->user();
        $status = strtoupper((string) $request->query('status', 'PENDING'));

        $query = WalletLimitRequest::query()
            ->with(['student:id,nis,full_name,kelas_id,unit_id', 'student.kelas:id,nama_kelas', 'student.educationUnit:id,name', 'requester:id,name', 'reviewer:id,name'])
            ->orderByDesc('created_at');

        if ($status !== '' && $status !== 'ALL') {
            $query->where('status', $status);
        }

        if ($user && ! $user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin'])) {
            $query->whereHas('student', function ($sq) use ($user) {
                $this->applyScope($sq, $user, null, null);
            });
        }

        $items = $query->paginate(20);

        return response()->json([
            'success' => true,
            'data' => collect($items->items())->map(fn (WalletLimitRequest $r) => [
                'id' => $r->id,
                'student_id' => $r->student_id,
                'student_name' => $r->student?->full_name ?? '-',
                'student_nis' => $r->student?->nis ?? '-',
                'class_name' => $r->student?->kelas?->nama_kelas ?? '-',
                'unit_name' => $r->student?->educationUnit?->name ?? '-',
                'requester_name' => $r->requester?->name ?? 'Orang Tua',
                'requested_daily_limit' => (int) $r->requested_daily_limit,
                'requested_per_tx_limit' => $r->requested_per_tx_limit !== null ? (int) $r->requested_per_tx_limit : null,
                'reason' => $r->reason,
                'status' => $r->status,
                'reviewer_name' => $r->reviewer?->name,
                'review_notes' => $r->review_notes,
                'reviewed_at' => $r->reviewed_at?->toIso8601String(),
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function reviewLimitRequest(Request $request, string $requestId): JsonResponse
    {
        $user = $request->user();
        $limitReq = WalletLimitRequest::with('student')->find($requestId);
        if (! $limitReq || ! $limitReq->student) {
            return response()->json(['success' => false, 'message' => 'Pengajuan tidak ditemukan.'], 404);
        }

        if (! $this->canManageStudent($user, $limitReq->student)) {
            return response()->json(['success' => false, 'message' => 'Anda tidak berwenang memverifikasi pengajuan siswa ini.'], 403);
        }

        $validated = $request->validate([
            'decision' => ['required', 'string', 'in:APPROVED,REJECTED'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($limitReq->status !== 'PENDING') {
            return response()->json(['success' => false, 'message' => 'Pengajuan ini sudah diproses sebelumnya.'], 422);
        }

        DB::transaction(function () use ($limitReq, $validated, $user) {
            $limitReq->update([
                'status' => $validated['decision'],
                'reviewed_by' => $user?->id,
                'reviewed_at' => now(),
                'review_notes' => $validated['review_notes'] ?? null,
            ]);

            if ($validated['decision'] === 'APPROVED') {
                $wallet = $this->walletService->getOrCreateWallet($limitReq->student);
                $wallet->update([
                    'daily_limit_override' => (int) $limitReq->requested_daily_limit,
                    'per_tx_limit_override' => $limitReq->requested_per_tx_limit,
                    'limit_updated_by' => $user?->id,
                    'limit_updated_at' => now(),
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => $validated['decision'] === 'APPROVED'
                ? 'Pengajuan batas belanja disetujui dan langsung diterapkan.'
                : 'Pengajuan batas belanja ditolak.',
            'data' => $limitReq->fresh(),
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = WalletTransaction::query()
            ->with(['student:id,nis,full_name,unit_id,kelas_id', 'student.kelas:id,nama_kelas'])
            ->orderByDesc('transacted_at');

        if ($request->filled('type') && strtoupper((string) $request->query('type')) !== 'ALL') {
            $query->where('type', strtoupper((string) $request->query('type')));
        }

        if ($user && ! $user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin'])) {
            $query->whereHas('student', function ($sq) use ($user) {
                $this->applyScope($sq, $user, null, null);
            });
        }

        $paginated = $query->paginate(25);

        return response()->json([
            'success' => true,
            'data' => collect($paginated->items())->map(fn (WalletTransaction $tx) => array_merge(
                $this->walletService->formatTransaction($tx),
                [
                    'student_name' => $tx->student?->full_name ?? '-',
                    'student_nis' => $tx->student?->nis ?? '-',
                    'class_name' => $tx->student?->kelas?->nama_kelas ?? '-',
                ]
            ))->values(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    private function applyScope($query, $user, ?string $unitId, ?string $kelasId): void
    {
        if ($unitId) {
            $query->where('unit_id', $unitId);
        }
        if ($kelasId) {
            $query->where('kelas_id', $kelasId);
        }

        if (! $user || $user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin', 'Yayasan', 'yayasan'])) {
            return;
        }

        if ($user->hasAnyRole(['Kepala Sekolah', 'kepala_sekolah', 'Tata Usaha', 'tata_usaha', 'Operator', 'operator']) && $user->unit_id) {
            $query->where('unit_id', $user->unit_id);
            return;
        }

        if ($user->hasAnyRole(['Wali Kelas', 'wali_kelas', 'Guru', 'guru'])) {
            $homeroomIds = Kelas::query()
                ->where('wali_kelas_id', $user->id)
                ->orWhereHas('waliKelasEmployee', fn ($q) => $q->where('user_id', $user->id))
                ->pluck('id');
            if ($homeroomIds->isNotEmpty()) {
                $query->whereIn('kelas_id', $homeroomIds);
            } elseif ($user->unit_id) {
                $query->where('unit_id', $user->unit_id);
            } else {
                $query->whereRaw('1 = 0');
            }
            return;
        }

        // Defense-in-depth: role selain manajemen/guru tidak boleh melihat data apa pun
        $query->whereRaw('1 = 0');
    }

    private function canManageStudent($user, Student $student): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin'])) {
            return true;
        }

        if ($user->hasAnyRole(['Kepala Sekolah', 'kepala_sekolah', 'Tata Usaha', 'tata_usaha', 'Operator', 'operator'])) {
            return ! $user->unit_id || $user->unit_id === $student->unit_id;
        }

        if ($user->hasAnyRole(['Wali Kelas', 'wali_kelas', 'Guru', 'guru'])) {
            $homeroomIds = Kelas::query()
                ->where('wali_kelas_id', $user->id)
                ->orWhereHas('waliKelasEmployee', fn ($q) => $q->where('user_id', $user->id))
                ->pluck('id');

            return $homeroomIds->contains($student->kelas_id);
        }

        return false;
    }
}

