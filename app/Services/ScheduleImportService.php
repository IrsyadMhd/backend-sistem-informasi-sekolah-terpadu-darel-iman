<?php

namespace App\Services;

use App\Models\ClassSchedule;
use App\Models\EducationUnit;
use App\Models\Kelas;
use App\Models\Subject;
use App\Services\Imports\DynamicEntityResolver;
use App\Services\Imports\DynamicSpreadsheetReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Service impor Jadwal PBM dinamis lintas sheet & format Excel/CSV.
 * Dipakai bersama oleh API endpoint (/schedules/import) dan Seeder sinkronisasi.
 */
class ScheduleImportService
{
    public function __construct(
        private DynamicSpreadsheetReader $reader,
        private DynamicEntityResolver $resolver,
    ) {}

    public function importFromFile(
        string $filePath,
        ?string $defaultUnitId = null,
        ?string $userId = null,
        bool $overwrite = false,
        bool $dryRun = false,
        ?string $sourceTag = null,
    ): array {
        $sheets = $this->reader->read($filePath, true);
        $normalizedRows = [];

        foreach ($sheets as $sheet) {
            foreach ($sheet['rows'] as $row) {
                $mapped = $this->mapSpreadsheetRow($row);
                if ($mapped !== null) {
                    $normalizedRows[] = $mapped;
                }
            }
        }

        return $this->prosesImport($normalizedRows, $defaultUnitId, $userId, $overwrite, $dryRun, $sourceTag);
    }

    /**
     * Petakan satu baris hasil DynamicSpreadsheetReader ke struktur jadwal standar.
     */
    public function mapSpreadsheetRow(array $row): ?array
    {
        $f = $row['fields'] ?? $row;
        $pos = $row['_positional'] ?? [];
        $extra = $row['_extra'] ?? [];

        // Beberapa file memiliki header kosong di kolom Kelas (mis. SDIT 3 kolom indeks 5),
        // atau berisi '-' saat nama rombel justru tertulis di nama tab sheet (mis. PONDOK PUTRA tab 'kelas 7a')
        $kelasRaw = $f['kelas'] ?? $f['namakelas'] ?? $f['rombel'] ?? '';
        if (($kelasRaw === '' || $kelasRaw === '-') && isset($pos[5]) && trim((string) $pos[5]) !== '' && trim((string) $pos[5]) !== '-') {
            $kelasRaw = trim((string) $pos[5]);
        }
        $sheetTitle = trim((string) ($row['_sheet'] ?? ''));
        if (($kelasRaw === '' || $kelasRaw === '-') && $sheetTitle !== '' && preg_match('/^(kelas|class|7|8|9|10|11|12)/i', $sheetTitle)) {
            $kelasRaw = $sheetTitle;
        }

        $hariRaw = $f['hari'] ?? $f['day'] ?? $f['dayofweek'] ?? ($pos[1] ?? '');
        $jamMulaiRaw = $f['jammulai'] ?? $f['timestart'] ?? $f['mulai'] ?? ($pos[2] ?? '');
        $jamSelesaiRaw = $f['jamselesai'] ?? $f['timeend'] ?? $f['selesai'] ?? ($pos[3] ?? '');
        $mapelRaw = $f['matapelajaran'] ?? $f['mapel'] ?? $f['subject'] ?? ($pos[4] ?? '');

        // Lewati baris istirahat/aktivitas tanpa jam (mis. baris ISTIRAHAT DAN SARAPAN kosong jam di SDIT 1)
        if (trim((string) $jamMulaiRaw) === '' && trim((string) $jamSelesaiRaw) === '') {
            return null;
        }
        $guruRaw = $f['gurupengampu'] ?? $f['guru'] ?? $f['teacher'] ?? $f['pengajar'] ?? ($pos[6] ?? '');
        $tahunRaw = $f['tahunajaran'] ?? $f['tahun'] ?? $f['academicyear'] ?? ($pos[7] ?? '');
        $semesterRaw = $f['semester'] ?? ($pos[8] ?? '');
        $ruanganRaw = $f['ruangan'] ?? $f['ruang'] ?? $f['classroom'] ?? ($pos[9] ?? '');
        $statusRaw = $f['status'] ?? $f['isactive'] ?? $f['aktif'] ?? ($pos[10] ?? '');
        $unitRaw = $f['unit'] ?? $f['unitpendidikan'] ?? '';

        if (trim((string) $hariRaw) === '' || trim((string) $mapelRaw) === '' || trim((string) $kelasRaw) === '') {
            return null;
        }

        // Tangani kolom tambahan seperti "Kategori" (SDIT 1) atau guru pendamping tanpa header (TK TAUD col 11+)
        $extraTeachers = [];
        $extraMeta = [];
        if (! empty($f['kategori'])) {
            $extraMeta['kategori'] = $f['kategori'];
        }
        foreach ($extra as $k => $v) {
            $vTrim = trim((string) $v);
            if ($vTrim === '' || in_array(strtolower($vTrim), ['aktif', 'nonaktif', 'active', 'inactive'], true)) {
                continue;
            }
            if (str_starts_with($k, 'col_')) {
                $extraTeachers[] = $vTrim;
                $extraMeta['pendamping_raw'] = $vTrim;
            } else {
                $extraMeta[$k] = $vTrim;
            }
        }

        return [
            'hari' => $hariRaw,
            'jam_mulai' => $jamMulaiRaw,
            'jam_selesai' => $jamSelesaiRaw,
            'mata_pelajaran' => $mapelRaw,
            'kelas' => $kelasRaw,
            'unit' => $unitRaw,
            'guru_pengampu' => $guruRaw,
            'extra_teachers' => $extraTeachers,
            'tahun_ajaran' => $tahunRaw,
            'semester' => $semesterRaw,
            'ruangan' => $ruanganRaw,
            'status' => $statusRaw,
            'extra_meta' => $extraMeta,
            '_sheet' => $row['_sheet'] ?? null,
            '_line' => $row['_line'] ?? null,
        ];
    }

