<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_man_settlements', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->unique();
            $table->foreignId('delivery_man_id')->constrained('users')->restrictOnDelete();
            // Sum of the linked cash payments, worked out by the system.
            $table->decimal('expected_amount', 12, 2);
            // What the Delivery Man says they are handing over.
            $table->decimal('declared_amount', 12, 2);
            // What the Admin counted on verification.
            $table->decimal('received_amount', 12, 2)->nullable();
            $table->string('status', 20)->default('submitted')->index();
            $table->timestamp('submitted_at')->useCurrent(); // explicit default: stops MySQL/MariaDB adding ON UPDATE CURRENT_TIMESTAMP
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamps();

            $table->index(['delivery_man_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_man_settlements');
    }
};
