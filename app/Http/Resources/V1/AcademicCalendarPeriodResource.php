<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AcademicCalendarPeriodResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'academic_year_id' => $this->academic_year_id,
            'academic_year' => $this->whenLoaded('academicYear', fn () => [
                'id' => $this->academicYear->id,
                'name' => $this->academicYear->name,
                'is_active' => (bool) $this->academicYear->is_active,
            ]),
            'semester_id' => $this->semester_id,
            'semester' => $this->whenLoaded('semester', fn () => $this->semester ? [
                'id' => $this->semester->id,
                'name' => $this->semester->name,
                'sequence' => (int) $this->semester->sequence,
            ] : null),
            'education_unit_id' => $this->education_unit_id,
            'education_unit' => $this->whenLoaded('educationUnit', fn () => $this->educationUnit ? [
                'id' => $this->educationUnit->id,
                'code' => $this->educationUnit->code,
                'name' => $this->educationUnit->name,
                'program_type' => $this->educationUnit->program_type,
            ] : null),
            'parent_period_id' => $this->parent_period_id,
            'scope' => $this->scope,
            'program_type' => $this->program_type,
            'period_type' => $this->period_type,
            'name' => $this->name,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'priority' => (int) $this->priority,
            'is_instructional_day' => $this->is_instructional_day,
            'is_school_operational_day' => $this->is_school_operational_day,
            'is_boarding_operational_day' => $this->is_boarding_operational_day,
            'is_effective_day' => $this->is_effective_day,
            'approval_status' => $this->approval_status,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'approved_by' => $this->approved_by,
            'approver' => $this->whenLoaded('approver', fn () => $this->approver ? ['id' => $this->approver->id, 'name' => $this->approver->name] : null),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'metadata' => $this->metadata,
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

