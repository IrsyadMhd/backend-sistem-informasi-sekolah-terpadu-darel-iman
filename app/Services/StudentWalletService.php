<?php

namespace App\Services;

use App\Models\SiteSetting;
use App\Models\Student;
use App\Models\StudentWallet;
use App\Models\UnitWalletSetting;
use App\Models\WalletLimitRequest;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Models\WalletWebhookDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudentWalletService
{
    public function __construct(
        private readonly GateAttendanceService $gateAttendance
    ) {}

    public function getOrCreateWallet(Student $student): StudentWallet
    {
        $wallet = StudentWallet::firstOrCreate(
            ['student_id' => $student->id],
            [
                'unit_id' => $student->unit_id,
                'balance' => 0,
                'is_frozen' => false,
            ]
        );

        if ($student->unit_id && $wallet->unit_id !== $student->unit_id) {
            $wallet->unit_id = $student->unit_id;
            $wallet->save();
        }

        return $wallet;
    }

    public function getUnitSetting(?string $unitId): ?UnitWalletSetting
    {
        if (! $unitId) {
            return null;
        }

        return UnitWalletSetting::firstOrCreate(
            ['unit_id' => $unitId],
            [
                'is_wallet_active' => true,
                'default_daily_limit' => 25000,
                'default_per_tx_limit' => null,
                'max_parent_request_limit' => null,
                'allow_parent_limit_request' => true,
            ]
        );
    }

    public function resolveEffectiveLimits(Student $student, ?StudentWallet $wallet = null): array
    {
        $wallet ??= $this->getOrCreateWallet($student);
        $unitSetting = $this->getUnitSetting($student->unit_id);

        $isWalletActive = $unitSetting ? (bool) $unitSetting->is_wallet_active : true;
        $unitDailyLimit = $unitSetting ? (int) $unitSetting->default_daily_limit : 25000;
        $unitPerTxLimit = $unitSetting?->default_per_tx_limit !== null ? (int) $unitSetting->default_per_tx_limit : null;

        $effectiveDailyLimit = $wallet->daily_limit_override !== null
            ? (int) $wallet->daily_limit_override
            : $unitDailyLimit;

        $effectivePerTxLimit = $wallet->per_tx_limit_override !== null
            ? (int) $wallet->per_tx_limit_override
            : $unitPerTxLimit;

        $spentToday = (int) WalletTransaction::query()
            ->where('student_id', $student->id)
            ->where('type', 'PURCHASE')
            ->where('status', 'SUCCESS')
            ->where('transacted_at', '>=', now('Asia/Jakarta')->startOfDay()->utc())
            ->sum('amount');

        $remainingDailyLimit = max(0, $effectiveDailyLimit - $spentToday);

        return [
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
    }

    public function resolvePinPolicy(Student $student, ?StudentWallet $wallet = null): array
    {
        $wallet = $wallet ?: $this->getOrCreateWallet($student);
        $unitSetting = $this->getUnitSetting($student->unit_id);

        $unitRequirePin = $unitSetting ? (bool) $unitSetting->require_pin : true;
        $requirePin = $wallet->pin_required_override !== null
            ? (bool) $wallet->pin_required_override
            : $unitRequirePin;

        $maxAttempts = max(3, min(10, (int) ($unitSetting?->max_pin_attempts ?? 5)));
        $lockMinutes = max(5, min(1440, (int) ($unitSetting?->pin_lock_minutes ?? 15)));
        $pinFreeMaxAmount = max(0, (int) ($unitSetting?->pin_free_max_amount ?? 0));
        $isLocked = $wallet->isPinLocked();
        $failedAttempts = $isLocked ? (int) $wallet->pin_failed_attempts : ($wallet->pin_locked_until !== null ? 0 : (int) $wallet->pin_failed_attempts);

        return [
            'require_pin' => $requirePin,
            'pin_free_max_amount' => $pinFreeMaxAmount,
            'max_pin_attempts' => $maxAttempts,
            'pin_lock_minutes' => $lockMinutes,
            'has_pin' => $wallet->hasPin(),
            'pin_set_at' => $wallet->pin_set_at?->toIso8601String(),
            'is_pin_locked' => $isLocked,
            'pin_locked_until' => $isLocked ? $wallet->pin_locked_until?->toIso8601String() : null,
            'pin_failed_attempts' => $failedAttempts,
            'remaining_pin_attempts' => max(0, $maxAttempts - $failedAttempts),
        ];
    }

    public function setOrChangePin(Student $student, string $newPin, ?string $currentPin = null, bool $bypassCurrentCheck = false): array
    {
        if (! preg_match('/^\d{6}$/', $newPin)) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => 'PIN belanja wajib terdiri dari tepat 6 digit angka.',
            ];
        }

        $wallet = $this->getOrCreateWallet($student);

        if ($wallet->hasPin() && ! $bypassCurrentCheck) {
            if (! $currentPin || ! Hash::check($currentPin, $wallet->pin_hash)) {
                return [
                    'success' => false,
                    'http_status' => 422,
                    'message' => 'PIN lama tidak sesuai.',
                ];
            }
        }

        $wallet->update([
            'pin_hash' => Hash::make($newPin),
            'pin_set_at' => now(),
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ]);

        return [
            'success' => true,
            'http_status' => 200,
            'message' => 'PIN transaksi belanja koperasi berhasil disimpan.',
            'data' => $this->resolvePinPolicy($student, $wallet->fresh()),
        ];
    }

    public function resetStudentPin(Student $student, ?string $newPin = null): array
    {
        $wallet = $this->getOrCreateWallet($student);
        $updates = [
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ];

        if ($newPin !== null && $newPin !== '') {
            if (! preg_match('/^\d{6}$/', $newPin)) {
                return [
                    'success' => false,
                    'http_status' => 422,
                    'message' => 'PIN baru wajib terdiri dari tepat 6 digit angka.',
                ];
            }
            $updates['pin_hash'] = Hash::make($newPin);
            $updates['pin_set_at'] = now();
        } else {
            $updates['pin_hash'] = null;
            $updates['pin_set_at'] = null;
        }

        $wallet->update($updates);

        return [
            'success' => true,
            'http_status' => 200,
            'message' => $newPin
                ? 'PIN belanja siswa berhasil direset dan kunci PIN dibuka.'
                : 'PIN belanja siswa berhasil dihapus & kunci dibuka. Orang tua/siswa dapat membuat PIN baru melalui portal.',
            'data' => $this->resolvePinPolicy($student, $wallet->fresh()),
        ];
    }

    public function getStudentWalletSummary(Student $student): array
    {
        $wallet = $this->getOrCreateWallet($student);
        $limits = $this->resolveEffectiveLimits($student, $wallet);
        $pinSecurity = $this->resolvePinPolicy($student, $wallet);

        $activeTopup = WalletTopup::query()
            ->where('student_id', $student->id)
            ->where('status', 'MENUNGGU')
            ->where(function ($q) {
                $q->whereNull('expired_at')->orWhere('expired_at', '>', now());
            })
            ->latest()
            ->first();

        $pendingLimitRequest = WalletLimitRequest::query()
            ->where('student_id', $student->id)
            ->where('status', 'PENDING')
            ->latest()
            ->first();

        return [
            'wallet_id' => $wallet->id,
            'student' => [
                'id' => $student->id,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'nis_pembayaran' => $student->resolvePaymentIdentifier(),
                'full_name' => $student->full_name,
                'class_name' => $student->kelas?->nama_kelas ?? $student->schoolClass?->name ?? '-',
                'unit_id' => $student->unit_id,
                'unit_name' => $student->unit_name ?? $student->unit?->name ?? '-',
                'photo_url' => $student->photo_url,
            ],
            'balance' => (int) $wallet->balance,
            'limits' => $limits,
            'pin_security' => $pinSecurity,
            'active_topup' => $activeTopup ? $this->formatTopup($activeTopup) : null,
            'pending_limit_request' => $pendingLimitRequest ? [
                'id' => $pendingLimitRequest->id,
                'requested_daily_limit' => (int) $pendingLimitRequest->requested_daily_limit,
                'requested_per_tx_limit' => $pendingLimitRequest->requested_per_tx_limit !== null ? (int) $pendingLimitRequest->requested_per_tx_limit : null,
                'reason' => $pendingLimitRequest->reason,
                'status' => $pendingLimitRequest->status,
                'created_at' => $pendingLimitRequest->created_at?->toIso8601String(),
            ] : null,
            'simulation_mode' => $this->isSimulationMode(),
        ];
    }

    public function createTopup(Student $student, int $nominal, ?string $userId = null, string $bank = 'BSI'): array
    {
        if ($nominal < 10000 || $nominal > 1000000) {
            throw ValidationException::withMessages([
                'nominal' => 'Nominal top up harus antara Rp10.000 hingga Rp1.000.000.',
            ]);
        }

        $bank = strtoupper(trim($bank));
        if (! in_array($bank, ['BSI', 'NAGARI'], true)) {
            throw ValidationException::withMessages([
                'bank' => 'Bank hanya mendukung BSI atau NAGARI.',
            ]);
        }

        $nisPembayaran = $student->resolvePaymentIdentifier();
        if (! $nisPembayaran) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => 'NIS Pembayaran siswa belum terdaftar di sistem.',
            ];
        }

        $this->getOrCreateWallet($student);

        // Kembalikan topup MENUNGGU yang masih aktif jika nominal & bank sama
        $existingActive = WalletTopup::query()
            ->where('student_id', $student->id)
            ->where('status', 'MENUNGGU')
            ->where(function ($q) {
                $q->whereNull('expired_at')->orWhere('expired_at', '>', now());
            })
            ->latest()
            ->first();

        if ($existingActive) {
            if ((int) $existingActive->nominal === $nominal && $existingActive->bank === $bank) {
                return [
                    'success' => true,
                    'http_status' => 200,
                    'message' => 'Masih ada transaksi top up yang menunggu pembayaran.',
                    'data' => $this->formatTopup($existingActive),
                ];
            }

            return [
                'success' => false,
                'http_status' => 409,
                'message' => 'Masih ada transaksi top up yang sedang menunggu pembayaran. Selesaikan terlebih dahulu atau tunggu kedaluwarsa.',
                'active_topup' => $this->formatTopup($existingActive),
            ];
        }

        $refPartner = 'TOPUP-' . strtoupper(Str::random(12));

        $topup = WalletTopup::create([
            'student_id' => $student->id,
            'requested_by' => $userId,
            'nis_pembayaran' => (string) $nisPembayaran,
            'ref_partner' => $refPartner,
            'bank' => $bank,
            'nominal' => $nominal,
            'status' => 'MENUNGGU',
        ]);

        if ($this->isSimulationMode()) {
            $simId = random_int(10000, 999999);
            $vaNumber = $bank === 'BSI'
                ? '9887' . str_pad(preg_replace('/\D/', '', (string) $nisPembayaran), 12, '0', STR_PAD_LEFT)
                : '9500' . str_pad(preg_replace('/\D/', '', (string) $nisPembayaran), 12, '0', STR_PAD_LEFT);

            $simData = [
                'id_topup' => $simId,
                'ref_partner' => $refPartner,
                'nis_pembayaran' => (string) $nisPembayaran,
                'nama_lengkap' => $student->full_name,
                'bank' => $bank,
                'nomor_va' => substr($vaNumber, 0, 16),
                'kode_biller' => $bank === 'BSI' ? '9887' : '9500',
                'nominal' => $nominal,
                'status' => 'MENUNGGU',
                'expired_at' => now('Asia/Jakarta')->addHours(24)->toIso8601String(),
                'paid_at' => null,
                'panduan_url' => 'https://sipdei.dareliman.tech/file/VABSI.pdf',
            ];

            $topup->update([
                'sipdei_topup_id' => $simId,
                'nomor_va' => $simData['nomor_va'],
                'kode_biller' => $simData['kode_biller'],
                'expired_at' => now()->addHours(24),
                'panduan_url' => $simData['panduan_url'],
                'raw_response' => $simData,
            ]);

            return [
                'success' => true,
                'http_status' => 201,
                'message' => 'Virtual Account Top Up BSI berhasil dibuat (Mode Simulasi Lokal).',
                'data' => $this->formatTopup($topup->fresh()),
            ];
        }

        // Live SIPDEI HTTP API Call
        [$baseUrl, $apiKey] = $this->sipdeiCredentials();
        if (! $apiKey) {
            $topup->delete();
            return [
                'success' => false,
                'http_status' => 503,
                'message' => 'Integrasi SIPDEI belum dikonfigurasi di server.',
            ];
        }

        try {
            $response = Http::withHeaders([
                'X-API-Key' => $apiKey,
                'Accept' => 'application/json',
            ])->timeout(15)->post("{$baseUrl}/api/partner/saldo-belanja/{$nisPembayaran}/topup", [
                'bank' => $bank,
                'nominal' => $nominal,
                'ref_partner' => $refPartner,
            ]);

            $body = $response->json() ?? [];

            if ($response->successful() && ($body['status'] ?? false) === true && ! empty($body['data'])) {
                $data = $body['data'];
                $topup->update([
                    'sipdei_topup_id' => $data['id_topup'] ?? null,
                    'nomor_va' => $data['nomor_va'] ?? null,
                    'kode_biller' => $data['kode_biller'] ?? null,
                    'status' => $data['status'] ?? 'MENUNGGU',
                    'expired_at' => ! empty($data['expired_at']) ? $data['expired_at'] : now()->addHours(24),
                    'panduan_url' => $data['panduan_url'] ?? null,
                    'raw_response' => $data,
                ]);

                return [
                    'success' => true,
                    'http_status' => $response->status(),
                    'message' => 'Virtual Account Top Up berhasil dibuat.',
                    'data' => $this->formatTopup($topup->fresh()),
                ];
            }

            $topup->delete();

            return [
                'success' => false,
                'http_status' => $response->status(),
                'message' => $body['message'] ?? 'Gagal membuat top up ke server SIPDEI.',
                'errors' => $body['errors'] ?? null,
            ];
        } catch (\Throwable $e) {
            $topup->delete();
            Log::error('SIPDEI Topup API Exception', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'http_status' => 502,
                'message' => 'Tidak dapat terhubung ke server SIPDEI saat membuat Virtual Account.',
            ];
        }
    }

    public function checkTopupStatus(Student $student, WalletTopup $topup): array
    {
        if ($topup->student_id !== $student->id) {
            abort(404);
        }

        if ($this->isSimulationMode()) {
            if ($topup->status === 'MENUNGGU' && $topup->expired_at && $topup->expired_at->isPast()) {
                $topup->update(['status' => 'KEDALUWARSA']);
            }

            return [
                'success' => true,
                'http_status' => 200,
                'message' => 'Status top up berhasil diperiksa (Simulasi Lokal).',
                'data' => $this->formatTopup($topup->fresh()),
                'balance' => (int) $this->getOrCreateWallet($student)->balance,
            ];
        }

        if (! $topup->sipdei_topup_id) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => 'ID Topup SIPDEI belum tersedia.',
            ];
        }

        [$baseUrl, $apiKey] = $this->sipdeiCredentials();
        if (! $apiKey) {
            return [
                'success' => false,
                'http_status' => 503,
                'message' => 'Integrasi SIPDEI belum dikonfigurasi.',
            ];
        }

        $response = Http::withHeaders([
            'X-API-Key' => $apiKey,
            'Accept' => 'application/json',
        ])->timeout(15)->get("{$baseUrl}/api/partner/saldo-belanja/{$topup->nis_pembayaran}/topup/{$topup->sipdei_topup_id}");

        $body = $response->json() ?? [];
        if (! $response->successful() || ($body['status'] ?? false) !== true || empty($body['data'])) {
            return [
                'success' => false,
                'http_status' => $response->status(),
                'message' => $body['message'] ?? 'Gagal memeriksa status top up di SIPDEI.',
            ];
        }

        $data = $body['data'];
        $remoteStatus = strtoupper((string) ($data['status'] ?? $topup->status));

        if ($remoteStatus === 'SUKSES') {
            $this->creditWalletFromTopup(
                $topup,
                $data['paid_at'] ?? now()->toIso8601String(),
                $data,
                'topup_saldo.berhasil'
            );
        } else {
            $topup->update([
                'status' => $remoteStatus,
                'raw_response' => $data,
            ]);
        }

        return [
            'success' => true,
            'http_status' => 200,
            'message' => 'Status top up berhasil disinkronkan dari SIPDEI.',
            'data' => $this->formatTopup($topup->fresh()),
            'balance' => (int) $this->getOrCreateWallet($student)->balance,
        ];
    }

    public function verifyWebhookSignature(string $rawBody, ?string $timestamp, ?string $signature): bool
    {
        $settingSecret = (string) (SiteSetting::first()?->sipdei_webhook_secret ?? '');
        $secret = $settingSecret !== '' ? $settingSecret : (string) config('services.sipdei.webhook_secret');
        if ($secret === '' && $this->isSimulationMode()) {
            $secret = 'local-simulation-secret';
        }

        if ($secret === '' || ! $timestamp || ! $signature) {
            return false;
        }

        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    public function handleWebhookPayload(array $payload, ?string $deliveryId = null): array
    {
        $event = (string) ($payload['event'] ?? '');
        $sipdeiTopupId = (int) ($payload['id_topup'] ?? 0);
        $refPartner = (string) ($payload['ref_partner'] ?? '');

        if (! $event || ! $sipdeiTopupId) {
            return ['ok' => false, 'http_status' => 422, 'message' => 'Payload webhook tidak valid.'];
        }

        return DB::transaction(function () use ($payload, $event, $sipdeiTopupId, $refPartner, $deliveryId) {
            $alreadyProcessed = WalletWebhookDelivery::query()
                ->where('sipdei_topup_id', $sipdeiTopupId)
                ->where('event', $event)
                ->lockForUpdate()
                ->first();

            if ($alreadyProcessed) {
                return [
                    'ok' => true,
                    'http_status' => 200,
                    'idempotent' => true,
                    'message' => 'Webhook sudah pernah diproses sebelumnya.',
                ];
            }

            $topup = WalletTopup::query()
                ->where('sipdei_topup_id', $sipdeiTopupId)
                ->when($refPartner !== '', fn ($q) => $q->orWhere('ref_partner', $refPartner))
                ->lockForUpdate()
                ->first();

            if (! $topup) {
                return ['ok' => false, 'http_status' => 404, 'message' => 'Transaksi top up tidak ditemukan.'];
            }

            if ($event === 'topup_saldo.berhasil') {
                $this->creditWalletFromTopup(
                    $topup,
                    $payload['paid_at'] ?? now()->toIso8601String(),
                    $payload,
                    $event,
                    $deliveryId
                );
            } elseif ($event === 'topup_saldo.dibatalkan') {
                $this->reverseWalletFromTopup($topup, $payload, $event, $deliveryId);
            }

            return [
                'ok' => true,
                'http_status' => 200,
                'idempotent' => false,
                'message' => 'Webhook berhasil diproses.',
                'topup_status' => $topup->fresh()->status,
            ];
        });
    }

    private function creditWalletFromTopup(
        WalletTopup $topup,
        string $paidAt,
        array $payload,
        string $event,
        ?string $deliveryId = null
    ): void {
        $notifyData = null;

        DB::transaction(function () use ($topup, $paidAt, $payload, $event, $deliveryId, &$notifyData) {
            $lockedTopup = WalletTopup::whereKey($topup->id)->lockForUpdate()->firstOrFail();

            if ($lockedTopup->sipdei_topup_id) {
                WalletWebhookDelivery::firstOrCreate(
                    ['sipdei_topup_id' => $lockedTopup->sipdei_topup_id, 'event' => $event],
                    ['delivery_id' => $deliveryId, 'payload' => $payload, 'processed_at' => now()]
                );
            }

            if ($lockedTopup->credited_at !== null) {
                return;
            }

            $student = $lockedTopup->student;
            $wallet = $this->getOrCreateWallet($student);
            $lockedWallet = StudentWallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $before = (int) $lockedWallet->balance;
            $after = $before + (int) $lockedTopup->nominal;

            $lockedWallet->update(['balance' => $after]);

            $lockedTopup->update([
                'status' => 'SUKSES',
                'paid_at' => $paidAt,
                'credited_at' => now(),
                'webhook_payload' => $payload,
            ]);

            WalletTransaction::create([
                'wallet_id' => $lockedWallet->id,
                'student_id' => $student->id,
                'type' => 'TOPUP',
                'direction' => 'CREDIT',
                'amount' => (int) $lockedTopup->nominal,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_no' => 'SIPDEI-TOPUP-' . ($lockedTopup->sipdei_topup_id ?: $lockedTopup->ref_partner),
                'merchant_name' => 'Top Up VA ' . $lockedTopup->bank,
                'scan_method' => 'SYSTEM',
                'description' => 'Top Up Saldo via VA ' . $lockedTopup->bank . ' (SIPDEI)',
                'status' => 'SUCCESS',
                'related_topup_id' => $lockedTopup->id,
                'created_by' => $lockedTopup->requested_by,
                'transacted_at' => $paidAt ?: now(),
            ]);

            $notifyData = [
                'student' => $student,
                'topup_id' => $lockedTopup->id,
                'bank' => $lockedTopup->bank,
                'amount' => (int) $lockedTopup->nominal,
                'balance' => $after,
                'requested_by' => $lockedTopup->requested_by,
            ];
        });

        if ($notifyData) {
            \App\Support\RealtimeBroadcaster::student(
                (string) $notifyData['student']->id,
                'wallet',
                (string) ($notifyData['student']->unit_id ?? ''),
                ['status' => 'SUKSES', 'balance' => $notifyData['balance']]
            );
        }

        if ($notifyData && class_exists(\App\Models\Notification::class)) {
            try {
                $student = $notifyData['student'];
                $studentName = $student->full_name ?? $student->nama_lengkap ?? 'Ananda';
                $amountFmt = number_format($notifyData['amount'], 0, ',', '.');
                $balanceFmt = number_format($notifyData['balance'], 0, ',', '.');
                $title = 'Top Up Saldo Belanja Berhasil';
                $body = "Top up saldo {$studentName} sebesar Rp {$amountFmt} via VA {$notifyData['bank']} berhasil masuk. Saldo saat ini: Rp {$balanceFmt}.";

                $userIds = collect();
                foreach ($student->parents ?? [] as $parent) {
                    if (! empty($parent->user_id)) {
                        $userIds->push((string) $parent->user_id);
                    }
                }
                if (! empty($notifyData['requested_by'])) {
                    $userIds->push((string) $notifyData['requested_by']);
                }

                foreach ($userIds->unique() as $userId) {
                    \App\Models\Notification::deliver(
                        userId: $userId,
                        title: $title,
                        body: $body,
                        channel: 'wallet',
                        metadata: [
                            'student_id' => $student->id,
                            'topup_id' => $notifyData['topup_id'],
                            'amount' => $notifyData['amount'],
                            'balance' => $notifyData['balance'],
                        ],
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('Failed delivering wallet topup notification', ['error' => $e->getMessage()]);
            }
        }
    }

    private function reverseWalletFromTopup(
        WalletTopup $topup,
        array $payload,
        string $event,
        ?string $deliveryId = null
    ): void {
        DB::transaction(function () use ($topup, $payload, $event, $deliveryId) {
            $lockedTopup = WalletTopup::whereKey($topup->id)->lockForUpdate()->firstOrFail();

            if ($lockedTopup->sipdei_topup_id) {
                WalletWebhookDelivery::firstOrCreate(
                    ['sipdei_topup_id' => $lockedTopup->sipdei_topup_id, 'event' => $event],
                    ['delivery_id' => $deliveryId, 'payload' => $payload, 'processed_at' => now()]
                );
            }

            if ($lockedTopup->reversed_at !== null) {
                return;
            }

            $lockedTopup->update([
                'status' => 'DIBATALKAN_BANK',
                'reversed_at' => now(),
                'webhook_payload' => $payload,
            ]);

            if ($lockedTopup->credited_at === null) {
                return;
            }

            $wallet = StudentWallet::where('student_id', $lockedTopup->student_id)->lockForUpdate()->first();
            if (! $wallet) {
                return;
            }

            $before = (int) $wallet->balance;
            // Kebijakan tidak boleh minus: maksimal tarik sebesar saldo yang tersedia
            $deducted = min($before, (int) $lockedTopup->nominal);
            $after = $before - $deducted;

            $updates = ['balance' => $after];
            if ($deducted < (int) $lockedTopup->nominal) {
                $updates['is_frozen'] = true;
                $updates['frozen_reason'] = 'Pembatalan bank melebihi saldo tersisa (selisih Rp' . number_format((int) $lockedTopup->nominal - $deducted, 0, ',', '.') . ').';
            }

            $wallet->update($updates);

            if ($deducted > 0) {
                WalletTransaction::create([
                    'wallet_id' => $wallet->id,
                    'student_id' => $lockedTopup->student_id,
                    'type' => 'REVERSAL',
                    'direction' => 'DEBIT',
                    'amount' => $deducted,
                    'balance_before' => $before,
                    'balance_after' => $after,
                    'reference_no' => 'SIPDEI-REV-' . ($lockedTopup->sipdei_topup_id ?: $lockedTopup->ref_partner),
                    'merchant_name' => 'Reversal Bank ' . $lockedTopup->bank,
                    'scan_method' => 'SYSTEM',
                    'description' => 'Pembatalan Top Up oleh Bank (' . $lockedTopup->ref_partner . ')',
                    'status' => 'SUCCESS',
                    'related_topup_id' => $lockedTopup->id,
                    'transacted_at' => now(),
                ]);
            }
        });
    }

    public function resolveStudentForKoperasi(array $criteria): array
    {
        $scanMethod = 'NIS';
        $student = null;

        if (! empty($criteria['qr_token'])) {
            $scanMethod = 'QRCODE';
            $student = $this->gateAttendance->resolveStudent(['qr_token' => $criteria['qr_token']]);
        }

        if (! $student && ! empty($criteria['rfid_uid'])) {
            $scanMethod = 'RFID';
            $uid = trim((string) $criteria['rfid_uid']);
            $student = Student::active()
                ->where(function ($query) use ($uid) {
                    $query->where('metadata->rfid_uid', $uid)
                        ->orWhere('metadata->rfid', $uid)
                        ->orWhere('metadata->card_number', $uid)
                        ->orWhere('nis', $uid)
                        ->orWhere('nisn', $uid);
                })
                ->first();
        }

        if (! $student && (! empty($criteria['nis']) || ! empty($criteria['nisn']) || ! empty($criteria['student_id']))) {
            $student = $this->gateAttendance->resolveStudent($criteria);
        }

        return [$student, $scanMethod];
    }

    public function lookupForKoperasi(array $criteria): array
    {
        [$student, $scanMethod] = $this->resolveStudentForKoperasi($criteria);
        if (! $student) {
            return [
                'success' => false,
                'http_status' => 404,
                'message' => 'Siswa tidak ditemukan atau status tidak aktif.',
            ];
        }

        $wallet = $this->getOrCreateWallet($student);
        $limits = $this->resolveEffectiveLimits($student, $wallet);
        $pinSecurity = $this->resolvePinPolicy($student, $wallet);

        $pinReady = ! $pinSecurity['is_pin_locked']
            && (! $pinSecurity['require_pin'] || $pinSecurity['has_pin'] || $pinSecurity['pin_free_max_amount'] > 0);

        return [
            'success' => true,
            'http_status' => 200,
            'data' => [
                'scan_method' => $scanMethod,
                'student' => [
                    'id' => $student->id,
                    'nis' => $student->nis,
                    'nisn' => $student->nisn,
                    'full_name' => $student->full_name,
                    'class_name' => $student->kelas?->nama_kelas ?? $student->schoolClass?->name ?? '-',
                    'unit_id' => $student->unit_id,
                    'unit_name' => $student->unit_name ?? $student->unit?->name ?? '-',
                    'photo_url' => $student->photo_url,
                ],
                'balance' => (int) $wallet->balance,
                'limits' => $limits,
                'pin_security' => $pinSecurity,
                'can_transact' => $limits['is_wallet_active'] && ! $wallet->is_frozen && $wallet->balance > 0 && $limits['remaining_daily_limit'] > 0 && $pinReady,
            ],
        ];
    }

    public function chargeForKoperasi(array $payload): array
    {
        $amount = (int) ($payload['amount'] ?? 0);
        if ($amount <= 0) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => 'Nominal belanja harus lebih dari Rp0.',
            ];
        }

        $referenceNo = trim((string) ($payload['reference_no'] ?? ''));
        if ($referenceNo !== '') {
            $existing = WalletTransaction::where('reference_no', $referenceNo)->first();
            if ($existing) {
                return [
                    'success' => true,
                    'http_status' => 200,
                    'idempotent' => true,
                    'message' => 'Transaksi dengan reference_no ini sudah tercatat.',
                    'data' => $this->formatTransaction($existing),
                ];
            }
        } else {
            $referenceNo = 'KOP-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(6));
        }

        [$student, $scanMethod] = $this->resolveStudentForKoperasi($payload);
        if (! $student) {
            return [
                'success' => false,
                'http_status' => 404,
                'message' => 'Siswa tidak ditemukan atau status tidak aktif.',
            ];
        }

        $wallet = $this->getOrCreateWallet($student);

        return DB::transaction(function () use ($student, $wallet, $amount, $referenceNo, $payload, $scanMethod) {
            $lockedWallet = StudentWallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            $limits = $this->resolveEffectiveLimits($student, $lockedWallet);

            if (! $limits['is_wallet_active']) {
                return [
                    'success' => false,
                    'http_status' => 403,
                    'message' => 'Dompet belanja dinonaktifkan untuk unit pendidikan siswa ini.',
                ];
            }

            if ($lockedWallet->is_frozen) {
                return [
                    'success' => false,
                    'http_status' => 403,
                    'message' => $lockedWallet->frozen_reason ?: 'Dompet siswa sedang dibekukan oleh pihak sekolah.',
                ];
            }

            // Validasi PIN Transaksi Koperasi
            $pinPolicy = $this->resolvePinPolicy($student, $lockedWallet);
            $needsPin = $pinPolicy['require_pin']
                && ($pinPolicy['pin_free_max_amount'] <= 0 || $amount > $pinPolicy['pin_free_max_amount']);

            if ($needsPin) {
                if ($lockedWallet->isPinLocked()) {
                    $minsLeft = max(1, (int) ceil(now()->diffInSeconds($lockedWallet->pin_locked_until, false) / 60));
                    return [
                        'success' => false,
                        'http_status' => 423,
                        'code' => 'PIN_LOCKED',
                        'message' => "PIN belanja siswa sementara terkunci karena terlalu banyak percobaan salah. Coba lagi dalam {$minsLeft} menit atau hubungi TU/Orang Tua untuk membuka kunci.",
                        'pin_locked_until' => $lockedWallet->pin_locked_until?->toIso8601String(),
                    ];
                }

                if (! $lockedWallet->hasPin()) {
                    return [
                        'success' => false,
                        'http_status' => 422,
                        'code' => 'PIN_NOT_SET',
                        'message' => 'Siswa belum mengatur PIN belanja 6 digit. Mohon aktifkan PIN melalui Portal Orang Tua atau Portal Siswa terlebih dahulu.',
                    ];
                }

                $submittedPin = trim((string) ($payload['pin'] ?? ''));
                if ($submittedPin === '') {
                    return [
                        'success' => false,
                        'http_status' => 422,
                        'code' => 'PIN_REQUIRED',
                        'message' => 'Masukkan PIN belanja 6 digit siswa untuk melanjutkan transaksi.',
                    ];
                }

                if (! Hash::check($submittedPin, $lockedWallet->pin_hash)) {
                    $baseAttempts = $lockedWallet->pin_locked_until !== null ? 0 : (int) $lockedWallet->pin_failed_attempts;
                    $nextAttempts = $baseAttempts + 1;
                    $maxAttempts = $pinPolicy['max_pin_attempts'];

                    if ($nextAttempts >= $maxAttempts) {
                        $lockedUntil = now()->addMinutes($pinPolicy['pin_lock_minutes']);
                        $lockedWallet->update([
                            'pin_failed_attempts' => $nextAttempts,
                            'pin_locked_until' => $lockedUntil,
                        ]);

                        try {
                            app(ParentStudentNotificationService::class)->notifyForStudent(
                                studentId: (string) $student->id,
                                title: 'Peringatan Keamanan: PIN Dompet Terkunci',
                                body: "PIN belanja {$student->full_name} dikunci selama {$pinPolicy['pin_lock_minutes']} menit karena {$maxAttempts}x kesalahan input PIN di kasir.",
                                channel: 'wallet',
                                metadata: ['type' => 'wallet_pin_locked'],
                                includeStudent: true
                            );
                        } catch (\Throwable) {}

                        return [
                            'success' => false,
                            'http_status' => 423,
                            'code' => 'PIN_LOCKED',
                            'message' => "PIN salah {$maxAttempts} kali. Dompet dikunci selama {$pinPolicy['pin_lock_minutes']} menit demi keamanan.",
                            'pin_locked_until' => $lockedUntil->toIso8601String(),
                        ];
                    }

                    $lockedWallet->update([
                        'pin_failed_attempts' => $nextAttempts,
                        'pin_locked_until' => null,
                    ]);

                    $remaining = max(0, $maxAttempts - $nextAttempts);
                    return [
                        'success' => false,
                        'http_status' => 422,
                        'code' => 'PIN_INVALID',
                        'message' => "PIN belanja tidak sesuai. Sisa percobaan: {$remaining} kali.",
                        'remaining_pin_attempts' => $remaining,
                    ];
                }

                if ((int) $lockedWallet->pin_failed_attempts > 0 || $lockedWallet->pin_locked_until !== null) {
                    $lockedWallet->update([
                        'pin_failed_attempts' => 0,
                        'pin_locked_until' => null,
                    ]);
                }
            }

            if ((int) $lockedWallet->balance < $amount) {
                return [
                    'success' => false,
                    'http_status' => 422,
                    'message' => 'Saldo tidak mencukupi. Saldo tersedia: Rp' . number_format((int) $lockedWallet->balance, 0, ',', '.'),
                    'balance' => (int) $lockedWallet->balance,
                ];
            }

            if ($limits['effective_per_tx_limit'] !== null && $amount > $limits['effective_per_tx_limit']) {
                return [
                    'success' => false,
                    'http_status' => 422,
                    'message' => 'Melebihi batas maksimal per transaksi (Rp' . number_format($limits['effective_per_tx_limit'], 0, ',', '.') . ').',
                ];
            }

            if ($amount > $limits['remaining_daily_limit']) {
                return [
                    'success' => false,
                    'http_status' => 422,
                    'message' => 'Melebihi sisa batas belanja harian (Sisa hari ini: Rp' . number_format($limits['remaining_daily_limit'], 0, ',', '.') . ').',
                    'remaining_daily_limit' => $limits['remaining_daily_limit'],
                ];
            }

            $before = (int) $lockedWallet->balance;
            $after = $before - $amount;
            $lockedWallet->update(['balance' => $after]);

            $tx = WalletTransaction::create([
                'wallet_id' => $lockedWallet->id,
                'student_id' => $student->id,
                'type' => 'PURCHASE',
                'direction' => 'DEBIT',
                'amount' => $amount,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_no' => $referenceNo,
                'merchant_name' => $payload['merchant_name'] ?? 'Koperasi Dar el-Iman',
                'cashier_name' => $payload['cashier_name'] ?? null,
                'scan_method' => $payload['scan_method'] ?? $scanMethod,
                'description' => $payload['description'] ?? 'Belanja di Koperasi Dar el-Iman',
                'items' => $payload['items'] ?? null,
                'status' => 'SUCCESS',
                'transacted_at' => now(),
            ]);

            DB::afterCommit(function () use ($tx, $student) {
                try {
                    $nowWib = Carbon::now('Asia/Jakarta');
                    $nominalStr = 'Rp ' . number_format((int) $tx->amount, 0, ',', '.');
                    $itemsSummary = '';
                    if (is_array($tx->items) && count($tx->items) > 0) {
                        $names = collect($tx->items)
                            ->map(fn ($it) => ($it['name'] ?? $it['product_name'] ?? 'Item') . (isset($it['qty']) ? " x{$it['qty']}" : ''))
                            ->take(2)
                            ->implode(', ');
                        $extra = count($tx->items) - 2;
                        $itemsSummary = ' (' . $names . ($extra > 0 ? " +{$extra}" : '') . ')';
                    }
                    app(RealtimeBroadcastService::class)->broadcastStudentActivity((string) $student->id, [
                        'id' => 'wallet-' . $tx->id,
                        'student_id' => (string) $student->id,
                        'raw_time' => $nowWib->format('Y-m-d H:i:s'),
                        'type' => 'wallet',
                        'title' => 'Belanja di ' . ($tx->merchant_name ?: 'Koperasi / Kantin'),
                        'subtitle' => '-' . $nominalStr . $itemsSummary,
                        'date_label' => 'Hari ini',
                        'time_label' => $nowWib->format('H:i'),
                        'is_past' => false,
                        'badge_label' => 'Belanja',
                        'badge_type' => 'amber',
                        'icon' => 'cart-outline',
                        'icon_bg' => '#FFFBEB',
                        'icon_color' => '#D97706',
                        'screen' => 'Wallet',
                        'verifier_role' => 'Kasir Koperasi / Kantin',
                        'verifier_name' => $tx->cashier_name,
                    ]);
                } catch (\Throwable $e) {}
            });

            return [
                'success' => true,
                'http_status' => 201,
                'idempotent' => false,
                'message' => 'Pembayaran koperasi berhasil.',
                'data' => $this->formatTransaction($tx),
                'remaining_daily_limit' => max(0, $limits['remaining_daily_limit'] - $amount),
            ];
        });
    }

    public function voidKoperasiTransaction(string $referenceNo, ?string $reason = null, ?string $cashierName = null): array
    {
        return DB::transaction(function () use ($referenceNo, $reason, $cashierName) {
            $tx = WalletTransaction::query()
                ->where('reference_no', $referenceNo)
                ->where('type', 'PURCHASE')
                ->lockForUpdate()
                ->first();

            if (! $tx) {
                return [
                    'success' => false,
                    'http_status' => 404,
                    'message' => 'Transaksi belanja tidak ditemukan.',
                ];
            }

            if ($tx->status === 'VOIDED') {
                return [
                    'success' => true,
                    'http_status' => 200,
                    'message' => 'Transaksi sudah dibatalkan sebelumnya.',
                    'data' => $this->formatTransaction($tx),
                ];
            }

            $wallet = StudentWallet::whereKey($tx->wallet_id)->lockForUpdate()->firstOrFail();
            $before = (int) $wallet->balance;
            $after = $before + (int) $tx->amount;

            $wallet->update(['balance' => $after]);
            $tx->update(['status' => 'VOIDED']);

            $voidTx = WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'student_id' => $tx->student_id,
                'type' => 'VOID',
                'direction' => 'CREDIT',
                'amount' => (int) $tx->amount,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_no' => 'VOID-' . $tx->reference_no,
                'merchant_name' => $tx->merchant_name,
                'cashier_name' => $cashierName ?? $tx->cashier_name,
                'scan_method' => 'SYSTEM',
                'description' => 'Pembatalan belanja (' . $tx->reference_no . ')' . ($reason ? ': ' . $reason : ''),
                'status' => 'SUCCESS',
                'transacted_at' => now(),
            ]);

            return [
                'success' => true,
                'http_status' => 200,
                'message' => 'Transaksi berhasil dibatalkan dan saldo dikembalikan.',
                'data' => $this->formatTransaction($voidTx),
            ];
        });
    }

    public function formatTopup(WalletTopup $topup): array
    {
        return [
            'id' => $topup->id,
            'id_topup' => $topup->sipdei_topup_id,
            'ref_partner' => $topup->ref_partner,
            'nis_pembayaran' => $topup->nis_pembayaran,
            'bank' => $topup->bank,
            'nomor_va' => $topup->nomor_va,
            'kode_biller' => $topup->kode_biller,
            'nominal' => (int) $topup->nominal,
            'status' => $topup->status,
            'expired_at' => $topup->expired_at?->toIso8601String(),
            'paid_at' => $topup->paid_at?->toIso8601String(),
            'credited_at' => $topup->credited_at?->toIso8601String(),
            'panduan_url' => $topup->panduan_url,
            'created_at' => $topup->created_at?->toIso8601String(),
        ];
    }

    public function formatTransaction(WalletTransaction $tx): array
    {
        return [
            'id' => $tx->id,
            'type' => $tx->type,
            'direction' => $tx->direction,
            'amount' => (int) $tx->amount,
            'balance_before' => (int) $tx->balance_before,
            'balance_after' => (int) $tx->balance_after,
            'reference_no' => $tx->reference_no,
            'merchant_name' => $tx->merchant_name,
            'cashier_name' => $tx->cashier_name,
            'scan_method' => $tx->scan_method,
            'description' => $tx->description,
            'items' => $tx->items,
            'status' => $tx->status,
            'transacted_at' => $tx->transacted_at?->toIso8601String(),
        ];
    }

    public function isSimulationMode(): bool
    {
        $provider = strtolower((string) config('services.sipdei.provider', 'http'));
        if ($provider === 'json') {
            return true;
        }

        [, $apiKey] = $this->sipdeiCredentials();

        return app()->environment(['local', 'testing', 'simulation', 'staging']) && empty($apiKey);
    }

    private function isSipdeiConfigured(): bool
    {
        [, $apiKey] = $this->sipdeiCredentials();

        return ! empty($apiKey);
    }

    private function sipdeiCredentials(): array
    {
        $setting = SiteSetting::first();
        $baseUrl = rtrim((string) ($setting?->sipdei_base_url ?: config('services.sipdei.base_url', 'https://sipdei.dareliman.tech')), '/');
        $apiKey = (string) ($setting?->sipdei_api_key ?: config('services.sipdei.api_key', ''));

        return [$baseUrl, $apiKey];
    }
}

