<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class PlanPause extends Model
{
    protected $fillable = [
        'start_date',
        'end_date',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'days' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PlanPause $pause): void {
            if ($pause->end_date && $pause->start_date->greaterThan($pause->end_date)) {
                throw ValidationException::withMessages([
                    'end_date' => 'The end date must be on or after the start date.',
                ]);
            }

            $pause->days = (int) $pause->start_date->diffInDays($pause->end_date ?? today()) + 1;
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(PlanPauseDelivery::class);
    }
}
