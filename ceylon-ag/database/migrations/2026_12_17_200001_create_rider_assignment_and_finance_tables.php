<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riders (Delivery Man accounts), parcel assignment and finance for order parcels (stock_units).
 * Additive only: no existing column or row is changed or removed.
 *
 *   stock_units          + rider_id / assigned_at / assigned_by: the rider responsible now
 *                        + outcome_remark: the rider's remark on Returned / Rescheduled
 *   rider_assignments    every assignment ever made (a reassignment ends the previous one)
 *   cod_collections      money taken from the customer for a delivered parcel (one active per parcel)
 *   rider_settlements    money a rider hands over to the company
 *   rider_adjustments    audited corrections to what a rider owes (never edited, only reversed)
 *
 * Totals are always calculated from these rows; nothing stores an editable total.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_units', function (Blueprint $table) {
            $table->foreignId('rider_id')->nullable()->after('shipped_by')->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable()->after('rider_id');
            $table->foreignId('assigned_by')->nullable()->after('assigned_at')->constrained('users')->nullOnDelete();
            $table->text('outcome_remark')->nullable()->after('delivered_by');
            $table->index(['rider_id', 'status']);
        });

        Schema::create('rider_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('rider_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->string('status_at_assignment', 30);
            $table->string('source', 20); // warehouse_scan | reassign
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('end_reason', 30)->nullable(); // reassigned
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['rider_id', 'assigned_at']);
            $table->index(['stock_unit_id', 'ended_at']);
            $table->index('assigned_at');
        });

        Schema::create('rider_settlements', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique();
            $table->foreignId('rider_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 20);
            $table->string('payment_reference', 100)->nullable();
            $table->text('remarks')->nullable();
            // What the rider owed just before and after: a snapshot for the receipt, never used for totals.
            $table->decimal('balance_before', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->string('status', 20)->default('received')->index(); // received | voided
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at')->useCurrent();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->timestamps();

            $table->index(['rider_id', 'received_at']);
            $table->index('received_at');
        });

        Schema::create('cod_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('rider_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->decimal('expected_amount', 12, 2);
            $table->decimal('collected_amount', 12, 2);
            $table->decimal('difference', 12, 2); // collected − expected
            $table->string('payment_method', 20)->index();
            $table->string('payment_reference', 100)->nullable();
            // collected (cash/other, held by the rider) | pending_verification | verified | rejected | voided
            $table->string('status', 24)->index();
            // = stock_unit_id while this is the parcel's active collection, NULL once rejected or voided:
            // the database itself allows only one active collection per parcel.
            $table->unsignedBigInteger('active_key')->nullable()->unique();
            $table->string('review_status', 16)->nullable()->index(); // pending | approved | rejected (when difference ≠ 0)
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_note', 255)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('collected_at')->useCurrent();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->text('remarks')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->timestamps();

            $table->index(['rider_id', 'collected_at']);
            $table->index(['stock_unit_id', 'status']);
            $table->index('collected_at');
        });

        Schema::create('rider_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rider_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('stock_unit_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('cod_collection_id')->nullable()->constrained()->restrictOnDelete();
            // Positive: the rider owes more. Negative: the rider owes less.
            $table->decimal('amount', 12, 2);
            $table->string('type', 30); // shortfall_charged | manual | reversal
            $table->string('reason', 255);
            $table->foreignId('reverses_id')->nullable()->constrained('rider_adjustments')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['rider_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_adjustments');
        Schema::dropIfExists('cod_collections');
        Schema::dropIfExists('rider_settlements');
        Schema::dropIfExists('rider_assignments');

        Schema::table('stock_units', function (Blueprint $table) {
            $table->dropIndex(['rider_id', 'status']);
            $table->dropConstrainedForeignId('rider_id');
            $table->dropConstrainedForeignId('assigned_by');
            $table->dropColumn(['assigned_at', 'outcome_remark']);
        });
    }
};
