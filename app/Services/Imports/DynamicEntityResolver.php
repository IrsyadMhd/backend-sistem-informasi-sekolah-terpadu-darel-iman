<?php

namespace App\Services\Imports;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\MasterKurikulum;
use App\Models\Position;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Resolver entitas dinamis berbasis database PostgreSQL.
 * Mencocokkan Unit, Periode Akademik, Jabatan, Pegawai, Ruangan, Kelas, Mapel,
 * dan Kurikulum langsung dari tabel referensi DB tanpa hardcode nama sekolah/kelas.
 */
class DynamicEntityResolver
{
    private ?Collection $units = null;

    private ?Collection $academicYears = null;

    private ?Collection $semesters = null;

    private ?Collection $positions = null;

    private ?Collection $kurikulums = null;

    private ?Collection $employees = null;

    private array $kelasByUnit = [];

    private array $subjectsByUnit = [];

    private array $classroomsByKey = [];

    public function resetCaches(): void
    {
        $this->units = null;
        $this->academicYears = null;
        $this->semesters = null;
        $this->positions = null;
        $this->kurikulums = null;
        $this->employees = null;
        $this->kelasByUnit = [];
        $this->subjectsByUnit = [];
        $this->classroomsByKey = [];
    }

    public function getUnits(): Collection
    {
        return $this->units ??= EducationUnit::query()->get(['id', 'code', 'name', 'level', 'metadata', 'is_active']);
    }

    public function resolveUnit(?string $raw, ?string $fallbackUnitId = null): ?EducationUnit
    {
        $units = $this->getUnits();
        $clean = trim((string) ($raw ?? ''));
        if ($clean === '' || $clean === '-') {
            return $fallbackUnitId ? $units->firstWhere('id', $fallbackUnitId) : null;
        }

        if (Str::isUuid($clean)) {
            $byId = $units->firstWhere('id', $clean);
            if ($byId) {
                return $byId;
            }
        }

        $lower = strtolower($clean);
        $stripped = preg_replace('/[^a-z0-9]/', '', $lower);

        // 1. Exact code or name
        foreach ($units as $u) {
            if (strtolower(trim((string) $u->code)) === $lower || strtolower(trim((string) $u->name)) === $lower) {
                return $u;
            }
        }

        // 2. Stripped match
        foreach ($units as $u) {
            $uCode = preg_replace('/[^a-z0-9]/', '', strtolower((string) $u->code));
            $uName = preg_replace('/[^a-z0-9]/', '', strtolower((string) $u->name));
            if ($stripped === $uCode || $stripped === $uName) {
                return $u;
            }
        }

        // 3. Token scoring derived purely from DB unit attributes (code, name, level)
        $rawTokens = $this->tokenizeUnitText($lower);
        $rawLevelTokens = array_values(array_intersect($rawTokens, ['ponpes', 'taud', 'mit', 'tkit', 'sdit', 'smpit', 'smait', 'mahad', 'tk', 'sd', 'smp', 'sma']));
        $bestUnit = null;
        $bestScore = 0;

        foreach ($units as $u) {
            $uTokens = $this->tokenizeUnitText(strtolower("{$u->code} {$u->name} {$u->level}"));
            $overlap = count(array_intersect($rawTokens, $uTokens));
            if ($overlap === 0) {
                continue;
            }

            // Jika input menyebut jenjang/tipe lembaga (mis. ponpes/sdit/tkit), kandidat wajib cocok jenjangnya
            if (! empty($rawLevelTokens)) {
                $uLevelTokens = array_values(array_intersect($uTokens, ['ponpes', 'taud', 'mit', 'tkit', 'sdit', 'smpit', 'smait', 'mahad', 'tk', 'sd', 'smp', 'sma']));
                if (empty(array_intersect($rawLevelTokens, $uLevelTokens))) {
                    continue;
                }
            }

            // Penalti jika input memiliki angka unit (mis. 1, 2, 3, 4, 50) yang tidak dimiliki unit kandidat
            $rawNums = array_values(array_filter($rawTokens, 'ctype_digit'));
            $uNums = array_values(array_filter($uTokens, 'ctype_digit'));
            $numMatch = empty($rawNums) ? 1 : count(array_intersect($rawNums, $uNums));
            if (! empty($rawNums) && $numMatch === 0) {
                continue;
            }

            $levelOverlap = count(array_intersect($rawLevelTokens, $uTokens));
            $score = ($levelOverlap * 40) + ($overlap * 10) + ($numMatch * 15);
            if ($fallbackUnitId && $u->id === $fallbackUnitId) {
                $score += 5;
            }
            if (str_contains($stripped, preg_replace('/[^a-z0-9]/', '', strtolower((string) $u->code)))) {
                $score += 20;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestUnit = $u;
            }
        }

        if ($bestUnit) {
            return $bestUnit;
        }

        return $fallbackUnitId ? $units->firstWhere('id', $fallbackUnitId) : null;
    }

