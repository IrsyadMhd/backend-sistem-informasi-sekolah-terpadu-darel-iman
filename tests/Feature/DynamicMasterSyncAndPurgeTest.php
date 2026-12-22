<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassSchedule;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\MasterKurikulum;
use App\Models\Position;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\Imports\DynamicSpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class DynamicMasterSyncAndPurgeTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF;');
        }
    }

    protected function afterRefreshingDatabase(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON;');
        }
    }

    private User $superAdmin;

    private EducationUnit $unit;

    private AcademicYear $year;

    private Semester $semester;

    private Kelas $kelas;

    private Subject $subject;

    private Employee $guru1;

    private Employee $guru2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $this->superAdmin = User::factory()->create();
        $this->superAdmin->assignRole('Super Admin');

        $this->unit = EducationUnit::create([
            'code' => 'SDIT-01',
            'name' => 'SDIT 1 Dar el-Iman - Padang',
            'level' => 'SDIT',
            'is_active' => true,
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $this->semester = Semester::create([
            'academic_year_id' => $this->year->id,
            'name' => 'Semester Ganjil',
            'sequence' => 1,
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $this->kelas = Kelas::create([
            'unit_pendidikan_id' => $this->unit->id,
            'tahun_ajaran_id' => $this->year->id,
            'semester_id' => $this->semester->id,
            'jenjang' => 'SDIT',
            'tingkat' => '1',
            'kode_kelas' => 'SDIT01-1A',
            'nama_kelas' => '1A',
            'kapasitas' => 28,
            'status' => 'Aktif',
            'metadata' => ['is_dummy' => false],
        ]);

        $kurikulum = MasterKurikulum::create([
            'kode_kurikulum' => 'KUR-SDIT01',
            'nama_kurikulum' => 'Kurikulum SDIT 1',
            'jenis_kurikulum' => 'SIT',
            'unit_pendidikan_id' => $this->unit->id,
            'jenjang' => 'SDIT',
            'tahun_ajaran_id' => $this->year->id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30',
            'status' => true,
        ]);

        $this->subject = Subject::create([
            'unit_pendidikan_id' => $this->unit->id,
            'kurikulum_id' => $kurikulum->id,
            'code' => 'MAPEL-BAR-1',
            'kode_mapel' => 'MAPEL-BAR-1',
            'name' => 'Bahasa Arab',
            'nama_mapel' => 'Bahasa Arab',
            'kategori' => 'Diniyah',
            'jam_pelajaran' => 2,
            'kkm' => 75,
            'status' => true,
            'metadata' => ['is_dummy' => false],
        ]);

        $this->guru1 = Employee::create([
            'niy' => '21071001',
            'nama_lengkap' => 'Ust. Ahmad Fauzi, S.Pd.',
            'jenis_kelamin' => 'L',
            'unit_id' => $this->unit->id,
            'status' => 'Aktif',
            'metadata' => ['is_dummy' => false],
        ]);

        $this->guru2 = Employee::create([
            'niy' => '21071002',
            'nama_lengkap' => 'Ustadzah Hafizhah, S.Pd.I',
            'jenis_kelamin' => 'P',
            'unit_id' => $this->unit->id,
            'status' => 'Aktif',
            'metadata' => ['is_dummy' => false],
        ]);
    }

    public function test_reader_normalizes_excel_fractions_scientific_identifiers_and_days(): void
    {
        $this->assertSame('07:30:00', DynamicSpreadsheetReader::normalizeTime('0.3125'));
        $this->assertSame('07:00:00', DynamicSpreadsheetReader::normalizeTime('07.00'));
        $this->assertSame('26081573', DynamicSpreadsheetReader::normalizeIdentifier('2.6081573E7'));
        $this->assertSame(1, DynamicSpreadsheetReader::normalizeDayOfWeek('Senin'));
        $this->assertSame(5, DynamicSpreadsheetReader::normalizeDayOfWeek("Jum'at"));
    }

    public function test_schedule_import_endpoint_parses_multisheet_xlsx_and_creates_rooms_and_multi_teachers(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'sched_import_') . '.xlsx';

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Jadwal 1A');
        $sheet->fromArray(['DATA JADWAL PBM TA 2026/2027'], null, 'A1'); // Banner baris 1 harus dilewati otomatis
        $sheet->fromArray(['No', 'Hari', 'Jam Mulai', 'Jam Selesai', 'Mata Pelajaran', 'Kelas', 'Guru Pengampu', 'Tahun Ajaran', 'Semester', 'Ruangan', 'Status'], null, 'A2');
        $sheet->fromArray([1, 'Senin', 0.3125, '08:45', 'Bahasa Arab', 'Kelas 1A SDIT-01', 'Ahmad Fauzi dan Hafizhah', '2026/2027', 'Semester Ganjil', 'Ruang 1A', 'Aktif'], null, 'A3');

        $writer = new Xlsx($spreadsheet);
        $writer->save($tmpFile);
        $spreadsheet->disconnectWorksheets();

        $upload = new UploadedFile($tmpFile, 'jadwal_test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $response = $this->actingAs($this->superAdmin)
            ->post('/api/schedules/import', [
                'file' => $upload,
                'unit_pendidikan_id' => $this->unit->id,
                'overwrite' => '0',
            ]);

        @unlink($tmpFile);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.berhasil', 1)
            ->assertJsonPath('data.gagal', 0);

        $this->actingAs($this->superAdmin)
            ->get('/api/schedules/import-template?format=csv')
            ->assertOk();

        $schedule = ClassSchedule::first();
        $this->assertNotNull($schedule);
        $this->assertSame($this->kelas->id, $schedule->kelas_id);
        $this->assertSame($this->subject->id, $schedule->subject_id);
        $this->assertSame('07:30:00', $schedule->time_start);
        $this->assertFalse((bool) data_get($schedule->metadata, 'is_dummy'));
        $this->assertSame(1, Classroom::where('name', 'Ruang 1A')->count());
        $this->assertCount(2, $schedule->employees);
    }

    public function test_dummy_purge_refuses_non_production_by_default_and_preserves_real_data(): void
    {
        $dummyPos = Position::create(['code' => 'QA-POS-01', 'name' => 'QA Test Jabatan 2026']);
        $dummyKelas = Kelas::create([
            'unit_pendidikan_id' => $this->unit->id,
            'tahun_ajaran_id' => $this->year->id,
            'semester_id' => $this->semester->id,
            'jenjang' => 'SDIT',
            'tingkat' => '1',
            'kode_kelas' => 'QA-KLS-01',
            'nama_kelas' => 'QA Test Kelas',
            'kapasitas' => 20,
            'status' => 'Aktif',
            'metadata' => ['is_dummy' => true],
        ]);
        $dummyStudent = Student::create([
            'unit_id' => $this->unit->id,
            'kelas_id' => $dummyKelas->id,
            'nis' => 'DMY-NIS-001',
            'full_name' => 'Santri Dummy Uji',
            'gender' => 'male',
            'metadata' => ['is_dummy' => true],
        ]);
        $realStudent = Student::create([
            'unit_id' => $this->unit->id,
            'kelas_id' => $this->kelas->id,
            'nis' => 'REAL-NIS-001',
            'full_name' => 'Santri Asli Production',
            'gender' => 'male',
            'metadata' => ['is_dummy' => false],
        ]);

        // Tanpa --allow-non-production harus ditolak (exit code 1)
        $this->artisan('dummy:purge')->assertExitCode(1);
        $this->assertDatabaseHas('students', ['id' => $dummyStudent->id]);
        $this->assertDatabaseHas('tbl_kelas', ['id' => $dummyKelas->id]);

        // Dengan --allow-non-production --force hanya dummy yang terhapus, data riil tetap aman
        $this->artisan('dummy:purge', ['--allow-non-production' => true, '--force' => true])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('students', ['id' => $dummyStudent->id]);
        $this->assertDatabaseMissing('tbl_kelas', ['id' => $dummyKelas->id]);
        $this->assertDatabaseMissing('positions', ['id' => $dummyPos->id]);
        $this->assertDatabaseHas('students', ['id' => $realStudent->id]);
        $this->assertDatabaseHas('tbl_kelas', ['id' => $this->kelas->id]);
    }

    public function test_student_rombel_resolver_matches_sipdei_kelas_and_keterangan_kelas(): void
    {
        $realKelas = Kelas::create([
            'unit_pendidikan_id' => $this->unit->id,
            'tahun_ajaran_id' => $this->year->id,
            'semester_id' => $this->semester->id,
            'jenjang' => 'SDIT',
            'tingkat' => '2',
            'kode_kelas' => 'SDIT01-2D',
            'nama_kelas' => '2D',
            'kapasitas' => 28,
            'status' => 'Aktif',
            'metadata' => ['is_dummy' => false, 'source' => 'gdrive_master_data_2026'],
        ]);
        $genericKelas = Kelas::create([
            'unit_pendidikan_id' => $this->unit->id,
            'tahun_ajaran_id' => $this->year->id,
            'semester_id' => $this->semester->id,
            'jenjang' => 'SDIT',
            'tingkat' => '2',
            'kode_kelas' => 'SDIT01-GENERIC-2',
            'nama_kelas' => '2',
            'kapasitas' => 30,
            'status' => 'Aktif',
        ]);
        $student = Student::create([
            'unit_id' => $this->unit->id,
            'kelas_id' => $genericKelas->id,
            'nis' => 'REAL-ROMBEL-001',
            'full_name' => 'Siswa Rombel Uji',
            'gender' => 'female',
            'metadata' => ['is_dummy' => false, 'keterangan_kelas' => 'D'],
        ]);

        $resolver = app(\App\Services\Imports\DynamicEntityResolver::class);
        $matchedFromMeta = $resolver->resolveStudentTargetKelas($student, null, false);
        $this->assertNotNull($matchedFromMeta);
        $this->assertSame($realKelas->id, $matchedFromMeta->id);

        $matchedFromSipdei = $resolver->resolveStudentTargetKelas($student, '2 D', false);
        $this->assertNotNull($matchedFromSipdei);
        $this->assertSame($realKelas->id, $matchedFromSipdei->id);
    }
}

