<?php

namespace App\Services;

use App\Contracts\SipdeiProviderInterface;
use App\Models\Student;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Provider JSON lokal khusus environment `simulation`.
 * Mengikuti kontrak respons yang sama persis dengan SipdeiBillingService (HTTP)
 * tanpa menyentuh server SIPDEI sungguhan.
 */
class SipdeiSimulationJsonProvider implements SipdeiProviderInterface
{
    protected string $fixturePath;
    protected string $seedPath;

    public function __construct(?string $fixturePath = null, ?string $seedPath = null)
    {
        if (! app()->environment('simulation')) {
            throw new RuntimeException('SipdeiSimulationJsonProvider hanya diizinkan pada environment simulation.');
        }

        $this->fixturePath = $fixturePath
            ?: (string) config('services.sipdei.simulation_fixture_path', storage_path('app/simulation/sipdei_billing_fixtures.json'));
        $this->seedPath = $seedPath
            ?: (string) config('services.sipdei.simulation_seed_path', database_path('seeders/fixtures/sipdei_billing_fixtures.json'));
    }

    public function isConfigured(): bool
    {
        return app()->environment('simulation') && (file_exists($this->fixturePath) || file_exists($this->seedPath));
    }

    public function getBillingHistory(string $nisPembayaran, array $filters = [], bool $forceRefresh = false): array
    {
        if (! app()->environment('simulation')) {
            throw new RuntimeException('SipdeiSimulationJsonProvider hanya diizinkan pada environment simulation.');
        }

        $cleanNis = trim($nisPembayaran);
        if ($cleanNis === '') {
            return [
                'success' => false,
                'status_code' => 400,
                'message' => 'NIS Pembayaran tidak valid atau kosong.',
                'data' => null,
            ];
        }

        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'status_code' => 503,
                'message' => 'Fixture JSON SIPDEI simulasi belum tersedia.',
                'data' => null,
            ];
        }

        $cacheKey = $this->cacheKey($cleanNis, $filters);
        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $cached['from_cache'] = true;
                return $cached;
            }
        }

        $store = $this->readFixtureStore();
        $students = is_array($store['students'] ?? null) ? $store['students'] : [];

        if (! array_key_exists($cleanNis, $students)) {
            return [
                'success' => false,
                'status_code' => 404,
                'message' => 'NIS Pembayaran tidak ditemukan di SIPDEI atau daftar ulang belum disetujui.',
                'data' => null,
            ];
        }

        $entry = $students[$cleanNis];
        $mode = strtolower((string) ($entry['mode'] ?? 'ok'));

        if ($mode === 'nis_not_found') {
            return [
                'success' => false,
                'status_code' => 404,
                'message' => $entry['message'] ?? 'NIS Pembayaran tidak ditemukan di SIPDEI atau daftar ulang belum disetujui.',
                'data' => null,
            ];
        }

        if ($mode === 'ambiguous_nis') {
            return [
                'success' => false,
                'status_code' => 409,
                'message' => $entry['message'] ?? 'NIS Pembayaran menunjuk lebih dari satu data siswa di SIPDEI.',
                'data' => null,
            ];
        }

        if ($mode === 'service_unavailable') {
            return [
                'success' => false,
                'status_code' => 503,
                'message' => $entry['message'] ?? 'Layanan SIPDEI sedang dalam pemeliharaan atau belum aktif.',
                'data' => null,
            ];
        }

        if ($mode === 'auth_error') {
            return [
                'success' => false,
                'status_code' => 401,
                'message' => $entry['message'] ?? 'Autentikasi SIPDEI gagal (X-API-Key tidak valid).',
                'data' => null,
            ];
        }

        if ($mode === 'invalid_response') {
            return [
                'success' => false,
                'status_code' => 502,
                'invalid_response' => true,
                'message' => 'Format respons dari server SIPDEI tidak valid.',
                'data' => null,
            ];
        }

        $tagihan = is_array($entry['tagihan'] ?? null) ? $entry['tagihan'] : [];

        if (! empty($filters['status_tagihan'])) {
            $targetStatus = strtoupper((string) $filters['status_tagihan']);
            $tagihan = array_values(array_filter($tagihan, fn ($row) => strtoupper((string) ($row['status_tagihan'] ?? '')) === $targetStatus));
        }
        if (! empty($filters['bulan_tagihan'])) {
            $bulanStart = (string) $filters['bulan_tagihan'];
            $tagihan = array_values(array_filter($tagihan, fn ($row) => ((string) ($row['bulan_tagihan'] ?? '')) >= $bulanStart));
        }
        if (! empty($filters['bulan_tagihan_end'])) {
            $bulanEnd = (string) $filters['bulan_tagihan_end'];
            $tagihan = array_values(array_filter($tagihan, fn ($row) => ((string) ($row['bulan_tagihan'] ?? '')) <= $bulanEnd));
        }

        $limit = max(1, (int) ($filters['limit'] ?? 20));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $total = count($tagihan);
        $pages = max(1, (int) ceil($total / $limit));
        $sliced = array_slice($tagihan, ($page - 1) * $limit, $limit);

        $result = [
            'success' => true,
            'status_code' => 200,
            'message' => 'Data tagihan berhasil diambil dari SIPDEI (Simulation JSON Provider).',
            'data' => [
                'nis_pembayaran' => $cleanNis,
                'nama_lengkap' => $entry['nama_lengkap'] ?? null,
                'tahun_ajaran' => $entry['tahun_ajaran'] ?? '2026/2027',
                'tagihan' => $sliced,
            ],
            'pagination' => [
                'total' => $total,
                'limit' => $limit,
                'page' => $page,
                'pages' => $pages,
            ],
            'from_cache' => false,
            'provider' => 'simulation_json',
        ];

        Cache::put($cacheKey, $result, 600);

        return $result;
    }

    public function formatBillsForPortal(array $sipdeiTagihanList, Student $student): array
    {
        $formatted = [];

        foreach ($sipdeiTagihanList as $index => $item) {
            $tagihanId = $item['id_log_tagihan_siswa'] ?? ($index + 1);
            $namaItem = $item['item_pembayaran'] ?? 'Biaya Pendidikan';
            $bulanFy = $item['bulan_tagihan_FY'] ?? $item['bulan_tagihan'] ?? '';
            $statusRaw = strtoupper((string) ($item['status_tagihan'] ?? 'BELUM'));

            $status = match ($statusRaw) {
                'SUDAH' => 'PAID',
                'SEBAGIAN' => 'PARTIAL',
                default => 'UNPAID',
            };

            $totalBiaya = (int) ($item['total_biaya'] ?? 0);
            $dibayar = (int) ($item['dibayar'] ?? 0);
            $sisa = (int) ($item['sisa_tagihan'] ?? ($totalBiaya - $dibayar));
            $dueDate = $item['due_date'] ?? (! empty($item['bulan_tagihan']) ? $item['bulan_tagihan'] . '-10' : null);

            $payments = [];
            if (! empty($item['payment_history']) && is_array($item['payment_history'])) {
                foreach ($item['payment_history'] as $idx => $hist) {
                    $payments[] = [
                        'id' => $hist['transaction_id'] ?? ('sipdei_pay_' . $tagihanId . '_' . $idx),
                        'bill_id' => 'sipdei_' . $tagihanId,
                        'payment_number' => $hist['payment_reference'] ?? ('SIPDEI-PAY-' . $tagihanId),
                        'transaction_id' => $hist['transaction_id'] ?? ('TX-' . $tagihanId),
                        'amount' => (int) ($hist['amount'] ?? $dibayar),
                        'payment_date' => $hist['paid_at'] ?? (! empty($item['bulan_tagihan']) ? $item['bulan_tagihan'] . '-01' : now()->toDateString()),
                        'payment_method' => $hist['bank'] ? ('Virtual Account ' . $hist['bank']) : 'Bank / Virtual Account SIPDEI',
                        'status' => $hist['status'] ?? 'SUCCESS',
                        'receipt_number' => $hist['receipt_number'] ?? ('RCP-SIPDEI-' . $tagihanId),
                        'notes' => $hist['notes'] ?? 'Pembayaran terverifikasi (Simulation JSON Provider)',
                    ];
                }
            } elseif ($dibayar > 0) {
                $payments[] = [
                    'id' => 'sipdei_pay_' . $tagihanId,
                    'bill_id' => 'sipdei_' . $tagihanId,
                    'payment_number' => 'SIPDEI-PAY-' . $tagihanId,
                    'transaction_id' => 'TX-SIM-' . $tagihanId,
                    'amount' => $dibayar,
                    'payment_date' => ! empty($item['bulan_tagihan']) ? $item['bulan_tagihan'] . '-01' : now()->toDateString(),
                    'payment_method' => 'Bank / Virtual Account SIPDEI',
                    'status' => 'SUCCESS',
                    'receipt_number' => 'RCP-SIPDEI-' . $tagihanId,
                    'notes' => 'Pembayaran terverifikasi (Simulation JSON Provider)',
                ];
            }

            $title = $namaItem . ($bulanFy ? ' - ' . $bulanFy : '');

            $formatted[] = [
                'id' => 'sipdei_' . $tagihanId,
                'student_id' => $student->id,
                'academic_year_id' => null,
                'fee_category_id' => 'sipdei_cat_' . ($item['id_item_pembayaran'] ?? 'spp'),
                'title' => $title,
                'description' => 'Tagihan resmi ' . $namaItem . ' dari SIPDEI Yayasan',
                'amount' => $totalBiaya,
                'paid_amount' => $dibayar,
                'remaining_amount' => max(0, $sisa),
                'due_date' => $dueDate,
                'status' => $status,
                'source' => 'sipdei',
                'fee_category' => [
                    'id' => 'sipdei_cat_' . ($item['id_item_pembayaran'] ?? 'spp'),
                    'name' => $namaItem,
                    'code' => 'SIPDEI',
                    'category' => $item['waktu_pembayaran'] ?? 'BULANAN',
                ],
                'payments' => $payments,
                'metadata' => [
                    'sipdei_id' => $tagihanId,
                    'waktu_pembayaran' => $item['waktu_pembayaran'] ?? 'BULANAN',
                    'bulan_tagihan' => $item['bulan_tagihan'] ?? null,
                    'bulan_tagihan_fy' => $bulanFy,
                    'tahun_ajaran' => $item['tahun_ajaran'] ?? '2026/2027',
                    'status_tagihan_sipdei' => $statusRaw,
                    'provider' => 'simulation_json',
                ],
            ];
        }

        return $formatted;
    }

    public function createVaPayment(string $nisPembayaran, string $bank, array $items): array
    {
        if (! app()->environment('simulation')) {
            throw new RuntimeException('SipdeiSimulationJsonProvider hanya diizinkan pada environment simulation.');
        }

        $cleanNis = trim($nisPembayaran);
        if ($cleanNis === '') {
            return ['success' => false, 'status_code' => 400, 'message' => 'NIS Pembayaran tidak valid atau kosong.', 'data' => null];
        }

        $bankUpper = strtoupper(trim($bank));
        if (! in_array($bankUpper, ['NAGARI', 'BSI'], true)) {
            return ['success' => false, 'status_code' => 422, 'message' => 'Bank yang dipilih tidak valid. Pilihan yang didukung: NAGARI atau BSI.', 'data' => null];
        }

        if (empty($items)) {
            return ['success' => false, 'status_code' => 422, 'message' => 'Pilih setidaknya satu tagihan yang akan dibayar.', 'data' => null];
        }

        $store = $this->readFixtureStore();
        $students = is_array($store['students'] ?? null) ? $store['students'] : [];
        if (! array_key_exists($cleanNis, $students)) {
            return ['success' => false, 'status_code' => 404, 'message' => 'NIS Pembayaran tidak ditemukan di SIPDEI.', 'data' => null];
        }

        $totalNominal = 0;
        $sanitizedItems = [];
        foreach ($items as $item) {
            $bayar = max(0, (int) ($item['bayar'] ?? 0));
            $totalNominal += $bayar;
            $sanitizedItems[] = [
                'jenis' => strtoupper((string) ($item['jenis'] ?? 'TAGIHAN')),
                'id' => (int) ($item['id'] ?? 0),
                'bayar' => $bayar,
            ];
        }

        $digits = preg_replace('/\D/', '', $cleanNis) ?: '000001';
        $prefix = $bankUpper === 'BSI' ? '9023' : '8810';
        $vaNumber = $prefix . str_pad(substr($digits, -6), 6, '0', STR_PAD_LEFT);
        $reference = 'SIM-VA-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(4));
        $expiredAt = now()->addHours(24)->toIso8601String();

        $vaRecord = [
            'reference' => $reference,
            'nis_pembayaran' => $cleanNis,
            'bank' => $bankUpper,
            'no_va' => $vaNumber,
            'total_bayar' => $totalNominal,
            'items' => $sanitizedItems,
            'status' => 'PENDING',
            'created_at' => now()->toIso8601String(),
            'expired_at' => $expiredAt,
        ];

        $store['va_transactions'] = is_array($store['va_transactions'] ?? null) ? $store['va_transactions'] : [];
        $store['va_transactions'][$reference] = $vaRecord;
        $this->writeFixtureStore($store);

        return [
            'success' => true,
            'status_code' => 200,
            'message' => 'Nomor Virtual Account simulasi berhasil diterbitkan.',
            'data' => [
                'bank' => $bankUpper,
                'nama_bank' => $bankUpper === 'BSI' ? 'Bank Syariah Indonesia (BSI)' : 'Bank Nagari',
                'kode_biller' => $prefix,
                'nama_akademik' => 'Yayasan Dar el-Iman (Simulasi)',
                'nomor_va' => $vaNumber,
                'no_va' => $vaNumber,
                'va_number' => $vaNumber,
                'total_bayar' => $totalNominal,
                'amount' => $totalNominal,
                'reference' => $reference,
                'expired_at' => $expiredAt,
                'status' => 'PENDING',
                'simulation_mode' => true,
                'can_simulate_payment' => true,
                'provider' => 'simulation_json',
            ],
        ];
    }

    /**
     * Menyelesaikan transaksi pembayaran VA pada mode simulasi.
     * Mutasi hanya terjadi pada file JSON simulasi, tidak pernah pada SIPDEI sungguhan.
     */
    public function confirmSimulatedPayment(string $nisPembayaran, ?string $reference = null): array
    {
        if (! app()->environment('simulation')) {
            throw new RuntimeException('Pembayaran simulasi hanya diizinkan pada environment simulation.');
        }

        $cleanNis = trim($nisPembayaran);
        $store = $this->readFixtureStore();
        if (! isset($store['students'][$cleanNis])) {
            return ['success' => false, 'status_code' => 404, 'message' => 'NIS Pembayaran tidak ditemukan di fixture simulasi.', 'data' => null];
        }

        $vaTransactions = is_array($store['va_transactions'] ?? null) ? $store['va_transactions'] : [];
        $targetTx = null;

        if ($reference && isset($vaTransactions[$reference]) && ($vaTransactions[$reference]['nis_pembayaran'] ?? '') === $cleanNis) {
            $targetTx = $vaTransactions[$reference];
        } else {
            // Cari transaksi PENDING terbaru milik NIS tersebut
            foreach (array_reverse($vaTransactions, true) as $tx) {
                if (($tx['nis_pembayaran'] ?? '') === $cleanNis && ($tx['status'] ?? '') === 'PENDING') {
                    $targetTx = $tx;
                    break;
                }
            }
        }

        if (! $targetTx) {
            // Jika belum dibuat VA, tetap izinkan pelunasan tagihan UNPAID/PARTIAL yang ada untuk NIS ini melalui backend
            $itemsToSettle = [];
            foreach ($store['students'][$cleanNis]['tagihan'] ?? [] as $bill) {
                $sisa = (int) ($bill['sisa_tagihan'] ?? ((int) ($bill['total_biaya'] ?? 0) - (int) ($bill['dibayar'] ?? 0)));
                if ($sisa > 0) {
                    $itemsToSettle[] = [
                        'jenis' => 'TAGIHAN',
                        'id' => (int) $bill['id_log_tagihan_siswa'],
                        'bayar' => $sisa,
                    ];
                }
            }
            if (empty($itemsToSettle)) {
                return ['success' => false, 'status_code' => 422, 'message' => 'Tidak ada tagihan yang perlu dilunasi untuk siswa ini.', 'data' => null];
            }
            $vaRes = $this->createVaPayment($cleanNis, 'BSI', $itemsToSettle);
            if (! $vaRes['success']) {
                return $vaRes;
            }
            $store = $this->readFixtureStore();
            $reference = $vaRes['data']['reference'];
            $targetTx = $store['va_transactions'][$reference];
        }

        $refKey = $targetTx['reference'];
        $paidAt = now()->toIso8601String();
        $bank = $targetTx['bank'] ?? 'BSI';
        $itemsById = [];
        foreach ($targetTx['items'] ?? [] as $it) {
            $itemsById[(int) $it['id']] = (int) $it['bayar'];
        }

        $settledIds = [];
        foreach ($store['students'][$cleanNis]['tagihan'] as $idx => $bill) {
            $billId = (int) ($bill['id_log_tagihan_siswa'] ?? 0);
            if (! isset($itemsById[$billId])) {
                continue;
            }
            $payAmount = $itemsById[$billId];
            $totalBiaya = (int) ($bill['total_biaya'] ?? 0);
            $newDibayar = min($totalBiaya, (int) ($bill['dibayar'] ?? 0) + $payAmount);
            $newSisa = max(0, $totalBiaya - $newDibayar);

            $store['students'][$cleanNis]['tagihan'][$idx]['dibayar'] = $newDibayar;
            $store['students'][$cleanNis]['tagihan'][$idx]['sisa_tagihan'] = $newSisa;
            $store['students'][$cleanNis]['tagihan'][$idx]['status_tagihan'] = $newSisa <= 0 ? 'SUDAH' : 'SEBAGIAN';
            $history = is_array($bill['payment_history'] ?? null) ? $bill['payment_history'] : [];
            $history[] = [
                'transaction_id' => 'TX-' . $refKey . '-' . $billId,
                'payment_reference' => $refKey,
                'receipt_number' => 'RCP-SIM-' . $billId . '-' . now()->format('His'),
                'bank' => $bank,
                'amount' => $payAmount,
                'paid_at' => $paidAt,
                'status' => 'SUCCESS',
                'notes' => 'Pembayaran Virtual Account simulasi berhasil diverifikasi.',
            ];
            $store['students'][$cleanNis]['tagihan'][$idx]['payment_history'] = $history;
            $settledIds[] = $billId;
        }

        $store['va_transactions'][$refKey]['status'] = 'PAID';
        $store['va_transactions'][$refKey]['paid_at'] = $paidAt;
        $this->writeFixtureStore($store);
        $this->invalidateNisCache($cleanNis);

        Log::info('SIPDEI simulation payment confirmed', [
            'nis_pembayaran' => $cleanNis,
            'reference' => $refKey,
            'settled_bill_ids' => $settledIds,
        ]);

        return [
            'success' => true,
            'status_code' => 200,
            'message' => 'Pembayaran simulasi berhasil diverifikasi dan status tagihan diperbarui.',
            'data' => $store['va_transactions'][$refKey],
        ];
    }

    public function invalidateNisCache(string $nisPembayaran): void
    {
        Cache::flush();
    }

    protected function cacheKey(string $nis, array $filters): string
    {
        $allowedParams = ['id_tahun_ajaran', 'bulan_tagihan', 'bulan_tagihan_end', 'status_tagihan', 'id_item_pembayaran', 'limit', 'page'];
        $queryParams = [];
        foreach ($allowedParams as $k) {
            if (isset($filters[$k]) && $filters[$k] !== '' && $filters[$k] !== null) {
                $queryParams[$k] = $filters[$k];
            }
        }
        return 'sipdei:tagihan:' . $nis . ':' . md5(json_encode($queryParams));
    }

    protected function readFixtureStore(): array
    {
        if (! file_exists($this->fixturePath) && file_exists($this->seedPath)) {
            $dir = dirname($this->fixturePath);
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            copy($this->seedPath, $this->fixturePath);
        }

        if (! file_exists($this->fixturePath)) {
            return ['students' => [], 'va_transactions' => []];
        }

        $raw = file_get_contents($this->fixturePath);
        $decoded = json_decode($raw ?: '{}', true);
        return is_array($decoded) ? $decoded : ['students' => [], 'va_transactions' => []];
    }

    protected function writeFixtureStore(array $store): void
    {
        $dir = dirname($this->fixturePath);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $store['updated_at'] = now()->toIso8601String();
        file_put_contents($this->fixturePath, json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
