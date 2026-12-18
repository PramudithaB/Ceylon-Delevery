<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parcels', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_number', 20)->unique();
            $table->string('barcode', 64)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();

            // Delivery details are copied from the customer at creation, so later
            // edits to the customer record never change where a parcel was sent.
            $table->string('recipient_name');
            $table->string('recipient_phone', 20)->index();
            $table->string('recipient_alt_phone', 20)->nullable();
            $table->text('delivery_address');
            $table->string('city', 100)->nullable()->index();
            $table->string('district', 100)->nullable()->index();
            $table->string('postal_code', 10)->nullable();

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('delivery_fee', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('payment_method', 20)->index();
            $table->decimal('cod_amount', 12, 2)->default(0);
            // Kept in step with the payments table; only valid payment records add to it.
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->string('payment_status', 20)->default('unpaid')->index();

            $table->string('status', 30)->default('created');
            $table->text('special_instructions')->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('attempts_count')->default(0);
            $table->timestamp('label_printed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index(['assigned_to', 'status']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcels');
    }
};
