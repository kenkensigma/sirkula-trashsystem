<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesOffer extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING_APPROVAL = 'pending_approval';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SENT_MANUAL = 'sent_manual';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'bank_id',
        'buyer_id',
        'batch_id',
        'buyer_offer_id',
        'quantity_kg',
        'price_per_kg',
        'transport_cost',
        'other_costs',
        'gross_amount',
        'net_amount',
        'draft_message',
        'status',
        'version',
        'snapshot_json',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity_kg' => 'float',
            'price_per_kg' => 'float',
            'transport_cost' => 'float',
            'other_costs' => 'float',
            'gross_amount' => 'float',
            'net_amount' => 'float',
            'version' => 'integer',
            'snapshot_json' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'batch_id');
    }

    public function buyerOffer(): BelongsTo
    {
        return $this->belongsTo(BuyerOffer::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class, 'offer_id');
    }

    public function transaction(): HasOne
    {
        return $this->hasOne(Transaction::class, 'offer_id');
    }
}
