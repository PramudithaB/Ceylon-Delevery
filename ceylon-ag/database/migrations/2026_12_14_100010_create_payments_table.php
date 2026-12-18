<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parcel_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20)->index();
            // Bank transfer / online reference. Unique per method to stop the same transfer being recorded twice.
            $table->string('reference', 100)->nullable();
            // Set by the form that records the payment, so a double-submit can't create a second row.
            $table->string('idempotency_key', 64)->unique();
            $table->foreignId('delivery_attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('collected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('settlement_id')->nullable()
                ->constrained('delivery_man_settlements')->nullOnDelete();
            $table->timestamp('received_at')->useCurrent(); // explicit default: stops MySQL/MariaDB adding ON UPDATE CURRENT_TIMESTAMP
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['method', 'reference']);
            $table->index(['collected_by', 'settlement_id']);
            $table->index('received_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
