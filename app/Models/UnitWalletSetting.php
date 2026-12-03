<?php

namespace App\Models;

use App\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UnitWalletSetting extends Model
{
    use HasFactory, HasUuidPrimaryKey;

    protected $fillable = [
        'unit_id',
        'is_wallet_active',
        'default_daily_limit',
        'default_per_tx_limit',
        'max_parent_request_limit',
        'allow_parent_limit_request',
        'updated_by',
    ];

    protected $casts = [
        'is_wallet_active' => 'boolean',
        'default_daily_limit' => 'integer',
        'default_per_tx_limit' => 'integer',
        'max_parent_request_limit' => 'integer',
        'allow_parent_limit_request' => 'boolean',
    ];

    public function unit()
    {
        return $this->belongsTo(EducationUnit::class, 'unit_id');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}

