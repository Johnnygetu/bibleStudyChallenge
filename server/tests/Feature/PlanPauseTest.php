<?php

namespace Tests\Feature;

use App\Models\BookChapter;
use App\Models\Order;
use App\Models\Plan;
use App\Models\PlanPauseDelivery;
use App\Models\Reader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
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

    public function test_pause_and_resume_notifications_are_sent_once_per_recipient(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        config([
            'services.telegram.bot_token' => 'test-token',
            'services.telegram.group_chat_id' => '-1001234567890',
        ]);
        $plan = $this->makePlan(now()->subDays(10)->toDateString());
        $reader = Reader::create([
            'name' => 'Jane Doe',
            'phone_number' => '+251911111111',
            'chat_id' => '900000011',
        ]);

        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);
        $url = "/api/plans/{$plan->id}/pause";

        $this->patchJson($url, ['paused' => true])
            ->assertOk()
            ->assertJsonPath('notifications.sent', 2)
            ->assertJsonPath('notifications.failed', 0);

        $this->patchJson($url, ['paused' => true])
            ->assertOk()
            ->assertJsonPath('notifications.sent', 0);

        $this->patchJson($url, ['paused' => false])
            ->assertOk()
            ->assertJsonPath('notifications.sent', 2);

        $this->patchJson($url, ['paused' => false])
            ->assertOk()
            ->assertJsonPath('notifications.sent', 0);

        $this->assertSame(2, PlanPauseDelivery::where('recipient_key', (string) $reader->id)->count());
        $this->assertSame(2, PlanPauseDelivery::where('recipient_key', (string) $reader->id)->where('status', 'sent')->count());
        $this->assertSame(2, PlanPauseDelivery::where('recipient_type', 'group')->count());
        Http::assertSentCount(4);
        Http::assertSent(fn ($request) => $request['chat_id'] === '-1001234567890'
            && str_contains($request['text'], 'reading plan is paused'));
    }

    public function test_failed_pause_notification_is_retried_without_resending_successes(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        config([
            'services.telegram.bot_token' => 'test-token',
            'services.telegram.group_chat_id' => null,
        ]);
        $plan = $this->makePlan(now()->subDays(10)->toDateString());
        $reader = Reader::create([
            'name' => 'Jane Doe',
            'phone_number' => '+251911111111',
            'chat_id' => '900000011',
        ]);
        Http::fake([
            'api.telegram.org/*' => Http::sequence()
                ->push(['ok' => false], 400)
                ->push(['ok' => true], 200),
        ]);

        $url = "/api/plans/{$plan->id}/pause";
        $this->patchJson($url, ['paused' => true])
            ->assertOk()
            ->assertJsonPath('notifications.failed', 1);

        $this->patchJson($url, ['paused' => true])
            ->assertOk()
            ->assertJsonPath('notifications.sent', 1)
            ->assertJsonPath('notifications.failed', 0);

        $delivery = PlanPauseDelivery::where('recipient_key', (string) $reader->id)->firstOrFail();
        $this->assertSame('sent', $delivery->status);
        $this->assertSame(2, $delivery->attempts);
        Http::assertSentCount(2);
    }

    public function test_paused_readings_stop_when_a_catching_up_reader_reaches_the_frozen_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20'));
        $plan = $this->makePlan(now()->subDays(2)->toDateString(), 100);
        $orders = collect();

        foreach (range(1, 5) as $chapterNumber) {
            $chapter = BookChapter::create([
                'book' => 'Genesis',
                'chapter_number' => $chapterNumber,
                'num_verses' => 60,
            ]);
            $orders->push(Order::create([
                'plan_id' => $plan->id,
                'chapter_id' => $chapter->id,
            ]));
        }

        $behind = Reader::create([
            'name' => 'Behind',
            'phone_number' => '+251911111111',
        ]);
        $onTrack = Reader::create([
            'name' => 'On Track',
            'phone_number' => '+251922222222',
        ]);
        $behind->studyDays()->create(['last_studied_chapter_id' => $orders[1]->chapter_id]);
        $onTrack->studyDays()->create(['last_studied_chapter_id' => $orders[3]->chapter_id]);
        $plan->pauses()->create(['start_date' => today()->toDateString()]);

        $behindUrl = "/api/readers/{$behind->id}/plans/{$plan->id}";
        $this->getJson("{$behindUrl}/daily-readings")
            ->assertOk()
            ->assertJsonPath('plan_paused', true)
            ->assertJsonPath('is_catch_up_mode', true)
            ->assertJsonPath('chapters_count', 2);

        $this->getJson("/api/readers/{$onTrack->id}/plans/{$plan->id}/daily-readings")
            ->assertOk()
            ->assertJsonPath('plan_paused', true)
            ->assertJsonPath('is_catch_up_mode', false)
            ->assertJsonPath('chapters_count', 0);

        $this->postJson("{$behindUrl}/save-progress", ['chapter_id' => $orders[4]->chapter_id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('chapter_id');

        $this->postJson("{$behindUrl}/save-progress", ['chapter_id' => $orders[3]->chapter_id])
            ->assertOk();

        $this->getJson("{$behindUrl}/daily-readings")
            ->assertOk()
            ->assertJsonPath('is_catch_up_mode', false)
            ->assertJsonPath('chapters_count', 0);

        $this->getJson("{$behindUrl}/next-reading?after_order_id={$orders[3]->id}")
            ->assertUnprocessable();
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