    private function tokenizeUnitText(string $text): array
    {
        $synonyms = [
            'pondok' => 'ponpes',
            'pesantren' => 'ponpes',
            'putra' => 'pa',
            'putri' => 'pi',
            'pdg' => 'padang',
            'kota' => '50kota',
            'lima' => '50',
            'puluh' => '50',
            'saqu' => 'saqu',
        ];
        // Pisahkan angka yang menempel di kode seperti "01", "02", "SMPIT-01"
        $normalized = preg_replace('/([a-z])(\d)/i', '$1 $2', $text);
        $parts = preg_split('/[\s\-_,()]+/', strtolower($normalized)) ?: [];
        $tokens = [];
        foreach ($parts as $p) {
            if ($p === '' || in_array($p, ['dar', 'el', 'iman', 'unit', 'padang', 'pdg'], true)) {
                continue;
            }
            if (ctype_digit($p)) {
                $tokens[] = (string) ((int) $p); // "01" -> "1"
                continue;
            }
            $tokens[] = $synonyms[$p] ?? $p;
        }

        return array_values(array_unique($tokens));
    }

    public function resolveAcademicYear(?string $raw): ?AcademicYear
    {
        $years = $this->academicYears ??= AcademicYear::query()->orderByDesc('is_active')->get();
        $active = $years->firstWhere('is_active', true) ?? $years->first();

        $clean = trim((string) ($raw ?? ''));
        if ($clean === '' || $clean === '-') {
            return $active;
        }

        if (Str::isUuid($clean)) {
            return $years->firstWhere('id', $clean) ?? $active;
        }

        $matched = $years->first(fn ($y) => strcasecmp(trim((string) $y->name), $clean) === 0);

        return $matched ?? $active;
    }

    public function resolveSemester(?string $raw, ?string $academicYearId): ?Semester
    {
        $semesters = $this->semesters ??= Semester::query()->orderByDesc('is_active')->get();
        $byYear = $academicYearId
            ? $semesters->where('academic_year_id', $academicYearId)
            : $semesters;
        $active = $byYear->firstWhere('is_active', true) ?? $byYear->first() ?? $semesters->firstWhere('is_active', true) ?? $semesters->first();

        $clean = strtolower(trim((string) ($raw ?? '')));
        if ($clean === '' || $clean === '-') {
            return $active;
        }

        if (Str::isUuid($clean)) {
            return $semesters->firstWhere('id', $clean) ?? $active;
        }

        // Jika tertulis "Semester Ganjil/Semester Genap", prioritaskan semester aktif periode tsb
        if (str_contains($clean, 'ganjil') && str_contains($clean, 'genap')) {
            return $active;
        }

        if (str_contains($clean, 'genap')) {
            return $byYear->first(fn ($s) => str_contains(strtolower((string) $s->name), 'genap')) ?? $active;
        }

        if (str_contains($clean, 'ganjil')) {
            return $byYear->first(fn ($s) => str_contains(strtolower((string) $s->name), 'ganjil')) ?? $active;
        }

        return $active;
    }

