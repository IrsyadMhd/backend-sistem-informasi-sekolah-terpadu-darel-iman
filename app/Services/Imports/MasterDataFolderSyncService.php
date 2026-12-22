<?php

namespace App\Services\Imports;

use App\Models\EducationUnit;
use App\Models\Employee;
use App\Models\Kelas;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\AcademicPeriodService;
use App\Services\ScheduleImportService;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Orkestrator sinkronisasi master data dari folder spreadsheet (mis. storage/app/imports/master_data).
 * Sepenuhnya dinamis (auto-deteksi kategori sheet dari header kolom, resolusi unit/kelas/mapel/guru
 * berbasis DB tanpa hardcode), idempoten, dan selalu memberi metadata.is_dummy = false.
 */
class MasterDataFolderSyncService
{
    public const DEFAULT_SOURCE_TAG = 'gdrive_master_data_2026';

    public function __construct(
        private DynamicSpreadsheetReader $reader,
        private DynamicEntityResolver $resolver,
        private ScheduleImportService $scheduleImporter,
        private AcademicPeriodService $academicPeriod,
    ) {}

    public function sync(?string $directory = null, bool $dryRun = false, bool $overwrite = true, string $sourceTag = self::DEFAULT_SOURCE_TAG): array
    {
        $dir = $directory ?: config('imports.master_dir', storage_path('app/imports/master_data'));
        if (! is_dir($dir)) {
            throw new \RuntimeException("Direktori sumber master data tidak ditemukan: {$dir}");
        }

        $this->resolver->resetCaches();

        $allFiles = collect(File::allFiles($dir))
            ->filter(fn ($f) => in_array(strtolower($f->getExtension()), ['xlsx', 'xls', 'csv'], true))
            ->sortBy(fn ($f) => $f->getPathname())
            ->values();

        $buckets = [
            'PEGAWAI' => [],
            'KELAS' => [],
            'MAPEL' => [],
            'TEACHING_ASSIGNMENT' => [],
            'JADWAL' => [],
        ];

        // Deteksi kategori tiap file/sheet secara dinamis berdasarkan header kolom
        foreach ($allFiles as $file) {
            $rel = ltrim(Str::after($file->getPathname(), rtrim($dir, '/')), '/');
            $topFolder = str_contains($rel, '/') ? explode('/', $rel)[0] : '';
            $folderUnit = $topFolder !== '' ? $this->resolver->resolveUnit($topFolder) : null;

            $sheets = $this->reader->read($file->getPathname(), true);
            foreach ($sheets as $sheetIdx => $sheet) {
                $cat = $this->classifySheet($sheet, $file->getFilename(), $sheetIdx);
                if ($cat === null) {
                    continue;
                }
                $buckets[$cat][] = [
                    'file' => $file->getPathname(),
                    'rel' => $rel,
                    'folder_unit' => $folderUnit,
                    'sheet' => $sheet,
                ];
            }
        }

        $stats = [
            'directory' => $dir,
            'dry_run' => $dryRun,
            'source_tag' => $sourceTag,
            'files_scanned' => $allFiles->count(),
            'pegawai' => ['created' => 0, 'updated' => 0, 'unique_niy' => 0, 'skipped' => 0],
            'kelas' => ['created' => 0, 'updated' => 0, 'cross_unit_skipped' => 0],
            'mapel' => ['created' => 0, 'updated' => 0, 'skipped_template' => 0],
            'teachings' => ['created' => 0, 'skipped' => 0],
            'student_rombels' => ['updated' => 0, 'already_real' => 0, 'unmatched' => 0],
            'jadwal' => ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0],
            'errors' => [],
        ];

        $collectedTeachings = [];

        // 1. PEGAWAI & GURU
        $stats['pegawai'] = $this->syncPegawai($buckets['PEGAWAI'], $dryRun, $overwrite, $sourceTag, $collectedTeachings);
        if (! $dryRun) {
            $this->resolver->forgetEmployeesCache();
        }

        // 2. KELAS & ROMBEL
        $stats['kelas'] = $this->syncKelas($buckets['KELAS'], $dryRun, $overwrite, $sourceTag);
        if (! $dryRun) {
            $this->resolver->forgetKelasCache();
        }

        // 3. MATA PELAJARAN
        $stats['mapel'] = $this->syncMapel($buckets['MAPEL'], $dryRun, $overwrite, $sourceTag);
        if (! $dryRun) {
            $this->resolver->forgetSubjectsCache();
        }

        // 4. PENUGASAN MENGAJAR (dari Pegawai + sheet Teaching Assignment seperti SMPIT PDG Sheet1)
        $stats['teachings'] = $this->syncTeachings($collectedTeachings, $buckets['TEACHING_ASSIGNMENT'], $dryRun, $sourceTag);

        // 4.5. PENYELARASAN ROMBEL SISWA RIIL (pakai snapshot SIPDEI data.kelas + metadata.keterangan_kelas)
        $stats['student_rombels'] = $this->syncStudentRombels($dryRun);

