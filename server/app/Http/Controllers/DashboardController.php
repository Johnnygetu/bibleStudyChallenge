<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Plan;
use App\Models\Question;
use App\Models\Reader;

class DashboardController extends Controller
{
    /**
     * The home dashboard numbers the server knows: totals, the current
     * week derived from the reading plan, and the most recent sign-ups.
     * Streak/consistency stats come later.
     */
    public function index()
    {
        $plan = Plan::query()->latest('starting_day')->first();

        $currentWeek = null;
        $totalWeeks = null;
        $planPause = null;

        if ($plan) {
            $totalDays = count($plan->getSchedule());
            $totalWeeks = max(1, (int) ceil($totalDays / 7));
            $daysElapsed = $plan->elapsedReadingDays();
            $currentWeek = min($totalWeeks, max(1, intdiv(max(0, $daysElapsed - 1), 7) + 1));
            $activePause = $plan->pauses()->whereNull('end_date')->latest('start_date')->first();

            $planPause = [
                'id' => $plan->id,
                'paused' => $activePause !== null,
                'pause_start_date' => $activePause?->start_date->toDateString(),
                'pause_days' => $activePause
                    ? (int) $activePause->start_date->diffInDays(today()) + 1
                    : 0,
            ];
        }

        return response([
            'total_readers' => Reader::count(),
            'church_members' => Reader::where('is_church_member', true)->count(),
            'non_church_members' => Reader::where('is_church_member', false)->count(),
            'unknown_church_members' => Reader::whereNull('is_church_member')->count(),
            'total_questions' => Question::count(),
            'total_groups' => Group::count(),
            'current_week' => $currentWeek,
            'total_weeks' => $totalWeeks,
            'plan' => $planPause,
            'recent_readers' => Reader::latest('created_at')
                ->take(5)
                ->get()
                ->map(fn (Reader $reader) => [
                    'id' => $reader->id,
                    'name' => $reader->name,
                    'phone' => $reader->phone_number,
                    'created_at' => $reader->created_at->toIso8601String(),
                ])
                ->values(),
        ]);
    }
}
