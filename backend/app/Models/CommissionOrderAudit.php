<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The evidence one order's commission split was worked out from, frozen when
 * the split was recorded.
 *
 * @see \App\Services\Commission\OrderAllocator::allocate()
 */
class CommissionOrderAudit extends Model
{
    protected $fillable = ['vendor_lead_id', 'rule', 'evidence', 'created_by'];

    protected function casts(): array
    {
        return ['evidence' => 'array'];
    }

    public function vendorLead()
    {
        return $this->belongsTo(VendorLead::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
