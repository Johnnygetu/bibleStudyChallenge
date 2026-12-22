<?php

namespace App\Http\Controllers;

use App\Models\Plan;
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
        return response()->json([
            'plan_id' => $plan->id,
            'daily_verse_limit' => $plan->daily_verse_limit,
            'schedule' => $plan->getSchedule(),
        ]);
    }

    public function setPaused(Request $request, Plan $plan): JsonResponse
    {
        $data = $request->validate(['paused' => 'required|boolean']);
        $paused = $request->boolean('paused');

        return DB::transaction(function () use ($plan, $paused) {
            $plan = Plan::query()->lockForUpdate()->findOrFail($plan->id);
            $pause = $plan->pauses()->whereNull('end_date')->lockForUpdate()->first();

            if ($paused) {
                if ($pause) {
                    $pause->save();
                } else {
                    $pause = $plan->pauses()->create(['start_date' => today()]);
                }
            } elseif ($pause) {
                $pause->end_date = today();
                $pause->save();
            }

            $daysElapsed = $plan->elapsedReadingDays();
            $totalWeeks = max(1, (int) ceil(count($plan->getSchedule()) / 7));

            return response()->json([
                'paused' => $paused,
                'current_week' => min($totalWeeks, max(1, intdiv(max(0, $daysElapsed - 1), 7) + 1)),
                'total_weeks' => $totalWeeks,
                'pause' => $pause ? [
                    'id' => $pause->id,
                    'start_date' => $pause->start_date->toDateString(),
                    'end_date' => $pause->end_date?->toDateString(),
                    'days' => $pause->days,
                ] : null,
            ]);
        });
    }
}
