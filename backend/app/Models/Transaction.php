<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'bank_id',
        'offer_id',
        'idempotency_key',
        'quantity_kg',
        'gross',
        'costs',
        'net',
        'status',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity_kg' => 'float',
            'gross' => 'float',
            'costs' => 'float',
            'net' => 'float',
            'confirmed_at' => 'datetime',
        ];
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(SalesOffer::class, 'offer_id');
    }
}
