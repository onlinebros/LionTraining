<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CommissionAllocation;
use App\Models\CommissionOrderAudit;
use App\Models\PromotionAward;
use App\Models\VendorLead;
use App\Services\Commission\OperationsReserve;

/**
 * Who is owed what from vendor orders under the commission plan: per person,
 * and per order line by line, with each order's audit trail. Read-only;
 * super admins only.
 */
class CommissionAllocationController extends Controller
{
    public function index(OperationsReserve $reserve)
    {
        $leads = VendorLead::query()
            ->whereIn('status', [VendorLead::STATUS_CONVERTED, VendorLead::STATUS_REFUNDED])
            ->orderBy('converted_at')
            ->get();

        $allocations = CommissionAllocation::with(['payee', 'ledger'])
            ->whereIn('vendor_lead_id', $leads->pluck('id'))
            ->orderBy('id')->get()->groupBy('vendor_lead_id');

        $launch = PromotionAward::with(['earner', 'ledger'])->active()
            ->where('kind', PromotionAward::KIND_PLACE)
            ->whereIn('vendor_lead_id', $leads->pluck('id'))
            ->get()->groupBy('vendor_lead_id');

        $people = [];
        $add = function ($user, string $column, float $amount, ?string $status) use (&$people) {
            $p = &$people[$user->id];
            $p ??= ['name' => $user->name, 'direct' => 0, 'unilevel' => 0, 'pay_fields' => 0, 'launch' => 0, 'owner_share' => 0, 'total' => 0, 'statuses' => []];
            $p[$column] += $amount;
            $p['total'] += $amount;
            $p['statuses'][$status ?? 'pending'] = true;
        };

        $totals = ['share' => 0, 'members' => 0, 'owners' => 0, 'launch' => 0, 'operations' => 0];
        foreach ($leads as $lead) {
            if ($lead->status !== VendorLead::STATUS_CONVERTED) {
                continue;
            }
            $totals['share'] += $lead->our_share_amount / 100;
            foreach ($allocations->get($lead->id, collect())->where('status', 'active') as $a) {
                $amount = (float) $a->amount;
                if ($a->line === CommissionAllocation::LINE_OPERATIONS) {
                    $totals['operations'] += $amount;

                    continue;
                }
                $column = match (true) {
                    $a->line === 'direct'                       => 'direct',
                    str_starts_with($a->line, 'unilevel_')      => 'unilevel',
                    str_starts_with($a->line, 'pay_field_')     => 'pay_fields',
                    default                                     => 'owner_share',
                };
                $totals[$column === 'owner_share' ? 'owners' : 'members'] += $amount;
                $add($a->payee, $column, $amount, $a->ledger?->status);
            }
            foreach ($launch->get($lead->id, collect()) as $award) {
                $totals['launch'] += (float) $award->amount;
                $add($award->earner, 'launch', (float) $award->amount, $award->ledger?->status);
            }
        }
        uasort($people, fn ($a, $b) => $b['total'] <=> $a['total']);

        return view('admin.commissions.allocations.index', [
            'leads'       => $leads,
            'allocations' => $allocations,
            'launch'      => $launch,
            'people'      => $people,
            'totals'      => $totals,
            'reserve'     => $reserve->summary(),
            'unallocated' => $leads->filter(fn ($l) => $l->status === VendorLead::STATUS_CONVERTED
                && ! $allocations->get($l->id, collect())->contains('status', 'active')),
        ]);
    }

    /** One order's audit trail: the evidence its split was worked out from. */
    public function show(VendorLead $vendorLead)
    {
        return view('admin.commissions.allocations.show', [
            'lead'        => $vendorLead,
            'audit'       => CommissionOrderAudit::with('createdBy')->where('vendor_lead_id', $vendorLead->id)->latest('id')->first(),
            'allocations' => CommissionAllocation::with(['payee', 'ledger', 'createdBy'])->where('vendor_lead_id', $vendorLead->id)->orderBy('id')->get(),
            'launch'      => PromotionAward::with(['earner', 'ledger'])->active()->where('kind', PromotionAward::KIND_PLACE)->where('vendor_lead_id', $vendorLead->id)->get(),
        ]);
    }
}
