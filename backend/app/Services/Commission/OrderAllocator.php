<?php

namespace App\Services\Commission;

use App\Models\CommissionAllocation;
use App\Models\CommissionLedger;
use App\Models\CommissionOrderAudit;
use App\Models\PromotionAward;
use App\Models\User;
use App\Models\VendorLead;
use App\Support\Vendors;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Writes how one vendor order's share is divided under the commission plan.
 *
 * The split itself (who is in which line, and why) is worked out by the plan's
 * rules and handed in as lines; this class checks it and records it. Every
 * person's line becomes a pending ledger credit, held until the vendor pays us
 * and the run is approved. The operations line goes to the operations reserve.
 *
 * Checks before anything is written:
 *   - the order has converted and has no active allocation yet;
 *   - the lines plus the order's launch-special places add up to our share,
 *     to the cent;
 *   - the flat 10% credit raised before the plan (if any) was never approved
 *     or paid, so it can be deleted. The owners never meant to pay it
 *     (2026-11-25): it is removed outright, not kept as a voided line.
 */
class OrderAllocator
{
    public function __construct(private readonly OperationsReserve $reserve) {}

    /**
     * `$evidence` is what the split was worked out from (lineups at the minute
     * of the order, the upline walked, why each pay field went where it did).
     * It is frozen alongside the split, in the same transaction.
     *
     * @param  list<array{line:string, payee_id?:?int, amount:float|int|string, reason?:?string}>  $lines
     * @param  array<string,mixed>|null  $evidence
     * @return list<CommissionAllocation>
     */
    public function allocate(VendorLead $lead, array $lines, string $rule, ?User $actor = null, ?array $evidence = null): array
    {
        return DB::transaction(function () use ($lead, $lines, $rule, $actor, $evidence) {
            $lead = VendorLead::lockForUpdate()->findOrFail($lead->id);
            $plan = $this->check($lead, $lines);

            $clawbackDays = Vendors::clawbackDays((string) $lead->vendor);
            $until = $clawbackDays > 0
                ? Carbon::parse($lead->converted_at ?? now())->addDays($clawbackDays)->toDateString()
                : null;

            $written = [];
            $direct = null;

            foreach ($lines as $line) {
                $amount = round((float) $line['amount'], 4);
                $label = CommissionAllocation::LINES[$line['line']];
                $ledger = null;

                if ($line['line'] === CommissionAllocation::LINE_OPERATIONS) {
                    $this->reserve->creditOrder($lead, $amount, $actor);
                } else {
                    $ledger = CommissionLedger::create([
                        'earner_id'   => $line['payee_id'],
                        'source_type' => VendorLead::class,
                        'source_id'   => $lead->id,
                        'type'        => 'credit',
                        'amount'      => $amount,
                        'status'      => 'pending',
                        'clawback_eligible_until' => $until,
                        'notes'       => sprintf('%s order %s · %s%s', $lead->vendorName(), $lead->public_ref, $label,
                            filled($line['reason'] ?? null) ? ' · '.$line['reason'] : ''),
                        'created_by'  => $actor?->id,
                    ]);
                    $direct ??= $line['line'] === 'direct' ? $ledger : null;
                }

                $written[] = CommissionAllocation::create([
                    'vendor_lead_id'       => $lead->id,
                    'line'                 => $line['line'],
                    'payee_id'             => $line['payee_id'] ?? null,
                    'amount'               => $amount,
                    'reason'               => $line['reason'] ?? null,
                    'rule'                 => $rule,
                    'commission_ledger_id' => $ledger?->id,
                    'created_by'           => $actor?->id,
                ]);
            }

            // The column means "commission has been raised on this order": it
            // keeps the flat-rate path and attribution changes from acting again.
            $first = $direct ?? collect($written)->first(fn ($a) => $a->commission_ledger_id)?->ledger;
            $lead->forceFill(['commission_ledger_id' => $first?->id])->save();

            if ($plan['legacy'] !== null) {
                Log::info('Deleted the flat 10% credit replaced by the commission plan split', [
                    'lead' => $lead->public_ref, 'ledger' => $plan['legacy']->id,
                    'earner' => $plan['legacy']->earner_id, 'amount' => (string) $plan['legacy']->amount,
                    'status' => $plan['legacy']->status, 'rule' => $rule,
                ]);
                $plan['legacy']->delete();
            }

            if ($evidence !== null) {
                CommissionOrderAudit::create([
                    'vendor_lead_id' => $lead->id,
                    'rule'           => $rule,
                    'evidence'       => $evidence,
                    'created_by'     => $actor?->id,
                ]);
            }

            return $written;
        });
    }

    /**
     * Everything allocate() would refuse, without writing. Empty = it would go through.
     *
     * @param  list<array<string,mixed>>  $lines
     * @return list<string>
     */
    public function problems(VendorLead $lead, array $lines): array
    {
        try {
            $this->check($lead, $lines);
        } catch (RuntimeException $e) {
            return [$e->getMessage()];
        }

        return [];
    }

