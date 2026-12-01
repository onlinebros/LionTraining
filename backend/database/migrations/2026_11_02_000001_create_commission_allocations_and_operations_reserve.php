<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * How one vendor order's share is divided under the commission plan.
         *
         * One row per line of the split: direct, unilevel levels, pay fields, an
         * owner's share of the pool, and the operations reserve. Lines paid to a
         * person are backed by a commission ledger credit, which is what payouts
         * pay; the operations line is backed by an operations reserve entry.
         * The launch special is not here: PromotionBonuses keeps its own rows.
         *
         * `reason` is written for the member reading their statement, e.g.
         * "Martin Dessureault is #3 of 9 in your lineup".
         */
        Schema::create('commission_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_lead_id')->constrained('vendor_leads')->restrictOnDelete();
            // direct | unilevel_1..3 | pay_field_1..5 | owner_share | operations
            $table->string('line', 24);
            $table->foreignId('payee_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 15, 4);
            $table->string('reason', 500)->nullable();
            // Which version of the rules produced this split.
            $table->string('rule', 64);
            $table->foreignId('commission_ledger_id')->nullable()->constrained('commission_ledger')->nullOnDelete();
            // active | voided
            $table->string('status', 16)->default('active');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vendor_lead_id', 'status']);
            $table->index(['payee_id', 'status']);
        });

        /*
         * Company expenses, and who is owed for fronting them.
         *
         * `reimburse_to_id` (or `reimburse_to_name`, for someone without an
         * account) is the person the money goes back to. An expense the company
         * paid directly has neither and is recorded as already settled.
         */
        Schema::create('operating_expenses', function (Blueprint $table) {
            $table->id();
            $table->date('incurred_on');
            $table->string('description', 255);
            $table->string('vendor', 120)->nullable();
            $table->string('category', 60)->nullable();
            $table->decimal('amount', 15, 2);
            $table->foreignId('reimburse_to_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reimburse_to_name', 120)->nullable();
            // owed | reimbursed | company_paid | void
            $table->string('status', 16)->default('owed');
            $table->date('reimbursed_on')->nullable();
            $table->string('reimbursement_method', 60)->nullable();
            $table->string('reimbursement_reference', 120)->nullable();
            $table->string('receipt_reference', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        /*
         * Money in and out of the operations reserve.
         *
         * In: the operations line of each order (vendor_lead_id). Out: an expense
         * reimbursed or paid from the reserve (operating_expense_id). Never
         * distributed to owners. Balance = credits − debits.
         */
        Schema::create('operations_reserve_entries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 8); // credit | debit
            $table->decimal('amount', 15, 2);
            $table->foreignId('vendor_lead_id')->nullable()->constrained('vendor_leads')->restrictOnDelete();
            $table->foreignId('operating_expense_id')->nullable()->constrained('operating_expenses')->restrictOnDelete();
            $table->string('description', 255);
            // active | voided (a refunded order's credit, a reversed reimbursement)
            $table->string('status', 16)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_reserve_entries');
        Schema::dropIfExists('operating_expenses');
        Schema::dropIfExists('commission_allocations');
    }
};
