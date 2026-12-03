<?php

namespace App\Models;

use App\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AcademicCalendarEvent extends Model
{
    use HasFactory, HasUuidPrimaryKey, SoftDeletes;

    protected $table = 'academic_calendar_events';

    protected $fillable = [
        'academic_year_id',
        'semester_id',
        'period_id',
        'education_unit_id',
        'parent_event_id',
        'scope',
        'program_type',
        'event_kind',
        'category_code',
        'title',
        'description',
        'start_date',
        'end_date',
        'time_start',
        'time_end',
        'is_instructional_day',
        'is_school_operational_day',
        'is_boarding_operational_day',
        'is_effective_day',
        'color',
        'audience',
        'target_module',
        'location',
        'approval_status',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'legacy_source_type',
        'legacy_source_id',
        'metadata',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_instructional_day' => 'boolean',
            'is_school_operational_day' => 'boolean',
            'is_boarding_operational_day' => 'boolean',
            'is_effective_day' => 'boolean',
            'approved_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'semester_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicCalendarPeriod::class, 'period_id');
    }

    public function educationUnit(): BelongsTo
    {
        return $this->belongsTo(EducationUnit::class, 'education_unit_id');
    }

    public function parentEvent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_event_id');
    }

    public function childOverrides(): HasMany
    {
        return $this->hasMany(self::class, 'parent_event_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AcademicCalendarAuditLog::class, 'entity_id')
            ->where('entity_type', 'event')
            ->orderByDesc('created_at');
    }
}