    public function resolvePosition(?string $rawJabatan, ?string $satuanKerja = null, ?string $unitId = null, bool $createIfMissing = true): ?Position
    {
        $clean = preg_replace('/\s+/', ' ', trim((string) ($rawJabatan ?? '')));
        if ($clean === '' || $clean === '-') {
            return null;
        }

        $positions = $this->positions ??= Position::query()->get();
        $lower = strtolower($clean);
        $stripped = preg_replace('/[^a-z0-9]/', '', $lower);

        foreach ($positions as $p) {
            if (strtolower(trim((string) $p->name)) === $lower || strtolower(trim((string) $p->code)) === $lower) {
                return $p;
            }
        }

        foreach ($positions as $p) {
            if (preg_replace('/[^a-z0-9]/', '', strtolower((string) $p->name)) === $stripped) {
                return $p;
            }
        }

        foreach ($positions as $p) {
            $pName = strtolower(trim((string) $p->name));
            if ($pName !== '' && (str_contains($lower, $pName) || str_contains($pName, $lower))) {
                return $p;
            }
        }

        if (! $createIfMissing) {
            return null;
        }

        $baseCode = 'JAB-' . strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', Str::slug($clean)) ?: 'GEN', 0, 12));
        $code = $baseCode;
        $counter = 1;
        while ($positions->contains(fn ($p) => strcasecmp((string) $p->code, $code) === 0) || Position::where('code', $code)->exists()) {
            $code = substr($baseCode, 0, 12) . '-' . $counter++;
        }

        $created = Position::create([
            'code' => $code,
            'name' => Str::limit($clean, 100, ''),
            'satuan_kerja' => $satuanKerja ? Str::limit(trim($satuanKerja), 100, '') : null,
            'unit_sekolah_id' => $unitId,
            'is_active' => true,
            'level_jabatan' => 5,
            'metadata' => ['source' => 'dynamic_import'],
        ]);
        $this->positions->push($created);

        return $created;
    }

    public function getEmployees(): Collection
    {
        return $this->employees ??= Employee::query()->whereNull('deleted_at')->get([
            'id', 'niy', 'nik', 'nama_lengkap', 'unit_id', 'jabatan_id', 'metadata',
        ]);
    }

    public function forgetEmployeesCache(): void
    {
        $this->employees = null;
    }

    public function resolveEmployee(?string $niy, ?string $name, ?string $unitId = null): ?Employee
    {
        $employees = $this->getEmployees();
        $cleanNiy = DynamicSpreadsheetReader::normalizeIdentifier($niy);
        if ($cleanNiy !== '' && $cleanNiy !== '0') {
            $byNiy = $employees->first(fn ($e) => trim((string) $e->niy) === $cleanNiy);
            if ($byNiy) {
                return $byNiy;
            }
        }

        $cleanName = trim((string) ($name ?? ''));
        if ($cleanName === '' || $cleanName === '-') {
            return null;
        }

        $targetCore = $this->normalizePersonName($cleanName);
        if ($targetCore === '') {
            return null;
        }

        // Prioritaskan pegawai di unit yang sama terlebih dahulu
        $candidates = $unitId
            ? $employees->where('unit_id', $unitId)->concat($employees->where('unit_id', '!=', $unitId))
            : $employees;

        foreach ($candidates as $e) {
            if (strcasecmp(trim((string) $e->nama_lengkap), $cleanName) === 0) {
                return $e;
            }
        }

        foreach ($candidates as $e) {
            if ($this->normalizePersonName((string) $e->nama_lengkap) === $targetCore) {
                return $e;
            }
        }

        // Fallback partial untuk typo ringan / gelar berbeda
        foreach ($candidates as $e) {
            $empCore = $this->normalizePersonName((string) $e->nama_lengkap);
            if ($empCore !== '' && strlen($targetCore) >= 6 && (str_contains($empCore, $targetCore) || str_contains($targetCore, $empCore))) {
                return $e;
            }
        }

        return null;
    }

