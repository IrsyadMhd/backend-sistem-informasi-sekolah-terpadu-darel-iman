<?php

namespace App\Models;

use App\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentWallet extends Model
{
    use HasFactory, HasUuidPrimaryKey;

    protected $fillable = [
        'student_id',
        'unit_id',
        'balance',
        'daily_limit_override',
        'per_tx_limit_override',
        'is_frozen',
        'frozen_reason',
        'limit_updated_by',
        'limit_updated_at',
    ];

    protected $casts = [
        'balance' => 'integer',
        'daily_limit_override' => 'integer',
        'per_tx_limit_override' => 'integer',
        'is_frozen' => 'boolean',
        'limit_updated_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function unit()
    {
        return $this->belongsTo(EducationUnit::class, 'unit_id');
    }

    public function transactions()
    {
        return $this->hasMany(WalletTransaction::class, 'wallet_id');
    }
}

