<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A company expense, and who is owed for fronting it.
 *
 * @see \App\Services\Commission\OperationsReserve
 */
class OperatingExpense extends Model
{
    public const STATUS_OWED         = 'owed';
    public const STATUS_REIMBURSED   = 'reimbursed';
    public const STATUS_COMPANY_PAID = 'company_paid';
    public const STATUS_VOID         = 'void';

    protected $fillable = [
        'incurred_on', 'description', 'vendor', 'category', 'amount',
        'reimburse_to_id', 'reimburse_to_name', 'status', 'reimbursed_on',
        'reimbursement_method', 'reimbursement_reference', 'receipt_reference',
        'notes', 'created_by', 'settled_by',
    ];

    protected function casts(): array
    {
        return [
            'incurred_on'   => 'date',
            'reimbursed_on' => 'date',
            'amount'        => 'decimal:2',
        ];
    }

    public function reimburseTo()
    {
        return $this->belongsTo(User::class, 'reimburse_to_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function settledBy()
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    /** Who the money goes back to, for display. */
    public function owedToName(): ?string
    {
        return $this->reimburseTo?->name ?? $this->reimburse_to_name;
    }

    public function isOwed(): bool
    {
        return $this->status === self::STATUS_OWED;
    }
}
