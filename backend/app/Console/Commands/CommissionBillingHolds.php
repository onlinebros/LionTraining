<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Services\Stripe\CommissionBillingTrigger;
use Illuminate\Console\Command;
use Stripe\Exception\ApiErrorException;

/**
 * Daily upkeep for "wait for my commissions" holds.
 *
 * Pushes every hold back out before Stripe's two-year trial limit would end it
 * and charge a partner who was promised they would not be charged. It never
 * starts billing: since 2026-12-03 the membership is opt-in only.
 */
class CommissionBillingHolds extends Command
{
    protected $signature = 'billing:commission-holds
                            {--dry-run : Show what would change without calling the provider}';

    protected $description = 'Push commission holds back out so none of them ever reaches a charge';

    public function handle(CommissionBillingTrigger $trigger): int
    {
        $holds = Subscription::query()->commissionHolds()->with('user')->orderBy('id')->get();

        $renewed = 0;
        $failed  = 0;

        foreach ($holds as $subscription) {
            $user = $subscription->user;

            if ($user === null) {
                continue;
            }

            $paid = $trigger->paidTotal($user);

            if ($this->option('dry-run')) {
                $this->line(sprintf(
                    '%s  paid $%.2f  hold ends %s',
                    $user->email,
                    $paid,
                    $subscription->trial_ends_at?->toDateString() ?? '—',
                ));

                continue;
            }

            try {
                if ($trigger->renew($subscription)) {
                    $renewed++;
                }
            } catch (ApiErrorException $e) {
                $failed++;
                $this->error("  Subscription {$subscription->id} ({$user->email}): {$e->getMessage()}");
            }
        }

        if ($this->option('dry-run')) {
            $this->comment("{$holds->count()} hold(s). Dry run — nothing was changed.");

            return self::SUCCESS;
        }

        $this->info("{$holds->count()} hold(s): renewed {$renewed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
