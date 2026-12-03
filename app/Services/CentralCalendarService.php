<?php

namespace App\Services;

use App\Models\AcademicCalendarEvent;
use App\Models\AcademicCalendarPeriod;
use App\Models\AcademicYear;
use App\Models\Semester;
use App\Models\User;
use App\Policies\CentralCalendarPolicy;
use App\Repositories\Contracts\CentralCalendarRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CentralCalendarService
{
    public function __construct(
        protected CentralCalendarRepositoryInterface $repository,
        protected AccessScopeService $scope,
        protected CentralCalendarPolicy $policy
    ) {}

    public function listPeriods(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        if (! $this->policy->viewAny($user)) {
            throw new AuthorizationException('Anda tidak memiliki akses untuk melihat periode kalender.');
        }

        $hasGlobal = $this->scope->hasGlobalScope($user);
        $unitIds = $hasGlobal ? null : $this->scope->getAccessibleUnitIds($user);

        if (! $hasGlobal && ! empty($filters['education_unit_id'])) {
            $this->scope->assertEducationUnitAccess($user, (string) $filters['education_unit_id']);
        }

        return $this->repository->getFilteredPeriods($filters, $unitIds, $hasGlobal, $perPage);
    }

    public function getPeriod(User $user, string $id): ?AcademicCalendarPeriod
    {
        $period = $this->repository->findPeriodById($id);
        if (! $period) {
            return null;
        }

        if (! $this->policy->view($user, $period)) {
            throw new AuthorizationException('Anda tidak memiliki akses ke periode kalender ini.');
        }

        return $period;
    }

    public function createPeriod(User $user, array $payload): AcademicCalendarPeriod
    {
        $scope = $payload['scope'] ?? 'foundation';
        $unitId = $scope === 'unit' ? ($payload['education_unit_id'] ?? null) : null;

        if (! $this->policy->createPeriod($user, $scope, $unitId)) {
            throw new AuthorizationException('Anda tidak berwenang membuat periode kalender pada cakupan ini.');
        }

        $this->validateDateBounds($payload['academic_year_id'], $payload['semester_id'] ?? null, $payload['start_date'], $payload['end_date']);

        if (! empty($payload['parent_period_id'])) {
            $parent = $this->repository->findPeriodById($payload['parent_period_id']);
            if (! $parent || $parent->scope !== 'foundation') {
                throw ValidationException::withMessages(['parent_period_id' => ['Periode induk harus berupa periode pusat Yayasan.']]);
            }
        }

        $status = $scope === 'foundation'
            ? ($payload['approval_status'] ?? 'approved')
            : (filter_var($payload['submit_for_approval'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'pending_approval' : 'draft');

        if ($scope === 'unit' && ! in_array($status, ['draft', 'pending_approval'], true)) {
            $status = 'pending_approval';
        }

        return DB::transaction(function () use ($user, $payload, $scope, $unitId, $status) {
            $meta = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
            if ($status === 'pending_approval') {
                $meta['submitted_by'] = $user->id;
            }

            $period = $this->repository->createPeriod([
                'academic_year_id' => $payload['academic_year_id'],
                'semester_id' => $payload['semester_id'] ?? null,
                'education_unit_id' => $unitId,
                'parent_period_id' => $payload['parent_period_id'] ?? null,
                'scope' => $scope,
                'program_type' => $payload['program_type'] ?? 'all',
                'period_type' => $payload['period_type'],
                'name' => trim($payload['name']),
                'start_date' => $payload['start_date'],
                'end_date' => $payload['end_date'],
                'priority' => (int) ($payload['priority'] ?? 0),
                'is_instructional_day' => $payload['is_instructional_day'] ?? null,
                'is_school_operational_day' => $payload['is_school_operational_day'] ?? null,
                'is_boarding_operational_day' => $payload['is_boarding_operational_day'] ?? null,
                'is_effective_day' => $payload['is_effective_day'] ?? null,
                'approval_status' => $status,
                'submitted_at' => $status === 'pending_approval' ? now() : null,
                'approved_by' => $status === 'approved' ? $user->id : null,
                'approved_at' => $status === 'approved' ? now() : null,
                'metadata' => $meta ?: null,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            $this->recordAudit('period', $period->id, $period->academic_year_id, $period->education_unit_id, 'created', $user->id, null, $period->toArray(), $payload['reason'] ?? null);

            return $period;
        });
    }

    public function updatePeriod(User $user, string $id, array $payload): ?AcademicCalendarPeriod
    {
        $period = $this->repository->findPeriodById($id);
        if (! $period) {
            return null;
        }

        if (! $this->policy->update($user, $period)) {
            throw new AuthorizationException('Anda tidak berwenang mengubah periode kalender ini.');
        }

        if ($period->approval_status === 'archived') {
            throw ValidationException::withMessages(['approval_status' => ['Periode yang sudah diarsipkan tidak dapat diubah.']]);
        }

        $ayId = $payload['academic_year_id'] ?? $period->academic_year_id;
        $semId = array_key_exists('semester_id', $payload) ? $payload['semester_id'] : $period->semester_id;
        $start = $payload['start_date'] ?? $period->start_date->toDateString();
        $end = $payload['end_date'] ?? $period->end_date->toDateString();
        $this->validateDateBounds($ayId, $semId, $start, $end);

        return DB::transaction(function () use ($user, $period, $payload, $ayId, $semId, $start, $end) {
            $before = $period->toArray();

            $nextStatus = $period->approval_status;
            if ($period->scope === 'unit' && in_array($period->approval_status, ['approved', 'rejected'], true)) {
                $nextStatus = 'pending_approval';
            }

            $updated = $this->repository->updatePeriod($period, [
                'academic_year_id' => $ayId,
                'semester_id' => $semId,
                'program_type' => $payload['program_type'] ?? $period->program_type,
                'period_type' => $payload['period_type'] ?? $period->period_type,
                'name' => isset($payload['name']) ? trim($payload['name']) : $period->name,
                'start_date' => $start,
                'end_date' => $end,
                'priority' => array_key_exists('priority', $payload) ? (int) $payload['priority'] : $period->priority,
                'is_instructional_day' => array_key_exists('is_instructional_day', $payload) ? $payload['is_instructional_day'] : $period->is_instructional_day,
                'is_school_operational_day' => array_key_exists('is_school_operational_day', $payload) ? $payload['is_school_operational_day'] : $period->is_school_operational_day,
                'is_boarding_operational_day' => array_key_exists('is_boarding_operational_day', $payload) ? $payload['is_boarding_operational_day'] : $period->is_boarding_operational_day,
                'is_effective_day' => array_key_exists('is_effective_day', $payload) ? $payload['is_effective_day'] : $period->is_effective_day,
                'approval_status' => $nextStatus,
                'submitted_at' => $nextStatus === 'pending_approval' ? now() : $period->submitted_at,
                'updated_by' => $user->id,
            ]);

            $this->recordAudit('period', $updated->id, $updated->academic_year_id, $updated->education_unit_id, 'updated', $user->id, $before, $updated->toArray(), $payload['reason'] ?? null);

            return $updated;
        });
    }

    public function submitPeriod(User $user, string $id, ?string $reason = null): ?AcademicCalendarPeriod
    {
        $period = $this->repository->findPeriodById($id);
        if (! $period) {
            return null;
        }
        if (! $this->policy->submit($user, $period)) {
            throw new AuthorizationException('Anda tidak berwenang mengajukan periode kalender ini.');
        }
        if (! in_array($period->approval_status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['approval_status' => ['Hanya periode berstatus draft atau rejected yang dapat diajukan.']]);
        }

        return DB::transaction(function () use ($user, $period, $reason) {
            $before = $period->toArray();
            $meta = is_array($period->metadata) ? $period->metadata : [];
            $meta['submitted_by'] = $user->id;

            $updated = $this->repository->updatePeriod($period, [
                'approval_status' => 'pending_approval',
                'submitted_at' => now(),
                'rejection_reason' => null,
                'metadata' => $meta,
                'updated_by' => $user->id,
            ]);

            $this->recordAudit('period', $updated->id, $updated->academic_year_id, $updated->education_unit_id, 'submitted', $user->id, $before, $updated->toArray(), $reason);

            return $updated;
        });
    }

    public function approvePeriod(User $user, string $id, ?string $reason = null): ?AcademicCalendarPeriod
    {
        $period = $this->repository->findPeriodById($id);
        if (! $period) {
            return null;
        }
        if (! $this->policy->approve($user, $period)) {
            throw new AuthorizationException('Anda tidak berwenang menyetujui periode ini (memerlukan permission academic.calendar.approve, scope Yayasan, dan bukan pengaju).');
        }
        if ($period->approval_status !== 'pending_approval') {
            throw ValidationException::withMessages(['approval_status' => ['Hanya periode berstatus pending_approval yang dapat disetujui.']]);
        }

        return DB::transaction(function () use ($user, $period, $reason) {
            $before = $period->toArray();
            $updated = $this->repository->updatePeriod($period, [
                'approval_status' => 'approved',
                'approved_by' => $user->id,
                'approved_at' => now(),
                'rejection_reason' => null,
                'updated_by' => $user->id,
            ]);

            $this->recordAudit('period', $updated->id, $updated->academic_year_id, $updated->education_unit_id, 'approved', $user->id, $before, $updated->toArray(), $reason);

            return $updated;
        });
    }

    public function rejectPeriod(User $user, string $id, string $reason): ?AcademicCalendarPeriod
    {
        $period = $this->repository->findPeriodById($id);
        if (! $period) {
            return null;
        }
        if (! $this->policy->approve($user, $period)) {
            throw new AuthorizationException('Anda tidak berwenang menolak periode ini.');
        }
        if ($period->approval_status !== 'pending_approval') {
            throw ValidationException::withMessages(['approval_status' => ['Hanya periode berstatus pending_approval yang dapat ditolak.']]);
        }

        return DB::transaction(function () use ($user, $period, $reason) {
            $before = $period->toArray();
            $updated = $this->repository->updatePeriod($period, [
                'approval_status' => 'rejected',
                'rejection_reason' => $reason,
                'updated_by' => $user->id,
            ]);

            $this->recordAudit('period', $updated->id, $updated->academic_year_id, $updated->education_unit_id, 'rejected', $user->id, $before, $updated->toArray(), $reason);

            return $updated;
        });
    }

    public function archivePeriod(User $user, string $id, ?string $reason = null): ?AcademicCalendarPeriod
    {
        $period = $this->repository->findPeriodById($id);
        if (! $period) {
            return null;
        }
        if (! $this->policy->archive($user, $period)) {
            throw new AuthorizationException('Anda tidak berwenang mengarsipkan periode kalender ini.');
        }

        return DB::transaction(function () use ($user, $period, $reason) {
            $before = $period->toArray();
            $updated = $this->repository->updatePeriod($period, [
                'approval_status' => 'archived',
                'updated_by' => $user->id,
            ]);
            $this->repository->deletePeriod($updated);

            $this->recordAudit('period', $updated->id, $updated->academic_year_id, $updated->education_unit_id, 'archived', $user->id, $before, $updated->fresh()->toArray(), $reason);

            return $updated;
        });
    }

    // =========================================================================
    // EVENTS
    // =========================================================================

    public function listEvents(User $user, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        if (! $this->policy->viewAny($user)) {
            throw new AuthorizationException('Anda tidak memiliki akses untuk melihat agenda kalender.');
        }

        $hasGlobal = $this->scope->hasGlobalScope($user);
        $unitIds = $hasGlobal ? null : $this->scope->getAccessibleUnitIds($user);
        $restrictToPublic = $this->policy->isParentOrStudent($user);

        if (! $hasGlobal && ! empty($filters['education_unit_id'])) {
            $this->scope->assertEducationUnitAccess($user, (string) $filters['education_unit_id']);
        }

        return $this->repository->getFilteredEvents($filters, $unitIds, $hasGlobal, $perPage, $restrictToPublic);
    }

    public function getEvent(User $user, string $id): ?AcademicCalendarEvent
    {
        $event = $this->repository->findEventById($id);
        if (! $event) {
            return null;
        }
        if (! $this->policy->view($user, $event)) {
            throw new AuthorizationException('Anda tidak memiliki akses ke agenda kalender ini.');
        }

        return $event;
    }

    public function createEvent(User $user, array $payload): AcademicCalendarEvent
    {
        $scope = $payload['scope'] ?? 'foundation';
        $unitId = $scope === 'unit' ? ($payload['education_unit_id'] ?? null) : null;
        $isRuleChange = $this->payloadModifiesOperationalRules($payload);

        if (! $this->policy->createEvent($user, $scope, $unitId, $isRuleChange)) {
            throw new AuthorizationException('Anda tidak berwenang membuat agenda kalender pada cakupan ini.');
        }

        $this->validateDateBounds($payload['academic_year_id'], $payload['semester_id'] ?? null, $payload['start_date'], $payload['end_date']);

        if (! empty($payload['period_id'])) {
            $period = $this->repository->findPeriodById($payload['period_id']);
            if (! $period || $period->academic_year_id !== $payload['academic_year_id']) {
                throw ValidationException::withMessages(['period_id' => ['Periode kalender tidak cocok dengan Tahun Ajaran yang dipilih.']]);
            }
        }

        // Agenda biasa langsung approved; perubahan aturan operasional unit wajib pending_approval
        if ($scope === 'foundation') {
            $status = $payload['approval_status'] ?? 'approved';
        } elseif ($isRuleChange) {
            $status = 'pending_approval';
        } else {
            $status = 'approved';
        }

        return DB::transaction(function () use ($user, $payload, $scope, $unitId, $status) {
            $meta = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
            if ($status === 'pending_approval') {
                $meta['submitted_by'] = $user->id;
            }

            $event = $this->repository->createEvent([
                'academic_year_id' => $payload['academic_year_id'],
                'semester_id' => $payload['semester_id'] ?? null,
                'period_id' => $payload['period_id'] ?? null,
                'education_unit_id' => $unitId,
                'parent_event_id' => $payload['parent_event_id'] ?? null,
                'scope' => $scope,
                'program_type' => $payload['program_type'] ?? 'all',
                'event_kind' => $payload['event_kind'],
                'category_code' => $payload['category_code'] ?? 'kegiatan',
                'title' => trim($payload['title']),
                'description' => $payload['description'] ?? null,
                'start_date' => $payload['start_date'],
                'end_date' => $payload['end_date'],
                'time_start' => $payload['time_start'] ?? null,
                'time_end' => $payload['time_end'] ?? null,
                'is_instructional_day' => $payload['is_instructional_day'] ?? null,
                'is_school_operational_day' => $payload['is_school_operational_day'] ?? null,
                'is_boarding_operational_day' => $payload['is_boarding_operational_day'] ?? null,
                'is_effective_day' => $payload['is_effective_day'] ?? null,
                'color' => $payload['color'] ?? 'emerald',
                'audience' => $payload['audience'] ?? 'Semua Civitas',
                'target_module' => $payload['target_module'] ?? null,
                'location' => $payload['location'] ?? null,
                'approval_status' => $status,
                'approved_by' => $status === 'approved' ? $user->id : null,
                'approved_at' => $status === 'approved' ? now() : null,
                'metadata' => $meta ?: null,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            $this->recordAudit('event', $event->id, $event->academic_year_id, $event->education_unit_id, 'created', $user->id, null, $event->toArray(), $payload['reason'] ?? null);

            return $event;
        });
    }

    public function updateEvent(User $user, string $id, array $payload): ?AcademicCalendarEvent
    {
        $event = $this->repository->findEventById($id);
        if (! $event) {
            return null;
        }
        if (! $this->policy->update($user, $event)) {
            throw new AuthorizationException('Anda tidak berwenang mengubah agenda kalender ini.');
        }
        if ($event->approval_status === 'archived') {
            throw ValidationException::withMessages(['approval_status' => ['Agenda yang sudah diarsipkan tidak dapat diubah.']]);
        }

        $ayId = $payload['academic_year_id'] ?? $event->academic_year_id;
        $semId = array_key_exists('semester_id', $payload) ? $payload['semester_id'] : $event->semester_id;
        $start = $payload['start_date'] ?? $event->start_date->toDateString();
        $end = $payload['end_date'] ?? $event->end_date->toDateString();
        $this->validateDateBounds($ayId, $semId, $start, $end);

        $mergedForRuleCheck = array_merge($event->toArray(), $payload);
        $isRuleChange = $this->payloadModifiesOperationalRules($mergedForRuleCheck);

        if ($isRuleChange && ! $this->policy->createEvent(
            $user,
            (string) $event->scope,
            $event->education_unit_id ? (string) $event->education_unit_id : null,
            true
        )) {
            throw new AuthorizationException('Anda tidak berwenang mengubah agenda biasa menjadi perubahan aturan operasional kalender.');
        }

        if ($event->scope === 'unit' && $isRuleChange) {
            $nextStatus = 'pending_approval';
        } else {
            $nextStatus = $event->approval_status;
        }

        return DB::transaction(function () use ($user, $event, $payload, $ayId, $semId, $start, $end, $nextStatus) {
            $before = $event->toArray();
            $meta = is_array($event->metadata) ? $event->metadata : [];
            if ($nextStatus === 'pending_approval') {
                $meta['submitted_by'] = $user->id;
            }

            $updated = $this->repository->updateEvent($event, [
                'academic_year_id' => $ayId,
                'semester_id' => $semId,
                'period_id' => array_key_exists('period_id', $payload) ? $payload['period_id'] : $event->period_id,
                'program_type' => $payload['program_type'] ?? $event->program_type,
                'event_kind' => $payload['event_kind'] ?? $event->event_kind,
                'category_code' => $payload['category_code'] ?? $event->category_code,
                'title' => isset($payload['title']) ? trim($payload['title']) : $event->title,
                'description' => array_key_exists('description', $payload) ? $payload['description'] : $event->description,
                'start_date' => $start,
                'end_date' => $end,
                'time_start' => array_key_exists('time_start', $payload) ? $payload['time_start'] : $event->time_start,
                'time_end' => array_key_exists('time_end', $payload) ? $payload['time_end'] : $event->time_end,
                'is_instructional_day' => array_key_exists('is_instructional_day', $payload) ? $payload['is_instructional_day'] : $event->is_instructional_day,
                'is_school_operational_day' => array_key_exists('is_school_operational_day', $payload) ? $payload['is_school_operational_day'] : $event->is_school_operational_day,
                'is_boarding_operational_day' => array_key_exists('is_boarding_operational_day', $payload) ? $payload['is_boarding_operational_day'] : $event->is_boarding_operational_day,
                'is_effective_day' => array_key_exists('is_effective_day', $payload) ? $payload['is_effective_day'] : $event->is_effective_day,
                'color' => $payload['color'] ?? $event->color,
                'audience' => $payload['audience'] ?? $event->audience,
                'target_module' => array_key_exists('target_module', $payload) ? $payload['target_module'] : $event->target_module,
                'location' => array_key_exists('location', $payload) ? $payload['location'] : $event->location,
                'approval_status' => $nextStatus,
                'metadata' => $meta ?: null,
                'updated_by' => $user->id,
            ]);

            $this->recordAudit('event', $updated->id, $updated->academic_year_id, $updated->education_unit_id, 'updated', $user->id, $before, $updated->toArray(), $payload['reason'] ?? null);

            return $updated;
        });
    }

    public function submitEvent(User $user, string $id, ?string $reason = null): ?AcademicCalendarEvent
    {
        $event = $this->repository->findEventById($id);
        if (! $event) {
            return null;
        }
        if (! $this->policy->submit($user, $event)) {
            throw new AuthorizationException('Anda tidak berwenang mengajukan agenda ini.');
        }
        if (! in_array($event->approval_status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['approval_status' => ['Hanya agenda berstatus draft atau rejected yang dapat diajukan.']]);
        }

        return DB::transaction(function () use ($user, $event, $reason) {
            $before = $event->toArray();
            $meta = is_array($event->metadata) ? $event->metadata : [];
            $meta['submitted_by'] = $user->id;

            $updated = $this->repository->updateEvent($event, [
                'approval_status' => 'pending_approval',
                'rejection_reason' => null,
                'metadata' => $meta,
                'updated_by' => $user->id,
            ]);

            $this->recordAudit('event', $updated->id, $updated->academic_year_id, $updated->education_unit_id, 'submitted', $user->id, $before, $updated->toArray(), $reason);

            return $updated;
        });
    }

    public function approveEvent(User $user, string $id, ?string $reason = null): ?AcademicCalendarEvent
    {
        $event = $this->repository->findEventById($id);
        if (! $event) {
            return null;
        }
        if (! $this->policy->approve($user, $event)) {
            throw new AuthorizationException('Anda tidak berwenang menyetujui agenda ini (memerlukan permission academic.calendar.approve, scope Yayasan, dan bukan pengaju).');
        }
        if ($event->approval_status !== 'pending_approval') {
            throw ValidationException::withMessages(['approval_status' => ['Hanya agenda berstatus pending_approval yang dapat disetujui.']]);
        }

        return DB::transaction(function () use ($user, $event, $reason) {
            $before = $event->toArray();
            $updated = $this->repository->updateEvent($event, [
                'approval_status' => 'approved',
                'approved_by' => $user->id,
                'approved_at' => now(),
                'rejection_reason' => null,
                'updated_by' => $user->id,
            ]);

            $this->recordAudit('event', $updated->id, $updated->academic_year_id, $updated->education_unit_id, 'approved', $user->id, $before, $updated->toArray(), $reason);

            return $updated;
        });
    }

    public function rejectEvent(User $user, string $id, string $reason): ?AcademicCalendarEvent
    {
        $event = $this->repository->findEventById($id);
        if (! $event) {
            return null;
        }
        if (! $this->policy->approve($user, $event)) {
            throw new AuthorizationException('Anda tidak berwenang menolak agenda ini.');
        }
        if ($event->approval_status !== 'pending_approval') {
            throw ValidationException::withMessages(['approval_status' => ['Hanya agenda berstatus pending_approval yang dapat ditolak.']]);
        }

        return DB::transaction(function () use ($user, $event, $reason) {
            $before = $event->toArray();
            $updated = $this->repository->updateEvent($event, [
                'approval_status' => 'rejected',
                'rejection_reason' => $reason,
                'updated_by' => $user->id,
            ]);

            $this->recordAudit('event', $updated->id, $updated->academic_year_id, $updated->education_unit_id, 'rejected', $user->id, $before, $updated->toArray(), $reason);

            return $updated;
        });
    }

    public function archiveEvent(User $user, string $id, ?string $reason = null): ?AcademicCalendarEvent
    {
        $event = $this->repository->findEventById($id);
        if (! $event) {
            return null;
        }
        if (! $this->policy->archive($user, $event)) {
            throw new AuthorizationException('Anda tidak berwenang mengarsipkan agenda kalender ini.');
        }

        return DB::transaction(function () use ($user, $event, $reason) {
            $before = $event->toArray();
            $updated = $this->repository->updateEvent($event, [
                'approval_status' => 'archived',
                'updated_by' => $user->id,
            ]);
            $this->repository->deleteEvent($updated);

            $this->recordAudit('event', $updated->id, $updated->academic_year_id, $updated->education_unit_id, 'archived', $user->id, $before, $updated->fresh()->toArray(), $reason);

            return $updated;
        });
    }

    public function listAuditLogs(User $user, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        if (! $this->policy->viewAuditLogs($user)) {
            throw new AuthorizationException('Anda tidak memiliki akses untuk melihat audit log kalender.');
        }

        $hasGlobal = $this->scope->hasGlobalScope($user);
        $unitIds = $hasGlobal ? null : $this->scope->getAccessibleUnitIds($user);

        if (! $hasGlobal && ! empty($filters['education_unit_id'])) {
            $this->scope->assertEducationUnitAccess($user, (string) $filters['education_unit_id']);
        }

        return $this->repository->getAuditLogs($filters, $unitIds, $hasGlobal, $perPage);
    }

    protected function payloadModifiesOperationalRules(array $payload): bool
    {
        return ! empty($payload['parent_event_id'])
            || in_array($payload['event_kind'] ?? '', ['national_holiday', 'semester_holiday'], true)
            || array_key_exists('is_instructional_day', $payload) && $payload['is_instructional_day'] !== null
            || array_key_exists('is_school_operational_day', $payload) && $payload['is_school_operational_day'] !== null
            || array_key_exists('is_boarding_operational_day', $payload) && $payload['is_boarding_operational_day'] !== null
            || array_key_exists('is_effective_day', $payload) && $payload['is_effective_day'] !== null;
    }

    protected function validateDateBounds(string $academicYearId, ?string $semesterId, string $startDate, string $endDate): void
    {
        $ay = AcademicYear::query()->findOrFail($academicYearId);
        $start = Carbon::parse($startDate)->toDateString();
        $end = Carbon::parse($endDate)->toDateString();

        if ($end < $start) {
            throw ValidationException::withMessages(['end_date' => ['Tanggal selesai tidak boleh lebih awal dari tanggal mulai.']]);
        }

        if ($ay->start_date && $start < $ay->start_date->toDateString()) {
            throw ValidationException::withMessages(['start_date' => ["Tanggal mulai berada di luar rentang Tahun Ajaran ({$ay->start_date->toDateString()} s/d {$ay->end_date->toDateString()})."]]);
        }

        if ($ay->end_date && $end > $ay->end_date->toDateString()) {
            throw ValidationException::withMessages(['end_date' => ["Tanggal selesai melewati batas Tahun Ajaran ({$ay->end_date->toDateString()})."]]);
        }

        if ($semesterId) {
            $sem = Semester::query()->find($semesterId);
            if (! $sem || $sem->academic_year_id !== $ay->id) {
                throw ValidationException::withMessages(['semester_id' => ['Semester tidak termasuk dalam Tahun Ajaran yang dipilih.']]);
            }
        }
    }

    protected function recordAudit(
        string $entityType,
        string $entityId,
        ?string $academicYearId,
        ?string $educationUnitId,
        string $action,
        string $actorId,
        ?array $before,
        ?array $after,
        ?string $reason
    ): void {
        $this->repository->createAuditLog([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'academic_year_id' => $academicYearId,
            'education_unit_id' => $educationUnitId,
            'action' => $action,
            'actor_id' => $actorId,
            'before_data' => $before,
            'after_data' => $after,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}

