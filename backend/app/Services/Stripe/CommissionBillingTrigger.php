<?php

namespace App\Services\Stripe;

use App\Models\CommissionPayout;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Upkeep for "wait for my commissions" holds.
 *
 * Until 2026-12-03 a hold started billing once a partner's paid commissions
 * reached the threshold. The owner decided then that nobody is charged for the
 * membership automatically: partners opt in when the training program opens.
 * So nothing here starts billing any more; a hold that still exists is only
 * pushed back out before Stripe's trial limit would end it and charge.
 */
class CommissionBillingTrigger
{
    public function __construct(private readonly BillingService $billing) {}

    /**
     * Commission paid to the partner so far, in dollars.
     *
     * A Stripe transfer that was reversed stays marked paid on the payout, but
     * the partner never kept the money, so it does not count.
     */
    public function paidTotal(User $user): float
    {
        return (float) CommissionPayout::query()
            ->where('earner_id', $user->id)
            ->where('status', 'paid')
            ->where(fn ($q) => $q->whereNull('transfer_status')->orWhere('transfer_status', '!=', 'reversed'))
            ->sum('total_amount');
    }

    public function threshold(): float
    {
        return (float) config('stripe.subscription.commission_threshold', 200);
    }

    /**
     * Push a hold that is getting close to its end back out.
     *
     * @return bool whether it was moved
     */
    public function renew(Subscription $subscription): bool
    {
        $renewWithin = (int) config('stripe.subscription.commission_hold_renew_days', 90);

        if (! $subscription->isCommissionHold()
            || $subscription->trial_ends_at === null
            || $subscription->trial_ends_at->isAfter(now()->addDays($renewWithin))) {
            return false;
        }

        $this->billing->setTrialEnd($subscription, $this->billing->commissionHoldEnd());

        return true;
    }
}
