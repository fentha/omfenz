<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'name',
        'email',
        'phone',
        'amount',
        'status',
        'ipaymu_session_id',
        'ipaymu_trx_id',
        'goqris_ref_id',
        'goqris_trx_id',
        'goqris_project',
        'qris_total',
        'qris_string',
        'qris_expires_at',
        'meta_context',
        'payment_url',
        'payment_method',
        'fee',
        'net_amount',
        'paid_at',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
        'qris_expires_at' => 'datetime',
        'meta_context' => 'array',
        'amount' => 'decimal:2',
        'fee' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'qris_total' => 'integer',
    ];
}
