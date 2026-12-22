<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use App\Services\StudentWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KoperasiWalletApiController extends Controller
{
    public function __construct(
        private readonly StudentWalletService $walletService
    ) {}

    public function lookup(Request $request): JsonResponse
    {
        if ($authError = $this->authorizeKoperasi($request)) {
            return $authError;
        }

        $validated = $request->validate([
            'qr_token' => ['nullable', 'string', 'max:2048'],
            'rfid_uid' => ['nullable', 'string', 'max:128'],
            'nis' => ['nullable', 'string', 'max:64'],
            'nisn' => ['nullable', 'string', 'max:64'],
            'student_id' => ['nullable', 'string', 'max:64'],
        ]);

        if (
            empty($validated['qr_token']) &&
            empty($validated['rfid_uid']) &&
            empty($validated['nis']) &&
            empty($validated['nisn']) &&
            empty($validated['student_id'])
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Minimal kirimkan salah satu identitas: qr_token, rfid_uid, nis, nisn, atau student_id.',
            ], 422);
        }

        $result = $this->walletService->lookupForKoperasi($validated);

        return response()->json($result, $result['http_status'] ?? 200);
    }

    public function charge(Request $request): JsonResponse
    {
        if ($authError = $this->authorizeKoperasi($request)) {
            return $authError;
        }

        $validated = $request->validate([
            'qr_token' => ['nullable', 'string', 'max:2048'],
            'rfid_uid' => ['nullable', 'string', 'max:128'],
            'nis' => ['nullable', 'string', 'max:64'],
            'nisn' => ['nullable', 'string', 'max:64'],
            'student_id' => ['nullable', 'string', 'max:64'],
            'amount' => ['required', 'integer', 'min:1'],
            'pin' => ['nullable', 'digits:6'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'merchant_name' => ['nullable', 'string', 'max:100'],
            'cashier_name' => ['nullable', 'string', 'max:100'],
            'scan_method' => ['nullable', 'string', 'in:QRCODE,RFID,NIS'],
            'description' => ['nullable', 'string', 'max:255'],
            'items' => ['nullable', 'array'],
        ]);

        if (
            empty($validated['qr_token']) &&
            empty($validated['rfid_uid']) &&
            empty($validated['nis']) &&
            empty($validated['nisn']) &&
            empty($validated['student_id'])
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Minimal kirimkan salah satu identitas: qr_token, rfid_uid, nis, nisn, atau student_id.',
            ], 422);
        }

        $result = $this->walletService->chargeForKoperasi($validated);

        if (! empty($result['success'])) {
            try {
                $txData = $result['data'] ?? [];
                $studentId = $txData['student_id'] ?? $validated['student_id'] ?? null;
                if ($studentId) {
                    $merchant = $validated['merchant_name'] ?? 'Koperasi Sekolah';
                    $amountFmt = 'Rp ' . number_format((int) $validated['amount'], 0, ',', '.');
                    $balanceAfter = isset($txData['balance_after']) ? ' Sisa saldo: Rp ' . number_format((int) $txData['balance_after'], 0, ',', '.') . '.' : '';
                    $studentName = $txData['student_name'] ?? 'Ananda';
                    app(\App\Services\ParentStudentNotificationService::class)->notifyForStudent(
                        studentId: (string) $studentId,
                        title: 'Transaksi Belanja Dompet Santri',
                        body: "{$studentName} melakukan transaksi belanja sebesar {$amountFmt} di {$merchant}.{$balanceAfter}",
                        channel: 'wallet',
                        metadata: [
                            'type' => 'wallet_charge',
                            'amount' => (int) $validated['amount'],
                            'merchant_name' => $merchant,
                            'reference_no' => $validated['reference_no'] ?? null,
                        ],
                        includeStudent: true
                    );
                }
            } catch (\Throwable) {}
        }

        return response()->json($result, $result['http_status'] ?? 200);
    }

    public function void(Request $request): JsonResponse
    {
        if ($authError = $this->authorizeKoperasi($request)) {
            return $authError;
        }

        $validated = $request->validate([
            'reference_no' => ['required', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:255'],
            'cashier_name' => ['nullable', 'string', 'max:100'],
        ]);

        $result = $this->walletService->voidKoperasiTransaction(
            $validated['reference_no'],
            $validated['reason'] ?? null,
            $validated['cashier_name'] ?? null
        );

        return response()->json($result, $result['http_status'] ?? 200);
    }

    public function transactions(Request $request): JsonResponse
    {
        if ($authError = $this->authorizeKoperasi($request)) {
            return $authError;
        }

        $perPage = min(100, max(10, (int) $request->query('per_page', 30)));
        $query = WalletTransaction::query()
            ->with('student:id,nis,full_name,unit_id')
            ->whereIn('type', ['PURCHASE', 'VOID'])
            ->orderByDesc('transacted_at');

        if ($request->filled('date')) {
            $query->whereDate('transacted_at', $request->query('date'));
        }
        if ($request->filled('scan_method')) {
            $query->where('scan_method', strtoupper((string) $request->query('scan_method')));
        }

        $paginated = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($paginated->items())->map(fn (WalletTransaction $tx) => array_merge(
                $this->walletService->formatTransaction($tx),
                [
                    'student' => $tx->student ? [
                        'id' => $tx->student->id,
                        'nis' => $tx->student->nis,
                        'full_name' => $tx->student->full_name,
                    ] : null,
                ]
            ))->values(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    private function authorizeKoperasi(Request $request): ?JsonResponse
    {
        $configuredKey = (string) config('services.koperasi.api_key', '');
        $providedKey = (string) ($request->header('X-Koperasi-Key') ?: $request->bearerToken());

        if ($configuredKey !== '') {
            if ($providedKey !== '' && hash_equals($configuredKey, $providedKey)) {
                return null;
            }
        } elseif (app()->environment(['local', 'testing', 'simulation', 'staging'])) {
            // Di mode non-produksi (local/staging) tanpa KOPERASI_API_KEY, izinkan jika ada header X-Koperasi-Key atau user terautentikasi
            if ($providedKey !== '' || $request->user('sanctum')) {
                return null;
            }
        }

        $user = $request->user('sanctum');
        if ($user && $user->hasAnyRole(['Super Admin', 'super_admin', 'Admin', 'admin', 'Tata Usaha', 'tata_usaha'])) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Akses API Koperasi ditolak. Sertakan X-Koperasi-Key yang valid.',
        ], 401);
    }
}

