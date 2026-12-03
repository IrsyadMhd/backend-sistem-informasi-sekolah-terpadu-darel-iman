<?php

namespace App\Models;

use App\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WalletTopup extends Model
{
    use HasFactory, HasUuidPrimaryKey;

    protected $fillable = [
        'student_id',
        'requested_by',
        'nis_pembayaran',
        'ref_partner',
        'sipdei_topup_id',
        'bank',
        'nomor_va',
        'kode_biller',
        'nominal',
        'status',
        'expired_at',
        'paid_at',
        'credited_at',
        'reversed_at',
        'panduan_url',
        'raw_response',
        'webhook_payload',
    ];

    protected $casts = [
        'sipdei_topup_id' => 'integer',
        'nominal' => 'integer',
        'expired_at' => 'datetime',
        'paid_at' => 'datetime',
        'credited_at' => 'datetime',
        'reversed_at' => 'datetime',
        'raw_response' => 'array',
        'webhook_payload' => 'array',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}

