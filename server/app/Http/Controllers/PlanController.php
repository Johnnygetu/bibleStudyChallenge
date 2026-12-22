<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\PlanPauseNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlanController extends Controller
{
    public function updateDailyVerseLimit(Request $request, Plan $plan)
    {
        $data = $request->validate(['daily_verse_limit' => 'required|integer|min:1']);
        $plan->update($data);
        $plan->clearScheduleCache();
        $plan->update(['no_days' => count($plan->getSchedule())]);

        return $plan;
    }

    public function schedule(Plan $plan)
    {
        $pauses = $plan->pauses()
            ->orderBy('start_date')
            ->get(['start_date', 'end_date']);

        return response()->json([
            'plan_id' => $plan->id,
            'daily_verse_limit' => $plan->daily_verse_limit,
            'starting_day' => $plan->starting_day->toDateString(),
            'current_day' => $plan->elapsedReadingDays(),
            'paused' => $pauses->contains(fn ($pause): bool => $pause->end_date === null),
            'pause_ranges' => $pauses->map(fn ($pause): array => [
                'start_date' => $pause->start_date->toDateString(),
                'end_date' => $pause->end_date?->toDateString(),
            ])->values(),
            'schedule' => $plan->getSchedule(),
        ]);
    }

    public function setPaused(Request $request, Plan $plan, PlanPauseNotifier $pauseNotifier): JsonResponse
    {
        $data = $request->validate(['paused' => 'required|boolean']);
        $paused = $request->boolean('paused');

        $result = DB::transaction(function () use ($plan, $paused): array {
            $plan = Plan::query()->lockForUpdate()->findOrFail($plan->id);
            $pause = $plan->pauses()->whereNull('end_date')->lockForUpdate()->first();
            $event = null;

            if ($paused) {
                if ($pause) {
                    $pause->save();
                } else {
                    $pause = $plan->pauses()->create(['start_date' => today()]);
                }
                $event = 'paused';
            } elseif ($pause) {
                $pause->end_date = today();
                $pause->save();
                $event = 'resumed';
            }

            $daysElapsed = $plan->elapsedReadingDays();
            $totalWeeks = max(1, (int) ceil(count($plan->getSchedule()) / 7));

            return [
                'response' => [
                    'paused' => $paused,
                    'current_week' => min($totalWeeks, max(1, intdiv(max(0, $daysElapsed - 1), 7) + 1)),
                    'total_weeks' => $totalWeeks,
                    'pause' => $pause ? [
                        'id' => $pause->id,
                        'start_date' => $pause->start_date->toDateString(),
                        'end_date' => $pause->end_date?->toDateString(),
                        'days' => $pause->days,
                    ] : null,
                ],
                'pause' => $pause,
                'event' => $event,
            ];
        });

        $notifications = $result['event']
            ? $pauseNotifier->notify($result['pause'], $result['event'])
            : ['sent' => 0, 'failed' => 0];

        return response()->json($result['response'] + ['notifications' => $notifications]);
    }
}
