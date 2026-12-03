<?php

namespace Tests\Feature;

use App\Models\EducationUnit;
use App\Models\JenisUnitPendidikan;
use App\Models\Kelas;
use App\Models\ParentModel;
use App\Models\Student;
use App\Models\User;
use App\Models\WalletTopup;
use App\Services\StudentQrCredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentWalletTest extends TestCase
{
    use RefreshDatabase;

    private EducationUnit $unit;
    private Kelas $kelas;
    private User $parentUser;
    private User $kepsekUser;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.sipdei.provider', 'json');
        Config::set('services.sipdei.webhook_secret', 'test-sipdei-secret');
        Config::set('services.koperasi.api_key', 'test-koperasi-key');

        foreach (['Orang Tua', 'Kepala Sekolah', 'Wali Kelas', 'Super Admin'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'sanctum']);
        }

        $jenis = JenisUnitPendidikan::create([
            'kode' => 'SDIT',
            'nama' => 'SD Islam Terpadu',
            'is_active' => true,
        ]);

        $this->unit = EducationUnit::create([
            'jenis_unit_id' => $jenis->id,
            'code' => 'SDIT-01',
            'name' => 'SDIT Dar el-Iman',
            'is_active' => true,
        ]);

        $this->kepsekUser = User::factory()->create(['unit_id' => $this->unit->id]);
        $this->kepsekUser->assignRole('Kepala Sekolah');

        $this->kelas = Kelas::create([
            'unit_pendidikan_id' => $this->unit->id,
            'nama_kelas' => '6A',
            'tingkat' => 6,
            'status' => 'AKTIF',
        ]);

        $this->parentUser = User::factory()->create();
        $this->parentUser->assignRole('Orang Tua');

        $parent = ParentModel::create([
            'user_id' => $this->parentUser->id,
            'full_name' => 'Ayah Ahmad',
        ]);

        $this->student = Student::create([
            'parent_id' => $parent->id,
            'unit_id' => $this->unit->id,
            'kelas_id' => $this->kelas->id,
            'nis' => '2026001',
            'nisn' => '0012345678',
            'full_name' => 'Ahmad Fauzan',
            'gender' => 'L',
            'is_active' => true,
            'metadata' => [
                'nis_pembayaran' => '99002026001',
                'rfid_uid' => 'RFID-99887766',
            ],
        ]);
    }

    public function test_topup_stays_pending_until_signed_sipdei_webhook_credits_once(): void
    {
        $topupRes = $this->actingAs($this->parentUser, 'sanctum')
            ->postJson('/api/portal/wallet/topup', [
                'nominal' => 50000,
                'bank' => 'BSI',
            ]);

        $topupRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.bank', 'BSI')
            ->assertJsonPath('data.status', 'MENUNGGU')
            ->assertJsonPath('data.nominal', 50000);

        $topup = WalletTopup::firstOrFail();

        // Saldo harus masih 0 sebelum callback SIPDEI masuk
        $this->actingAs($this->parentUser, 'sanctum')
            ->getJson('/api/portal/wallet/summary')
            ->assertOk()
            ->assertJsonPath('data.balance', 0);

        // Kirim webhook SIPDEI dengan signature salah -> 401
        $payload = json_encode([
            'event' => 'topup_saldo.berhasil',
            'id_topup' => $topup->sipdei_topup_id,
            'ref_partner' => $topup->ref_partner,
            'nis_pembayaran' => $topup->nis_pembayaran,
            'bank' => 'BSI',
            'nominal' => 50000,
            'status' => 'SUKSES',
            'paid_at' => now('Asia/Jakarta')->toIso8601String(),
        ]);

        $this->call('POST', '/api/webhooks/sipdei/saldo-belanja', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIPDEI_TIMESTAMP' => (string) time(),
            'HTTP_X_SIPDEI_SIGNATURE' => 'invalid-sig',
        ], $payload)->assertStatus(401);

        // Kirim webhook valid
        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts . '.' . $payload, 'test-sipdei-secret');

        $this->call('POST', '/api/webhooks/sipdei/saldo-belanja', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIPDEI_EVENT' => 'topup_saldo.berhasil',
            'HTTP_X_SIPDEI_DELIVERY' => 'deliv-1',
            'HTTP_X_SIPDEI_TIMESTAMP' => $ts,
            'HTTP_X_SIPDEI_SIGNATURE' => $sig,
        ], $payload)->assertOk()->assertJsonPath('idempotent', false);

        // Kirim webhook duplikat -> harus idempotent, saldo tetap 50.000 bukan 100.000
        $this->call('POST', '/api/webhooks/sipdei/saldo-belanja', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIPDEI_EVENT' => 'topup_saldo.berhasil',
            'HTTP_X_SIPDEI_DELIVERY' => 'deliv-1',
            'HTTP_X_SIPDEI_TIMESTAMP' => $ts,
            'HTTP_X_SIPDEI_SIGNATURE' => $sig,
        ], $payload)->assertOk()->assertJsonPath('idempotent', true);

        $this->actingAs($this->parentUser, 'sanctum')
            ->getJson('/api/portal/wallet/summary')
            ->assertOk()
            ->assertJsonPath('data.balance', 50000);
    }

    public function test_koperasi_qr_and_rfid_charge_respects_daily_limit_and_parent_request_approval(): void
    {
        // 1. Kepsek atur limit unit default = Rp20.000/hari
        $this->actingAs($this->kepsekUser, 'sanctum')
            ->putJson("/api/wallet-governance/unit-settings/{$this->unit->id}", [
                'is_wallet_active' => true,
                'default_daily_limit' => 20000,
                'default_per_tx_limit' => 15000,
                'allow_parent_limit_request' => true,
            ])
            ->assertOk();

        // 2. Isi saldo Rp50.000 via simulasi webhook
        $topupRes = $this->actingAs($this->parentUser, 'sanctum')
            ->postJson('/api/portal/wallet/topup', ['nominal' => 50000, 'bank' => 'BSI'])
            ->assertStatus(201);
        $topupId = $topupRes->json('data.id');

        $this->actingAs($this->parentUser, 'sanctum')
            ->postJson("/api/portal/wallet/topup/{$topupId}/simulate-webhook")
            ->assertOk()
            ->assertJsonPath('data.balance', 50000);

        // 3. Kasir Koperasi lookup pakai RFID
        $this->withHeader('X-Koperasi-Key', 'test-koperasi-key')
            ->postJson('/api/koperasi/lookup-student', ['rfid_uid' => 'RFID-99887766'])
            ->assertOk()
            ->assertJsonPath('data.scan_method', 'RFID')
            ->assertJsonPath('data.balance', 50000)
            ->assertJsonPath('data.limits.effective_daily_limit', 20000);

        // 4. Kasir Koperasi charge pakai QR token Rp12.000 -> sukses
        $qrToken = app(StudentQrCredentialService::class)->issue($this->student)['raw_token'];

        $this->withHeader('X-Koperasi-Key', 'test-koperasi-key')
            ->postJson('/api/koperasi/charge', [
                'qr_token' => $qrToken,
                'amount' => 12000,
                'reference_no' => 'KOP-TEST-001',
                'cashier_name' => 'Kasir Pagi',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.balance_after', 38000)
            ->assertJsonPath('remaining_daily_limit', 8000);

        // 5. Belanja lagi Rp10.000 -> ditolak karena sisa limit harian Rp8.000
        $this->withHeader('X-Koperasi-Key', 'test-koperasi-key')
            ->postJson('/api/koperasi/charge', [
                'rfid_uid' => 'RFID-99887766',
                'amount' => 10000,
                'reference_no' => 'KOP-TEST-002',
            ])
            ->assertStatus(422);

        // 6. Orang tua ajukan kenaikan limit harian ke Rp35.000 -> diverifikasi Kepsek -> disetujui
        $reqRes = $this->actingAs($this->parentUser, 'sanctum')
            ->postJson('/api/portal/wallet/limit-requests', [
                'requested_daily_limit' => 35000,
                'reason' => 'Untuk beli buku tulis dan snack',
            ])
            ->assertStatus(201);

        $requestId = $reqRes->json('data.id');

        $this->actingAs($this->kepsekUser, 'sanctum')
            ->postJson("/api/wallet-governance/limit-requests/{$requestId}/review", [
                'decision' => 'APPROVED',
                'review_notes' => 'Disetujui sesuai kebutuhan siswa',
            ])
            ->assertOk();

        // 7. Sekarang belanja Rp10.000 lewat RFID berhasil karena limit harian jadi Rp35.000
        $this->withHeader('X-Koperasi-Key', 'test-koperasi-key')
            ->postJson('/api/koperasi/charge', [
                'rfid_uid' => 'RFID-99887766',
                'amount' => 10000,
                'reference_no' => 'KOP-TEST-003',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.balance_after', 28000);
    }
}

