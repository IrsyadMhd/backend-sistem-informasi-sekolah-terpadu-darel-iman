<?php

namespace App\Models;

use App\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WalletTransaction extends Model
{
    use HasFactory, HasUuidPrimaryKey;

    protected $fillable = [
        'wallet_id',
        'student_id',
        'type',
        'direction',
        'amount',
        'balance_before',
        'balance_after',
        'reference_no',
        'merchant_name',
        'cashier_name',
        'scan_method',
        'description',
        'items',
        'status',
        'related_topup_id',
        'created_by',
        'transacted_at',
    ];

    protected $casts = [
        'amount' => 'integer',
        'balance_before' => 'integer',
        'balance_after' => 'integer',
        'items' => 'array',
        'transacted_at' => 'datetime',
    ];

    public function wallet()
    {
        return $this->belongsTo(StudentWallet::class, 'wallet_id');
    }

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function topup()
    {
        return $this->belongsTo(WalletTopup::class, 'related_topup_id');
    }
}

