<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuyerOffer extends Model
{
    use HasFactory;

    protected $fillable = [
        'buyer_id',
        'material_id',
        'quality',
        'price_per_kg',
        'min_kg',
        'max_kg',
        'transport_cost',
        'source',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'price_per_kg' => 'float',
            'min_kg' => 'float',
            'max_kg' => 'float',
            'transport_cost' => 'float',
            'active' => 'boolean',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
