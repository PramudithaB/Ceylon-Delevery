<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parcel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delivery_assignment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('delivery_man_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('attempt_number');
            $table->string('outcome', 20)->index();
            $table->string('failure_reason', 40)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('attempted_at')->useCurrent(); // explicit default: stops MySQL/MariaDB adding ON UPDATE CURRENT_TIMESTAMP
            $table->timestamps();

            $table->unique(['parcel_id', 'attempt_number']);
            $table->index(['delivery_man_id', 'attempted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_attempts');
    }
};