    /** The flat 10% credit this order would delete, if any. */
    public function legacyCredit(VendorLead $lead): ?CommissionLedger
    {
        if ($lead->commission_ledger_id === null) {
            return null;
        }

        $mine = CommissionAllocation::where('commission_ledger_id', $lead->commission_ledger_id)->exists();
        $award = PromotionAward::where('commission_ledger_id', $lead->commission_ledger_id)->exists();

        return $mine || $award ? null : CommissionLedger::find($lead->commission_ledger_id);
    }

    /**
     * The vendor refunded the order. Pending credits are voided; one already
     * approved or paid is logged for the clawback workflow, as for the flat rate.
     */
    public function voidForRefund(VendorLead $lead): void
    {
        $allocations = CommissionAllocation::active()->where('vendor_lead_id', $lead->id)->with('ledger')->get();

        foreach ($allocations as $allocation) {
            $ledger = $allocation->ledger;

            if ($ledger !== null && $ledger->status === 'pending') {
                $ledger->forceFill([
                    'status' => 'voided',
                    'notes'  => trim((string) $ledger->notes."\nVoided: vendor refunded {$lead->public_ref}."),
                ])->save();
            } elseif ($ledger !== null && $ledger->status !== 'voided') {
                Log::warning('Vendor refund on an already-approved plan commission — clawback required', [
                    'lead' => $lead->public_ref, 'ledger' => $ledger->id, 'line' => $allocation->line,
                ]);
            }

            $allocation->forceFill(['status' => 'voided', 'voided_at' => now()])->save();
        }

        if ($allocations->isNotEmpty()) {
            $this->reserve->voidOrder($lead);
        }
    }

    /**
     * @param  list<array<string,mixed>>  $lines
     * @return array{legacy:?CommissionLedger}
     */
    private function check(VendorLead $lead, array $lines): array
    {
        if (! $lead->isConverted()) {
            throw new RuntimeException("Order {$lead->public_ref} has not converted.");
        }

        if (CommissionAllocation::active()->where('vendor_lead_id', $lead->id)->exists()) {
            throw new RuntimeException("Order {$lead->public_ref} is already allocated.");
        }

        $total = 0.0;
        foreach ($lines as $i => $line) {
            $key = $line['line'] ?? null;
            if (! isset(CommissionAllocation::LINES[$key])) {
                throw new RuntimeException("Line {$i} of {$lead->public_ref}: unknown line '{$key}'.");
            }
            if ((float) $line['amount'] <= 0) {
                throw new RuntimeException("Line {$i} of {$lead->public_ref}: amount must be above zero.");
            }
            if ($key !== CommissionAllocation::LINE_OPERATIONS) {
                $payee = isset($line['payee_id']) ? User::find($line['payee_id']) : null;
                if ($payee === null) {
                    throw new RuntimeException("Line {$i} of {$lead->public_ref} ({$key}): payee not found.");
                }
                if ($payee->isHolding() || $payee->isMerged()) {
                    throw new RuntimeException("Line {$i} of {$lead->public_ref} ({$key}): {$payee->name} is an unclaimed or merged position and cannot earn.");
                }
            }
            $total += round((float) $line['amount'], 2);
        }

        $launch = (float) PromotionAward::active()
            ->where('vendor_lead_id', $lead->id)
            ->where('kind', PromotionAward::KIND_PLACE)
            ->sum('amount');

        $share = round(((int) $lead->our_share_amount) / 100, 2);
        if ($share <= 0) {
            throw new RuntimeException("Order {$lead->public_ref} has no recorded share to divide.");
        }
        $split = round($total + $launch, 2);
        if (abs($split - $share) > 0.001) {
            throw new RuntimeException(sprintf(
                'Order %s: the lines (%s) plus launch special (%s) come to %s, not our share of %s.',
                $lead->public_ref, number_format($total, 2), number_format($launch, 2), number_format($split, 2), number_format($share, 2),
            ));
        }

        $legacy = $this->legacyCredit($lead);
        if ($legacy !== null && ($legacy->payout_id !== null || ! in_array($legacy->status, ['pending', 'voided'], true))) {
            throw new RuntimeException(sprintf(
                'Order %s: the earlier credit #%d is %s. Claw it back before re-allocating.',
                $lead->public_ref, $legacy->id, $legacy->payout_id !== null ? 'in a payout' : $legacy->status,
            ));
        }
        if ($legacy !== null && $legacy->clawback()->exists()) {
            throw new RuntimeException(sprintf('Order %s: the earlier credit #%d has a clawback against it.', $lead->public_ref, $legacy->id));
        }

        return ['legacy' => $legacy];
    }
}
