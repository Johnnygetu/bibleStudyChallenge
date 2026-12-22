<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanPauseDelivery extends Model
{
    protected $fillable = [
        'plan_pause_id',
        'event',
        'recipient_type',
        'recipient_key',
        'chat_id',
        'status',
        'attempts',
        'claimed_at',
        'sent_at',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'claimed_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function pause(): BelongsTo
    {
        return $this->belongsTo(PlanPause::class, 'plan_pause_id');
    }
}
