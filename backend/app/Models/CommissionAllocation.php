<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One line of how an order's share is divided under the commission plan.
 *
 * @see \App\Services\Commission\OrderAllocator
 */
class CommissionAllocation extends Model
{
    public const LINE_OPERATIONS  = 'operations';
    public const LINE_OWNER_SHARE = 'owner_share';

    /** Lines in the order they appear on a statement, with their labels. */
    public const LINES = [
        'direct'      => 'Direct',
        'unilevel_1'  => 'Unilevel L1',
        'unilevel_2'  => 'Unilevel L2',
        'unilevel_3'  => 'Unilevel L3',
        'pay_field_1' => 'Pay Field 1',
        'pay_field_2' => 'Pay Field 2',
        'pay_field_3' => 'Pay Field 3',
        'pay_field_4' => 'Pay Field 4',
        'pay_field_5' => 'Pay Field 5',
        'owner_share' => 'Owners\' pool share',
        'operations'  => 'Operations reserve',
    ];

    protected $fillable = [
        'vendor_lead_id', 'line', 'payee_id', 'amount', 'reason', 'rule',
        'commission_ledger_id', 'status', 'voided_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount'    => 'decimal:4',
            'voided_at' => 'datetime',
        ];
    }

    public function vendorLead()
    {
        return $this->belongsTo(VendorLead::class);
    }

    public function payee()
    {
        return $this->belongsTo(User::class, 'payee_id');
    }

    public function ledger()
    {
        return $this->belongsTo(CommissionLedger::class, 'commission_ledger_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function label(): string
    {
        return self::LINES[$this->line] ?? $this->line;
    }

    public function scopeActive($query): void
    {
        $query->where('status', 'active');
    }
}
