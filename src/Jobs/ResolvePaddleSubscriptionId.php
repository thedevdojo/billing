<?php

namespace Devdojo\Billing\Jobs;

use Devdojo\Billing\Actions\Paddle\AddSubscriptionIdFromTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Paddle creates the subscription a beat after the transaction settles, so
 * right after checkout the transaction may not carry a subscription id yet.
 * This job backfills it with queue-level retries and backoff — replacing
 * the old in-request sleep() poll that held the checkout request hostage
 * for up to 15 seconds.
 */
class ResolvePaddleSubscriptionId implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Attempts before giving up (the Update screen can re-trigger later). */
    public int $tries = 8;

    public function __construct(public string $transactionId) {}

    /** @return array<int, int> seconds before each retry */
    public function backoff(): array
    {
        return [3, 5, 10, 20, 30, 60, 120];
    }

    public function handle(): void
    {
        $subscription = app(AddSubscriptionIdFromTransaction::class)($this->transactionId);

        if ($subscription !== null) {
            return;
        }

        if ($this->attempts() >= $this->tries) {
            Log::warning("Gave up resolving the Paddle subscription id for transaction [{$this->transactionId}] after {$this->tries} attempts.");

            return;
        }

        $this->release($this->backoff()[$this->attempts() - 1] ?? 120);
    }
}
