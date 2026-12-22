<?php

namespace App\Services;

use App\Contracts\SipdeiProviderInterface;
use App\Models\SiteSetting;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ChildPortalGateService
{
    public const STATUS_OK = 'OK';
    public const STATUS_NO_BILLS = 'NO_BILLS';
    public const STATUS_NIS_NOT_FOUND = 'NIS_NOT_FOUND';
    public const STATUS_AMBIGUOUS_NIS = 'AMBIGUOUS_NIS';
    public const STATUS_SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';
    public const STATUS_AUTHENTICATION_ERROR = 'AUTHENTICATION_ERROR';
    public const STATUS_NOT_CONFIGURED = 'NOT_CONFIGURED';
    public const STATUS_INVALID_RESPONSE = 'INVALID_RESPONSE';

    public const GATE_PAID = 'PAID';
    public const GATE_UNPAID = 'UNPAID';
    public const GATE_PARTIAL = 'PARTIAL';
    public const GATE_NO_BILLS = 'NO_BILLS';
    public const GATE_NIS_NOT_FOUND = 'NIS_NOT_FOUND';
    public const GATE_AMBIGUOUS_NIS = 'AMBIGUOUS_NIS';
    public const GATE_PENDING_VERIFICATION = 'PENDING_VERIFICATION';

    public const DEFAULT_UNLOCKED_MENUS_UNPAID = ['bills', 'quran', 'doa'];

    public const STUDENT_MENU_KEYS = [
        'ringkasan', 'profile', 'announcements', 'schedules', 'materials',
        'assignments', 'tahfizh', 'grades', 'student-notes', 'discipline',
        'mutabaah', 'attendance', 'kisi', 'ujian', 'hasil', 'bills',
        'quran', 'doa',
    ];

    public function __construct(
        private readonly SipdeiProviderInterface $sipdeiService
    ) {}

    public static function defaultStudentGateSettings(): array
    {
        return [
            'enabled' => (bool) config('portal_gate.enabled', true),
            'lock_on_nis_not_found' => (bool) config('portal_gate.lock_on_nis_not_found', true),
            'lock_on_unpaid' => (bool) config('portal_gate.lock_on_unpaid', true),
            'unlocked_menus_unpaid' => self::DEFAULT_UNLOCKED_MENUS_UNPAID,
        ];
    }

    public static function normalizeStudentGateSettings(array $raw): array
    {
        $defaults = self::defaultStudentGateSettings();
        $menus = $raw['unlocked_menus_unpaid'] ?? $defaults['unlocked_menus_unpaid'];
        if (!is_array($menus)) {
            $menus = $defaults['unlocked_menus_unpaid'];
        }
        $filteredMenus = array_values(array_unique(array_intersect(
            array_map('strval', $menus),
            self::STUDENT_MENU_KEYS
        )));

        return [
            'enabled' => array_key_exists('enabled', $raw) ? (bool) $raw['enabled'] : $defaults['enabled'],
            'lock_on_nis_not_found' => array_key_exists('lock_on_nis_not_found', $raw) ? (bool) $raw['lock_on_nis_not_found'] : $defaults['lock_on_nis_not_found'],
            'lock_on_unpaid' => array_key_exists('lock_on_unpaid', $raw) ? (bool) $raw['lock_on_unpaid'] : $defaults['lock_on_unpaid'],
            'unlocked_menus_unpaid' => $filteredMenus,
        ];
    }

    public static function getStudentGateSettings(): array
    {
        return Cache::remember('student_portal_gate_settings', 300, function () {
            try {
                $row = DB::table('school_settings')->where('setting_key', 'student_portal_gate')->first();
                if ($row && $row->setting_value !== null) {
                    $parsed = is_string($row->setting_value) ? json_decode($row->setting_value, true) : $row->setting_value;
                    if (is_array($parsed)) {
                        return self::normalizeStudentGateSettings($parsed);
                    }
                }
            } catch (\Throwable $e) {
                // Fallback ke default config jika tabel belum tersedia
            }

            return self::defaultStudentGateSettings();
        });
    }

    /**
     * Resolve SIPDEI billing state & formatted bills for a specific student.
     */
    public function resolveBillingState(Student $student, array $filters = [], bool $forceRefresh = false): array
    {
        $isDefaultPage = empty($filters['page']) || (int) $filters['page'] === 1;
        $cacheTtl = max(10, (int) (SiteSetting::current()->sipdei_cache_ttl ?? 600));
        $isSnapshotFresh = $student->portal_gate_synced_at !== null
            && $student->portal_gate_synced_at->diffInSeconds(Carbon::now()) < $cacheTtl;

        if (
            !$forceRefresh
            && $isDefaultPage
            && $isSnapshotFresh
            && is_array($student->portal_gate_snapshot)
            && !empty($student->portal_gate_snapshot)
        ) {
            return $student->portal_gate_snapshot;
        }

        $state = $this->fetchLiveBillingState($student, $filters, $forceRefresh);

        if (
            $isDefaultPage
            && !in_array($state['sipdei_status'] ?? '', [
                self::STATUS_SERVICE_UNAVAILABLE,
                self::STATUS_AUTHENTICATION_ERROR,
                self::STATUS_NOT_CONFIGURED,
                self::STATUS_INVALID_RESPONSE,
            ], true)
        ) {
            try {
                $student->portal_gate_snapshot = $state;
                $student->portal_gate_synced_at = Carbon::now();
                $student->saveQuietly();
            } catch (\Throwable $e) {
                // Jangan gagalkan respons jika penyimpanan cache DB gagal
            }
        }

        return $state;
    }

    private function fetchLiveBillingState(Student $student, array $filters = [], bool $forceRefresh = false): array
    {
        $unit = $student->educationUnit;
        $unitMeta = is_array($unit?->metadata) ? $unit->metadata : [];
        $siteSetting = SiteSetting::current();
        $bsiPrefix = $siteSetting->bsi_va_prefix ?: '9023';
        $studentVa = $student->resolveVirtualAccount($bsiPrefix);

        $studentContext = [
            'id' => $student->id,
            'full_name' => $student->full_name,
            'nis' => $student->nis,
            'unit_id' => $student->unit_id,
            'unit_name' => $unit?->name ?: ($siteSetting->school_name ?: 'Unit Pendidikan'),
            'program_type' => $unit?->program_type ?? 'fullday',
        ];

        $paymentInfo = [
            'bank_name' => $siteSetting->bank_name ?: ($unitMeta['bank_name'] ?? null),
            'account_number' => $siteSetting->bank_account_number ?: ($unitMeta['bank_account_number'] ?? null),
            'account_holder' => $siteSetting->bank_account_name ?: ($unitMeta['bank_account_holder'] ?? ($unit?->name ?: ($siteSetting->school_name ?: null))),
            'institution_name' => $unit?->name ?: ($siteSetting->school_name ?: null),
            'student_name' => $student->full_name,
            'student_nis' => $student->nis,
            'student_va' => $studentVa,
            'va_bank_name' => 'Bank Syariah Indonesia (BSI)',
            'va_biller_code' => $bsiPrefix,
        ];

        $candidates = $student->getPaymentIdentifierCandidates();
        if (empty($candidates)) {
            return [
                'success' => false,
                'http_status' => 404,
                'sipdei_status' => self::STATUS_NIS_NOT_FOUND,
                'message' => 'NIS pembayaran siswa belum terdaftar di sistem.',
                'bills' => [],
                'pagination' => null,
                'payment_info' => $paymentInfo,
                'student_context' => $studentContext,
                'sipdei_meta' => [
                    'nis_pembayaran' => null,
                    'status_code' => 404,
                    'message' => 'NIS pembayaran siswa kosong.',
                ],
            ];
        }

        if (!$this->sipdeiService->isConfigured()) {
            return [
                'success' => false,
                'http_status' => 503,
                'sipdei_status' => self::STATUS_NOT_CONFIGURED,
                'message' => 'Layanan integrasi SIPDEI belum dikonfigurasi pada server.',
                'bills' => [],
                'pagination' => null,
                'payment_info' => $paymentInfo,
                'student_context' => $studentContext,
                'sipdei_meta' => [
                    'nis_pembayaran' => $candidates[0] ?? null,
                    'status_code' => 503,
                    'message' => 'SIPDEI belum dikonfigurasi.',
                ],
            ];
        }

        $sipdeiResult = null;
        $matchedNis = $candidates[0];
        $noBillsFallback = null;
        $noBillsNis = null;
        foreach ($candidates as $cand) {
            $res = $this->sipdeiService->getBillingHistory((string) $cand, $filters, $forceRefresh);
            if (!empty($res['success'])) {
                if (!empty($res['data']['tagihan'])) {
                    $sipdeiResult = $res;
                    $matchedNis = $cand;
                    break;
                }
                if ($noBillsFallback === null) {
                    $noBillsFallback = $res;
                    $noBillsNis = $cand;
                }
            } else {
                // Stop early on auth/server/ambiguous/invalid errors; only continue trying candidates on 404
                $sipdeiResult = $res;
                $matchedNis = $cand;
                if ((int) ($res['status_code'] ?? 0) !== 404) {
                    break;
                }
            }
        }

        if (($sipdeiResult === null || (int) ($sipdeiResult['status_code'] ?? 0) === 404) && $noBillsFallback !== null) {
            $sipdeiResult = $noBillsFallback;
            $matchedNis = $noBillsNis;
        }

        if ($matchedNis) {
            $cleanMatched = preg_replace('/\D/', '', (string) $matchedNis);
            if ($cleanMatched !== '') {
                $paymentInfo['student_va'] = str_starts_with($cleanMatched, $bsiPrefix)
                    ? $cleanMatched
                    : ($bsiPrefix . $cleanMatched);
            }
        }

        $statusCode = (int) ($sipdeiResult['status_code'] ?? 500);
        $sipdeiKelas = trim((string) ($sipdeiResult['data']['kelas'] ?? ''));
        $sipdeiJenisSekolah = trim((string) ($sipdeiResult['data']['jenis_sekolah'] ?? ''));
        $sipdeiMeta = [
            'nis_pembayaran' => $matchedNis,
            'nama_lengkap' => $sipdeiResult['data']['nama_lengkap'] ?? $student->full_name,
            'kelas' => $sipdeiKelas !== '' ? $sipdeiKelas : null,
            'jenis_sekolah' => $sipdeiJenisSekolah !== '' ? $sipdeiJenisSekolah : null,
            'status_code' => $statusCode,
            'from_cache' => $sipdeiResult['from_cache'] ?? false,
            'message' => $sipdeiResult['message'] ?? null,
        ];

        if (! empty($sipdeiResult['success'])) {
            $this->syncStudentKelasFromSipdei($student, $sipdeiKelas !== '' ? $sipdeiKelas : null);
        }

        if (!empty($sipdeiResult['success'])) {
            $rawList = $sipdeiResult['data']['tagihan'] ?? [];
            if (count($rawList) === 0) {
                return [
                    'success' => true,
                    'http_status' => 200,
                    'sipdei_status' => self::STATUS_NO_BILLS,
                    'message' => 'Belum ada tagihan yang diterbitkan pada SIPDEI untuk periode ini.',
                    'bills' => [],
                    'pagination' => $sipdeiResult['pagination'] ?? ['total' => 0, 'limit' => 20, 'page' => 1, 'pages' => 1],
                    'payment_info' => $paymentInfo,
                    'student_context' => $studentContext,
                    'sipdei_meta' => $sipdeiMeta,
                ];
            }

            $formattedBills = $this->sipdeiService->formatBillsForPortal($rawList, $student);
            return [
                'success' => true,
                'http_status' => 200,
                'sipdei_status' => self::STATUS_OK,
                'message' => 'Data tagihan berhasil diambil dari SIPDEI.',
                'bills' => $formattedBills,
                'pagination' => $sipdeiResult['pagination'] ?? ['total' => count($formattedBills), 'limit' => 20, 'page' => 1, 'pages' => 1],
                'payment_info' => $paymentInfo,
                'student_context' => $studentContext,
                'sipdei_meta' => $sipdeiMeta,
            ];
        }

        // Map failure HTTP status codes to semantic SIPDEI statuses
        if (!empty($sipdeiResult['invalid_response'])) {
            return [
                'success' => false,
                'http_status' => 502,
                'sipdei_status' => self::STATUS_INVALID_RESPONSE,
                'message' => 'Format respons data tagihan dari SIPDEI tidak valid.',
                'bills' => [],
                'pagination' => null,
                'payment_info' => $paymentInfo,
                'student_context' => $studentContext,
                'sipdei_meta' => $sipdeiMeta,
            ];
        }

        if ($statusCode === 404) {
            return [
                'success' => false,
                'http_status' => 404,
                'sipdei_status' => self::STATUS_NIS_NOT_FOUND,
                'message' => 'Data anak dengan NIS ini belum ditemukan pada sistem SIPDEI.',
                'bills' => [],
                'pagination' => null,
                'payment_info' => $paymentInfo,
                'student_context' => $studentContext,
                'sipdei_meta' => $sipdeiMeta,
            ];
        }

        if ($statusCode === 409) {
            return [
                'success' => false,
                'http_status' => 409,
                'sipdei_status' => self::STATUS_AMBIGUOUS_NIS,
                'message' => 'Data NIS pembayaran ganda di SIPDEI dan memerlukan verifikasi Admin Sekolah.',
                'bills' => [],
                'pagination' => null,
                'payment_info' => $paymentInfo,
                'student_context' => $studentContext,
                'sipdei_meta' => $sipdeiMeta,
            ];
        }

        if (in_array($statusCode, [401, 403], true)) {
            return [
                'success' => false,
                'http_status' => 502,
                'sipdei_status' => self::STATUS_AUTHENTICATION_ERROR,
                'message' => 'Layanan pembayaran belum dapat dihubungkan. Silakan hubungi Admin Sekolah.',
                'bills' => [],
                'pagination' => null,
                'payment_info' => $paymentInfo,
                'student_context' => $studentContext,
                'sipdei_meta' => ['nis_pembayaran' => $matchedNis, 'status_code' => $statusCode],
            ];
        }

        return [
            'success' => false,
            'http_status' => 503,
            'sipdei_status' => self::STATUS_SERVICE_UNAVAILABLE,
            'message' => 'Layanan SIPDEI sedang terganggu atau tidak dapat dijangkau. Silakan muat ulang beberapa saat lagi.',
            'bills' => [],
            'pagination' => null,
            'payment_info' => $paymentInfo,
            'student_context' => $studentContext,
            'sipdei_meta' => $sipdeiMeta,
        ];
    }

    /**
     * Evaluate whether a student's operational portal features are unlocked for current Asia/Jakarta period.
     */
    public function evaluatePortalAccess(Student $student, bool $forceRefresh = false): array
    {
        $billingState = $this->resolveBillingState($student, ['limit' => 50], $forceRefresh);
        return $this->evaluatePortalAccessFromState($student, $billingState);
    }

    /**
     * Evaluate portal access from an already-resolved billing state (avoids duplicate SIPDEI HTTP calls).
     */
    public function evaluatePortalAccessFromState(Student $student, array $billingState): array
    {
        $tz = config('portal_gate.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $currentPeriod = $now->format('Y-m');
        $gateSettings = self::getStudentGateSettings();
        $gateEnabled = (bool) ($gateSettings['enabled'] ?? config('portal_gate.enabled', true));

        $sipdeiStatus = $billingState['sipdei_status'];

        $base = [
            'gate_enabled' => $gateEnabled,
            'current_period' => $currentPeriod,
            'sipdei_status' => $sipdeiStatus,
            'student' => $billingState['student_context'],
            'cbt_enabled' => $student->educationUnit ? $student->educationUnit->isCbtEnabled() : false,
            'unlocked_menus' => $gateSettings['unlocked_menus_unpaid'] ?? self::DEFAULT_UNLOCKED_MENUS_UNPAID,
        ];

        $result = $this->computeGateDecision($base, $billingState, $now, $tz, $currentPeriod, $gateEnabled, $gateSettings);

        if ($student->hasActivePortalGateOverride($now) && ($result['allowed'] ?? true) === false) {
            $meta = is_array($student->metadata) ? $student->metadata : [];
            $customMenus = $meta['portal_gate_unlocked_menus'] ?? null;

            if (is_array($customMenus)) {
                $filteredCustomMenus = array_values(array_unique(array_intersect(
                    array_map('strval', $customMenus),
                    self::STUDENT_MENU_KEYS
                )));
                return array_merge($result, [
                    'allowed' => false,
                    'unlocked_menus' => $filteredCustomMenus,
                    'manual_override' => true,
                    'manual_partial_unlock' => true,
                    'override_reason' => $student->portal_gate_unlock_reason,
                    'override_until' => $student->portal_gate_unlocked_until?->toIso8601String(),
                ]);
            }

            return array_merge($result, [
                'allowed' => true,
                'gate_code' => null,
                'reason' => null,
                'manual_override' => true,
                'override_reason' => $student->portal_gate_unlock_reason,
                'override_until' => $student->portal_gate_unlocked_until?->toIso8601String(),
            ]);
        }

        return $result;
    }

    /**
     * Evaluate portal access strictly from cached DB snapshot without triggering live SIPDEI HTTP calls.
     * Used by paginated master-data listings (e.g. /dashboard/master/siswa) so status logic stays
     * 100% consistent with Web & Mobile parent/student portals.
     */
    public function evaluatePortalAccessFromCacheOnly(Student $student): array
    {
        if (is_array($student->portal_gate_snapshot) && !empty($student->portal_gate_snapshot)) {
            return $this->evaluatePortalAccessFromState($student, $student->portal_gate_snapshot);
        }

        $candidates = $student->getPaymentIdentifierCandidates();
        $unit = $student->educationUnit;
        $studentContext = [
            'id' => $student->id,
            'full_name' => $student->full_name,
            'nis' => $student->nis,
            'unit_id' => $student->unit_id,
            'unit_name' => $unit?->name ?: 'Unit Pendidikan',
            'program_type' => $unit?->program_type ?? 'fullday',
        ];

        $syntheticState = [
            'sipdei_status' => empty($candidates)
                ? self::STATUS_NIS_NOT_FOUND
                : self::STATUS_SERVICE_UNAVAILABLE,
            'bills' => [],
            'student_context' => $studentContext,
        ];

        $result = $this->evaluatePortalAccessFromState($student, $syntheticState);
        if (($result['payment_status'] ?? null) === self::GATE_PENDING_VERIFICATION && empty($result['manual_override'])) {
            $result['reason'] = 'Menunggu verifikasi sinkronisasi SIPDEI.';
        }

        return $result;
    }

    private function computeGateDecision(
        array $base,
        array $billingState,
        Carbon $now,
        string $tz,
        string $currentPeriod,
        bool $gateEnabled,
        array $gateSettings = []
    ): array {
        $sipdeiStatus = $billingState['sipdei_status'];
        $lockOnNisNotFound = (bool) ($gateSettings['lock_on_nis_not_found'] ?? config('portal_gate.lock_on_nis_not_found', true));
        $lockOnUnpaid = (bool) ($gateSettings['lock_on_unpaid'] ?? config('portal_gate.lock_on_unpaid', true));

        if ($sipdeiStatus === self::STATUS_NIS_NOT_FOUND) {
            $locked = $gateEnabled && $lockOnNisNotFound;
            return array_merge($base, [
                'allowed' => !$locked,
                'unlocked_menus' => $locked ? [] : ($base['unlocked_menus'] ?? self::DEFAULT_UNLOCKED_MENUS_UNPAID),
                'payment_status' => self::GATE_NIS_NOT_FOUND,
                'gate_code' => $locked ? 'CHILD_NIS_NOT_FOUND' : null,
                'reason' => 'Data anak dengan NIS ini belum ditemukan pada sistem SIPDEI. Silakan hubungi Admin Sekolah.',
            ]);
        }

        if ($sipdeiStatus === self::STATUS_AMBIGUOUS_NIS) {
            $locked = $gateEnabled && (bool) config('portal_gate.lock_on_ambiguous_nis', true);
            return array_merge($base, [
                'allowed' => !$locked,
                'unlocked_menus' => $locked ? [] : ($base['unlocked_menus'] ?? self::DEFAULT_UNLOCKED_MENUS_UNPAID),
                'payment_status' => self::GATE_AMBIGUOUS_NIS,
                'gate_code' => $locked ? 'CHILD_NIS_AMBIGUOUS' : null,
                'reason' => 'Data NIS anak perlu diverifikasi oleh Admin Sekolah di SIPDEI.',
            ]);
        }

        if (in_array($sipdeiStatus, [
            self::STATUS_SERVICE_UNAVAILABLE,
            self::STATUS_AUTHENTICATION_ERROR,
            self::STATUS_NOT_CONFIGURED,
            self::STATUS_INVALID_RESPONSE,
        ], true)) {
            $allowPending = (bool) config('portal_gate.allow_on_service_unavailable', true);
            $locked = $gateEnabled && !$allowPending;
            return $base + [
                'allowed' => !$locked,
                'payment_status' => self::GATE_PENDING_VERIFICATION,
                'gate_code' => $locked ? 'CHILD_STATUS_PENDING_VERIFICATION' : null,
                'reason' => 'Verifikasi status pembayaran SIPDEI sedang tertunda karena gangguan layanan.',
            ];
        }

        if ($sipdeiStatus === self::STATUS_NO_BILLS) {
            $allowNoBills = (bool) config('portal_gate.allow_on_no_bills', true);
            $locked = $gateEnabled && !$allowNoBills;
            return $base + [
                'allowed' => !$locked,
                'payment_status' => self::GATE_NO_BILLS,
                'gate_code' => $locked ? 'CHILD_PAYMENT_UNPAID' : null,
                'reason' => 'Belum ada tagihan SPP yang diterbitkan untuk periode ini.',
            ];
        }

        // Evaluate current period bills + previous unpaid bills (Asia/Jakarta); do NOT use next month to unlock
        $bills = $billingState['bills'];
        $lockOnPreviousUnpaid = (bool) config('portal_gate.lock_on_previous_unpaid', true);

        $previousUnpaidBills = array_values(array_filter($bills, function ($bill) use ($currentPeriod) {
            $status = strtoupper((string) ($bill['status'] ?? 'UNPAID'));
            if ($status === 'PAID') {
                return false;
            }
            $bulan = $bill['metadata']['bulan_tagihan'] ?? null;
            if ($bulan) {
                return $bulan < $currentPeriod;
            }
            if (!empty($bill['due_date'])) {
                return substr((string) $bill['due_date'], 0, 7) < $currentPeriod;
            }
            return false;
        }));

        $currentBills = array_values(array_filter($bills, function ($bill) use ($currentPeriod) {
            $bulan = $bill['metadata']['bulan_tagihan'] ?? null;
            if ($bulan) {
                return $bulan === $currentPeriod;
            }
            if (!empty($bill['due_date'])) {
                return str_starts_with((string) $bill['due_date'], $currentPeriod);
            }
            return false;
        }));

        $relevantBills = $lockOnPreviousUnpaid
            ? array_merge($previousUnpaidBills, $currentBills)
            : (count($currentBills) > 0 ? $currentBills : $previousUnpaidBills);

        if (count($relevantBills) === 0) {
            return $base + [
                'allowed' => true,
                'payment_status' => count($currentBills) > 0 ? self::GATE_PAID : self::GATE_NO_BILLS,
                'gate_code' => null,
                'reason' => null,
            ];
        }

        $graceDays = max(0, (int) config('portal_gate.grace_period_days', 0));
        $hasPartial = false;
        $hasUnpaidPastGrace = false;
        $hasPreviousUnpaid = count($previousUnpaidBills) > 0;
        $totalRemaining = 0;

        foreach ($relevantBills as $bill) {
            $st = strtoupper((string) ($bill['status'] ?? 'UNPAID'));
            if ($st === 'PAID') {
                continue;
            }
            $totalRemaining += (int) ($bill['remaining_amount'] ?? $bill['amount'] ?? 0);
            if ($st === 'PARTIAL') {
                $hasPartial = true;
            }
            $bulan = $bill['metadata']['bulan_tagihan'] ?? (!empty($bill['due_date']) ? substr((string) $bill['due_date'], 0, 7) : null);
            if ($bulan && $bulan < $currentPeriod) {
                $hasUnpaidPastGrace = true;
                continue;
            }
            $dueStr = $bill['due_date'] ?? null;
            if (!$dueStr) {
                $hasUnpaidPastGrace = true;
            } else {
                $dueDate = Carbon::parse($dueStr, $tz)->endOfDay()->addDays($graceDays);
                if ($now->greaterThanOrEqualTo($dueDate) || $graceDays === 0) {
                    $hasUnpaidPastGrace = true;
                }
            }
        }

        if ($hasPartial && !$hasPreviousUnpaid) {
            $locked = $gateEnabled && $lockOnUnpaid && (bool) config('portal_gate.lock_on_partial', true);
            return $base + [
                'allowed' => !$locked,
                'payment_status' => self::GATE_PARTIAL,
                'gate_code' => $locked ? 'CHILD_PAYMENT_PARTIAL' : null,
                'total_remaining' => $totalRemaining,
                'reason' => 'Tagihan SPP bulan berjalan baru dibayar sebagian. Harap selesaikan sisa pembayaran.',
            ];
        }

        if ($hasUnpaidPastGrace) {
            $locked = $gateEnabled && $lockOnUnpaid;
            return $base + [
                'allowed' => !$locked,
                'payment_status' => self::GATE_UNPAID,
                'gate_code' => $locked ? 'CHILD_PAYMENT_UNPAID' : null,
                'total_remaining' => $totalRemaining,
                'reason' => $hasPreviousUnpaid
                    ? 'Terdapat tagihan SPP bulan sebelumnya yang belum dibayar. Silakan lakukan pembayaran melalui menu Tagihan & SPP.'
                    : 'Tagihan SPP periode berjalan belum dibayar. Silakan lakukan pembayaran melalui menu Tagihan & SPP.',
            ];
        }

        return $base + [
            'allowed' => true,
            'payment_status' => self::GATE_PAID,
            'gate_code' => null,
            'total_remaining' => 0,
            'reason' => null,
        ];
    }

    private function syncStudentKelasFromSipdei(Student $student, ?string $sipdeiKelas): void
    {
        if (! $sipdeiKelas || (bool) data_get($student->metadata, 'is_dummy', false)) {
            return;
        }

        $currentKelas = $student->relationLoaded('kelas') ? $student->kelas : $student->kelas()->first();
        $curSource = data_get($currentKelas?->metadata, 'source');
        if (in_array($curSource, ['gdrive_master_data_2026', 'sipdei_sync'], true)) {
            return;
        }

        $target = app(\App\Services\Imports\DynamicEntityResolver::class)
            ->resolveStudentTargetKelas($student, $sipdeiKelas, false);

        if ($target && $target->id !== $student->kelas_id) {
            $meta = is_array($student->metadata) ? $student->metadata : [];
            if ($student->kelas_id && empty($meta['previous_kelas_id'])) {
                $meta['previous_kelas_id'] = $student->kelas_id;
            }
            $meta['sipdei_kelas_raw'] = $sipdeiKelas;
            $student->forceFill([
                'kelas_id' => $target->id,
                'metadata' => $meta,
            ])->saveQuietly();
        }
    }
}

