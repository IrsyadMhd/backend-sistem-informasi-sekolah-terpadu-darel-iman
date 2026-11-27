<?php

namespace Database\Seeders\StagingDummy;

use App\Models\EducationUnit;
use App\Models\Kelas;
use App\Models\ParentModel;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentParent;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StagingDummyStudentSeeder extends Seeder
{
    public const TARGET_PER_ROMBEL = 20;

    public function run(): void
    {
        $password = Hash::make('password');
        $roleSiswa = Role::where('name', 'Siswa')->first();
        $roleOrtu = Role::where('name', 'Orang Tua')->first();

        $units = EducationUnit::where('name', 'not like', 'UAT_%')->orderBy('name')->get()->keyBy('id');
        $classes = Kelas::whereIn('unit_pendidikan_id', $units->keys())->orderBy('kode_kelas')->get();

        $createdCount = 0;

        foreach ($classes as $kIdx => $kelas) {
            $unit = $units->get($kelas->unit_pendidikan_id);
            if (! $unit) {
                continue;
            }

            // Pastikan legacy table `classes` sinkron agar FK class_id pada students valid
            $legacyClassId = DB::table('classes')->where('id', $kelas->id)->value('id');
            if (! $legacyClassId) {
                $existingByName = DB::table('classes')
                    ->where('academic_year_id', $kelas->tahun_ajaran_id)
                    ->where('semester_id', $kelas->semester_id)
                    ->where('name', $kelas->nama_kelas)
                    ->value('id');

                if ($existingByName) {
                    $legacyClassId = $existingByName;
                } else {
                    $legacyClassId = $kelas->id;
                    DB::table('classes')->insert([
                        'id' => $legacyClassId,
                        'academic_year_id' => $kelas->tahun_ajaran_id,
                        'semester_id' => $kelas->semester_id,
                        'name' => $kelas->nama_kelas,
                        'level' => (string) ($kelas->tingkat ?? '1'),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $currentCount = Student::where('kelas_id', $kelas->id)->count();
            if ($currentCount >= self::TARGET_PER_ROMBEL) {
                continue;
            }

            $needed = self::TARGET_PER_ROMBEL - $currentCount;
            $unitLower = Str::lower($unit->name);
            $onlyMale = Str::contains($unitLower, 'putra');
            $onlyFemale = Str::contains($unitLower, 'putri');
            $isBoarding = ($unit->program_type === 'boarding');
            $kelasSlug = Str::upper(Str::substr(Str::slug($kelas->kode_kelas ?: $kelas->nama_kelas, ''), 0, 10));

            for ($i = 1; $i <= $needed; $i++) {
                $seq = $currentCount + $i;
                $nis = sprintf('DMY%03d%03d', $kIdx + 1, $seq);
                $nisn = sprintf('99%08d', ($kIdx + 1) * 100 + $seq);
                $email = strtolower("siswa.k" . ($kIdx + 1) . ".{$kelasSlug}.{$seq}@dummy.dareliman.sch.id");
                $parentEmail = strtolower("ortu.k" . ($kIdx + 1) . ".{$kelasSlug}.{$seq}@dummy.dareliman.sch.id");

                $gender = $onlyMale ? 'male' : ($onlyFemale ? 'female' : ($seq % 2 === 1 ? 'male' : 'female'));
                $fullName = $this->generateStudentName($gender, ($kIdx * 30) + $seq);
                $parentName = 'Bpk. ' . $this->generateParentSurname(($kIdx * 30) + $seq);

                $studentUser = User::firstOrCreate(
                    ['email' => $email],
                    [
                        'name' => $fullName,
                        'password' => $password,
                        'is_active' => true,
                        'metadata' => [
                            'is_dummy' => true,
                            'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                            'education_unit_id' => $unit->id,
                        ],
                    ]
                );
                if ($roleSiswa && ! $studentUser->hasRole('Siswa')) {
                    $studentUser->assignRole('Siswa');
                }

                $parentUser = User::firstOrCreate(
                    ['email' => $parentEmail],
                    [
                        'name' => $parentName,
                        'password' => $password,
                        'is_active' => true,
                        'metadata' => [
                            'is_dummy' => true,
                            'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                            'education_unit_id' => $unit->id,
                        ],
                    ]
                );
                if ($roleOrtu && ! $parentUser->hasRole('Orang Tua')) {
                    $parentUser->assignRole('Orang Tua');
                }

                $parent = ParentModel::firstOrCreate(
                    ['user_id' => $parentUser->id],
                    [
                        'full_name' => $parentName,
                        'phone' => '0813' . str_pad((string) (($kIdx + 1) * 1000 + $seq), 8, '0', STR_PAD_LEFT),
                        'address' => $isBoarding ? 'Asrama ' . $unit->name : 'Padang, Sumatera Barat',
                    ]
                );

                $student = Student::firstOrCreate(
                    ['nis' => $nis],
                    [
                        'user_id' => $studentUser->id,
                        'parent_id' => $parent->id,
                        'unit_id' => $unit->id,
                        'kelas_id' => $kelas->id,
                        'class_id' => $legacyClassId,
                        'nisn' => $nisn,
                        'full_name' => $fullName,
                        'gender' => $gender,
                        'birth_place' => 'Padang',
                        'birth_date' => '2014-05-15',
                        'address' => $isBoarding
                            ? "Asrama {$kelas->nama_kelas}, {$unit->name}"
                            : 'Jl. Pendidikan No. ' . $seq . ', Padang',
                        'tahun_masuk' => 2026,
                        'is_active' => true,
                        'metadata' => [
                            'is_dummy' => true,
                            'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                            'program_type' => $unit->program_type ?? 'fullday',
                            'asrama' => $isBoarding ? $kelas->nama_kelas : null,
                        ],
                    ]
                );

                StudentParent::firstOrCreate(
                    ['student_id' => $student->id, 'parent_id' => $parent->id],
                    ['relationship_type' => 'father', 'is_primary' => true]
                );

                if ($student->wasRecentlyCreated) {
                    $createdCount++;
                }
            }
        }

        $this->command?->info("StagingDummyStudentSeeder selesai: {$createdCount} siswa dummy baru dibuat (target 20/rombel).");
    }

    private function generateStudentName(string $gender, int $seed): string
    {
        $male = ['Abdullah', 'Abdurrahman', 'Zaid', 'Umar', 'Hamzah', 'Bilal', 'Salman', 'Khalid', 'Ibrahim', 'Yusuf', 'Rayyan', 'Ammar'];
        $female = ['Aisyah', 'Fatimah', 'Hafshah', 'Khadijah', 'Maryam', 'Zainab', 'Ruqayyah', 'Shafiyyah', 'Naila', 'Kayla', 'Aqila', 'Humaira'];
        $last = ['Al-Fatih', 'Firdaus', 'Maulana', 'Hakim', 'Putra', 'Ramadhani', 'Salsabila', 'Azzahra', 'Hidayah', 'Pratama', 'Nurfajri', 'Rasyid'];

        $first = $gender === 'male' ? $male[$seed % count($male)] : $female[$seed % count($female)];
        $surname = $last[($seed * 7) % count($last)];

        return "{$first} {$surname} {$seed}";
    }

    private function generateParentSurname(int $seed): string
    {
        $names = ['Hendra Wijaya', 'Ahmad Fauzi', 'Rizal Bakri', 'Syamsul Bahri', 'Irwan Setiawan', 'Dedi Kurniawan', 'Faisal Rahman', 'Zulkifli Hasan'];

        return $names[$seed % count($names)] . " ({$seed})";
    }
}
