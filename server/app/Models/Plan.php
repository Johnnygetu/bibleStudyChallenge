<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Plan extends Model
{
    protected $fillable = [
        'name',
        'no_days',
        'starting_day',
        'reading_days_per_week',
        'daily_verse_limit',
    ];

    protected function casts(): array
    {
        return [
            'starting_day' => 'date',
        ];
    }

    /**
     * Chronological order entries for this plan.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function pauses(): HasMany
    {
        return $this->hasMany(PlanPause::class);
    }

    /**
     * Get the pre-computed reading schedule, caching the result forever.
     */
    public function getSchedule()
    {
        $cacheKey = "plan_{$this->id}_schedule_v3";

        return Cache::rememberForever($cacheKey, function () {
            $orders = $this->orders()->with('chapter')->orderBy('id')->get();
            $schedule = [];
            $dayNumber = 1;
            $dayVerses = 0;
            $dayChapters = [];
            $limit = max(1, (int) $this->daily_verse_limit);

            foreach ($orders as $order) {
                $verseCount = $order->chapter->num_verses;
                $dayChapters[] = [
                    'order_id' => $order->id,
                    'book' => $order->chapter->book,
                    'chapter_number' => $order->chapter->chapter_number,
                    'num_verses' => $verseCount,
                ];
                $dayVerses += $verseCount;

                // Include the one whole chapter that reaches or crosses the
                // limit, then end this day's group immediately.
                if ($dayVerses >= $limit) {
                    $schedule[] = [
                        'day' => $dayNumber,
                        'total_verses' => $dayVerses,
                        'chapters' => $dayChapters,
                    ];
                    $dayNumber++;
                    $dayVerses = 0;
                    $dayChapters = [];
                }
            }

            if ($dayChapters !== []) {
                $schedule[] = [
                    'day' => $dayNumber,
                    'total_verses' => $dayVerses,
                    'chapters' => $dayChapters,
                ];
            }

            return $schedule;
        });
    }

    /**
     * Calculate a reader's exact lag status against the plan schedule.
     * Shared by the reader-facing endpoints and the admin progress board.
     */
    public function lagFor(Reader $reader, bool $includeToday = true): array
    {
        $query = $reader->studyDays()->latest('id');
        if (! $includeToday) {
            $query->whereDate('created_at', '<', today());
        }
        $lastStudy = $query->first();
        $actualOrderId = 0;

        if ($lastStudy) {
            $lastOrder = Order::where('plan_id', $this->id)
                ->where('chapter_id', $lastStudy->last_studied_chapter_id)
                ->first();

            if ($lastOrder) {
                $actualOrderId = $lastOrder->id;
            }
        }

        $daysElapsed = $this->elapsedReadingDays();

        if ($daysElapsed < 1) {
            return [
                'is_lagging' => false,
                'current_day_number' => 0,
                'actual_order_id' => $actualOrderId,
                'lagging_chapters' => 0,
                'lagging_verses' => 0,
            ];
        }

        $schedule = $this->getSchedule();
        if ($schedule === []) {
            return [
                'is_lagging' => false,
                'current_day_number' => 0,
                'actual_order_id' => $actualOrderId,
                'lagging_chapters' => 0,
                'lagging_verses' => 0,
            ];
        }

        $targetDayIndex = min($daysElapsed - 1, count($schedule) - 1);
        $targetDayData = $schedule[$targetDayIndex];

        $targetChapters = $targetDayData['chapters'];
        $targetOrderId = end($targetChapters)['order_id'];

        if ($actualOrderId >= $targetOrderId) {
            return [
                'is_lagging' => false,
                'current_day_number' => $daysElapsed,
                'target_day_number' => $targetDayData['day'],
                'actual_order_id' => $actualOrderId,
                'target_order_id' => $targetOrderId,
                'lagging_chapters' => 0,
                'lagging_verses' => 0,
            ];
        }

        $missedOrders = Order::where('plan_id', $this->id)
            ->where('id', '>', $actualOrderId)
            ->where('id', '<=', $targetOrderId)
            ->with('chapter')
            ->get();

        return [
            'is_lagging' => true,
            'current_day_number' => $daysElapsed,
            'target_day_number' => $targetDayData['day'],
            'actual_order_id' => $actualOrderId,
            'target_order_id' => $targetOrderId,
            'lagging_chapters' => $missedOrders->count(),
            'lagging_verses' => $missedOrders->sum(fn ($o) => $o->chapter->num_verses),
        ];
    }

    public function elapsedReadingDays(): int
    {
        $startDate = $this->starting_day->copy()->startOfDay();
        $today = now()->startOfDay();

        if ($today->lessThan($startDate)) {
            return 0;
        }

        $daysElapsed = (int) $startDate->diffInDays($today) + 1;
        $pauses = $this->pauses()
            ->whereDate('start_date', '<=', $today->toDateString())
            ->where(function ($query) use ($startDate) {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $startDate->toDateString());
            })
            ->orderBy('start_date')
            ->orderBy('end_date')
            ->get(['start_date', 'end_date']);

        $pausedDays = 0;
        $rangeStart = null;
        $rangeEnd = null;

        foreach ($pauses as $pause) {
            $pauseStart = $pause->start_date->greaterThan($startDate)
                ? $pause->start_date->copy()
                : $startDate->copy();
            $pauseEnd = $pause->end_date && $pause->end_date->lessThan($today)
                ? $pause->end_date->copy()
                : $today->copy();

            if ($rangeStart === null) {
                $rangeStart = $pauseStart;
                $rangeEnd = $pauseEnd;

                continue;
            }

            if ($pauseStart->greaterThan($rangeEnd->copy()->addDay())) {
                $pausedDays += (int) $rangeStart->diffInDays($rangeEnd) + 1;
                $rangeStart = $pauseStart;
                $rangeEnd = $pauseEnd;

                continue;
            }

            if ($pauseEnd->greaterThan($rangeEnd)) {
                $rangeEnd = $pauseEnd;
            }
        }

        if ($rangeStart !== null) {
            $pausedDays += (int) $rangeStart->diffInDays($rangeEnd) + 1;
        }

        return max(0, $daysElapsed - $pausedDays);
    }

    /**
     * Clear the cached schedule (e.g., when the daily limit changes).
     */
    public function clearScheduleCache()
    {
        Cache::forget("plan_{$this->id}_schedule");
        Cache::forget("plan_{$this->id}_schedule_v2");
        Cache::forget("plan_{$this->id}_schedule_v3");
    }
}
