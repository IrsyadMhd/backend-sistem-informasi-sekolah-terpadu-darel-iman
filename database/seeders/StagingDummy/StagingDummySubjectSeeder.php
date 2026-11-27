<?php

namespace Database\Seeders\StagingDummy;

use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\MasterKurikulum;
use App\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class StagingDummySubjectSeeder extends Seeder
{
    public function run(): void
    {
        $kurikulumId = MasterKurikulum::value('id');
        $units = EducationUnit::where('name', 'not like', 'UAT_%')->orderBy('name')->get();
        $createdCount = 0;

        foreach ($units as $unit) {
            $teachers = Employee::where('unit_id', $unit->id)
                ->whereHas('role', fn ($q) => $q->whereIn('name', ['Guru', 'Wali Kelas']))
                ->pluck('id')
                ->values();

            // Lengkapi mapel existing di unit ini yang belum punya guru_pengampu_id
            if ($teachers->isNotEmpty()) {
                $unassigned = Subject::where('unit_pendidikan_id', $unit->id)
                    ->whereNull('guru_pengampu_id')
                    ->get();
                foreach ($unassigned as $uIdx => $subj) {
                    $subj->update(['guru_pengampu_id' => $teachers[$uIdx % $teachers->count()]]);
                }
            }

            $existingCount = Subject::where('unit_pendidikan_id', $unit->id)->count();
            if ($existingCount >= 6) {
                continue;
            }

            $catalog = $this->catalogForUnit($unit->level ?? 'SDIT', $unit->program_type ?? 'fullday');
            $unitShort = Str::upper(Str::substr(Str::slug($unit->code ?: $unit->name, ''), 0, 8));

            foreach ($catalog as $idx => $item) {
                $kodeMapel = sprintf('DMY-%s-%s', $unitShort, $item['code']);
                $teacherId = $teachers->isNotEmpty() ? $teachers[$idx % $teachers->count()] : null;

                $subj = Subject::firstOrCreate(
                    ['code' => $kodeMapel],
                    [
                        'name' => $item['name'],
                        'description' => "Mata pelajaran {$item['name']} ({$unit->name})",
                        'kurikulum_id' => $kurikulumId,
                        'unit_pendidikan_id' => $unit->id,
                        'kode_mapel' => $kodeMapel,
                        'nama_mapel' => $item['name'],
                        'nama_singkat' => $item['short'],
                        'kelompok_mapel' => $item['group'],
                        'kategori' => $item['category'],
                        'jenjang' => $unit->level ?? 'SDIT',
                        'jam_pelajaran' => $item['jp'],
                        'guru_pengampu_id' => $teacherId,
                        'kkm' => 75,
                        'bobot_pengetahuan' => 40,
                        'bobot_keterampilan' => 40,
                        'bobot_sikap' => 20,
                        'urutan_tampil' => $idx + 1,
                        'status' => true,
                        'metadata' => [
                            'is_dummy' => true,
                            'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                            'program_type' => $unit->program_type ?? 'fullday',
                        ],
                    ]
                );

                if ($subj->wasRecentlyCreated) {
                    $createdCount++;
                }
            }
        }

        $this->command?->info("StagingDummySubjectSeeder selesai: {$createdCount} mapel dummy baru dibuat.");
    }

    private function catalogForUnit(string $level, string $programType): array
    {
        $lvl = Str::upper($level);

        if (in_array($lvl, ['TKIT', 'TAUD'], true)) {
            return [
                ['code' => 'TFZ', 'name' => 'Tahfizh Juz Amma', 'short' => 'Tahfizh', 'group' => 'Keislaman', 'category' => 'Tahfizh', 'jp' => 4],
                ['code' => 'PAI', 'name' => 'Pendidikan Agama & Akhlak', 'short' => 'PAI', 'group' => 'Keislaman', 'category' => 'Wajib', 'jp' => 3],
                ['code' => 'ARB', 'name' => 'Bahasa Arab Dasar', 'short' => 'B.Arab', 'group' => 'Bahasa', 'category' => 'Wajib', 'jp' => 2],
                ['code' => 'CAL', 'name' => 'Calistung & Motorik', 'short' => 'Calistung', 'group' => 'Umum', 'category' => 'Wajib', 'jp' => 4],
                ['code' => 'KRT', 'name' => 'Kreativitas & Sains Anak', 'short' => 'Sains', 'group' => 'Umum', 'category' => 'Wajib', 'jp' => 3],
                ['code' => 'PJK', 'name' => 'Motorik Kasar & Bermain', 'short' => 'Motorik', 'group' => 'Umum', 'category' => 'Wajib', 'jp' => 2],
            ];
        }

        if (in_array($lvl, ['PONPES', 'MAHAD'], true) || $programType === 'boarding') {
            return [
                ['code' => 'TFZ', 'name' => 'Tahfizh Al-Quran & Murojaah', 'short' => 'Tahfizh', 'group' => 'Kepesantrenan', 'category' => 'Tahfizh', 'jp' => 6],
                ['code' => 'AQD', 'name' => 'Aqidah Islamiyah', 'short' => 'Aqidah', 'group' => 'Diniyah', 'category' => 'Wajib', 'jp' => 3],
                ['code' => 'FQH', 'name' => 'Fiqih Ibadah & Muamalah', 'short' => 'Fiqih', 'group' => 'Diniyah', 'category' => 'Wajib', 'jp' => 3],
                ['code' => 'ARB', 'name' => 'Bahasa Arab (Nahwu & Sharaf)', 'short' => 'B.Arab', 'group' => 'Bahasa', 'category' => 'Wajib', 'jp' => 4],
                ['code' => 'HDS', 'name' => 'Hadits & Adab Penuntut Ilmu', 'short' => 'Hadits', 'group' => 'Diniyah', 'category' => 'Wajib', 'jp' => 2],
                ['code' => 'MTK', 'name' => 'Matematika', 'short' => 'MTK', 'group' => 'Umum', 'category' => 'Wajib', 'jp' => 4],
                ['code' => 'IND', 'name' => 'Bahasa Indonesia', 'short' => 'B.Indo', 'group' => 'Umum', 'category' => 'Wajib', 'jp' => 3],
                ['code' => 'ING', 'name' => 'Bahasa Inggris', 'short' => 'B.Ing', 'group' => 'Bahasa', 'category' => 'Wajib', 'jp' => 3],
            ];
        }

        // SDIT, MIT, SMPIT, SMAIT (Fullday)
        return [
            ['code' => 'TFZ', 'name' => 'Tahfizh & Tilawah Al-Quran', 'short' => 'Tahfizh', 'group' => 'Keislaman', 'category' => 'Tahfizh', 'jp' => 4],
            ['code' => 'PAI', 'name' => 'Pendidikan Agama Islam & Budi Pekerti', 'short' => 'PAI', 'group' => 'Keislaman', 'category' => 'Wajib', 'jp' => 3],
            ['code' => 'ARB', 'name' => 'Bahasa Arab', 'short' => 'B.Arab', 'group' => 'Bahasa', 'category' => 'Wajib', 'jp' => 2],
            ['code' => 'MTK', 'name' => 'Matematika', 'short' => 'MTK', 'group' => 'Umum', 'category' => 'Wajib', 'jp' => 4],
            ['code' => 'IND', 'name' => 'Bahasa Indonesia', 'short' => 'B.Indo', 'group' => 'Umum', 'category' => 'Wajib', 'jp' => 4],
            ['code' => 'IPA', 'name' => 'Ilmu Pengetahuan Alam', 'short' => 'IPA', 'group' => 'Umum', 'category' => 'Wajib', 'jp' => 3],
            ['code' => 'IPS', 'name' => 'Ilmu Pengetahuan Sosial', 'short' => 'IPS', 'group' => 'Umum', 'category' => 'Wajib', 'jp' => 2],
            ['code' => 'ING', 'name' => 'Bahasa Inggris', 'short' => 'B.Ing', 'group' => 'Bahasa', 'category' => 'Wajib', 'jp' => 2],
        ];
    }
}
