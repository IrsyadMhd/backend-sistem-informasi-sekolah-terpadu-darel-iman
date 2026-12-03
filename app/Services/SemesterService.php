<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Semester;
use App\Repositories\Contracts\SemesterRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class SemesterService
{
    public function __construct(
        protected SemesterRepositoryInterface $repository
    ) {}

    public function dapatkanDaftar(array $filters = [], int $perPage = 15, string $orderBy = 'start_date', string $orderDir = 'desc'): LengthAwarePaginator
    {
        return $this->repository->getFiltered($filters, $perPage, $orderBy, $orderDir);
    }

    public function dapatkanBerdasarkanId(string|int $id): ?Semester
    {
        return $this->repository->findById($id);
    }

    public function simpan(array $payload): Semester
    {
        $academicYear = AcademicYear::query()->findOrFail($payload['academic_year_id']);
        $sequence = (int) $payload['sequence'];
        $startDate = Carbon::parse($payload['start_date'])->toDateString();
        $endDate = Carbon::parse($payload['end_date'])->toDateString();
        $isActive = filter_var($payload['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $this->validateSemesterConstraints($academicYear, $sequence, $startDate, $endDate, $isActive);

        $created = $this->repository->create([
            'academic_year_id' => $academicYear->id,
            'name' => trim($payload['name']),
            'sequence' => $sequence,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'is_active' => false,
            'metadata' => [
                'keterangan' => $payload['keterangan'] ?? null,
            ],
        ]);

        if ($isActive) {
            return AcademicPeriodService::activateSemester($created);
        }

        return $created;
    }

    public function ubah(string|int $id, array $payload): ?Semester
    {
        $existing = $this->repository->findById($id);
        if (! $existing) {
            return null;
        }

        $academicYearId = $payload['academic_year_id'] ?? $existing->academic_year_id;
        $academicYear = AcademicYear::query()->findOrFail($academicYearId);
        $sequence = (int) ($payload['sequence'] ?? $existing->sequence);
        $startDate = Carbon::parse($payload['start_date'])->toDateString();
        $endDate = Carbon::parse($payload['end_date'])->toDateString();
        $wantsActive = array_key_exists('is_active', $payload)
            ? filter_var($payload['is_active'], FILTER_VALIDATE_BOOLEAN)
            : (bool) $existing->is_active;

        $this->validateSemesterConstraints($academicYear, $sequence, $startDate, $endDate, $wantsActive, $existing->id);

        $existingMeta = is_array($existing->metadata) ? $existing->metadata : [];
        if (array_key_exists('keterangan', $payload)) {
            $existingMeta['keterangan'] = $payload['keterangan'];
        }

        $updated = $this->repository->update($existing->id, [
            'academic_year_id' => $academicYear->id,
            'name' => trim($payload['name']),
            'sequence' => $sequence,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'is_active' => $wantsActive ? $existing->is_active : false,
            'metadata' => $existingMeta,
        ]);

        if ($updated && $wantsActive) {
            return AcademicPeriodService::activateSemester($updated);
        }

        AcademicPeriodService::clearCache();

        return $updated;
    }

    public function hapus(string|int $id): bool
    {
        $item = $this->repository->findById($id);
        if (! $item) {
            return false;
        }

        if ($item->is_active) {
            throw ValidationException::withMessages([
                'semester' => ['Semester yang sedang aktif tidak dapat diarsipkan/dihapus. Aktifkan semester lain terlebih dahulu.'],
            ]);
        }

        $deleted = $this->repository->delete($id);
        AcademicPeriodService::clearCache();

        return $deleted;
    }

    public function pulihkan(string|int $id): bool
    {
        $item = Semester::onlyTrashed()->find($id);
        if (! $item) {
            return false;
        }

        $duplicateExists = Semester::query()
            ->where('academic_year_id', $item->academic_year_id)
            ->where('sequence', $item->sequence)
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'sequence' => ['Sudah ada semester aktif dengan tipe yang sama pada tahun ajaran ini.'],
            ]);
        }

        return $this->repository->restore($id);
    }

    public function setAktif(string|int $id): ?Semester
    {
        $item = Semester::query()->with('academicYear')->find($id);
        if (! $item) {
            return null;
        }

        return AcademicPeriodService::activateSemester($item);
    }

    public function dapatkanStatistik(?string $academicYearId = null): array
    {
        return $this->repository->getStats($academicYearId);
    }

    public function dapatkanDropdown(?string $academicYearId = null): Collection
    {
        return $this->repository->getDropdownOptions($academicYearId);
    }

    /**
     * Validasi aturan bisnis semester:
     * - Harus di dalam rentang tanggal Tahun Ajaran induk
     * - Tidak duplikat (academic_year_id, sequence)
     * - Tidak bertabrakan tanggal dengan semester lain di Tahun Ajaran yang sama
     * - Tidak boleh diaktifkan jika Tahun Ajaran induk tidak aktif
     */
    protected function validateSemesterConstraints(
        AcademicYear $academicYear,
        int $sequence,
        string $startDate,
        string $endDate,
        bool $isActive,
        ?string $ignoreId = null
    ): void {
        $ayStart = $academicYear->start_date?->toDateString();
        $ayEnd = $academicYear->end_date?->toDateString();

        if ($ayStart && $startDate < $ayStart) {
            throw ValidationException::withMessages([
                'start_date' => ["Tanggal mulai semester tidak boleh lebih awal dari tanggal mulai Tahun Ajaran ({$ayStart})."],
            ]);
        }

        if ($ayEnd && $endDate > $ayEnd) {
            throw ValidationException::withMessages([
                'end_date' => ["Tanggal selesai semester tidak boleh melewati tanggal selesai Tahun Ajaran ({$ayEnd})."],
            ]);
        }

        $duplicateSequence = Semester::query()
            ->where('academic_year_id', $academicYear->id)
            ->where('sequence', $sequence)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($duplicateSequence) {
            $label = $sequence === 2 ? 'Genap' : 'Ganjil';
            throw ValidationException::withMessages([
                'sequence' => ["Semester {$label} sudah terdaftar pada Tahun Ajaran {$academicYear->name}."],
            ]);
        }

        $overlapping = Semester::query()
            ->where('academic_year_id', $academicYear->id)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->first();

        if ($overlapping) {
            throw ValidationException::withMessages([
                'start_date' => ["Rentang tanggal bertabrakan dengan {$overlapping->name} ({$overlapping->start_date?->format('Y-m-d')} s/d {$overlapping->end_date?->format('Y-m-d')})."],
            ]);
        }

        if ($isActive && ! $academicYear->is_active) {
            throw ValidationException::withMessages([
                'is_active' => ['Tidak dapat mengaktifkan semester pada Tahun Ajaran yang tidak aktif.'],
            ]);
        }
    }
}

