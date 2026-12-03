<?php

namespace App\Services;

use App\Models\AcademicCalendarAuditLog;
use App\Models\AcademicCalendarEvent;
use App\Models\AcademicYear;
use App\Models\EducationUnit;
use App\Models\PengumumanSekolah;
use App\Models\Semester;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class LegacyCalendarMigrationService
{
    private const CALENDAR_CATEGORIES = [
        'kalender',
        'kalender pendidikan',
        'ujian',
        'libur_sekolah',
        'libur_semester',
        'libur_nasional',
        'cuti_bersama',
        'mulai_kbm',
        'terima_rapor',
        'kegiatan',
    ];

    private const NON_CALENDAR_TYPES = [
        'news',
        'berita',
        'prestasi',
        'circular',
        'surat edaran',
        'edaran',
        'gallery',
        'galeri',
        'announcement',
    ];

    public function migrateFromPengumumanSekolahs(bool $dryRun = false): array
    {
        $stats = [
            'inspected' => 0,
            'migrated' => 0,
            'skipped_non_calendar' => 0,
            'skipped_already_migrated' => 0,
            'needs_review' => 0,
            'errors' => 0,
            'dry_run' => $dryRun,
            'records' => [],
        ];

        $fallbackActorId = User::query()->orderBy('created_at')->value('id');

        PengumumanSekolah::query()
            ->orderBy('created_at')
            ->chunk(100, function ($rows) use (&$stats, $dryRun, $fallbackActorId) {
                foreach ($rows as $row) {
                    $stats['inspected']++;
                    $result = $this->processSingleRow($row, $dryRun, $fallbackActorId);
                    $stats['records'][] = $result;

                    match ($result['status']) {
                        'migrated' => $stats['migrated']++,
                        'skipped_non_calendar' => $stats['skipped_non_calendar']++,
                        'skipped_already_migrated' => $stats['skipped_already_migrated']++,
                        'needs_review' => $stats['needs_review']++,
                        default => $stats['errors']++,
                    };
                }
            });

        Log::info('Legacy calendar migration executed', [
            'dry_run' => $dryRun,
            'summary' => collect($stats)->except('records')->all(),
        ]);

        return $stats;
    }

    protected function processSingleRow(PengumumanSekolah $row, bool $dryRun, ?string $fallbackActorId): array
    {
        $meta = is_array($row->data_tambahan) ? $row->data_tambahan : [];

        if (! $this->isCalendarRecord($meta)) {
            return [
                'legacy_id' => (string) $row->id,
                'title' => $row->judul_pengumuman,
                'status' => 'skipped_non_calendar',
                'reason' => 'Bukan record agenda kalender.',
            ];
        }

        $alreadyExists = AcademicCalendarEvent::withTrashed()
            ->where('legacy_source_type', 'pengumuman_sekolahs')
            ->where('legacy_source_id', (string) $row->id)
            ->exists();

        if ($alreadyExists) {
            return [
                'legacy_id' => (string) $row->id,
                'title' => $row->judul_pengumuman,
                'status' => 'skipped_already_migrated',
                'reason' => 'Sudah dimigrasikan sebelumnya (idempotent).',
            ];
        }

        $title = trim((string) $row->judul_pengumuman);
        if ($title === '') {
            return $this->needsReview($row, 'Judul agenda kosong.');
        }

        $startRaw = data_get($meta, 'event.start_at') ?? ($meta['tanggal'] ?? null) ?? $row->mulai_tampil;
        $endRaw = data_get($meta, 'event.end_at') ?? $row->selesai_tampil ?? $startRaw;

        try {
            $startDate = Carbon::parse($startRaw, 'Asia/Jakarta')->toDateString();
            $endDate = Carbon::parse($endRaw, 'Asia/Jakarta')->toDateString();
        } catch (Throwable) {
            return $this->needsReview($row, 'Format tanggal mulai/selesai tidak valid.');
        }

        if ($endDate < $startDate) {
            $endDate = $startDate;
        }

        // Resolusi Tahun Ajaran berdasarkan tanggal agenda (tanpa mengarang)
        $academicYear = AcademicYear::query()
            ->whereDate('start_date', '<=', $startDate)
            ->whereDate('end_date', '>=', $startDate)
            ->orderByDesc('is_active')
            ->first();

        if (! $academicYear) {
            return $this->needsReview($row, "Tidak ditemukan Tahun Ajaran yang mencakup tanggal {$startDate}.");
        }

        $semester = Semester::query()
            ->where('academic_year_id', $academicYear->id)
            ->whereDate('start_date', '<=', $startDate)
            ->whereDate('end_date', '>=', $startDate)
            ->first();

        // Resolusi Scope & Unit Pendidikan (tanpa mengarang)
        $unitResolution = $this->resolveScopeAndUnit($meta);
        if ($unitResolution['error']) {
            return $this->needsReview($row, $unitResolution['error']);
        }

        $scope = $unitResolution['scope'];
        $educationUnitId = $unitResolution['education_unit_id'];

        $rawCat = Str::lower(trim((string) ($meta['kategori'] ?? $meta['tipe'] ?? 'kegiatan')));
        $eventKind = $this->mapEventKind($rawCat);
        $categoryCode = $this->mapCategoryCode($rawCat);

        // Status approval: jangan mengaktifkan otomatis perubahan aturan/libur unit
        $isHolidayKind = in_array($eventKind, ['national_holiday', 'semester_holiday'], true);
        if (! $row->status_aktif) {
            $approvalStatus = 'draft';
        } elseif ($scope === 'unit' && $isHolidayKind) {
            $approvalStatus = 'pending_approval';
        } else {
            $approvalStatus = 'approved';
        }

        $actorId = ($row->id_penerbit && User::query()->whereKey($row->id_penerbit)->exists())
            ? (string) $row->id_penerbit
            : $fallbackActorId;

        if (! $actorId) {
            return $this->needsReview($row, 'Tidak ditemukan aktor (created_by) yang valid.');
        }

        if ($dryRun) {
            return [
                'legacy_id' => (string) $row->id,
                'title' => $title,
                'status' => 'migrated',
                'reason' => 'Dry-run valid (siap dimigrasikan).',
            ];
        }

        try {
            $created = DB::transaction(function () use (
                $row,
                $meta,
                $academicYear,
                $semester,
                $scope,
                $educationUnitId,
                $eventKind,
                $categoryCode,
                $title,
                $startDate,
                $endDate,
                $approvalStatus,
                $actorId
            ) {
                $event = AcademicCalendarEvent::create([
                    'academic_year_id' => $academicYear->id,
                    'semester_id' => $semester?->id,
                    'period_id' => null,
                    'education_unit_id' => $educationUnitId,
                    'parent_event_id' => null,
                    'scope' => $scope,
                    'program_type' => 'all',
                    'event_kind' => $eventKind,
                    'category_code' => $categoryCode,
                    'title' => Str::limit($title, 255, ''),
                    'description' => $row->isi_pengumuman,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'time_start' => $this->normalizeTime($meta['jam_mulai'] ?? null),
                    'time_end' => $this->normalizeTime($meta['jam_selesai'] ?? null),
                    // Empat dimensi hari WAJIB NULL agar agenda lama tidak otomatis menjadi aturan operasional
                    'is_instructional_day' => null,
                    'is_school_operational_day' => null,
                    'is_boarding_operational_day' => null,
                    'is_effective_day' => null,
                    'color' => (string) ($meta['color'] ?? 'emerald'),
                    'audience' => $this->resolveAudience($row->target_peran, $meta),
                    'target_module' => $meta['target_url'] ?? null,
                    'location' => $meta['lokasi'] ?? null,
                    'approval_status' => $approvalStatus,
                    'approved_by' => $approvalStatus === 'approved' ? $actorId : null,
                    'approved_at' => $approvalStatus === 'approved' ? now() : null,
                    'legacy_source_type' => 'pengumuman_sekolahs',
                    'legacy_source_id' => (string) $row->id,
                    'metadata' => [
                        'migrated_from' => 'pengumuman_sekolahs',
                        'legacy_prioritas' => $row->prioritas,
                        'legacy_data_tambahan' => $meta,
                    ],
                    'created_by' => $actorId,
                    'updated_by' => $actorId,
                ]);

                AcademicCalendarAuditLog::create([
                    'entity_type' => 'event',
                    'entity_id' => $event->id,
                    'academic_year_id' => $event->academic_year_id,
                    'education_unit_id' => $event->education_unit_id,
                    'action' => 'migrated',
                    'actor_id' => $actorId,
                    'before_data' => ['legacy_table' => 'pengumuman_sekolahs', 'legacy_id' => (string) $row->id],
                    'after_data' => $event->toArray(),
                    'reason' => 'Migrasi idempoten dari pengumuman_sekolahs (Fase 2.3).',
                    'created_at' => now(),
                ]);

                return $event;
            });

            return [
                'legacy_id' => (string) $row->id,
                'server_id' => $created->id,
                'title' => $title,
                'status' => 'migrated',
                'reason' => 'Berhasil dimigrasikan.',
            ];
        } catch (Throwable $e) {
            Log::error('Legacy calendar migration row failed', [
                'legacy_id' => (string) $row->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'legacy_id' => (string) $row->id,
                'title' => $title,
                'status' => 'error',
                'reason' => $e->getMessage(),
            ];
        }
    }

    protected function isCalendarRecord(array $meta): bool
    {
        $tipe = Str::lower(trim((string) ($meta['tipe'] ?? '')));
        $kategori = Str::lower(trim((string) ($meta['kategori'] ?? '')));

        if (in_array($tipe, self::NON_CALENDAR_TYPES, true) || in_array($kategori, self::NON_CALENDAR_TYPES, true)) {
            return false;
        }

        if ($tipe === 'calendar' || ! empty($meta['event'])) {
            return true;
        }

        return in_array($kategori, self::CALENDAR_CATEGORIES, true);
    }

    protected function resolveScopeAndUnit(array $meta): array
    {
        $targetUnit = trim((string) ($meta['target_unit'] ?? ''));
        $targetName = trim((string) ($meta['target_unit_name'] ?? ''));

        $globalTokens = ['', 'all', 'semua', 'semua unit', 'semua unit terpadu', 'seluruh yayasan'];
        if (in_array(Str::lower($targetUnit), $globalTokens, true) && in_array(Str::lower($targetName), $globalTokens, true)) {
            return ['scope' => 'foundation', 'education_unit_id' => null, 'error' => null];
        }

        $unit = null;
        if ($targetUnit !== '' && Str::isUuid($targetUnit)) {
            $unit = EducationUnit::query()->find($targetUnit);
        }
        if (! $unit && $targetUnit !== '' && ! in_array(Str::lower($targetUnit), $globalTokens, true)) {
            $unit = EducationUnit::query()
                ->where('code', $targetUnit)
                ->orWhere('name', $targetUnit)
                ->first();
        }
        if (! $unit && $targetName !== '' && ! in_array(Str::lower($targetName), $globalTokens, true)) {
            $unit = EducationUnit::query()
                ->where('name', $targetName)
                ->orWhere('code', $targetName)
                ->first();
        }

        if (! $unit) {
            return [
                'scope' => null,
                'education_unit_id' => null,
                'error' => "Unit pendidikan '{$targetUnit} / {$targetName}' tidak ditemukan.",
            ];
        }

        return ['scope' => 'unit', 'education_unit_id' => $unit->id, 'error' => null];
    }

    protected function mapEventKind(string $rawCat): string
    {
        if (str_contains($rawCat, 'libur_nasional') || str_contains($rawCat, 'nasional')) {
            return 'national_holiday';
        }
        if (str_contains($rawCat, 'libur_semester')) {
            return 'semester_holiday';
        }
        if (str_contains($rawCat, 'ramadan')) {
            return 'ramadan_agenda';
        }
        if (str_contains($rawCat, 'ujian') || str_contains($rawCat, 'mulai_kbm') || str_contains($rawCat, 'rapor')) {
            return 'academic_agenda';
        }

        return 'school_agenda';
    }

    protected function mapCategoryCode(string $rawCat): string
    {
        $allowed = ['ppdb_buka', 'ppdb_ulang', 'mulai_kbm', 'ujian', 'terima_rapor', 'libur_sekolah', 'libur_semester', 'kegiatan'];

        return in_array($rawCat, $allowed, true) ? $rawCat : 'kegiatan';
    }

    protected function resolveAudience($targetPeran, array $meta): string
    {
        if (! empty($meta['audience'])) {
            return Str::limit((string) $meta['audience'], 60, '');
        }
        if (is_array($targetPeran) && in_array('orang_tua', $targetPeran, true) && ! in_array('all', $targetPeran, true)) {
            return 'Siswa & Orang Tua';
        }

        return 'Semua Civitas';
    }

    protected function normalizeTime(?string $time): ?string
    {
        if (! $time) {
            return null;
        }
        if (preg_match('/^\d{2}:\d{2}/', trim($time), $m)) {
            return $m[0];
        }

        return null;
    }

    protected function needsReview(PengumumanSekolah $row, string $reason): array
    {
        Log::warning('Legacy calendar migration record needs review', [
            'legacy_id' => (string) $row->id,
            'title' => $row->judul_pengumuman,
            'reason' => $reason,
        ]);

        return [
            'legacy_id' => (string) $row->id,
            'title' => $row->judul_pengumuman,
            'status' => 'needs_review',
            'reason' => $reason,
        ];
    }
}