    /**
     * Memecah sel guru majemuk (mis. "Nopita Sari dan Hafizhah" atau "Guru A / Guru B")
     * tanpa memecah koma gelar seperti "Rahmatika, S.Pd., Gr".
     *
     * @return array<int, Employee>
     */
    public function resolveMultipleEmployees(string $rawText, ?string $unitId = null, array $extraNames = []): array
    {
        $parts = [];
        $clean = trim($rawText);
        if ($clean !== '' && $clean !== '-') {
            // Pisahkan kata hubung " dan " / " & " / " / "
            $split = preg_split('/\s+(?:dan|&)\s+|\s*\/\s*|\s*;\s*/i', $clean) ?: [$clean];
            foreach ($split as $s) {
                $s = trim($s);
                if ($s !== '' && $s !== '-') {
                    $parts[] = $s;
                }
            }
        }
        foreach ($extraNames as $en) {
            $en = trim((string) $en);
            if ($en !== '' && $en !== '-') {
                $parts[] = $en;
            }
        }

        $matched = [];
        foreach ($parts as $name) {
            $emp = $this->resolveEmployee(null, $name, $unitId);
            if ($emp && ! isset($matched[$emp->id])) {
                $matched[$emp->id] = $emp;
            }
        }

        return array_values($matched);
    }

