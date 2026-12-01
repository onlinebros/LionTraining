<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Money in (an order's operations line) or out (an expense paid) of the
 * operations reserve.
 */
class OperationsReserveEntry extends Model
{
    protected $fillable = [
        'type', 'amount', 'vendor_lead_id', 'operating_expense_id',
        'description', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function vendorLead()
    {
        return $this->belongsTo(VendorLead::class);
    }

    public function expense()
    {
        return $this->belongsTo(OperatingExpense::class, 'operating_expense_id');
    }

    public function scopeActive($query): void
    {
        $query->where('status', 'active');
    }
}
