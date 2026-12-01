<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * The evidence an order's commission split was worked out from, frozen
         * when the split is recorded: the upline walked (and the unclaimed spots
         * skipped), each upline's lineup at the minute the order came in with
         * when every person officially joined, the rotations already applied,
         * and why each pay field went where it did. Never edited afterwards, so
         * the split can be explained later even after people join or claim.
         */
        Schema::create('commission_order_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_lead_id')->constrained('vendor_leads')->restrictOnDelete();
            $table->string('rule', 64);
            $table->jsonb('evidence');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('vendor_lead_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_order_audits');
    }
};