    private function normalizePersonName(string $name): string
    {
        // Buang gelar umum di depan/belakang koma
        $base = preg_split('/,/', $name)[0] ?? $name;
        $base = preg_replace('/^(ust\.?|ustadz|ustadzah|h\.|hj\.|dr\.|ir\.|drs\.|adv\.?)\s+/i', '', trim($base));

        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $base));
    }

    public function resolveOrCreateClassroom(?string $roomName, ?EducationUnit $unit = null, int $capacity = 30, array $extraMeta = []): ?Classroom
    {
        $raw = trim((string) ($roomName ?? ''));
        if ($raw === '' || $raw === '-') {
            return null;
        }

        $unitKey = $unit?->id ?? 'global';
        $cacheKey = $unitKey . '|' . strtolower($raw);
        if (isset($this->classroomsByKey[$cacheKey])) {
            return $this->classroomsByKey[$cacheKey];
        }

        // Cek apakah ada di DB dengan unit & raw_name sama, atau nama persis
        $existing = Classroom::query()
            ->where(function ($q) use ($raw, $unit) {
                if ($unit) {
                    $q->where('metadata->unit_id', $unit->id)
                        ->where(function ($sub) use ($raw) {
                            $sub->whereRaw('LOWER(name) = LOWER(?)', [$raw])
                                ->orWhere('metadata->raw_name', $raw);
                        });
                } else {
                    $q->whereRaw('LOWER(name) = LOWER(?)', [$raw]);
                }
            })
            ->first();

        if (! $existing) {
            $candidateName = Str::limit($raw, 50, '');
            $nameTaken = Classroom::withTrashed()->whereRaw('LOWER(name) = LOWER(?)', [$candidateName])->first();
            if ($nameTaken) {
                // Jika sudah ada tapi milik unit yang sama atau belum punya unit_id, gunakan kembali
                $takenUnit = data_get($nameTaken->metadata, 'unit_id');
                if ($takenUnit === null || ($unit && $takenUnit === $unit->id)) {
                    $existing = $nameTaken;
                } else {
                    $prefix = ($unit?->code ? $unit->code . ' - ' : '');
                    $candidateName = Str::limit($prefix . $raw, 50, '');
                    $existing = Classroom::withTrashed()->whereRaw('LOWER(name) = LOWER(?)', [$candidateName])->first();
                }
            }
        }

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $this->classroomsByKey[$cacheKey] = $existing;

            return $existing;
        }

        $candidateName = Str::limit(($unit?->code && Classroom::withTrashed()->whereRaw('LOWER(name) = LOWER(?)', [Str::limit($raw, 50, '')])->exists())
            ? "{$unit->code} - {$raw}"
            : $raw, 50, '');

        // Pastikan benar-benar unik di kolom unique `name`
        $finalName = $candidateName;
        $i = 1;
        while (Classroom::withTrashed()->whereRaw('LOWER(name) = LOWER(?)', [$finalName])->exists()) {
            $suffix = " #{$i}";
            $finalName = Str::limit($candidateName, 50 - strlen($suffix), '') . $suffix;
            $i++;
        }

        $created = Classroom::create([
            'name' => $finalName,
            'capacity' => $capacity > 0 ? $capacity : 30,
            'location' => $unit?->name,
            'metadata' => array_merge([
                'unit_id' => $unit?->id,
                'unit_code' => $unit?->code,
                'raw_name' => $raw,
                'is_dummy' => false,
            ], $extraMeta),
        ]);
        $this->classroomsByKey[$cacheKey] = $created;

        return $created;
    }

    public function resolveKelas(?string $rawKelas, ?string $unitId = null): ?Kelas
    {
        $clean = trim((string) ($rawKelas ?? ''));
        if ($clean === '' || $clean === '-') {
            return null;
        }

        if (Str::isUuid($clean)) {
            $byId = Kelas::find($clean);
            if ($byId) {
                return $byId;
            }
        }

        $cacheKey = $unitId ?? '__all__';
        if (! isset($this->kelasByUnit[$cacheKey])) {
            $q = Kelas::query()->whereNull('deleted_at');
            if ($unitId) {
                $q->where('unit_pendidikan_id', $unitId);
            }
            $this->kelasByUnit[$cacheKey] = $q->get();
        }
        $list = $this->kelasByUnit[$cacheKey];

        // 1. Exact kode_kelas atau nama_kelas
        foreach ($list as $k) {
            if (strcasecmp(trim((string) $k->kode_kelas), $clean) === 0 || strcasecmp(trim((string) $k->nama_kelas), $clean) === 0) {
                return $k;
            }
        }

        // 2. Normalisasi nama kelas (hapus prefix "Kelas ", akhiran unit/singkatan MK->Makkah, MD->Madinah)
        $targetNorm = $this->normalizeClassName($clean, $unitId);
        foreach ($list as $k) {
            if ($this->normalizeClassName((string) $k->nama_kelas, $unitId) === $targetNorm) {
                return $k;
            }
        }

        // 3. Cocokkan kode sebelum tanda hubung (mis. "B1-Makkah" / "B1-Badr" -> "b1", "A-Raudhoh" -> "a")
        //    atau varian tanpa nomor urut akhir (mis. "11 MAKKAH" -> "11 MAKKAH 1") jika unik di unit
        if ($targetNorm !== '') {
            foreach ($list as $k) {
                $rawName = (string) $k->nama_kelas;
                if (str_contains($rawName, '-')) {
                    $prefixBeforeDash = trim(explode('-', $rawName, 2)[0]);
                    if ($this->normalizeClassName($prefixBeforeDash, $unitId) === $targetNorm) {
                        return $k;
                    }
                }
            }

            $prefixMatches = [];
            foreach ($list as $k) {
                $kNorm = $this->normalizeClassName((string) $k->nama_kelas, $unitId);
                if ($kNorm === $targetNorm . '1' || str_starts_with($kNorm, $targetNorm)) {
                    $prefixMatches[] = $k;
                }
            }
            if (count($prefixMatches) === 1) {
                return $prefixMatches[0];
            }
            foreach ($prefixMatches as $pm) {
                if ($this->normalizeClassName((string) $pm->nama_kelas, $unitId) === $targetNorm . '1') {
                    return $pm;
                }
            }
        }

        return null;
    }

    public function forgetKelasCache(?string $unitId = null): void
    {
        if ($unitId === null) {
            $this->kelasByUnit = [];
        } else {
            unset($this->kelasByUnit[$unitId], $this->kelasByUnit['__all__']);
        }
    }

    /**
     * Resolusi rombel riil siswa secara dinamis dari data SIPDEI (data.kelas),
     * metadata.keterangan_kelas, dan kelas generik saat ini — hanya mengembalikan
     * kelas riil unit tersebut (gdrive_master_data_2026 / sipdei_sync) agar tidak
     * salah menempel ke kelas generik lama.
     */
    public function resolveStudentTargetKelas(Student $student, ?string $sipdeiKelas = null, bool $allowCreateOmitted = false): ?Kelas
    {
        $unitId = $student->unit_id;
        if (! $unitId) {
            return null;
        }

        $unit = $this->getUnits()->firstWhere('id', $unitId);
        $cacheKey = $unitId;
        if (! isset($this->kelasByUnit[$cacheKey])) {
            $this->kelasByUnit[$cacheKey] = Kelas::query()
                ->whereNull('deleted_at')
                ->where('unit_pendidikan_id', $unitId)
                ->get();
        }
        $unitClasses = $this->kelasByUnit[$cacheKey];
        $realSources = ['gdrive_master_data_2026', 'sipdei_sync'];
        $realClasses = $unitClasses->filter(fn ($k) => in_array(data_get($k->metadata, 'source'), $realSources, true));

        if ($realClasses->isEmpty()) {
            return null;
        }

        $candidates = [];
        $sipClean = trim((string) ($sipdeiKelas ?? ''));
        if ($sipClean !== '' && $sipClean !== '-') {
            $candidates[] = $sipClean;
            $unitDesc = strtolower(($unit?->level ?? '') . ' ' . ($unit?->code ?? '') . ' ' . ($unit?->name ?? ''));
            if ((str_contains($unitDesc, 'tk') || str_contains($unitDesc, 'taud')) && preg_match('/^1\s+([a-z].*)$/i', $sipClean, $m)) {
                $candidates[] = trim($m[1]);
            }
        }

        $meta = is_array($student->metadata) ? $student->metadata : [];
        $ket = trim((string) ($meta['keterangan_kelas'] ?? ''));
        if ($ket === '#N/A' || $ket === '-') {
            $ket = '';
        }

        $curKelas = $student->relationLoaded('kelas') ? $student->kelas : ($student->kelas_id ? $unitClasses->firstWhere('id', $student->kelas_id) : null);
        $curBase = preg_replace('/^kelas\s+/i', '', trim((string) ($curKelas?->nama_kelas ?? '')));

        if ($ket !== '') {
            $ketStartsWithDigit = (bool) preg_match('/^\d/', $ket);
            if ($curBase !== '' && ! $ketStartsWithDigit && strcasecmp($curBase, $ket) !== 0) {
                $candidates[] = $curBase . $ket;        // mis. "1A"
                $candidates[] = $curBase . ' ' . $ket;  // mis. "9 MAKKAH 3"
            }
            if ($ketStartsWithDigit || preg_match('/^(kelas\s+\d|[abc]\d|[a-z]\s*-)/i', $ket) || in_array(strtoupper($ket), ['A', 'B', 'C'], true) && strcasecmp($curBase, $ket) === 0) {
                $candidates[] = $ket;
            } elseif (empty($candidates)) {
                $candidates[] = $ket;
            }
        }

        $candidates = array_values(array_unique(array_filter(array_map('trim', $candidates))));

        foreach ($candidates as $cand) {
            $matched = $this->matchCandidateInCollection($cand, $realClasses, $unitId);
            if ($matched) {
                return $matched;
            }
        }

        // Tangani kasus baris kelas terlewat di file Excel unit (mis. "9 Madinah 3" saat row Excel duplikat "9 Madinah 2")
        if ($allowCreateOmitted) {
            foreach ($candidates as $cand) {
                if (preg_match('/^\d{1,2}\s+[a-z]{3,}\s*\d*$/i', $cand)) {
                    $prettyName = ucwords(strtolower(preg_replace('/\s+/', ' ', $cand)));
                    $tingkat = preg_replace('/^(\d+).*$/', '$1', $prettyName) ?: '1';
                    $baseKode = strtoupper(($unit?->code ?? 'UNIT') . '-' . preg_replace('/[^A-Z0-9]/i', '', $prettyName));
                    $kode = Str::limit($baseKode, 40, '');
                    $idx = 1;
                    while (Kelas::withTrashed()->where('kode_kelas', $kode)->exists()) {
                        $kode = Str::limit($baseKode, 35, '') . '-' . $idx++;
                    }
                    $academicPeriod = app(\App\Services\AcademicPeriodService::class);
                    $tahunAktif = $academicPeriod->getActiveYear();
                    $semAktif = $academicPeriod->getActiveSemester($tahunAktif?->id);

                    $created = Kelas::create([
                        'unit_pendidikan_id' => $unitId,
                        'tahun_ajaran_id' => $tahunAktif?->id,
                        'semester_id' => $semAktif?->id,
                        'jenjang' => $unit?->level ?? 'UMUM',
                        'tingkat' => $tingkat,
                        'kode_kelas' => $kode,
                        'nama_kelas' => $prettyName,
                        'kapasitas' => 30,
                        'ruangan' => $prettyName,
                        'status' => 'Aktif',
                        'metadata' => [
                            'is_dummy' => false,
                            'source' => 'sipdei_sync',
                        ],
                    ]);
                    $this->kelasByUnit[$cacheKey]->push($created);

                    return $created;
                }
            }
        }

        return null;
    }

    private function matchCandidateInCollection(string $clean, Collection $list, ?string $unitId): ?Kelas
    {
        foreach ($list as $k) {
            if (strcasecmp(trim((string) $k->kode_kelas), $clean) === 0 || strcasecmp(trim((string) $k->nama_kelas), $clean) === 0) {
                return $k;
            }
        }

        $targetNorm = $this->normalizeClassName($clean, $unitId);
        if ($targetNorm === '') {
            return null;
        }

        foreach ($list as $k) {
            if ($this->normalizeClassName((string) $k->nama_kelas, $unitId) === $targetNorm) {
                return $k;
            }
        }

        foreach ($list as $k) {
            $rawName = (string) $k->nama_kelas;
            if (str_contains($rawName, '-')) {
                $prefixBeforeDash = trim(explode('-', $rawName, 2)[0]);
                if ($this->normalizeClassName($prefixBeforeDash, $unitId) === $targetNorm) {
                    return $k;
                }
            }
        }

        return null;
    }

    public function normalizeClassName(string $raw, ?string $unitId = null): string
    {
        $s = strtolower(trim($raw));
        // Hapus kode unit jika menempel di belakang nama kelas (mis. "Kelas 1A MIT SaQu", "Kelas 1A SDIT-03", "Kelas A1 TKTAUD", "Kelas A TKIT-01")
        if ($unitId) {
            $unit = $this->getUnits()->firstWhere('id', $unitId);
            if ($unit) {
                $codeToken = strtolower((string) $unit->code);
                $codeNoDash = str_replace('-', '', $codeToken);
                $s = str_replace([$codeToken, $codeNoDash], ' ', $s);
                foreach (explode(' ', strtolower((string) $unit->name)) as $w) {
                    if (strlen($w) >= 3 && ! in_array($w, ['dar', 'iman', 'padang', 'kota', 'kelas'], true)) {
                        $s = preg_replace('/\b' . preg_quote($w, '/') . '\b/', ' ', $s);
                    }
                }
            }
        }
        $s = preg_replace('/\b(kelas|rombel|tkit|tktaud|taud|sdit|smpit|smait|mit|saqu|ponpes|tk)\b/i', ' ', $s);
        $s = preg_replace('/\bmk\b/i', 'makkah', $s);
        $s = preg_replace('/\bmd\b/i', 'madinah', $s);

        return preg_replace('/[^a-z0-9]/', '', $s);
    }

    public function resolveSubject(?string $rawCode, ?string $rawName, ?string $unitId = null): ?Subject
    {
        $code = trim((string) ($rawCode ?? ''));
        $name = trim((string) ($rawName ?? ''));
        if (($code === '' || $code === '-') && ($name === '' || $name === '-')) {
            return null;
        }

        $cacheKey = $unitId ?? '__all__';
        if (! isset($this->subjectsByUnit[$cacheKey])) {
            $q = Subject::query()->whereNull('deleted_at');
            if ($unitId) {
                $q->where('unit_pendidikan_id', $unitId);
            }
            $this->subjectsByUnit[$cacheKey] = $q->get();
        }
        $list = $this->subjectsByUnit[$cacheKey];

        foreach ($list as $s) {
            if ($code !== '' && (strcasecmp((string) $s->kode_mapel, $code) === 0 || strcasecmp((string) $s->code, $code) === 0)) {
                return $s;
            }
        }

        if ($name !== '') {
            $normTarget = preg_replace('/[^a-z0-9]/', '', strtolower($name));
            foreach ($list as $s) {
                if (strcasecmp(trim((string) $s->nama_mapel), $name) === 0 || strcasecmp(trim((string) $s->name), $name) === 0) {
                    return $s;
                }
            }
            foreach ($list as $s) {
                $n1 = preg_replace('/[^a-z0-9]/', '', strtolower((string) $s->nama_mapel));
                $n2 = preg_replace('/[^a-z0-9]/', '', strtolower((string) $s->name));
                if ($normTarget !== '' && ($n1 === $normTarget || $n2 === $normTarget)) {
                    return $s;
                }
            }
        }

        // Beberapa Excel punya nama mapel bergeser masuk ke kolom kode
        if ($code !== '' && $name === '') {
            $normCode = preg_replace('/[^a-z0-9]/', '', strtolower($code));
            foreach ($list as $s) {
                $n1 = preg_replace('/[^a-z0-9]/', '', strtolower((string) $s->nama_mapel));
                if ($normCode !== '' && $n1 === $normCode) {
                    return $s;
                }
            }
        }

        return null;
    }

    public function forgetSubjectsCache(?string $unitId = null): void
    {
        if ($unitId === null) {
            $this->subjectsByUnit = [];
        } else {
            unset($this->subjectsByUnit[$unitId], $this->subjectsByUnit['__all__']);
        }
    }

    public function resolveKurikulum(?string $rawJenisOrName, ?string $unitId = null): ?MasterKurikulum
    {
        $all = $this->kurikulums ??= MasterKurikulum::query()->whereNull('deleted_at')->orderByDesc('status')->get();
        $unitList = $unitId ? $all->where('unit_pendidikan_id', $unitId) : $all;
        $pool = $unitList->isNotEmpty() ? $unitList : $all;

        $clean = strtolower(trim((string) ($rawJenisOrName ?? '')));
        if ($clean === '' || $clean === '-') {
            return $pool->firstWhere('status', true) ?? $pool->first();
        }

        $matched = $pool->first(function ($k) use ($clean) {
            $jk = strtolower((string) $k->jenis_kurikulum);
            $nk = strtolower((string) $k->nama_kurikulum);

            return $jk === $clean
                || str_contains($nk, $clean)
                || (str_contains($clean, 'kedinasan') && str_contains($jk, 'merdeka'))
                || (str_contains($clean, 'yayasan') && ($jk === 'sit' || $jk === 'pesantren'));
        });

        return $matched ?? $pool->firstWhere('status', true) ?? $pool->first();
    }
}