        // 5. JADWAL PBM
        $stats['jadwal'] = $this->syncJadwal($buckets['JADWAL'], $dryRun, $overwrite, $sourceTag, $stats['errors']);

        return $stats;
    }

    private function classifySheet(array $sheet, string $filename, int $sheetIdx): ?string
    {
        $norms = $sheet['normalized_headers'] ?? [];
        $joined = '|' . implode('|', $norms) . '|';

        if (str_contains($joined, '|hari|') && (str_contains($joined, '|jammulai|') || str_contains($joined, '|timestart|'))) {
            return 'JADWAL';
        }
        if (str_contains($joined, '|namaguru|') && str_contains($joined, '|mapel|') && str_contains($joined, '|kelas|')) {
            return 'TEACHING_ASSIGNMENT';
        }
        if (str_contains($joined, '|namakelas|') && str_contains($joined, '|tingkat|')) {
            return 'KELAS';
        }
        if (str_contains($joined, '|kodemapel|') || str_contains($joined, '|namamatapelajaran|') || str_contains($joined, '|namamatapelajarankegiatan|')) {
            return 'MAPEL';
        }
        if (str_contains($joined, '|niynoindukyayasan|') || str_contains($joined, '|niy|') || (str_contains($joined, '|namalengkapdengangelar|') && str_contains($joined, '|jabatan|'))) {
            // Lewati sheet duplikat di workbook Pegawai (mis. SDIT 2 Sheet2) jika sheet pertama sudah Pegawai & Guru
            if ($sheetIdx > 0 && strtolower($sheet['sheet']) !== 'pegawai & guru') {
                return null;
            }

            return 'PEGAWAI';
        }

        return null;
    }

    private function syncPegawai(array $entries, bool $dryRun, bool $overwrite, string $sourceTag, array &$collectedTeachings): array
    {
        $aggregated = [];
        $skipped = 0;

        foreach ($entries as $entry) {
            /** @var EducationUnit|null $folderUnit */
            $folderUnit = $entry['folder_unit'];
            foreach ($entry['sheet']['rows'] as $row) {
                $f = $row['fields'];
                $pos = $row['_positional'];

                $nama = trim((string) ($f['namalengkapdengangelar'] ?? $f['namalengkap'] ?? $f['nama'] ?? ($pos[3] ?? '')));
                if ($nama === '' || $nama === '-') {
                    $skipped++;
                    continue;
                }

                $unitRaw = trim((string) ($f['unitpendidikan'] ?? $f['unit'] ?? ($pos[1] ?? '')));
                $unit = $this->resolver->resolveUnit($unitRaw, $folderUnit?->id);
                $unitId = $unit?->id ?? $folderUnit?->id;

                $rawNiy = trim((string) ($f['niynoindukyayasan'] ?? $f['niy'] ?? ($pos[2] ?? '')));
                $cleanNiy = DynamicSpreadsheetReader::normalizeIdentifier($rawNiy);
                if ($cleanNiy === '' || $cleanNiy === '0') {
                    $rowNo = trim((string) ($f['no'] ?? $row['_line']));
                    $cleanNiy = 'NIY-' . ($unit?->code ?? 'UNIT') . '-' . str_pad(preg_replace('/\D/', '', $rowNo) ?: (string) $row['_line'], 3, '0', STR_PAD_LEFT);
                }

                // Pergeseran kolom khusus di TK TAUD Pegawai bila `Mapel Yang Diajar` terisi nomor HP
                $kelasPerwalian = trim((string) ($f['kelasperwalian'] ?? ($pos[7] ?? '')));
                $kelasDiajar = trim((string) ($f['kelasyangdiajar'] ?? ($pos[8] ?? '')));
                $mapelDiajar = trim((string) ($f['mapelyangdiajar'] ?? ($pos[9] ?? '')));
                $rawPhone = trim((string) ($f['nomorhp'] ?? $f['nohp'] ?? ($pos[10] ?? '')));
                $rawEmail = trim((string) ($f['email'] ?? ($pos[11] ?? '')));
                $rawNik = trim((string) ($f['nik'] ?? ($pos[12] ?? '')));

                // Deteksi jika mapelDiajar ternyata nomor telepon (pergeseran 1 kolom)
                if (preg_match('/^(08|628|\+62|8\d{7})/', str_replace(['-', ' '], '', $mapelDiajar)) && filter_var($rawPhone, FILTER_VALIDATE_EMAIL)) {
                    $rawNik = $rawEmail;
                    $rawEmail = $rawPhone;
                    $rawPhone = $mapelDiajar;
                    $mapelDiajar = '';
                }

                $key = $cleanNiy . '|' . ($unitId ?? '');
                if (! isset($aggregated[$cleanNiy])) {
                    $aggregated[$cleanNiy] = [
                        'niy' => $cleanNiy,
                        'raw_niy' => $rawNiy,
                        'nama' => $nama,
                        'unit' => $unit,
                        'unit_id' => $unitId,
                        'gender' => $this->normalizeGender($f['jeniskelamin'] ?? ($pos[4] ?? '')),
                        'satuan_kerja_asal' => trim((string) ($f['satuankerjaasal'] ?? ($pos[5] ?? ''))),
                        'jabatan' => trim((string) ($f['jabatan'] ?? ($pos[6] ?? ''))),
                        'phone' => PhoneNormalizer::normalize($rawPhone) ?: null,
                        'email' => filter_var(strtolower($rawEmail), FILTER_VALIDATE_EMAIL) ? strtolower($rawEmail) : null,
                        'nik' => DynamicSpreadsheetReader::normalizeIdentifier($rawNik) ?: null,
                        'kelas_perwalian' => [],
                        'kelas_diajar' => [],
                        'mapel_diajar' => [],
                    ];
                }

                if ($kelasPerwalian !== '' && $kelasPerwalian !== '-') {
                    $aggregated[$cleanNiy]['kelas_perwalian'][$kelasPerwalian] = true;
                }
                if ($kelasDiajar !== '' && $kelasDiajar !== '-') {
                    $aggregated[$cleanNiy]['kelas_diajar'][$kelasDiajar] = true;
                }
                if ($mapelDiajar !== '' && $mapelDiajar !== '-') {
                    $aggregated[$cleanNiy]['mapel_diajar'][$mapelDiajar] = true;
                }

                if (($kelasDiajar !== '' && $kelasDiajar !== '-') || ($mapelDiajar !== '' && $mapelDiajar !== '-')) {
                    $collectedTeachings[] = [
                        'niy' => $cleanNiy,
                        'nama' => $nama,
                        'unit_id' => $unitId,
                        'kelas_raw' => $kelasDiajar,
                        'mapel_raw' => $mapelDiajar,
                    ];
                }
            }
        }

        $created = 0;
        $updated = 0;

        foreach ($aggregated as $item) {
            $existing = Employee::withTrashed()->where('niy', $item['niy'])->first();
            if (! $existing && $item['nik']) {
                $existing = Employee::withTrashed()->where('nik', $item['nik'])->first();
            }

            if ($existing && ! $overwrite) {
                continue;
            }

            if (! $dryRun) {
                $position = $this->resolver->resolvePosition($item['jabatan'], $item['satuan_kerja_asal'], $item['unit_id'], true);
                $existingMeta = is_array($existing?->metadata) ? $existing->metadata : [];
                $newMeta = array_merge($existingMeta, array_filter([
                    'is_dummy' => false,
                    'source' => $sourceTag,
                    'satuan_kerja_asal' => $item['satuan_kerja_asal'] ?: null,
                    'jabatan_raw' => $item['jabatan'] ?: null,
                    'kelas_perwalian' => ! empty($item['kelas_perwalian']) ? implode(', ', array_keys($item['kelas_perwalian'])) : null,
                    'kelas_yang_diajar' => ! empty($item['kelas_diajar']) ? implode(', ', array_keys($item['kelas_diajar'])) : null,
                    'mapel_yang_diajar' => ! empty($item['mapel_diajar']) ? implode(', ', array_keys($item['mapel_diajar'])) : null,
                    'raw_niy_original' => $item['raw_niy'] !== '' ? $item['raw_niy'] : null,
                ], fn ($v) => $v !== null));

                $payload = [
                    'niy' => $item['niy'],
                    'nik' => $item['nik'] ?: $existing?->nik,
                    'nama_lengkap' => $item['nama'],
                    'jenis_kelamin' => $item['gender'],
                    'unit_id' => $item['unit_id'] ?? $existing?->unit_id,
                    'jabatan_id' => $position?->id ?? $existing?->jabatan_id,
                    'status_pegawai' => $existing?->status_pegawai ?: 'Tetap',
                    'status' => 'Aktif',
                    'no_hp' => $item['phone'] ?: $existing?->no_hp,
                    'email' => $item['email'] ?: $existing?->email,
                    'metadata' => $newMeta,
                    'deleted_at' => null,
                ];

                if (! $existing) {
                    $emp = Employee::create($payload);
                    $created++;
                } else {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }
                    $existing->update($payload);
                    $emp = $existing;
                    $updated++;
                }

                // Sinkronkan tabel legacy `teachers` jika peran mengajar
                $jabLower = strtolower($item['jabatan']);
                $isTeacher = false;
                foreach (['guru', 'wali kelas', 'walas', 'tahsin', 'tahfizh', 'tahfidz', 'mapel', 'halaqoh', 'dirosah', 'musyrif', 'pengajar', 'pendamping'] as $kw) {
                    if (str_contains($jabLower, $kw)) {
                        $isTeacher = true;
                        break;
                    }
                }
                if ($isTeacher) {
                    $existingTeacher = Teacher::withTrashed()->where('employee_id', $emp->id)->first();
                    if (! $existingTeacher && $emp->niy) {
                        $byNum = Teacher::withTrashed()->where('employee_number', $emp->niy)->first();
                        if ($byNum && (! $byNum->employee_id || $byNum->trashed())) {
                            $existingTeacher = $byNum;
                        }
                    }

                    $teacherNumber = $emp->niy;
                    if (
                        $teacherNumber
                        && Teacher::withTrashed()
                            ->where('employee_number', $teacherNumber)
                            ->when($existingTeacher, fn ($q) => $q->where('id', '!=', $existingTeacher->id))
                            ->exists()
                    ) {
                        // Hindari pelanggaran unique employee_number jika sudah dipakai record teacher lain
                        $teacherNumber = $existingTeacher?->employee_number ?: ($emp->niy . '-' . substr((string) $emp->id, 0, 6));
                    }

                    if ($existingTeacher) {
                        if ($existingTeacher->trashed()) {
                            $existingTeacher->restore();
                        }
                        $existingTeacher->update([
                            'employee_id' => $emp->id,
                            'employee_number' => $teacherNumber,
                            'full_name' => $emp->nama_lengkap,
                            'phone' => $emp->no_hp,
                            'email' => $emp->email,
                            'migrated_to_employee' => true,
                            'metadata' => ['is_dummy' => false, 'source' => $sourceTag],
                        ]);
                    } else {
                        Teacher::create([
                            'employee_id' => $emp->id,
                            'employee_number' => $teacherNumber,
                            'full_name' => $emp->nama_lengkap,
                            'phone' => $emp->no_hp,
                            'email' => $emp->email,
                            'migrated_to_employee' => true,
                            'metadata' => ['is_dummy' => false, 'source' => $sourceTag],
                        ]);
                    }
                }
            } else {
                if ($existing) {
                    $updated++;
                } else {
                    $created++;
                }
            }
        }

        return [
            'unique_niy' => count($aggregated),
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    private function syncKelas(array $entries, bool $dryRun, bool $overwrite, string $sourceTag): array
    {
        $tahunAktif = $this->academicPeriod->getActiveYear();
        $semAktif = $this->academicPeriod->getActiveSemester($tahunAktif?->id);

        $created = 0;
        $updated = 0;
        $crossUnitSkipped = 0;

        foreach ($entries as $entry) {
            /** @var EducationUnit|null $folderUnit */
            $folderUnit = $entry['folder_unit'];

            foreach ($entry['sheet']['rows'] as $row) {
                $f = $row['fields'];
                $pos = $row['_positional'];

                $namaKelas = trim((string) ($f['namakelas'] ?? ($pos[1] ?? '')));
                $tingkat = trim((string) ($f['tingkat'] ?? ($pos[2] ?? '1')));
                $unitRaw = trim((string) ($f['unitpendidikan'] ?? ($pos[3] ?? '')));
                $waliRaw = trim((string) ($f['walikelas'] ?? ($pos[4] ?? '')));
                $kapRaw = trim((string) ($f['kapasitas'] ?? ($pos[5] ?? '30')));
                $statusRaw = trim((string) ($f['status'] ?? ($pos[6] ?? 'Aktif')));

                if ($namaKelas === '' || $namaKelas === '-') {
                    continue;
                }

                $rowUnit = $this->resolver->resolveUnit($unitRaw, $folderUnit?->id);
                // Guard: jika folder unit jelas dan baris ini milik unit lain (seperti file export SMPIT PDG yang berisi 16 unit), lewati agar tidak mengimpor data unit lain.
                if ($folderUnit && $rowUnit && $rowUnit->id !== $folderUnit->id) {
                    $crossUnitSkipped++;
                    continue;
                }

                $unit = $rowUnit ?? $folderUnit;
                if (! $unit) {
                    continue;
                }

                if (is_numeric($tingkat) && str_ends_with($tingkat, '.0')) {
                    $tingkat = (string) ((int) $tingkat);
                }
                $kapasitas = max((int) round((float) ($kapRaw ?: 30)), 1);
                $status = DynamicSpreadsheetReader::normalizeBool($statusRaw, true) ? 'Aktif' : 'Nonaktif';
                $wali = $this->resolver->resolveEmployee(null, $waliRaw, $unit->id);

                $existing = Kelas::withTrashed()
                    ->where('unit_pendidikan_id', $unit->id)
                    ->whereRaw('LOWER(TRIM(nama_kelas)) = LOWER(?)', [$namaKelas])
                    ->first();

                if ($existing && ! $overwrite) {
                    continue;
                }

                if (! $dryRun) {
                    $classroom = $this->resolver->resolveOrCreateClassroom($namaKelas, $unit, $kapasitas, ['source' => $sourceTag]);
                    $kode = $existing?->kode_kelas;
                    if (! $kode) {
                        $baseKode = strtoupper($unit->code . '-' . preg_replace('/[^A-Z0-9]/i', '', $namaKelas));
                        $kode = Str::limit($baseKode, 40, '');
                        $cnt = 1;
                        while (Kelas::withTrashed()->where('kode_kelas', $kode)->exists()) {
                            $kode = Str::limit($baseKode, 35, '') . '-' . $cnt++;
                        }
                    }

                    $meta = array_merge($existing?->metadata ?? [], [
                        'is_dummy' => false,
                        'source' => $sourceTag,
                        'wali_kelas_raw' => $waliRaw !== '' && $waliRaw !== '-' ? $waliRaw : null,
                        'classroom_id' => $classroom?->id,
                    ]);

                    $payload = [
                        'unit_pendidikan_id' => $unit->id,
                        'tahun_ajaran_id' => $existing?->tahun_ajaran_id ?? $tahunAktif?->id,
                        'semester_id' => $existing?->semester_id ?? $semAktif?->id,
                        'jenjang' => $unit->level ?: ($existing?->jenjang ?? 'UMUM'),
                        'tingkat' => $tingkat ?: '1',
                        'kode_kelas' => $kode,
                        'nama_kelas' => $namaKelas,
                        'wali_kelas_id' => $wali?->id ?? $existing?->wali_kelas_id,
                        'kapasitas' => $kapasitas,
                        'ruangan' => $existing?->ruangan ?: $namaKelas,
                        'status' => $status,
                        'metadata' => array_filter($meta, fn ($v) => $v !== null),
                        'deleted_at' => null,
                    ];

                    if (! $existing) {
                        Kelas::create($payload);
                        $created++;
                    } else {
                        if ($existing->trashed()) {
                            $existing->restore();
                        }
                        $existing->update($payload);
                        $updated++;
                    }
                } else {
                    if ($existing) {
                        $updated++;
                    } else {
                        $created++;
                    }
                }
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'cross_unit_skipped' => $crossUnitSkipped,
        ];
    }

    private function syncMapel(array $entries, bool $dryRun, bool $overwrite, string $sourceTag): array
    {
        $created = 0;
        $updated = 0;
        $skippedTemplate = 0;

        foreach ($entries as $entry) {
            /** @var EducationUnit|null $folderUnit */
            $folderUnit = $entry['folder_unit'];
            if (! $folderUnit) {
                continue;
            }

            foreach ($entry['sheet']['rows'] as $row) {
                $parsed = $this->parseNormalizedSubjectRow($row, $folderUnit);
                if ($parsed === null) {
                    $skippedTemplate++;
                    continue;
                }

                // Cari mapel existing di unit yang sama
                $existing = Subject::withTrashed()
                    ->where('unit_pendidikan_id', $folderUnit->id)
                    ->where(function ($q) use ($parsed) {
                        if ($parsed['kode_mapel'] !== '') {
                            $q->whereRaw('LOWER(kode_mapel) = LOWER(?)', [$parsed['kode_mapel']])
                                ->orWhereRaw('LOWER(code) = LOWER(?)', [$parsed['kode_mapel']]);
                        }
                        $q->orWhereRaw('LOWER(TRIM(nama_mapel)) = LOWER(?)', [$parsed['nama_mapel']])
                            ->orWhereRaw('LOWER(TRIM(name)) = LOWER(?)', [$parsed['nama_mapel']]);
                        if (! empty($parsed['short_code'])) {
                            $q->orWhereRaw('LOWER(TRIM(nama_mapel)) = LOWER(?)', [$parsed['short_code']])
                                ->orWhereRaw('LOWER(TRIM(nama_singkat)) = LOWER(?)', [$parsed['short_code']]);
                        }
                    })
                    ->first();

                if ($existing && ! $overwrite) {
                    continue;
                }

                if (! $dryRun) {
                    $kurikulum = $this->resolver->resolveKurikulum($parsed['jenis_kurikulum'], $folderUnit->id);
                    $kodeFinal = $existing?->kode_mapel ?: $this->ensureUniqueSubjectCode($parsed['kode_mapel'], $parsed['nama_mapel'], $folderUnit);

                    $meta = array_merge($existing?->metadata ?? [], array_filter([
                        'is_dummy' => false,
                        'source' => $sourceTag,
                        'jenis_kurikulum' => $parsed['jenis_kurikulum'] ?: null,
                        'kkm_smp' => $parsed['kkm_smp'],
                        'kkm_sma' => $parsed['kkm_sma'],
                        'kkm_label' => $parsed['kkm_label'],
                    ], fn ($v) => $v !== null));

                    $payload = [
                        'unit_pendidikan_id' => $folderUnit->id,
                        'kurikulum_id' => $kurikulum?->id ?? $existing?->kurikulum_id,
                        'code' => $existing?->code ?: $kodeFinal,
                        'kode_mapel' => $kodeFinal,
                        'name' => $parsed['nama_mapel'],
                        'nama_mapel' => $parsed['nama_mapel'],
                        'nama_singkat' => $parsed['short_code'] ?: ($existing?->nama_singkat ?? Str::limit($parsed['nama_mapel'], 30, '')),
                        'kategori' => $parsed['kategori'] ?: ($existing?->kategori ?? 'Wajib'),
                        'kelompok_mapel' => $existing?->kelompok_mapel ?: $this->inferKelompokMapel($parsed['kategori'], $parsed['jenis_kurikulum']),
                        'jenjang' => $folderUnit->level ?: ($existing?->jenjang ?? 'UMUM'),
                        'kkm' => $parsed['kkm_numeric'],
                        'status' => $parsed['status'],
                        'metadata' => $meta,
                        'deleted_at' => null,
                    ];

                    if (! $existing) {
                        Subject::create($payload);
                        $created++;
                    } else {
                        if ($existing->trashed()) {
                            $existing->restore();
                        }
                        $existing->update($payload);
                        $updated++;
                    }
                } else {
                    if ($existing) {
                        $updated++;
                    } else {
                        $created++;
                    }
                }
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped_template' => $skippedTemplate,
        ];
    }

    /**
     * Tangani variasi & pergeseran kolom pada sheet Mata Pelajaran tanpa hardcode nama file/unit:
     * - Standar: Kode | Nama | Kategori | KKM Standar | Status | Jenis Kurikulum
     * - Dual KKM (PONDOK PUTRA): Kode | Nama | Kategori | KKM SMP | KKM SMA | Status
     * - Shifted-left (Kode kosong terlewat): Nama | Kategori | KKM | Status | Kurikulum
     * - TKIT 3 template anomaly: ForeignCode | ShortCode (JP-TKIT 3) | Nama Sebenarnya (Jurnal Pagi) | KKM Teks | Status
     */
    private function parseNormalizedSubjectRow(array $row, EducationUnit $unit): ?array
    {
        $f = $row['fields'];
        $pos = $row['_positional'];

        $c1 = trim((string) ($pos[1] ?? ''));
        $c2 = trim((string) ($pos[2] ?? ''));
        $c3 = trim((string) ($pos[3] ?? ''));
        $c4 = trim((string) ($pos[4] ?? ''));
        $c5 = trim((string) ($pos[5] ?? ''));
        $c6 = trim((string) ($pos[6] ?? ''));

        // Baris template kosong yang hanya punya No atau kode foreign tanpa Nama/Kategori
        if ($c2 === '' && $c3 === '') {
            return null;
        }

        $kkmSmp = null;
        $kkmSma = null;
        $kkmLabel = null;
        $shortCode = null;
        $jenisKurikulum = trim((string) ($f['jeniskurikulum'] ?? ''));

        // Deteksi dual KKM (header mengandung KKM SMP & KKM SMA)
        $hasDualKkm = array_key_exists('kkmsmp', $f) || array_key_exists('kkmsma', $f);
        if ($hasDualKkm) {
            if ($c2 === '') {
                return null;
            }
            $kkmSmp = is_numeric($f['kkmsmp'] ?? '') ? (float) $f['kkmsmp'] : null;
            $kkmSma = is_numeric($f['kkmsma'] ?? '') ? (float) $f['kkmsma'] : null;
            $kkmNum = $kkmSma ?? $kkmSmp ?? 75.0;

            return [
                'kode_mapel' => $c1,
                'nama_mapel' => $c2,
                'short_code' => null,
                'kategori' => $c3 ?: 'Umum',
                'kkm_numeric' => $kkmNum,
                'kkm_smp' => $kkmSmp,
                'kkm_sma' => $kkmSma,
                'kkm_label' => null,
                'status' => DynamicSpreadsheetReader::normalizeBool($f['status'] ?? 'Aktif', true),
                'jenis_kurikulum' => $jenisKurikulum,
            ];
        }

        // Deteksi pergeseran kolom 1 posisi ke kiri (karena Kode Mapel tidak diisi)
        $isShiftedLeft = stripos($c5, 'kurikulum') !== false
            || in_array(strtolower($c4), ['aktif', 'nonaktif', 'active', 'inactive'], true);

        if ($isShiftedLeft) {
            $namaMapel = $c1;
            $kategori = $c2 ?: 'Umum';
            $kkmRaw = $c3;
            $statusRaw = $c4 ?: 'Aktif';
            $jenisKurikulum = $c5 ?: $jenisKurikulum;
            $kodeMapel = '';
        } elseif ($c1 !== '' && $c2 !== '' && ! is_numeric($c4) && $c4 !== '' && stripos($c2, '-') !== false && stripos($c1, 'MAPEL-') === 0) {
            // Anomali template: c1 berisi foreign template code, c2 kode singkat (mis. "JP-TKIT 3"), c3 deskripsi/nama ("Jurnal Pagi"), c4 KKM teks
            $kodeMapel = $c2;
            $shortCode = $c2;
            $namaMapel = $c3 ?: $c2;
            $kategori = 'Kegiatan Harian';
            $kkmRaw = $c4;
            $statusRaw = $c5 ?: 'Aktif';
        } else {
            $kodeMapel = $c1;
            $namaMapel = $c2;
            $kategori = $c3 ?: 'Umum';
            $kkmRaw = $c4;
            $statusRaw = $c5 ?: 'Aktif';
            $jenisKurikulum = $c6 ?: $jenisKurikulum;
        }

        if ($namaMapel === '' || $namaMapel === '-') {
            return null;
        }

        if (is_numeric($kkmRaw)) {
            $kkmNum = (float) $kkmRaw;
        } else {
            $kkmNum = 75.0;
            if ($kkmRaw !== '' && $kkmRaw !== '-') {
                $kkmLabel = $kkmRaw;
            }
        }

        return [
            'kode_mapel' => $kodeMapel,
            'nama_mapel' => $namaMapel,
            'short_code' => $shortCode,
            'kategori' => $kategori,
            'kkm_numeric' => $kkmNum,
            'kkm_smp' => null,
            'kkm_sma' => null,
            'kkm_label' => $kkmLabel,
            'status' => DynamicSpreadsheetReader::normalizeBool($statusRaw, true),
            'jenis_kurikulum' => $jenisKurikulum,
        ];
    }

    private function ensureUniqueSubjectCode(string $rawCode, string $namaMapel, EducationUnit $unit): string
    {
        $clean = trim($rawCode);
        if ($clean !== '' && ! Subject::withTrashed()->where('code', $clean)->orWhere('kode_mapel', $clean)->exists()) {
            return Str::limit($clean, 50, '');
        }

        $slug = strtoupper(preg_replace('/[^A-Z0-9]/i', '', Str::slug($namaMapel)) ?: 'MAPEL');
        $base = 'MAPEL-' . strtoupper($unit->code) . '-' . substr($slug, 0, 12);
        $code = $base;
        $i = 1;
        while (Subject::withTrashed()->where('code', $code)->orWhere('kode_mapel', $code)->exists()) {
            $code = substr($base, 0, 42) . '-' . $i++;
        }

        return $code;
    }

    private function inferKelompokMapel(string $kategori, string $jenisKurikulum): string
    {
        $k = strtolower($kategori . ' ' . $jenisKurikulum);
        if (str_contains($k, 'diniyah') || str_contains($k, 'dirosah') || str_contains($k, 'tahfizh') || str_contains($k, 'yayasan')) {
            return 'Kekhasan SIT';
        }

        return 'Pelajaran Wajib';
    }

    private function syncTeachings(array $pegawaiTeachings, array $assignmentEntries, bool $dryRun, string $sourceTag): array
    {
        $tahunAktif = $this->academicPeriod->getActiveYear();
        $semAktif = $this->academicPeriod->getActiveSemester($tahunAktif?->id);

        // Gabungkan assignment sheet (seperti SMPIT PDG Sheet1)
        foreach ($assignmentEntries as $entry) {
            $folderUnit = $entry['folder_unit'];
            foreach ($entry['sheet']['rows'] as $row) {
                $f = $row['fields'];
                $guru = trim((string) ($f['namaguru'] ?? ''));
                $mapel = trim((string) ($f['mapel'] ?? ''));
                $kelas = trim((string) ($f['kelas'] ?? ''));
                if ($guru !== '' && ($mapel !== '' || $kelas !== '')) {
                    $pegawaiTeachings[] = [
                        'niy' => null,
                        'nama' => $guru,
                        'unit_id' => $folderUnit?->id,
                        'kelas_raw' => $kelas,
                        'mapel_raw' => $mapel,
                    ];
                }
            }
        }

        $created = 0;
        $skipped = 0;
        $seen = [];

        foreach ($pegawaiTeachings as $t) {
            $emp = $this->resolver->resolveEmployee($t['niy'], $t['nama'], $t['unit_id']);
            if (! $emp) {
                $skipped++;
                continue;
            }

            $unitId = $t['unit_id'] ?? $emp->unit_id;
            $unit = $unitId ? $this->resolver->getUnits()->firstWhere('id', $unitId) : null;

            $kelasList = $t['kelas_raw'] !== '' && $t['kelas_raw'] !== '-'
                ? array_values(array_filter(array_map('trim', explode(',', $t['kelas_raw']))))
                : [null];
            $mapelList = $t['mapel_raw'] !== '' && $t['mapel_raw'] !== '-'
                ? array_values(array_filter(array_map('trim', explode(',', $t['mapel_raw']))))
                : [null];

            foreach ($kelasList as $kRaw) {
                foreach ($mapelList as $mRaw) {
                    $kelas = $kRaw ? $this->resolver->resolveKelas($kRaw, $unitId) : null;
                    $subject = $mRaw ? $this->resolver->resolveSubject(null, $mRaw, $unitId) : null;

                    $dedup = implode('|', [
                        $emp->id,
                        $kelas?->id ?? strtolower((string) $kRaw),
                        $subject?->id ?? strtolower((string) $mRaw),
                    ]);
                    if (isset($seen[$dedup])) {
                        continue;
                    }
                    $seen[$dedup] = true;

                    if (! $dryRun) {
                        $classroom = ($kelas || $kRaw)
                            ? $this->resolver->resolveOrCreateClassroom($kelas?->nama_kelas ?? $kRaw, $unit, $kelas?->kapasitas ?? 30, ['source' => $sourceTag])
                            : null;

                        $existsQuery = DB::table('employee_teachings')
                            ->where('employee_id', $emp->id);
                        if ($classroom) {
                            $existsQuery->where('classroom_id', $classroom->id);
                        } else {
                            $existsQuery->whereNull('classroom_id');
                        }
                        if ($subject) {
                            $existsQuery->where('subject_id', $subject->id);
                        } else {
                            $existsQuery->whereNull('subject_id');
                        }

                        if (! $existsQuery->exists()) {
                            DB::table('employee_teachings')->insert([
                                'id' => (string) Str::uuid(),
                                'employee_id' => $emp->id,
                                'classroom_id' => $classroom?->id,
                                'subject_id' => $subject?->id,
                                'academic_year_id' => $tahunAktif?->id,
                                'semester_id' => $semAktif?->id,
                                'aktif' => true,
                                'metadata' => json_encode([
                                    'is_dummy' => false,
                                    'source' => $sourceTag,
                                    'kelas_id' => $kelas?->id,
                                    'kelas' => $kelas?->nama_kelas ?? $kRaw,
                                    'mapel' => $subject?->nama_mapel ?? $mRaw,
                                    'tahun' => $tahunAktif?->name,
                                    'semester' => $semAktif?->name,
                                ], JSON_UNESCAPED_UNICODE),
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                            $created++;
                        }

                        // Sinkronkan juga ke subject_teachers bila ada subject
                        if ($subject) {
                            DB::table('subject_teachers')->updateOrInsert(
                                ['subject_id' => $subject->id, 'guru_id' => $emp->id],
                                ['id' => (string) Str::uuid(), 'is_utama' => true, 'created_at' => now(), 'updated_at' => now()]
                            );
                        }
                    } else {
                        $created++;
                    }
                }
            }
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    private function syncJadwal(array $entries, bool $dryRun, bool $overwrite, string $sourceTag, array &$errors): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;

        $seenFiles = [];
        foreach ($entries as $entry) {
            $filePath = $entry['file'];
            if (isset($seenFiles[$filePath])) {
                continue;
            }
            $seenFiles[$filePath] = true;

            $res = $this->scheduleImporter->importFromFile(
                $filePath,
                $entry['folder_unit']?->id,
                null,
                $overwrite,
                $dryRun,
                $sourceTag
            );

            $created += $res['berhasil'];
            $updated += $res['diperbarui'];
            $skipped += $res['duplikat'];
            $failed += $res['gagal'];
            if (! empty($res['errors'])) {
                foreach (array_slice($res['errors'], 0, 5) as $e) {
                    $errors[] = basename($filePath) . ': ' . $e;
                }
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'failed' => $failed,
        ];
    }

    /**
     * Memetakan siswa riil (non-dummy) dari kelas generik lama ke rombel riil
     * menggunakan `portal_gate_snapshot.sipdei_meta.kelas` dan `metadata.keterangan_kelas`.
     */
    public function syncStudentRombels(bool $dryRun = false): array
    {
        $updated = 0;
        $alreadyReal = 0;
        $unmatched = 0;

        $isPgsql = DB::getDriverName() === 'pgsql';
        $query = Student::with('kelas')
            ->select(['id', 'unit_id', 'kelas_id', 'metadata'])
            ->when($isPgsql, fn ($q) => $q->selectRaw("portal_gate_snapshot->'sipdei_meta'->>'kelas' as sipdei_kelas_cached"), fn ($q) => $q->addSelect('portal_gate_snapshot'))
            ->whereNull('deleted_at')
            ->where(function ($q) use ($isPgsql) {
                if ($isPgsql) {
                    $q->whereRaw("COALESCE((metadata->>'is_dummy')::boolean, false) IS FALSE");
                } else {
                    $q->where('metadata->is_dummy', false)->orWhereNull('metadata->is_dummy');
                }
            });

        $query->chunkById(250, function ($students) use ($dryRun, &$updated, &$alreadyReal, &$unmatched) {
            foreach ($students as $student) {
                $curSource = data_get($student->kelas?->metadata, 'source');
                if (in_array($curSource, ['gdrive_master_data_2026', 'sipdei_sync'], true)) {
                    $alreadyReal++;
                    continue;
                }

                $sipdeiKelas = $student->sipdei_kelas_cached
                    ?? data_get($student->portal_gate_snapshot, 'sipdei_meta.kelas')
                    ?? data_get($student->metadata, 'sipdei_kelas_raw');

                $target = $this->resolver->resolveStudentTargetKelas($student, $sipdeiKelas, ! $dryRun);
                if (! $target) {
                    $unmatched++;
                    continue;
                }

                if ($target->id === $student->kelas_id) {
                    $alreadyReal++;
                    continue;
                }

                if (! $dryRun) {
                    $meta = is_array($student->metadata) ? $student->metadata : [];
                    if ($student->kelas_id && empty($meta['previous_kelas_id'])) {
                        $meta['previous_kelas_id'] = $student->kelas_id;
                    }
                    if ($sipdeiKelas) {
                        $meta['sipdei_kelas_raw'] = $sipdeiKelas;
                    }
                    $student->forceFill([
                        'kelas_id' => $target->id,
                        'metadata' => $meta,
                    ])->saveQuietly();
                }
                $updated++;
            }
        });

        return [
            'updated' => $updated,
            'already_real' => $alreadyReal,
            'unmatched' => $unmatched,
        ];
    }

    private function normalizeGender(string $raw): string
    {
        $g = strtolower(trim($raw));

        return (in_array($g, ['p', 'perempuan', 'female', 'wanita', 'akhwat', 'akhowat'], true)) ? 'P' : 'L';
    }
}

