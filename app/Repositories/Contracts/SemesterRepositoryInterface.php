<?php

namespace App\Repositories\Contracts;

use App\Models\Semester;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface SemesterRepositoryInterface
{
    public function getFiltered(array $filters = [], int $perPage = 15, string $orderBy = 'start_date', string $orderDir = 'desc'): LengthAwarePaginator;

    public function findById(string|int $id): ?Semester;

    public function create(array $data): Semester;

    public function update(string|int $id, array $data): ?Semester;

    public function delete(string|int $id): bool;

    public function restore(string|int $id): bool;

    public function getStats(?string $academicYearId = null): array;

    public function getDropdownOptions(?string $academicYearId = null): Collection;
}

