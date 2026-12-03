<?php

namespace App\Repositories\Eloquent;

use App\Models\AcademicCalendarAuditLog;
use App\Models\AcademicCalendarEvent;
use App\Models\AcademicCalendarPeriod;
use App\Repositories\Contracts\CentralCalendarRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CentralCalendarRepository implements CentralCalendarRepositoryInterface
{
    public function getFilteredPeriods(array $filters, ?array $accessibleUnitIds, bool $hasGlobalScope, int $perPage = 15): LengthAwarePaginator
    {
        $query = AcademicCalendarPeriod::query()
            ->with([
                'academicYear:id,name,start_date,end_date,is_active',
                'semester:id,name,sequence,start_date,end_date,is_active',
                'educationUnit:id,code,name,level,program_type',
                'creator:id,name',
                'approver:id,name',
            ]);

        if (! empty($filters['dengan_sampah']) && filter_var($filters['dengan_sampah'], FILTER_VALIDATE_BOOLEAN)) {
            $query->withTrashed();
        }

        if (! $hasGlobalScope) {
            $unitIds = $accessibleUnitIds ?? [];
            $query->where(function ($q) use ($unitIds) {
                $q->where(function ($f) {
                    $f->where('scope', 'foundation')->where('approval_status', 'approved');
                })->orWhere(function ($u) use ($unitIds) {
                    $u->where('scope', 'unit')->whereIn('education_unit_id', $unitIds);
                });
            });
        }

        if (! empty($filters['academic_year_id'])) {
            $query->where('academic_year_id', $filters['academic_year_id']);
        }
        if (! empty($filters['semester_id'])) {
            $query->where('semester_id', $filters['semester_id']);
        }
        if (! empty($filters['scope'])) {
            $query->where('scope', $filters['scope']);
        }
        if (! empty($filters['education_unit_id'])) {
            $query->where('education_unit_id', $filters['education_unit_id']);
        }
        if (! empty($filters['program_type'])) {
            $query->where('program_type', $filters['program_type']);
        }
        if (! empty($filters['period_type'])) {
            $query->where('period_type', $filters['period_type']);
        }
        if (! empty($filters['approval_status'])) {
            $query->where('approval_status', $filters['approval_status']);
        }
        if (! empty($filters['search'])) {
            $search = '%' . $filters['search'] . '%';
            $query->where('name', 'ILIKE', $search);
        }

        return $query->orderByDesc('priority')->orderBy('start_date', 'asc')->paginate($perPage);
    }

    public function findPeriodById(string $id): ?AcademicCalendarPeriod
    {
        return AcademicCalendarPeriod::withTrashed()
            ->with([
                'academicYear:id,name,start_date,end_date,is_active',
                'semester:id,name,sequence,start_date,end_date,is_active',
                'educationUnit:id,code,name,level,program_type',
                'parentPeriod:id,name,scope,start_date,end_date',
                'creator:id,name',
                'approver:id,name',
            ])
            ->find($id);
    }

    public function createPeriod(array $data): AcademicCalendarPeriod
    {
        $period = AcademicCalendarPeriod::create($data);

        return $period->fresh([
            'academicYear:id,name,start_date,end_date,is_active',
            'semester:id,name,sequence,start_date,end_date,is_active',
            'educationUnit:id,code,name,level,program_type',
            'creator:id,name',
            'approver:id,name',
        ]);
    }

    public function updatePeriod(AcademicCalendarPeriod $period, array $data): AcademicCalendarPeriod
    {
        $period->update($data);

        return $period->fresh([
            'academicYear:id,name,start_date,end_date,is_active',
            'semester:id,name,sequence,start_date,end_date,is_active',
            'educationUnit:id,code,name,level,program_type',
            'creator:id,name',
            'approver:id,name',
        ]);
    }

    public function deletePeriod(AcademicCalendarPeriod $period): bool
    {
        return (bool) $period->delete();
    }

    public function getFilteredEvents(array $filters, ?array $accessibleUnitIds, bool $hasGlobalScope, int $perPage = 25, bool $restrictToPublicApproved = false): LengthAwarePaginator
    {
        $query = AcademicCalendarEvent::query()
            ->with([
                'academicYear:id,name,start_date,end_date,is_active',
                'semester:id,name,sequence,start_date,end_date,is_active',
                'period:id,name,period_type,scope,approval_status',
                'educationUnit:id,code,name,level,program_type',
                'creator:id,name',
                'approver:id,name',
            ]);

        if (! empty($filters['dengan_sampah']) && filter_var($filters['dengan_sampah'], FILTER_VALIDATE_BOOLEAN)) {
            $query->withTrashed();
        }

        if (! $hasGlobalScope) {
            $unitIds = $accessibleUnitIds ?? [];
            $query->where(function ($q) use ($unitIds) {
                $q->where(function ($f) {
                    $f->where('scope', 'foundation')->where('approval_status', 'approved');
                })->orWhere(function ($u) use ($unitIds) {
                    $u->where('scope', 'unit')->whereIn('education_unit_id', $unitIds);
                });
            });
        }

        if ($restrictToPublicApproved) {
            $query->where('approval_status', 'approved')
                ->where(function ($q) {
                    $q->whereNull('audience')
                        ->orWhereIn('audience', ['Semua Civitas', 'Siswa & Orang Tua']);
                });
        }

        if (! empty($filters['academic_year_id'])) {
            $query->where('academic_year_id', $filters['academic_year_id']);
        }
        if (! empty($filters['semester_id'])) {
            $query->where('semester_id', $filters['semester_id']);
        }
        if (! empty($filters['period_id'])) {
            $query->where('period_id', $filters['period_id']);
        }
        if (! empty($filters['scope'])) {
            $query->where('scope', $filters['scope']);
        }
        if (! empty($filters['education_unit_id'])) {
            $query->where('education_unit_id', $filters['education_unit_id']);
        }
        if (! empty($filters['program_type'])) {
            $query->where('program_type', $filters['program_type']);
        }
        if (! empty($filters['event_kind'])) {
            $query->where('event_kind', $filters['event_kind']);
        }
        if (! empty($filters['approval_status'])) {
            $query->where('approval_status', $filters['approval_status']);
        }
        if (! empty($filters['start_date'])) {
            $query->whereDate('end_date', '>=', $filters['start_date']);
        }
        if (! empty($filters['end_date'])) {
            $query->whereDate('start_date', '<=', $filters['end_date']);
        }
        if (! empty($filters['search'])) {
            $search = '%' . $filters['search'] . '%';
            $query->where(function ($q) use ($search) {
                $q->where('title', 'ILIKE', $search)
                    ->orWhere('description', 'ILIKE', $search);
            });
        }

        return $query->orderBy('start_date', 'asc')->orderBy('created_at', 'desc')->paginate($perPage);
    }

    public function findEventById(string $id): ?AcademicCalendarEvent
    {
        return AcademicCalendarEvent::withTrashed()
            ->with([
                'academicYear:id,name,start_date,end_date,is_active',
                'semester:id,name,sequence,start_date,end_date,is_active',
                'period:id,name,period_type,scope,approval_status',
                'educationUnit:id,code,name,level,program_type',
                'parentEvent:id,title,scope,start_date,end_date',
                'creator:id,name',
                'approver:id,name',
            ])
            ->find($id);
    }

    public function createEvent(array $data): AcademicCalendarEvent
    {
        $event = AcademicCalendarEvent::create($data);

        return $event->fresh([
            'academicYear:id,name,start_date,end_date,is_active',
            'semester:id,name,sequence,start_date,end_date,is_active',
            'period:id,name,period_type,scope,approval_status',
            'educationUnit:id,code,name,level,program_type',
            'creator:id,name',
            'approver:id,name',
        ]);
    }

    public function updateEvent(AcademicCalendarEvent $event, array $data): AcademicCalendarEvent
    {
        $event->update($data);

        return $event->fresh([
            'academicYear:id,name,start_date,end_date,is_active',
            'semester:id,name,sequence,start_date,end_date,is_active',
            'period:id,name,period_type,scope,approval_status',
            'educationUnit:id,code,name,level,program_type',
            'creator:id,name',
            'approver:id,name',
        ]);
    }

    public function deleteEvent(AcademicCalendarEvent $event): bool
    {
        return (bool) $event->delete();
    }

    public function getAuditLogs(array $filters, ?array $accessibleUnitIds, bool $hasGlobalScope, int $perPage = 25): LengthAwarePaginator
    {
        $query = AcademicCalendarAuditLog::query()
            ->with([
                'actor:id,name,email',
                'academicYear:id,name',
                'educationUnit:id,code,name',
            ]);

        if (! $hasGlobalScope) {
            $unitIds = $accessibleUnitIds ?? [];
            $query->whereIn('education_unit_id', $unitIds);
        }

        if (! empty($filters['entity_type'])) {
            $query->where('entity_type', $filters['entity_type']);
        }
        if (! empty($filters['entity_id'])) {
            $query->where('entity_id', $filters['entity_id']);
        }
        if (! empty($filters['academic_year_id'])) {
            $query->where('academic_year_id', $filters['academic_year_id']);
        }
        if (! empty($filters['education_unit_id'])) {
            $query->where('education_unit_id', $filters['education_unit_id']);
        }
        if (! empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        return $query->orderByDesc('created_at')->paginate($perPage);
    }

    public function createAuditLog(array $data): AcademicCalendarAuditLog
    {
        return AcademicCalendarAuditLog::create($data);
    }
}

