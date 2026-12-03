<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Semester;
use App\Models\User;
use App\Services\AcademicPeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SemesterManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Super Admin');

        $this->student = User::factory()->create();
        $this->student->assignRole('Siswa');
    }

    public function test_semester_crud_validation_dan_aktivasi(): void
    {
        // 1. Membuat Tahun Ajaran aktif dan nonaktif
        $ayActiveRes = $this->actingAs($this->admin)->postJson('/api/master/tahun-ajaran', [
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);
        $ayActiveRes->assertCreated();
        $ayActiveId = $ayActiveRes->json('data.id');

        $ayInactiveRes = $this->actingAs($this->admin)->postJson('/api/master/tahun-ajaran', [
            'name' => '2027/2028',
            'start_date' => '2027-07-01',
            'end_date' => '2028-06-30',
            'is_active' => false,
        ]);
        $ayInactiveRes->assertCreated();
        $ayInactiveId = $ayInactiveRes->json('data.id');

        // 2. Membuat Semester Ganjil & Genap
        $ganjilRes = $this->actingAs($this->admin)->postJson('/api/master/semester', [
            'academic_year_id' => $ayActiveId,
            'sequence' => 1,
            'name' => 'Semester Ganjil 2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);
        $ganjilRes->assertCreated();
        $ganjilId = $ganjilRes->json('data.id');

        $genapRes = $this->actingAs($this->admin)->postJson('/api/master/semester', [
            'academic_year_id' => $ayActiveId,
            'sequence' => 2,
            'name' => 'Semester Genap 2026/2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-06-30',
            'is_active' => false,
        ]);
        $genapRes->assertCreated();
        $genapId = $genapRes->json('data.id');

        // 3. Menolak semester duplikat (sequence sama pada tahun ajaran sama)
        $dupRes = $this->actingAs($this->admin)->postJson('/api/master/semester', [
            'academic_year_id' => $ayActiveId,
            'sequence' => 1,
            'name' => 'Semester Ganjil Duplikat',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
        ]);
        $dupRes->assertUnprocessable()->assertJsonValidationErrors(['sequence']);

        // 4. Menolak tanggal di luar batas Tahun Ajaran & tanggal overlap
        $outOfBoundsRes = $this->actingAs($this->admin)->putJson("/api/master/semester/{$genapId}", [
            'academic_year_id' => $ayActiveId,
            'sequence' => 2,
            'name' => 'Semester Genap 2026/2027',
            'start_date' => '2026-12-15',
            'end_date' => '2027-07-15',
        ]);
        $outOfBoundsRes->assertUnprocessable();

        // 5. Mengedit tanggal semester dengan rentang valid
        $editRes = $this->actingAs($this->admin)->putJson("/api/master/semester/{$genapId}", [
            'academic_year_id' => $ayActiveId,
            'sequence' => 2,
            'name' => 'Semester Genap 2026/2027 Revisi',
            'start_date' => '2027-01-04',
            'end_date' => '2027-06-25',
        ]);
        $editRes->assertOk()->assertJsonPath('data.start_date', '2027-01-04');

        // 6. Mengaktifkan semester Genap & memastikan AcademicPeriodService membaca dengan benar
        $activateRes = $this->actingAs($this->admin)->postJson("/api/master/semester/{$genapId}/set-aktif");
        $activateRes->assertOk()->assertJsonPath('data.is_active', true);

        $context = AcademicPeriodService::getActivePeriodContext();
        $this->assertTrue($context['is_configured']);
        $this->assertSame($genapId, $context['semester']['id']);
        $this->assertFalse(Semester::find($ganjilId)->is_active);

        // 7. Menolak aktivasi semester pada Tahun Ajaran yang tidak aktif
        $inactiveSemRes = $this->actingAs($this->admin)->postJson('/api/master/semester', [
            'academic_year_id' => $ayInactiveId,
            'sequence' => 1,
            'name' => 'Semester Ganjil 2027/2028',
            'start_date' => '2027-07-01',
            'end_date' => '2027-12-31',
            'is_active' => false,
        ]);
        $inactiveSemRes->assertCreated();
        $inactiveSemId = $inactiveSemRes->json('data.id');

        $rejectActivateRes = $this->actingAs($this->admin)->postJson("/api/master/semester/{$inactiveSemId}/set-aktif");
        $rejectActivateRes->assertUnprocessable()->assertJsonValidationErrors(['is_active']);

        // 8. Permission check: role Siswa tidak boleh mengakses master semester
        $forbiddenRes = $this->actingAs($this->student)->getJson('/api/master/semester');
        $forbiddenRes->assertForbidden();

        // 9. GET daftar & detail semester
        $listRes = $this->actingAs($this->admin)->getJson('/api/master/semester?academic_year_id=' . $ayActiveId);
        $listRes->assertOk()->assertJsonPath('status', 'success');

        $detailRes = $this->actingAs($this->admin)->getJson("/api/master/semester/{$ganjilId}");
        $detailRes->assertOk()->assertJsonPath('data.id', $ganjilId);

        // 10. DELETE archive & POST restore
        $deleteRes = $this->actingAs($this->admin)->deleteJson("/api/master/semester/{$ganjilId}");
        $deleteRes->assertOk();
        $this->assertSoftDeleted('semesters', ['id' => $ganjilId]);

        $restoreRes = $this->actingAs($this->admin)->postJson("/api/master/semester/{$ganjilId}/restore");
        $restoreRes->assertOk();
        $this->assertDatabaseHas('semesters', ['id' => $ganjilId, 'deleted_at' => null]);
    }
}

