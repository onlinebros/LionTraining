<?php

namespace App\Services\Commission;

use App\Models\OperatingExpense;
use App\Models\OperationsReserveEntry;
use App\Models\User;
use App\Models\VendorLead;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The operations reserve: the $200 kept from each order to run the company,
 * and the expenses paid out of it.
 *
 * The reserve is never split among owners. An expense someone fronted is
 * "owed" to them until it is reimbursed; reimbursing it takes the money out
 * of the reserve. An expense the company paid directly is recorded already
 * settled, and also comes out of the reserve.
 */
class OperationsReserve
{
    /** @return array{in:float, out:float, balance:float, owed:float, available:float} */
    public function summary(): array
    {
        $sum = fn (string $type) => (float) OperationsReserveEntry::active()->where('type', $type)->sum('amount');
        $in = $sum('credit');
        $out = $sum('debit');
        $owed = (float) OperatingExpense::where('status', OperatingExpense::STATUS_OWED)->sum('amount');

        return [
            'in'        => round($in, 2),
            'out'       => round($out, 2),
            'balance'   => round($in - $out, 2),
            'owed'      => round($owed, 2),
            'available' => round($in - $out - $owed, 2),
        ];
    }

    /** Called by the allocator: an order's operations line goes into the reserve. */
    public function creditOrder(VendorLead $lead, float $amount, ?User $actor = null): OperationsReserveEntry
    {
        return OperationsReserveEntry::create([
            'type'           => 'credit',
            'amount'         => $amount,
            'vendor_lead_id' => $lead->id,
            'description'    => sprintf('Operations line of %s order %s', $lead->vendorName(), $lead->public_ref),
            'created_by'     => $actor?->id,
        ]);
    }

    /** A refunded order's reserve credit no longer counts. */
    public function voidOrder(VendorLead $lead): void
    {
        OperationsReserveEntry::active()
            ->where('type', 'credit')
            ->where('vendor_lead_id', $lead->id)
            ->update(['status' => 'voided']);
    }

    /**
     * Record an expense. With someone to reimburse it is owed to them; without,
     * the company paid it directly and it is taken from the reserve now.
     *
     * @param  array<string,mixed>  $data
     */
    public function recordExpense(array $data, User $actor): OperatingExpense
    {
        return DB::transaction(function () use ($data, $actor) {
            $owedToSomeone = ! empty($data['reimburse_to_id']) || filled($data['reimburse_to_name'] ?? null);

            $expense = OperatingExpense::create([
                'incurred_on'       => $data['incurred_on'],
                'description'       => $data['description'],
                'vendor'            => $data['vendor'] ?? null,
                'category'          => $data['category'] ?? null,
                'amount'            => round((float) $data['amount'], 2),
                'reimburse_to_id'   => $data['reimburse_to_id'] ?? null,
                'reimburse_to_name' => empty($data['reimburse_to_id']) ? ($data['reimburse_to_name'] ?? null) : null,
                'status'            => $owedToSomeone ? OperatingExpense::STATUS_OWED : OperatingExpense::STATUS_COMPANY_PAID,
                'receipt_reference' => $data['receipt_reference'] ?? null,
                'notes'             => $data['notes'] ?? null,
                'created_by'        => $actor->id,
                'settled_by'        => $owedToSomeone ? null : $actor->id,
            ]);

            if (! $owedToSomeone) {
                $this->debit($expense, 'Paid directly by the company', $actor);
            }

            return $expense;
        });
    }

    /** The person who fronted an expense has been paid back. */
    public function reimburse(OperatingExpense $expense, string $method, ?string $reference, ?string $on, User $actor): OperatingExpense
    {
        return DB::transaction(function () use ($expense, $method, $reference, $on, $actor) {
            $expense = OperatingExpense::lockForUpdate()->findOrFail($expense->id);

            if (! $expense->isOwed()) {
                throw new RuntimeException('Only an expense that is still owed can be marked reimbursed.');
            }

            $expense->forceFill([
                'status'                  => OperatingExpense::STATUS_REIMBURSED,
                'reimbursed_on'           => $on ? Carbon::parse($on)->toDateString() : now()->toDateString(),
                'reimbursement_method'    => $method,
                'reimbursement_reference' => $reference,
                'settled_by'              => $actor->id,
            ])->save();

            $this->debit($expense, 'Reimbursed to '.$expense->owedToName(), $actor);

            return $expense;
        });
    }

    /** Entered by mistake: it no longer counts, and anything it took from the reserve goes back. */
    public function void(OperatingExpense $expense, User $actor): OperatingExpense
    {
        return DB::transaction(function () use ($expense, $actor) {
            $expense = OperatingExpense::lockForUpdate()->findOrFail($expense->id);

            OperationsReserveEntry::active()
                ->where('operating_expense_id', $expense->id)
                ->update(['status' => 'voided']);

            $expense->forceFill([
                'status'     => OperatingExpense::STATUS_VOID,
                'notes'      => trim($expense->notes."\nVoided by {$actor->name} on ".now()->toDateString().'.'),
                'settled_by' => $actor->id,
            ])->save();

            return $expense;
        });
    }

    private function debit(OperatingExpense $expense, string $why, User $actor): void
    {
        OperationsReserveEntry::create([
            'type'                 => 'debit',
            'amount'               => $expense->amount,
            'operating_expense_id' => $expense->id,
            'description'          => "{$expense->description} · {$why}",
            'created_by'           => $actor->id,
        ]);
    }
}