    public function prosesImport(
        array $rows,
        ?string $defaultUnitId = null,
        ?string $userId = null,
        bool $overwrite = false,
        bool $dryRun = false,
        ?string $sourceTag = null,
    ): array {
        $berhasil = 0;
        $diperbarui = 0;
        $duplikat = 0;
        $gagal = 0;
        $errors = [];
        $duplicates = [];
        $unmatchedClasses = [];
        $unmatchedSubjects = [];

        $defaultUnit = $defaultUnitId ? $this->resolver->getUnits()->firstWhere('id', $defaultUnitId) : null;

        foreach ($rows as $idx => $row) {
            $line = $row['_line'] ?? ($idx + 1);
            $dayOfWeek = DynamicSpreadsheetReader::normalizeDayOfWeek($row['hari'] ?? $row['day_of_week'] ?? null);
            $timeStart = DynamicSpreadsheetReader::normalizeTime($row['jam_mulai'] ?? $row['time_start'] ?? null);
            $timeEnd = DynamicSpreadsheetReader::normalizeTime($row['jam_selesai'] ?? $row['time_end'] ?? null);
            $rawKelas = trim((string) ($row['kelas'] ?? $row['kelas_id'] ?? ''));
            $rawMapel = trim((string) ($row['mata_pelajaran'] ?? $row['subject_id'] ?? $row['subject'] ?? ''));
            $rawGuru = trim((string) ($row['guru_pengampu'] ?? $row['guru'] ?? ''));

            if (! $dayOfWeek || ! $timeStart || ! $timeEnd || $rawKelas === '' || $rawMapel === '') {
                $gagal++;
                $errors[] = "Baris {$line}: Hari, jam mulai/selesai, kelas, dan mata pelajaran wajib valid.";

                continue;
            }

            if ($timeEnd <= $timeStart) {
                $gagal++;
                $errors[] = "Baris {$line}: Jam selesai ({$timeEnd}) harus lebih besar dari jam mulai ({$timeStart}).";

                continue;
            }

            $unit = $this->resolver->resolveUnit($row['unit'] ?? null, $defaultUnit?->id);
            $unitId = $unit?->id ?? $defaultUnit?->id;

            $kelas = $this->resolver->resolveKelas($rawKelas, $unitId);
            if (! $kelas && $unitId !== null) {
                // Jangan lintas unit sembarangan, hanya jika tidak ada defaultUnit
                $kelas = $defaultUnitId ? null : $this->resolver->resolveKelas($rawKelas, null);
            }
            if (! $kelas) {
                $gagal++;
                $unmatchedClasses[$rawKelas] = true;
                $errors[] = "Baris {$line}: Kelas '{$rawKelas}' tidak ditemukan pada unit terkait.";

                continue;
            }

            $effectiveUnit = $unit ?? ($kelas->unit_pendidikan_id ? $this->resolver->getUnits()->firstWhere('id', $kelas->unit_pendidikan_id) : null);
            $effectiveUnitId = $effectiveUnit?->id;

            $academicYear = $this->resolver->resolveAcademicYear($row['tahun_ajaran'] ?? null);
            $semester = $this->resolver->resolveSemester($row['semester'] ?? null, $academicYear?->id);
            if (! $academicYear || ! $semester) {
                $gagal++;
                $errors[] = "Baris {$line}: Tahun ajaran atau semester aktif tidak ditemukan.";

                continue;
            }

            // Resolusi Mata Pelajaran (termasuk multi-mapel koma pada TKIT atau kegiatan non-mapel seperti Upacara/Istirahat)
            $subjectResult = $this->resolveScheduleSubject($rawMapel, $effectiveUnitId);
            $subject = $subjectResult['subject'];
            $activityType = $subjectResult['activity_type'];
            $activityName = $subjectResult['activity_name'];
            if (! $subject && $activityType === 'lesson') {
                $unmatchedSubjects[$rawMapel] = true;
            }

            // Resolusi Guru (bisa tunggal, "dan", "/", serta kolom pendamping ekstra)
            $extraTeachers = is_array($row['extra_teachers'] ?? null) ? $row['extra_teachers'] : [];
            $teachers = $this->resolver->resolveMultipleEmployees($rawGuru, $effectiveUnitId, $extraTeachers);
            $primaryEmployee = $teachers[0] ?? null;

            // Resolusi / Buat Ruangan di `classrooms` (jika bukan dry-run)
            $rawRoom = trim((string) ($row['ruangan'] ?? ''));
            $classroomId = null;
            if ($rawRoom !== '' && $rawRoom !== '-' && ! $dryRun) {
                $classroom = $this->resolver->resolveOrCreateClassroom($rawRoom, $effectiveUnit, $kelas->kapasitas ?: 30);
                $classroomId = $classroom?->id;
            }

            $isActive = DynamicSpreadsheetReader::normalizeBool($row['status'] ?? true, true);
            $metadata = array_filter(array_merge(
                is_array($row['extra_meta'] ?? null) ? $row['extra_meta'] : [],
                [
                    'is_dummy' => false,
                    'source' => $sourceTag ?: 'spreadsheet_import',
                    'ruangan_nama' => $rawRoom !== '' && $rawRoom !== '-' ? $rawRoom : null,
                    'mapel_raw' => $rawMapel,
                    'guru_raw' => $rawGuru !== '' && $rawGuru !== '-' ? $rawGuru : null,
                    'multi_subjects' => $subjectResult['multi_subjects'] ?: null,
                    'semester_raw' => ($row['semester'] ?? '') !== '' ? $row['semester'] : null,
                    'tahun_ajaran_raw' => ($row['tahun_ajaran'] ?? '') !== '' ? $row['tahun_ajaran'] : null,
                ]
            ), fn ($v) => $v !== null && $v !== '');

            $existing = ClassSchedule::query()
                ->whereNull('deleted_at')
                ->where('kelas_id', $kelas->id)
                ->where('academic_year_id', $academicYear->id)
                ->where('semester_id', $semester->id)
                ->where('day_of_week', $dayOfWeek)
                ->where('time_start', $timeStart)
                ->where('time_end', $timeEnd)
                ->where(function ($q) {
                    $q->where('metadata->is_dummy', false)
                        ->orWhereNull('metadata->is_dummy');
                })
                ->first();

            if ($existing) {
                // Jika baris berikutnya di slot & mapel yang sama menambah guru team-teaching (seperti SDIT 1),
                // gabungkan ke pivot class_schedule_teachers daripada menimpa guru pertama
                $isSameSlotSubject = ($subject && $existing->subject_id === $subject->id)
                    || (! $subject && $activityName && strcasecmp((string) $existing->activity_name, (string) $activityName) === 0);

                if ($isSameSlotSubject && ! empty($teachers) && ! $dryRun) {
                    $this->mergeTeachersPivot($existing->id, $teachers);
                }

                if (! $overwrite) {
                    $duplikat++;
                    if (count($duplicates) < 25) {
                        $duplicates[] = [
                            'baris' => $line,
                            'kelas' => $kelas->nama_kelas,
                            'hari' => ClassSchedule::DAY_NAMES[$dayOfWeek] ?? $dayOfWeek,
                            'jam' => "{$timeStart}-{$timeEnd}",
                            'status' => 'Dilewati',
                        ];
                    }

                    continue;
                }

                if (! $dryRun) {
                    $existing->update([
                        'employee_id' => $existing->employee_id ?: $primaryEmployee?->id,
                        'subject_id' => $subject?->id,
                        'classroom_id' => $classroomId ?? $existing->classroom_id,
                        'activity_type' => $activityType,
                        'activity_name' => $activityName,
                        'is_active' => $isActive,
                        'metadata' => array_merge($existing->metadata ?? [], $metadata),
                        'updated_by' => $userId,
                    ]);
                    if ($isSameSlotSubject) {
                        $this->mergeTeachersPivot($existing->id, $teachers);
                    } else {
                        $this->syncTeachersPivot($existing->id, $teachers);
                    }
                }
                $diperbarui++;

                continue;
            }

            if (! $dryRun) {
                $created = ClassSchedule::create([
                    'kelas_id' => $kelas->id,
                    'employee_id' => $primaryEmployee?->id,
                    'subject_id' => $subject?->id,
                    'classroom_id' => $classroomId,
                    'academic_year_id' => $academicYear->id,
                    'semester_id' => $semester->id,
                    'day_of_week' => $dayOfWeek,
                    'time_start' => $timeStart,
                    'time_end' => $timeEnd,
                    'week_type' => 'all',
                    'activity_type' => $activityType,
                    'activity_name' => $activityName,
                    'is_active' => $isActive,
                    'metadata' => $metadata,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
                $this->syncTeachersPivot($created->id, $teachers);
            }
            $berhasil++;
        }

        return [
            'total' => count($rows),
            'berhasil' => $berhasil,
            'diperbarui' => $diperbarui,
            'duplikat' => $duplikat,
            'gagal' => $gagal,
            'dry_run' => $dryRun,
            'overwrite' => $overwrite,
            'unmatched_classes' => array_keys($unmatchedClasses),
            'unmatched_subjects' => array_keys($unmatchedSubjects),
            'duplicates' => $duplicates,
            'errors' => array_slice($errors, 0, 50),
        ];
    }

    private function resolveScheduleSubject(string $rawMapel, ?string $unitId): array
    {
        $clean = trim($rawMapel);
        $direct = $this->resolver->resolveSubject(null, $clean, $unitId);
        if ($direct) {
            return [
                'subject' => $direct,
                'activity_type' => 'lesson',
                'activity_name' => null,
                'multi_subjects' => [],
            ];
        }

        // Tangani sel majemuk TK (dipisah koma, mis. "Jurnal Pagi, Dzikir Pagi, ...")
        if (str_contains($clean, ',')) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $clean))));
            $matchedNames = [];
            $primary = null;
            foreach ($parts as $p) {
                $s = $this->resolver->resolveSubject(null, $p, $unitId);
                if ($s) {
                    $primary ??= $s;
                    $matchedNames[] = $s->nama_mapel ?: $s->name;
                } else {
                    $matchedNames[] = $p;
                }
            }

            if ($primary) {
                return [
                    'subject' => $primary,
                    'activity_type' => 'lesson',
                    'activity_name' => Str::limit($clean, 150, ''),
                    'multi_subjects' => $matchedNames,
                ];
            }
        }

        // Cek apakah aktivitas rutin / non-mapel (Upacara, Istirahat, Shalat Dhuha, Dzikir Pagi, dll.)
        $lower = strtolower($clean);
        $nonLessonKeywords = ['upacara', 'istirahat', 'shalat', 'sholat', 'dhuha', 'dzuhur', 'ashar', 'dzikir', 'zikir', 'apel', 'literasi', 'senam', 'makan', 'pulang', 'ekskul', 'ekstrakurikuler', 'kokurikuler', 'pembiasaan', 'tahfidz pagi', 'jurnal pagi'];
        foreach ($nonLessonKeywords as $kw) {
            if (str_contains($lower, $kw)) {
                return [
                    'subject' => null,
                    'activity_type' => str_contains($lower, 'istirahat') ? 'break' : 'activity',
                    'activity_name' => Str::limit($clean, 150, ''),
                    'multi_subjects' => [],
                ];
            }
        }

        // Fallback: simpan sebagai aktivitas agar slot jadwal tidak terbuang
        return [
            'subject' => null,
            'activity_type' => 'activity',
            'activity_name' => Str::limit($clean, 150, ''),
            'multi_subjects' => [],
        ];
    }

    private function mergeTeachersPivot(string $scheduleId, array $teachers): void
    {
        if (empty($teachers)) {
            return;
        }
        $existingIds = DB::table('class_schedule_teachers')
            ->where('class_schedule_id', $scheduleId)
            ->pluck('employee_id')
            ->all();
        $hasPrimary = DB::table('class_schedule_teachers')
            ->where('class_schedule_id', $scheduleId)
            ->where('is_primary', true)
            ->exists();

        $now = now();
        $rows = [];
        foreach ($teachers as $emp) {
            if (in_array($emp->id, $existingIds, true)) {
                continue;
            }
            $rows[] = [
                'class_schedule_id' => $scheduleId,
                'employee_id' => $emp->id,
                'is_primary' => ! $hasPrimary,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $hasPrimary = true;
            $existingIds[] = $emp->id;
        }

        if (! empty($rows)) {
            DB::table('class_schedule_teachers')->insert($rows);
        }
    }

    private function syncTeachersPivot(string $scheduleId, array $teachers): void
    {
        if (empty($teachers)) {
            return;
        }
        DB::table('class_schedule_teachers')->where('class_schedule_id', $scheduleId)->delete();
        $now = now();
        $rows = [];
        foreach ($teachers as $idx => $emp) {
            $rows[] = [
                'class_schedule_id' => $scheduleId,
                'employee_id' => $emp->id,
                'is_primary' => $idx === 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('class_schedule_teachers')->insert($rows);
    }
}

