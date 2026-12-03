<?php

namespace App\Models;

use App\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AcademicCalendarPeriod extends Model
{
    use HasFactory, HasUuidPrimaryKey, SoftDeletes;

    protected $table = 'academic_calendar_periods';

    protected $fillable = [
        'academic_year_id',
        'semester_id',
        'education_unit_id',
        'parent_period_id',
        'scope',
        'program_type',
        'period_type',
        'name',
        'start_date',
        'end_date',
        'priority',
        'is_instructional_day',
        'is_school_operational_day',
        'is_boarding_operational_day',
        'is_effective_day',
        'approval_status',
        'submitted_at',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'metadata',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'priority' => 'integer',
            'is_instructional_day' => 'boolean',
            'is_school_operational_day' => 'boolean',
            'is_boarding_operational_day' => 'boolean',
            'is_effective_day' => 'boolean',
            'submitted_at' => 'datetime',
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

    public function educationUnit(): BelongsTo
    {
        return $this->belongsTo(EducationUnit::class, 'education_unit_id');
    }

    public function parentPeriod(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_period_id');
    }

    public function childOverrides(): HasMany
    {
        return $this->hasMany(self::class, 'parent_period_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AcademicCalendarEvent::class, 'period_id');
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
            ->where('entity_type', 'period')
            ->orderByDesc('created_at');
    }
}

