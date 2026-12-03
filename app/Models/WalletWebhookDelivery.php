<?php

namespace App\Models;

use App\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WalletWebhookDelivery extends Model
{
    use HasFactory, HasUuidPrimaryKey;

    protected $fillable = [
        'sipdei_topup_id',
        'event',
        'delivery_id',
        'payload',
        'processed_at',
    ];

    protected $casts = [
        'sipdei_topup_id' => 'integer',
        'payload' => 'array',
        'processed_at' => 'datetime',
    ];
}

