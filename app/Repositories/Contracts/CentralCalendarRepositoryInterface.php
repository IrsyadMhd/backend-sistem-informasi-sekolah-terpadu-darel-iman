<?php

namespace App\Repositories\Contracts;

use App\Models\AcademicCalendarAuditLog;
use App\Models\AcademicCalendarEvent;
use App\Models\AcademicCalendarPeriod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface CentralCalendarRepositoryInterface
{
    public function getFilteredPeriods(array $filters, ?array $accessibleUnitIds, bool $hasGlobalScope, int $perPage = 15): LengthAwarePaginator;

    public function findPeriodById(string $id): ?AcademicCalendarPeriod;

    public function createPeriod(array $data): AcademicCalendarPeriod;

    public function updatePeriod(AcademicCalendarPeriod $period, array $data): AcademicCalendarPeriod;

    public function deletePeriod(AcademicCalendarPeriod $period): bool;

    public function getFilteredEvents(array $filters, ?array $accessibleUnitIds, bool $hasGlobalScope, int $perPage = 25, bool $restrictToPublicApproved = false): LengthAwarePaginator;

    public function findEventById(string $id): ?AcademicCalendarEvent;

    public function createEvent(array $data): AcademicCalendarEvent;

    public function updateEvent(AcademicCalendarEvent $event, array $data): AcademicCalendarEvent;

    public function deleteEvent(AcademicCalendarEvent $event): bool;

    public function getAuditLogs(array $filters, ?array $accessibleUnitIds, bool $hasGlobalScope, int $perPage = 25): LengthAwarePaginator;

    public function createAuditLog(array $data): AcademicCalendarAuditLog;
}

