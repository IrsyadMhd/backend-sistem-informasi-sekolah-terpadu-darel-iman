<?php

namespace App\Repositories\Eloquent;

use App\Models\Semester;
use App\Repositories\Contracts\SemesterRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class SemesterRepository implements SemesterRepositoryInterface
{
    public function getFiltered(array $filters = [], int $perPage = 15, string $orderBy = 'start_date', string $orderDir = 'desc'): LengthAwarePaginator
    {
        $query = Semester::query()->with(['academicYear:id,name,start_date,end_date,is_active']);

        if (! empty($filters['dengan_sampah']) && filter_var($filters['dengan_sampah'], FILTER_VALIDATE_BOOLEAN)) {
            $query->withTrashed();
        }

        if (! empty($filters['academic_year_id'])) {
            $query->where('academic_year_id', $filters['academic_year_id']);
        }

        if (isset($filters['sequence']) && $filters['sequence'] !== '' && $filters['sequence'] !== null) {
            $query->where('sequence', (int) $filters['sequence']);
        }

        if (! empty($filters['search'])) {
            $search = '%' . $filters['search'] . '%';
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ILIKE', $search)
                    ->orWhereHas('academicYear', fn ($ay) => $ay->where('name', 'ILIKE', $search))
                    ->orWhereRaw("metadata->>'keterangan' ILIKE ?", [$search]);
            });
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $status = filter_var($filters['status'], FILTER_VALIDATE_BOOLEAN);
            $query->where('is_active', $status);
        }

        $allowedColumns = ['name', 'sequence', 'start_date', 'end_date', 'is_active', 'created_at'];
        if (! in_array($orderBy, $allowedColumns, true)) {
            $orderBy = 'start_date';
        }
        $orderDir = strtolower($orderDir) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($orderBy, $orderDir)->orderBy('sequence', 'asc')->paginate($perPage);
    }

    public function findById(string|int $id): ?Semester
    {
        return Semester::withTrashed()
            ->with(['academicYear:id,name,start_date,end_date,is_active'])
            ->find($id);
    }

    public function create(array $data): Semester
    {
        $trashed = Semester::onlyTrashed()
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('sequence', $data['sequence'])
            ->first();

        if ($trashed) {
            $trashed->restore();
            $trashed->update($data);

            return $trashed->fresh(['academicYear:id,name,start_date,end_date,is_active']);
        }

        $created = Semester::create($data);

        return $created->fresh(['academicYear:id,name,start_date,end_date,is_active']);
    }

    public function update(string|int $id, array $data): ?Semester
    {
        $item = $this->findById($id);
        if (! $item) {
            return null;
        }

        $item->update($data);

        return $item->fresh(['academicYear:id,name,start_date,end_date,is_active']);
    }

    public function delete(string|int $id): bool
    {
        $item = $this->findById($id);
        if (! $item) {
            return false;
        }

        return (bool) $item->delete();
    }

    public function restore(string|int $id): bool
    {
        $item = Semester::onlyTrashed()->find($id);
        if (! $item) {
            return false;
        }

        return (bool) $item->restore();
    }

    public function getStats(?string $academicYearId = null): array
    {
        $base = Semester::query()
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId));

        return [
            'total' => (clone $base)->count(),
            'aktif' => (clone $base)->where('is_active', true)->count(),
            'tidak_aktif' => (clone $base)->where('is_active', false)->count(),
            'terhapus' => Semester::onlyTrashed()
                ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
                ->count(),
        ];
    }

    public function getDropdownOptions(?string $academicYearId = null): Collection
    {
        return Semester::query()
            ->with(['academicYear:id,name,is_active'])
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->orderByDesc('is_active')
            ->orderBy('start_date', 'desc')
            ->orderBy('sequence', 'asc')
            ->get(['id', 'academic_year_id', 'name', 'sequence', 'start_date', 'end_date', 'is_active']);
    }
}

