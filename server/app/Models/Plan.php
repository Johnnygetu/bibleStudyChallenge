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

    public function activePause(): ?PlanPause
    {
        return $this->pauses()->whereNull('end_date')->latest('start_date')->first();
    }

    public function isPaused(): bool
    {
        return $this->pauses()->whereNull('end_date')->exists();
    }

    /**
     * The plan that is in effect today: the most recently started one, or the
     * newest plan when none has started yet (a challenge queued up ahead of
     * its start date still counts as the plan).
     */
    public static function current(): ?self
    {
        return static::query()
            ->whereDate('starting_day', '<=', today())
            ->latest('starting_day')
            ->first()
            ?? static::query()->latest('starting_day')->first();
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
     * How many days this plan runs for, based on its computed schedule.
     */
    public function totalDays(): int
    {
        return count($this->getSchedule());
    }

    /**
     * How many whole schedule days a reader has finished, based on where their
     * last recorded study position falls. Shared by the admin progress board
     * and the group roster.
     */
    public function daysCompletedFor(Reader $reader): int
    {
        $actualOrderId = $this->lagFor($reader)['actual_order_id'];

        $daysDone = 0;
        foreach ($this->getSchedule() as $day) {
            if (end($day['chapters'])['order_id'] > $actualOrderId) {
                break;
            }
            $daysDone++;
        }

        return $daysDone;
    }

    /**
     * Today's readings for one reader: applies dynamic limits so a reader who
     * has fallen behind can catch up, always finishes on a whole chapter
     * boundary, and reports the day/streak numbers the reader-facing UI needs.
     *
     * Shared by the reader-facing endpoint and the daily Telegram broadcast
     * so both can never drift apart.
     */
    public function dailyReadingsFor(Reader $reader, ?bool $isPaused = null): array
    {
        $isPaused ??= $this->isPaused();
        $baseLimit = (int) $this->daily_verse_limit;

        // During a pause, use current progress so catch-up stops as soon as the
        // reader reaches the frozen plan day.
        $lagData = $this->lagFor($reader, $isPaused);

        $isCatchUpMode = $lagData['is_lagging'];
        $targetOrderId = $isCatchUpMode ? $lagData['target_order_id'] : null;
        $extraVersesAdded = 0;

        $startAfterOrderId = $lagData['actual_order_id'];

        // Get the absolute latest progress so we know which of today's chapters are already checked off
        $currentStudy = $reader->studyDays()->newestPosition()->first();
        $currentOrderId = 0;
        if ($currentStudy) {
            $currentOrder = Order::where('plan_id', $this->id)
                ->where('chapter_id', $currentStudy->last_studied_chapter_id)
                ->first();
            if ($currentOrder) {
                $currentOrderId = $currentOrder->id;
            }
        }

        $upcoming = $isPaused && ! $isCatchUpMode
            ? collect()
            : Order::where('plan_id', $this->id)
                ->where('id', '>', $startAfterOrderId)
                ->orderBy('id')
                ->with('chapter')
                ->get();

        $versesUsed = 0;
        $readings = [];
        $bonusOrder = null;

        foreach ($upcoming as $order) {
            $chapter = $order->chapter;
            $verseCount = $chapter->num_verses;

            $readings[] = [
                'order_id' => $order->id,
                'chapter_id' => $chapter->id,
                'book' => $chapter->book,
                'chapter_number' => $chapter->chapter_number,
                'num_verses' => $verseCount,
                'is_completed' => $order->id <= $currentOrderId,
            ];

            $versesUsed += $verseCount;

            // Option B rule: Finish the chapter!
            // We add the chapter first, then if we hit/passed the limit, we stop.
            if ($versesUsed >= $baseLimit) {
                break;
            }
        }

        // Constant catch-up: exactly one extra whole chapter beyond the normal day.
        // $upcoming->get(count($readings)) is the next order after the day's last
        // chapter, because the loop added upcoming[0..n-1] in order.
        if ($isCatchUpMode) {
            $bonusOrder = $upcoming->get(count($readings));

            if ($bonusOrder) {
                $chapter = $bonusOrder->chapter;

                $readings[] = [
                    'order_id' => $bonusOrder->id,
                    'chapter_id' => $chapter->id,
                    'book' => $chapter->book,
                    'chapter_number' => $chapter->chapter_number,
                    'num_verses' => $chapter->num_verses,
                    'is_completed' => $bonusOrder->id <= $currentOrderId,
                ];

                $versesUsed += $chapter->num_verses;
            }
        }

        // A lagging reader never reads past the group's last chapter for today.
        if ($isCatchUpMode) {
            $readings = array_values(array_filter(
                $readings,
                fn (array $reading): bool => $reading['order_id'] <= $targetOrderId,
            ));

            $versesUsed = array_sum(array_column($readings, 'num_verses'));
            $extraVersesAdded = ($bonusOrder && $bonusOrder->id <= $targetOrderId)
                ? $bonusOrder->chapter->num_verses
                : 0;
        }

        $dynamicLimit = $baseLimit + $extraVersesAdded;

        // Day and streak numbers for the reader-facing UI
        $totalDays = count($this->getSchedule());
        // Never report a day beyond the plan's length.
        $currentDayNumber = min($lagData['current_day_number'] ?? 1, $totalDays);

        // Start-date info so the reader app can show an "X days left" countdown
        // while the plan's starting_day is still in the future.
        $daysUntilStart = (int) round(
            ($this->starting_day->startOfDay()->getTimestamp() - now()->startOfDay()->getTimestamp()) / 86400
        );
        $daysUntilStart = max(0, $daysUntilStart);

        $latestStreak = $reader->streaks()->latest('id')->first();
        $currentStreak = $latestStreak?->count ?? 0;
        $bestStreak = $reader->streaks()->max('count') ?? 0;

        // Whether today's quiz has already been handed in. The reader app hides
        // the quiz once it has, so it needs the answer on load rather than only
        // in the session that submitted.
        $hasSubmittedQuizToday = Score::where('reader_id', $reader->id)
            ->whereDate('created_at', today())
            ->exists();

        return [
            'reader_id' => $reader->id,
            'plan_id' => $this->id,
            'base_verse_limit' => $baseLimit,
            'dynamic_verse_limit' => $dynamicLimit,
            'is_catch_up_mode' => $isCatchUpMode,
            'extra_verses_added' => $extraVersesAdded,
            'verses_assigned' => $versesUsed,
            'chapters_count' => count($readings),
            'current_day' => $currentDayNumber,
            'total_days' => $totalDays,
            'starting_day' => $this->starting_day->toDateString(),
            'days_until_start' => $daysUntilStart,
            'has_started' => $daysUntilStart === 0,
            'plan_paused' => $isPaused,
            'current_streak' => $currentStreak,
            'best_streak' => max($currentStreak, $bestStreak),
            'has_submitted_quiz_today' => $hasSubmittedQuizToday,
            'readings' => $readings,
        ];
    }

    /**
     * Calculate a reader's exact lag status against the plan schedule.
     * Shared by the reader-facing endpoints and the admin progress board.
     */
    public function lagFor(Reader $reader, bool $includeToday = true): array
    {
        $query = $reader->studyDays();

        if ($includeToday) {
            // The reader's current position: the most recently recorded one
            // wins, which includes an override an admin made earlier today.
            $query->latest('id');
        } else {
            // The position as of the start of today, which is what today's
            // fixed reading list is calculated from.
            $query->whereDate('created_at', '<', today())->newestPosition();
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
