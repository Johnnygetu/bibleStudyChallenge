<?php

namespace Tests\Feature;

use App\Models\BookChapter;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Reader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PlanPauseTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_reports_the_current_plan_pause_for_home_controls(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        $plan = $this->makePlan(now()->subDays(10)->toDateString());
        $plan->pauses()->create([
            'start_date' => now()->toDateString(),
            'end_date' => null,
        ]);

        $this->travelTo(Carbon::parse('2026-12-21'));

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('plan.id', $plan->id)
            ->assertJsonPath('plan.paused', true)
            ->assertJsonPath('plan.pause_start_date', '2026-12-20')
            ->assertJsonPath('plan.pause_days', 2);
    }

    public function test_pause_route_opens_and_closes_a_pause_idempotently(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        $plan = $this->makePlan(now()->subDays(10)->toDateString());
        $url = "/api/plans/{$plan->id}/pause";

        $this->patchJson($url, ['paused' => true])
            ->assertOk()
            ->assertJsonPath('paused', true)
            ->assertJsonPath('pause.start_date', '2026-12-20')
            ->assertJsonPath('pause.end_date', null)
            ->assertJsonPath('pause.days', 1);

        $this->travelTo(Carbon::parse('2026-12-21'));

        $this->patchJson($url, ['paused' => true])
            ->assertOk()
            ->assertJsonPath('pause.days', 2);

        $this->assertSame(1, $plan->pauses()->count());
        $this->assertSame(10, $plan->fresh()->elapsedReadingDays());

        $this->patchJson($url, ['paused' => false])
            ->assertOk()
            ->assertJsonPath('paused', false)
            ->assertJsonPath('pause.end_date', '2026-12-21')
            ->assertJsonPath('pause.days', 2);

        $this->assertSame(10, $plan->fresh()->elapsedReadingDays());

        $this->patchJson($url, ['paused' => false])
            ->assertOk()
            ->assertJsonPath('paused', false);

        $this->assertSame(1, $plan->pauses()->count());
    }

    public function test_pause_started_and_ended_on_the_same_day_subtracts_one_reading_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        $plan = $this->makePlan(now()->subDays(10)->toDateString());
        $url = "/api/plans/{$plan->id}/pause?processing_date=2026-12-20";

        $this->patchJson($url, ['paused' => true])
            ->assertOk()
            ->assertJsonPath('paused', true);
        $this->patchJson($url, ['paused' => false])
            ->assertOk()
            ->assertJsonPath('paused', false)
            ->assertJsonPath('pause.start_date', '2026-12-20')
            ->assertJsonPath('pause.end_date', '2026-12-20')
            ->assertJsonPath('pause.days', 1);

        $this->travelTo(Carbon::parse('2026-12-20'));
        $this->assertSame(10, $plan->fresh()->elapsedReadingDays());
    }

    public function test_pause_route_rejects_missing_or_non_boolean_state(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        $plan = $this->makePlan(now()->subDay()->toDateString());
        $url = "/api/plans/{$plan->id}/pause";

        $this->patchJson($url, ['paused' => 'sometimes'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('paused');

        $this->assertSame(0, $plan->pauses()->count());
    }

    public function test_elapsed_plan_days_exclude_all_completed_pause_days(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        $plan = $this->makePlan(now()->subDays(84)->toDateString());

        $firstPause = $plan->pauses()->create([
            'start_date' => now()->subDays(30)->toDateString(),
            'end_date' => now()->subDays(26)->toDateString(),
        ]);
        $plan->pauses()->create([
            'start_date' => now()->subDays(15)->toDateString(),
            'end_date' => now()->subDays(6)->toDateString(),
        ]);

        $this->assertSame(5, $firstPause->fresh()->days);
        $this->assertSame(70, $plan->elapsedReadingDays());
    }

    public function test_overlapping_pause_ranges_do_not_pause_the_same_day_twice(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        $plan = $this->makePlan(now()->subDays(84)->toDateString());

        $plan->pauses()->create([
            'start_date' => now()->subDays(30)->toDateString(),
            'end_date' => now()->subDays(26)->toDateString(),
        ]);
        $plan->pauses()->create([
            'start_date' => now()->subDays(27)->toDateString(),
            'end_date' => now()->subDays(23)->toDateString(),
        ]);

        $this->assertSame(77, $plan->elapsedReadingDays());
    }

    public function test_only_pause_days_that_have_started_are_subtracted(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        $plan = $this->makePlan(now()->subDays(84)->toDateString());

        $plan->pauses()->create([
            'start_date' => now()->subDays(4)->toDateString(),
            'end_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->assertSame(80, $plan->elapsedReadingDays());
    }

    public function test_plan_day_is_zero_before_the_plan_starts(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        $plan = $this->makePlan(now()->addDay()->toDateString());

        $this->assertSame(0, $plan->elapsedReadingDays());
    }

    public function test_reader_lag_and_dashboard_week_use_the_adjusted_plan_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        $plan = $this->makePlan(now()->subDays(84)->toDateString(), 1);

        for ($chapterNumber = 1; $chapterNumber <= 85; $chapterNumber++) {
            $chapter = BookChapter::create([
                'book' => "Book {$chapterNumber}",
                'chapter_number' => 1,
                'num_verses' => 1,
            ]);

            Order::create([
                'plan_id' => $plan->id,
                'chapter_id' => $chapter->id,
            ]);
        }

        $plan->pauses()->create([
            'start_date' => now()->subDays(30)->toDateString(),
            'end_date' => now()->subDays(26)->toDateString(),
        ]);
        $plan->pauses()->create([
            'start_date' => now()->subDays(15)->toDateString(),
            'end_date' => now()->subDays(6)->toDateString(),
        ]);

        $reader = Reader::create([
            'name' => 'Jane Doe',
            'phone_number' => '+251911111111',
        ]);

        $this->assertSame(70, $plan->lagFor($reader)['current_day_number']);
        $this->assertSame(70, $plan->lagFor($reader)['target_day_number']);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonFragment(['current_week' => 10]);
    }

    private function makePlan(string $startingDay, int $dailyVerseLimit = 100): Plan
    {
        return Plan::create([
            'name' => 'Pause Test',
            'no_days' => 100,
            'starting_day' => $startingDay,
            'daily_verse_limit' => $dailyVerseLimit,
        ]);
    }
}
