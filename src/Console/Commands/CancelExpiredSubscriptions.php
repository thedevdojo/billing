<?php

namespace Devdojo\Billing\Console\Commands;

use Carbon\Carbon;
use Devdojo\Billing\Models\Subscription;
use Illuminate\Console\Command;

class CancelExpiredSubscriptions extends Command
{
    protected $signature = 'subscriptions:cancel-expired';

    protected $description = 'Cancel subscriptions that have expired';

    public function __construct()
    {
        parent::__construct();
    }

    public function handle(): void
    {
        $now = Carbon::now();

        // Find subscriptions where ends_at is past the current date and status is active
        $subscriptions = Subscription::where('status', 'active')
            ->where('ends_at', '<', $now)
            ->get();

        foreach ($subscriptions as $subscription) {
            $subscription->cancel();
            $subscription->user->clearUserCache();
            $this->info('Subscription ID '.$subscription->id.' has been cancelled.');
        }

        $this->info('Checked all subscriptions.');
    }
}
