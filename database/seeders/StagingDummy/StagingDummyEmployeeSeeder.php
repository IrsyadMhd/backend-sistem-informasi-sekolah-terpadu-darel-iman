<?php

namespace Database\Seeders\StagingDummy;

use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StagingDummyEmployeeSeeder extends Seeder
{
    /** @var array<string, true> */
    private array $usedNames = [];

    public function run(): void
    {
        $password = Hash::make('password');
        $units = EducationUnit::where('name', 'not like', 'UAT_%')->orderBy('name')->get();
        $this->usedNames = array_fill_keys(
            Employee::query()->pluck('nama_lengkap')->filter()->all(),
            true
        );

        $roles = Role::whereIn('name', ['Guru', 'Wali Kelas', 'Tata Usaha', 'Kepala Sekolah'])
            ->get()
            ->keyBy('name');

        $positions = Position::whereIn('code', [
            'JAB-001', // Kepala Sekolah
            'JAB-002', // Wakil Kepala Sekolah
            'JAB-003', // Guru Kelas
            'JAB-004', // Guru Mata Pelajaran
            'JAB-005', // Tata Usaha (TU)
            'JAB-006', // Operator Sekolah
            'JAB-WALIKELAS',
            'JAB-GURUBK',
            'JAB-GURUHALAQOH',
            'JAB-GURUTAHSINT-16',
            'JAB-MUSYRIFAH',
            'JAB-KEPALATATAUSAHA',
            'JAB-BENDAHARAUNIT',
            'JAB-SECURITY',
            'JAB-PETUGASKEBERSIH',
        ])->get()->keyBy('code');

        $createdCount = 0;

        foreach ($units as $unitIdx => $unit) {
            $isBoarding = ($unit->program_type === 'boarding');
            $unitCode = Str::upper(Str::slug($unit->code ?: $unit->name, ''));
            $unitCodeShort = Str::substr($unitCode, 0, 10);

            // 1. Pastikan minimal 8 Guru Mapel per unit (atau >= jumlah rombel + 4)
            $kelasList = Kelas::where('unit_pendidikan_id', $unit->id)->get();
            $neededTeachers = max(8, $kelasList->count() + 2);
            $existingTeachers = Employee::where('unit_id', $unit->id)
                ->whereHas('role', fn ($q) => $q->whereIn('name', ['Guru', 'Wali Kelas']))
                ->get();

            $toCreateTeachers = max(0, $neededTeachers - $existingTeachers->count());
            for ($i = 1; $i <= $toCreateTeachers; $i++) {
                $seq = $existingTeachers->count() + $i;
                $niy = sprintf('DMY-GR-%s-%03d', $unitCodeShort, $seq);
                $email = strtolower("guru.{$unitCodeShort}.{$seq}@dummy.dareliman.sch.id");
                $isFemaleUnit = Str::contains(Str::lower($unit->name), 'putri');
                $gender = $isFemaleUnit ? 'P' : ($seq % 2 === 0 ? 'P' : 'L');
                $name = $this->generateTeacherName($gender, $unitIdx * 50 + $seq, false);

                $emp = $this->upsertDummyEmployee(
                    niy: $niy,
                    email: $email,
                    name: $name,
                    gender: $gender,
                    unit: $unit,
                    position: $positions->get('JAB-004') ?? $positions->get('JAB-003'),
                    role: $roles->get('Guru'),
                    password: $password,
                    kategori: 'guru',
                    extraMeta: ['spesialisasi' => 'Guru Mapel ' . ($unit->level ?? 'Umum')]
                );
                if ($emp->wasRecentlyCreated) {
                    $createdCount++;
                }
            }

            // 2. Pastikan setiap unit memiliki Guru Tahfizh (+ Musyrif untuk Boarding)
            $tahfizhNeeded = $isBoarding ? 3 : 2;
            for ($i = 1; $i <= $tahfizhNeeded; $i++) {
                $niy = sprintf('DMY-TF-%s-%03d', $unitCodeShort, $i);
                $email = strtolower("tahfizh.{$unitCodeShort}.{$i}@dummy.dareliman.sch.id");
                $isFemaleUnit = Str::contains(Str::lower($unit->name), 'putri');
                $gender = $isFemaleUnit ? 'P' : ($i % 2 === 0 && ! $isBoarding ? 'P' : 'L');
                $pos = ($isBoarding && $i === $tahfizhNeeded)
                    ? ($positions->get('JAB-MUSYRIFAH') ?? $positions->get('JAB-GURUTAHSINT-16'))
                    : ($positions->get('JAB-GURUTAHSINT-16') ?? $positions->get('JAB-GURUHALAQOH'));
                $name = $this->generateTeacherName($gender, $unitIdx * 50 + 30 + $i, true);

                $emp = $this->upsertDummyEmployee(
                    niy: $niy,
                    email: $email,
                    name: $name,
                    gender: $gender,
                    unit: $unit,
                    position: $pos,
                    role: $roles->get('Guru'),
                    password: $password,
                    kategori: 'guru',
                    extraMeta: ['spesialisasi' => $isBoarding ? 'Tahfizh & Pengasuhan Asrama' : 'Tahfizh Al-Quran']
                );
                if ($emp->wasRecentlyCreated) {
                    $createdCount++;
                }
            }

            // 3. Pastikan setiap unit memiliki Pimpinan Unit (Kepsek, Wakasek) + Guru BK + Tendik lengkap
            $tendikSpecs = [
                ['JAB-001', 'Kepala Sekolah', 'kepsek', 'Kepala Sekolah', 'guru'],
                ['JAB-002', 'Wakil Kepala Sekolah', 'wakasek', 'Guru', 'guru'],
                ['JAB-GURUBK', 'Guru BK', 'gurubk', 'Guru', 'guru'],
                ['JAB-KEPALATATAUSAHA', 'Kepala Tata Usaha', 'ktu', 'Tata Usaha', 'tendik'],
                ['JAB-006', 'Operator Sekolah', 'operator', 'Tata Usaha', 'tendik'],
                ['JAB-BENDAHARAUNIT', 'Bendahara Unit', 'bendahara', 'Tata Usaha', 'tendik'],
                ['JAB-005', 'Staf Administrasi', 'staf', 'Tata Usaha', 'tendik'],
                ['JAB-SECURITY', 'Petugas Keamanan', 'satpam', 'Tata Usaha', 'tendik'],
                ['JAB-PETUGASKEBERSIH', 'Petugas Kebersihan', 'cs', 'Tata Usaha', 'tendik'],
            ];

            foreach ($tendikSpecs as $tIdx => [$jbtCode, $label, $slug, $roleName, $kat]) {
                $posModel = $positions->get($jbtCode);
                // Jika unit sudah punya pejabat riil di jabatan ini, lewati pembuatan baru
                if ($posModel && Employee::where('unit_id', $unit->id)->where('jabatan_id', $posModel->id)->exists()) {
                    continue;
                }

                $niy = in_array($slug, ['kepsek', 'wakasek', 'gurubk'], true)
                    ? sprintf('DMY-TD-%s-%s', $unitCodeShort, Str::upper($slug))
                    : sprintf('DMY-TD-%s-%02d', $unitCodeShort, $tIdx + 1);
                $email = strtolower("{$slug}.{$unitCodeShort}@dummy.dareliman.sch.id");
                $gender = ($tIdx === 7) ? 'L' : ($tIdx % 2 === 0 ? 'L' : 'P');
                $name = $kat === 'guru'
                    ? $this->generateTeacherName($gender, $unitIdx * 20 + $tIdx + 1, false)
                    : $this->generateTendikName($gender, $unitIdx * 20 + $tIdx + 1);

                $emp = $this->upsertDummyEmployee(
                    niy: $niy,
                    email: $email,
                    name: $name,
                    gender: $gender,
                    unit: $unit,
                    position: $posModel ?? $positions->get('JAB-005'),
                    role: $roles->get($roleName) ?? $roles->get('Tata Usaha'),
                    password: $password,
                    kategori: $kat,
                    extraMeta: ['spesialisasi' => $label]
                );
                if ($emp->wasRecentlyCreated) {
                    $createdCount++;
                }
            }

            // 4. Isi Wali Kelas untuk rombel yang belum punya wali_kelas_id
            $unitTeachers = Employee::where('unit_id', $unit->id)
                ->whereHas('role', fn ($q) => $q->whereIn('name', ['Guru', 'Wali Kelas']))
                ->pluck('id')
                ->values();

            if ($unitTeachers->isNotEmpty()) {
                foreach ($kelasList as $kIdx => $kelas) {
                    if (! $kelas->wali_kelas_id) {
                        $kelas->update(['wali_kelas_id' => $unitTeachers[$kIdx % $unitTeachers->count()]]);
                    }
                }
            }
        }

        $this->command?->info("StagingDummyEmployeeSeeder selesai: {$createdCount} pegawai/tendik dummy baru dibuat.");
    }

    private function upsertDummyEmployee(
        string $niy,
        string $email,
        string $name,
        string $gender,
        EducationUnit $unit,
        ?Position $position,
        ?Role $role,
        string $password,
        string $kategori,
        array $extraMeta = []
    ): Employee {
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'is_active' => true,
                'metadata' => [
                    'is_dummy' => true,
                    'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
                    'education_unit_id' => $unit->id,
                ],
            ]
        );

        if ($role && ! $user->hasRole($role->name)) {
            $user->assignRole($role->name);
        }

        $meta = array_merge([
            'is_dummy' => true,
            'dummy_batch' => StagingDummySeeder::DUMMY_BATCH,
            'kategori_pegawai' => $kategori,
            'program_type' => $unit->program_type ?? 'fullday',
        ], $extraMeta);

        if (Employee::where('niy', $niy)->where('user_id', '!=', $user->id)->exists()) {
            $niy = $niy . '-' . substr((string) $user->id, 0, 4);
        }

        $emp = Employee::firstOrCreate(
            ['user_id' => $user->id],
            [
                'niy' => $niy,
                'nama_lengkap' => $name,
                'nama_panggilan' => explode(' ', str_replace(['Ust. ', 'Ustadzah '], '', $name))[0],
                'jenis_kelamin' => $gender,
                'agama' => 'Islam',
                'unit_id' => $unit->id,
                'jabatan_id' => $position?->id,
                'role_id' => $role?->id,
                'status_pegawai' => 'Tetap',
                'status' => 'Aktif',
                'email' => $email,
                'no_hp' => '0812' . str_pad((string) crc32($niy), 8, '0', STR_PAD_LEFT),
                'tanggal_masuk' => '2026-07-01',
                'metadata' => $meta,
            ]
        );

        if (! $emp->jabatan_id && $position) {
            $emp->update(['jabatan_id' => $position->id]);
        }

        return $emp;
    }

    public function generateTeacherName(string $gender, int $seed, bool $isTahfizh): string
    {
        $maleFirst = [
            'Ahmad', 'Muhammad', 'Fauzan', 'Zaki', 'Rizki', 'Farhan', 'Hafizh', 'Ihsan',
            'Naufal', 'Rafi', 'Salman', 'Tariq', 'Ilham', 'Luqman', 'Hasan', 'Husain',
            'Bilal', 'Umar', 'Hamzah', 'Ridwan', 'Syukri', 'Arif', 'Kamil',
        ];
        $femaleFirst = [
            'Aisyah', 'Fatimah', 'Khadijah', 'Zahra', 'Nadia', 'Salsabila', 'Rahma', 'Fitri',
            'Hana', 'Maryam', 'Shafira', 'Laila', 'Nisa', 'Humaira', 'Azizah', 'Rasyidah',
            'Mawaddah', 'Sakinah', 'Halimah', 'Zainab', 'Safiya', 'Amira', 'Balqis',
        ];
        $maleMiddle = [
            'Abdullah', 'Rahman', 'Hakim', 'Firdaus', 'Akbar', 'Maulana', 'Hidayat', 'Mubarok',
            'Kurnia', 'Pratama', 'Wijaya', 'Setiawan', 'Nugraha', 'Saputra', 'Syahputra', 'Anshori', 'Al-Faruq',
        ];
        $femaleMiddle = [
            'Nur', 'Siti', 'Aulia', 'Putri', 'Dewi', 'Cahaya', 'Husna', 'Karimah',
            'Mulia', 'Rahmawati', 'Lestari', 'Safitri', 'Puspita', 'Anggraini', 'Permata', 'Kartika', 'Wulandari',
        ];
        $last = [
            'Al-Hafizh', 'Fadillah', 'Mubarak', 'Ramadhan', 'Azhari', 'Syafii', 'Hakim',
            'Nugroho', 'Amalia', 'Mansur', 'Siregar', 'Harahap', 'Nasution', 'Lubis',
            'Tanjung', 'Chaniago', 'Koto', 'Piliang', 'Sikumbang',
        ];

        $prefix = $gender === 'L' ? 'Ust. ' : 'Ustadzah ';
        $firstPool = $gender === 'L' ? $maleFirst : $femaleFirst;
        $middlePool = $gender === 'L' ? $maleMiddle : $femaleMiddle;
        $gelar = $isTahfizh ? ', Lc.' : ($seed % 2 === 0 ? ', S.Pd.' : ', M.Pd.');

        for ($attempt = 0; $attempt < 500; $attempt++) {
            $s = $seed + $attempt;
            $first = $firstPool[$s % count($firstPool)];
            $middle = $middlePool[(intdiv($s, count($firstPool)) + $s * 7) % count($middlePool)];
            $surname = $last[(intdiv($s, count($firstPool) * 2) + $s * 11) % count($last)];
            if ($first === $middle || $middle === $surname) {
                continue;
            }
            $candidate = "{$prefix}{$first} {$middle} {$surname}{$gelar}";
            if (! isset($this->usedNames[$candidate])) {
                $this->usedNames[$candidate] = true;
                return $candidate;
            }
        }

        $fallback = "{$prefix}{$firstPool[$seed % count($firstPool)]} {$last[$seed % count($last)]} ({$seed}){$gelar}";
        $this->usedNames[$fallback] = true;
        return $fallback;
    }

    public function generateTendikName(string $gender, int $seed): string
    {
        $male = [
            'Hendri', 'Budi', 'Andi', 'Dedi', 'Yusuf', 'Rizal', 'Fajar', 'Ilham',
            'Agus', 'Hendra', 'Wahyu', 'Eko', 'Teguh', 'Ardi', 'Bagus', 'Galih', 'Reza',
        ];
        $female = [
            'Rina', 'Dewi', 'Sari', 'Yanti', 'Putri', 'Novi', 'Wulan', 'Mega',
            'Indah', 'Lina', 'Ratna', 'Tika', 'Sinta', 'Maya', 'Dian', 'Vera', 'Nita',
        ];
        $middle = [
            'Adi', 'Tri', 'Dwi', 'Eka', 'Nur', 'Surya', 'Candra', 'Bima',
            'Prima', 'Jaya', 'Kusuma', 'Ananda', 'Fajar',
        ];
        $last = [
            'Saputra', 'Kurniawan', 'Permana', 'Wijaya', 'Lestari', 'Maharani', 'Utama',
            'Santoso', 'Prasetyo', 'Hidayah', 'Rahayu', 'Ningsih', 'Wibowo', 'Purnama',
            'Susanto', 'Hartono', 'Gunawan', 'Setiadi', 'Mahendra',
        ];

        $firstPool = $gender === 'L' ? $male : $female;

        for ($attempt = 0; $attempt < 500; $attempt++) {
            $s = $seed + $attempt;
            $first = $firstPool[$s % count($firstPool)];
            $mid = $middle[(intdiv($s, count($firstPool)) + $s * 5) % count($middle)];
            $surname = $last[(intdiv($s, count($firstPool) * 2) + $s * 9) % count($last)];
            if ($first === $mid || $mid === $surname) {
                continue;
            }
            $candidate = "{$first} {$mid} {$surname}";
            if (! isset($this->usedNames[$candidate])) {
                $this->usedNames[$candidate] = true;
                return $candidate;
            }
        }

        $fallback = "{$firstPool[$seed % count($firstPool)]} {$last[$seed % count($last)]} {$seed}";
        $this->usedNames[$fallback] = true;
        return $fallback;
    }
}
