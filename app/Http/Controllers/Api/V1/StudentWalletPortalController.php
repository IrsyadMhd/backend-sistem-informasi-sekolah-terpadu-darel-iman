<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ParentModel;
use App\Models\Student;
use App\Models\WalletLimitRequest;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\StudentWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StudentWalletPortalController extends Controller
{
    public function __construct(
        private readonly StudentWalletService $walletService
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $student = $this->resolvePortalStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Data siswa tidak ditemukan.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->walletService->getStudentWalletSummary($student),
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $student = $this->resolvePortalStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Data siswa tidak ditemukan.'], 404);
        }

        $type = strtoupper((string) $request->query('type', 'ALL'));
        $perPage = min(50, max(5, (int) $request->query('per_page', 20)));

        $query = WalletTransaction::query()
            ->where('student_id', $student->id)
            ->orderByDesc('transacted_at')
            ->orderByDesc('created_at');

        if ($type !== '' && $type !== 'ALL') {
            $query->where('type', $type);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('transacted_at', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('transacted_at', '<=', $request->query('date_to'));
        }

        $paginated = $query->paginate($perPage);

        $pendingTopups = WalletTopup::query()
            ->where('student_id', $student->id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn (WalletTopup $t) => $this->walletService->formatTopup($t))
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'transactions' => collect($paginated->items())->map(fn (WalletTransaction $tx) => $this->walletService->formatTransaction($tx))->values(),
                'topups' => $pendingTopups,
                'meta' => [
                    'current_page' => $paginated->currentPage(),
                    'last_page' => $paginated->lastPage(),
                    'total' => $paginated->total(),
                    'per_page' => $paginated->perPage(),
                ],
            ],
        ]);
    }

    public function createTopup(Request $request): JsonResponse
    {
        $student = $this->resolvePortalStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Data siswa tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'nominal' => ['required', 'integer', 'min:10000', 'max:1000000'],
            'bank' => ['nullable', 'string', 'in:BSI,NAGARI'],
        ]);

        // Kebijakan saat ini: bank default & utama ke BSI SIPDEI
        $bank = strtoupper((string) ($validated['bank'] ?? 'BSI'));
        $result = $this->walletService->createTopup(
            $student,
            (int) $validated['nominal'],
            $request->user()?->id,
            $bank
        );

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
            'data' => $result['data'] ?? null,
            'active_topup' => $result['active_topup'] ?? null,
            'errors' => $result['errors'] ?? null,
        ], $result['http_status'] ?? ($result['success'] ? 200 : 422));
    }

    public function checkTopupStatus(Request $request, string $topupId): JsonResponse
    {
        $student = $this->resolvePortalStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Data siswa tidak ditemukan.'], 404);
        }

        $topup = WalletTopup::query()
            ->where('id', $topupId)
            ->where('student_id', $student->id)
            ->first();

        if (! $topup) {
            return response()->json(['success' => false, 'message' => 'Transaksi top up tidak ditemukan.'], 404);
        }

        $result = $this->walletService->checkTopupStatus($student, $topup);

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
            'data' => $result['data'] ?? null,
            'balance' => $result['balance'] ?? null,
        ], $result['http_status'] ?? 200);
    }

    public function simulateWebhookSuccess(Request $request, string $topupId): JsonResponse
    {
        if (! $this->walletService->isSimulationMode()) {
            return response()->json([
                'success' => false,
                'message' => 'Simulasi pembayaran hanya tersedia di mode lokal/simulasi.',
            ], 403);
        }

        $student = $this->resolvePortalStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Data siswa tidak ditemukan.'], 404);
        }

        $topup = WalletTopup::query()
            ->where('id', $topupId)
            ->where('student_id', $student->id)
            ->first();

        if (! $topup) {
            return response()->json(['success' => false, 'message' => 'Transaksi top up tidak ditemukan.'], 404);
        }

        $payload = [
            'event' => 'topup_saldo.berhasil',
            'id_topup' => $topup->sipdei_topup_id ?: random_int(10000, 999999),
            'ref_partner' => $topup->ref_partner,
            'nis_pembayaran' => $topup->nis_pembayaran,
            'bank' => $topup->bank,
            'nominal' => (int) $topup->nominal,
            'status' => 'SUKSES',
            'paid_at' => now('Asia/Jakarta')->toIso8601String(),
        ];

        $result = $this->walletService->handleWebhookPayload($payload, 'SIM-' . Str::uuid());

        return response()->json([
            'success' => (bool) ($result['ok'] ?? false),
            'message' => 'Simulasi callback SIPDEI (topup_saldo.berhasil) berhasil diproses.',
            'data' => $this->walletService->getStudentWalletSummary($student),
        ]);
    }

    public function limitRequests(Request $request): JsonResponse
    {
        $student = $this->resolvePortalStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Data siswa tidak ditemukan.'], 404);
        }

        $items = WalletLimitRequest::query()
            ->with('reviewer:id,name')
            ->where('student_id', $student->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (WalletLimitRequest $item) => [
                'id' => $item->id,
                'requested_daily_limit' => (int) $item->requested_daily_limit,
                'requested_per_tx_limit' => $item->requested_per_tx_limit !== null ? (int) $item->requested_per_tx_limit : null,
                'reason' => $item->reason,
                'status' => $item->status,
                'review_notes' => $item->review_notes,
                'reviewer_name' => $item->reviewer?->name,
                'reviewed_at' => $item->reviewed_at?->toIso8601String(),
                'created_at' => $item->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }

    public function requestLimit(Request $request): JsonResponse
    {
        $student = $this->resolvePortalStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Data siswa tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (! $user || ! $user->hasAnyRole(['Orang Tua', 'orang_tua', 'orang-tua', 'Orangtua', 'Wali Murid', 'parent', 'Wali', 'wali', 'Super Admin', 'super_admin'])) {
            return response()->json(['success' => false, 'message' => 'Hanya Orang Tua/Wali yang dapat mengajukan perubahan batas belanja.'], 403);
        }

        $validated = $request->validate([
            'requested_daily_limit' => ['required', 'integer', 'min:5000', 'max:1000000'],
            'requested_per_tx_limit' => ['nullable', 'integer', 'min:1000', 'max:1000000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $unitSetting = $this->walletService->getUnitSetting($student->unit_id);
        if ($unitSetting && ! $unitSetting->allow_parent_limit_request) {
            return response()->json([
                'success' => false,
                'message' => 'Unit pendidikan saat ini tidak mengizinkan pengajuan perubahan batas belanja oleh orang tua.',
            ], 403);
        }

        $existingPending = WalletLimitRequest::query()
            ->where('student_id', $student->id)
            ->where('status', 'PENDING')
            ->first();

        if ($existingPending) {
            $existingPending->update([
                'requested_daily_limit' => (int) $validated['requested_daily_limit'],
                'requested_per_tx_limit' => $validated['requested_per_tx_limit'] ?? null,
                'reason' => $validated['reason'] ?? $existingPending->reason,
                'requested_by' => $user->id,
            ]);
            $req = $existingPending->fresh();
        } else {
            $req = WalletLimitRequest::create([
                'student_id' => $student->id,
                'unit_id' => $student->unit_id,
                'requested_by' => $user->id,
                'requested_daily_limit' => (int) $validated['requested_daily_limit'],
                'requested_per_tx_limit' => $validated['requested_per_tx_limit'] ?? null,
                'reason' => $validated['reason'] ?? null,
                'status' => 'PENDING',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan batas maksimal belanja berhasil dikirim dan menunggu verifikasi pihak sekolah.',
            'data' => $req,
        ], 201);
    }

    public function setPin(Request $request): JsonResponse
    {
        $student = $this->resolvePortalStudent($request);
        if (! $student) {
            return response()->json(['success' => false, 'message' => 'Data siswa tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'current_pin' => ['nullable', 'digits:6'],
            'new_pin' => ['required', 'digits:6'],
            'confirm_pin' => ['required', 'same:new_pin'],
        ], [
            'current_pin.digits' => 'PIN lama harus terdiri dari 6 digit angka.',
            'new_pin.required' => 'PIN baru wajib diisi.',
            'new_pin.digits' => 'PIN baru harus terdiri dari 6 digit angka.',
            'confirm_pin.required' => 'Konfirmasi PIN wajib diisi.',
            'confirm_pin.same' => 'Konfirmasi PIN tidak cocok dengan PIN baru.',
        ]);

        $user = $request->user();
        $isParentOrAdmin = $user && $user->hasAnyRole([
            'Orang Tua', 'orang_tua', 'orang-tua', 'Orangtua', 'Wali Murid', 'parent', 'Wali', 'wali',
            'Super Admin', 'super_admin', 'Admin', 'admin',
        ]);

        // Orang tua dapat langsung mengatur / mereset PIN anak tanpa memasukkan PIN lama
        $result = $this->walletService->setOrChangePin(
            student: $student,
            newPin: (string) $validated['new_pin'],
            currentPin: $validated['current_pin'] ?? null,
            bypassCurrentCheck: $isParentOrAdmin
        );

        return response()->json($result, $result['http_status'] ?? 200);
    }

    private function resolvePortalStudent(Request $request): ?Student
    {
        $user = $request->user();
        if (! $user) {
            return null;
        }

        if ($user->hasAnyRole(['Siswa', 'siswa', 'student'])) {
            $selfStudent = Student::with(['kelas.unitPendidikan', 'educationUnit'])
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->first();
            if ($selfStudent) {
                return $selfStudent;
            }
        }

        $selectedChildId = $request->header('X-Child-Id')
            ?? $request->header('X-Student-Id')
            ?? $request->query('student_id')
            ?? $request->input('student_id')
            ?? $request->query('child_id')
            ?? $request->input('child_id');

        $parent = ParentModel::where('user_id', $user->id)->first();

        $parentStudentsQuery = function (ParentModel $p) {
            return Student::query()->where(function ($query) use ($p) {
                $query->where('parent_id', $p->id)
                    ->orWhereHas('parentsPivot', fn ($pivot) => $pivot->whereKey($p->id));
            });
        };

        if ($selectedChildId && Str::isUuid($selectedChildId)) {
            if ($parent) {
                $child = $parentStudentsQuery($parent)
                    ->with(['kelas.unitPendidikan', 'educationUnit'])
                    ->whereKey($selectedChildId)
                    ->where('is_active', true)
                    ->first();
                if ($child) {
                    return $child;
                }
            }

            $ownChild = Student::with(['kelas.unitPendidikan', 'educationUnit'])
                ->where('user_id', $user->id)
                ->whereKey($selectedChildId)
                ->where('is_active', true)
                ->first();
            if ($ownChild) {
                return $ownChild;
            }

            if ($user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin', 'Yayasan', 'yayasan'])) {
                return Student::with(['kelas.unitPendidikan', 'educationUnit'])
                    ->whereKey($selectedChildId)
                    ->where('is_active', true)
                    ->first();
            }

            return null;
        }

        if ($parent) {
            $firstChild = $parentStudentsQuery($parent)
                ->with(['kelas.unitPendidikan', 'educationUnit'])
                ->where('is_active', true)
                ->orderBy('full_name')
                ->first();
            if ($firstChild) {
                return $firstChild;
            }
        }

        if ($user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin', 'Yayasan', 'yayasan'])) {
            return Student::with(['kelas.unitPendidikan', 'educationUnit'])
                ->where('is_active', true)
                ->orderBy('full_name')
                ->first();
        }

        return null;
    }
}

