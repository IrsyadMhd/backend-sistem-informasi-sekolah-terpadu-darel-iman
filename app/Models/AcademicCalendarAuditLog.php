<?php

namespace App\Models;

use App\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AcademicCalendarAuditLog extends Model
{
    use HasUuidPrimaryKey;

    public const UPDATED_AT = null;

    protected $table = 'academic_calendar_audit_logs';

    protected $fillable = [
        'entity_type',
        'entity_id',
        'academic_year_id',
        'education_unit_id',
        'action',
        'actor_id',
        'before_data',
        'after_data',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before_data' => 'array',
            'after_data' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('AcademicCalendarAuditLog bersifat append-only dan tidak dapat diubah.');
        });

        static::deleting(function () {
            throw new LogicException('AcademicCalendarAuditLog bersifat append-only dan tidak dapat dihapus.');
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function educationUnit(): BelongsTo
    {
        return $this->belongsTo(EducationUnit::class, 'education_unit_id');
    }
}

