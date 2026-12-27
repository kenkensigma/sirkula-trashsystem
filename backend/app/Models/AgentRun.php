<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgentRun extends Model
{
    use HasFactory;

    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_NEEDS_INPUT = 'needs_input';
    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'bank_id',
        'user_id',
        'stock_id',
        'instruction',
        'status',
        'pending_question',
        'pending_offer_id',
        'result_json',
        'error_message',
        'steps_count',
        'max_steps',
    ];

    protected function casts(): array
    {
        return [
            'result_json' => 'array',
            'steps_count' => 'integer',
            'max_steps' => 'integer',
        ];
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stockBatch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_id');
    }

    public function pendingOffer(): BelongsTo
    {
        return $this->belongsTo(SalesOffer::class, 'pending_offer_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(AgentStep::class, 'run_id')->orderBy('step_number');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AgentMessage::class, 'run_id')->orderBy('id');
    }
}
