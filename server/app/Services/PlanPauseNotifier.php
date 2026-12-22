<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\PlanPause;
use App\Models\PlanPauseDelivery;
use App\Models\Reader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class PlanPauseNotifier
{
    /**
     * Notify reachable readers and the configured group, retrying only failed
     * deliveries for this pause event.
     *
     * @return array{sent: int, failed: int}
     */
    public function notify(PlanPause $pause, string $event): array
    {
        if (! in_array($event, ['paused', 'resumed'], true)) {
            throw new \InvalidArgumentException('Unsupported plan pause notification event.');
        }

        if ($event === 'resumed') {
            $pause->deliveries()
                ->where('event', 'paused')
                ->whereIn('status', ['pending', 'failed', 'sending'])
                ->update(['status' => 'superseded', 'error' => null]);
        }

        $recipients = Reader::query()
            ->whereNotNull('chat_id')
            ->orderBy('id')
            ->get(['id', 'chat_id']);

        foreach ($recipients as $reader) {
            $pause->deliveries()->firstOrCreate(
                [
                    'event' => $event,
                    'recipient_type' => 'reader',
                    'recipient_key' => (string) $reader->id,
                ],
                [
                    'chat_id' => (string) $reader->chat_id,
                    'status' => 'pending',
                ],
            );
        }

        $groupChatId = config('services.telegram.group_chat_id');
        if ($groupChatId) {
            $pause->deliveries()->firstOrCreate(
                [
                    'event' => $event,
                    'recipient_type' => 'group',
                    'recipient_key' => (string) $groupChatId,
                ],
                [
                    'chat_id' => (string) $groupChatId,
                    'status' => 'pending',
                ],
            );
        }

        return $this->sendPending($pause, $event);
    }

    /**
     * Retry notices that were not delivered for any pause belonging to a plan.
     *
     * @return array{sent: int, failed: int}
     */
    public function retryPendingForPlan(Plan $plan): array
    {
        $sent = 0;
        $failed = 0;

        foreach ($plan->pauses()->get() as $pause) {
            foreach (['paused', 'resumed'] as $event) {
                $result = $this->sendPending($pause, $event);
                $sent += $result['sent'];
                $failed += $result['failed'];
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * @return array{sent: int, failed: int}
     */
    private function sendPending(PlanPause $pause, string $event): array
    {
        $botToken = config('services.telegram.bot_token');
        if (! $botToken) {
            $pending = $pause->deliveries()
                ->where('event', $event)
                ->whereIn('status', ['pending', 'failed'])
                ->get();

            foreach ($pending as $delivery) {
                $delivery->update([
                    'status' => 'failed',
                    'error' => 'Telegram bot token is not configured.',
                ]);
            }

            if ($pending->isNotEmpty()) {
                Log::error('Plan pause notifications failed: Telegram bot token is not configured.', [
                    'plan_pause_id' => $pause->id,
                    'event' => $event,
                    'failed' => $pending->count(),
                ]);
            }

            return ['sent' => 0, 'failed' => $pending->count()];
        }

        $sent = 0;
        $failed = 0;
        $deliveries = $pause->deliveries()
            ->where('event', $event)
            ->where(function ($query): void {
                $query->whereIn('status', ['pending', 'failed'])
                    ->orWhere(function ($query): void {
                        $query->where('status', 'sending')
                            ->where('claimed_at', '<', now()->subMinutes(2));
                    });
            })
            ->orderBy('id')
            ->get();

        foreach ($deliveries as $delivery) {
            $claimed = PlanPauseDelivery::query()
                ->whereKey($delivery->id)
                ->where(function ($query): void {
                    $query->whereIn('status', ['pending', 'failed'])
                        ->orWhere(function ($query): void {
                            $query->where('status', 'sending')
                                ->where('claimed_at', '<', now()->subMinutes(2));
                        });
                })
                ->update([
                    'status' => 'sending',
                    'attempts' => DB::raw('attempts + 1'),
                    'claimed_at' => now(),
                    'error' => null,
                    'updated_at' => now(),
                ]);

            if ($claimed === 0) {
                continue;
            }

            try {
                $response = Http::connectTimeout(3)
                    ->timeout(10)
                    ->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                        'chat_id' => $delivery->chat_id,
                        'text' => $this->message($event, $delivery->recipient_type),
                    ]);

                if (! $response->successful()) {
                    $delivery->update([
                        'status' => 'failed',
                        'error' => "Telegram responded with HTTP {$response->status()}.",
                    ]);
                    $failed++;

                    Log::error('Plan pause notification was rejected by Telegram.', [
                        'plan_pause_id' => $pause->id,
                        'event' => $event,
                        'recipient_type' => $delivery->recipient_type,
                        'recipient_key' => $delivery->recipient_key,
                        'status' => $response->status(),
                    ]);

                    continue;
                }

                $delivery->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'error' => null,
                ]);
                $sent++;
            } catch (Throwable $exception) {
                $delivery->update([
                    'status' => 'failed',
                    'error' => 'Telegram request failed.',
                ]);
                $failed++;

                Log::error('Plan pause notification request failed.', [
                    'plan_pause_id' => $pause->id,
                    'event' => $event,
                    'recipient_type' => $delivery->recipient_type,
                    'recipient_key' => $delivery->recipient_key,
                    'exception' => $exception::class,
                ]);
            } finally {
                // Stay below Telegram's shared sendMessage rate limit.
                usleep(50000);
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    private function message(string $event, string $recipientType): string
    {
        if ($event === 'paused') {
            return $recipientType === 'group'
                ? 'The reading plan is paused. The daily group reading will resume when the plan restarts. Readers who are behind may continue catching up individually.'
                : 'The reading plan is paused. If you are behind, you can continue catching up to the current plan day. New readings for readers who are up to date will resume when the plan restarts.';
        }

        return $recipientType === 'group'
            ? 'The reading plan has resumed. Daily group readings will continue from the current plan day.'
            : 'The reading plan has resumed. Your readings will continue from the current plan day.';
    }
}
