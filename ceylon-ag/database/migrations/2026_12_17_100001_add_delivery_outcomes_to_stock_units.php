<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery outcomes from Shipping: RETURNED, RESCHEDULED or DELIVERED. When and by which
 * Admin each was recorded. Every change is also in stock_movements (status history).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_units', function (Blueprint $table) {
            $table->timestamp('returned_at')->nullable()->after('shipped_by');
            $table->foreignId('returned_by')->nullable()->after('returned_at')->constrained('users')->nullOnDelete();
            $table->timestamp('rescheduled_at')->nullable()->after('returned_by');
            $table->foreignId('rescheduled_by')->nullable()->after('rescheduled_at')->constrained('users')->nullOnDelete();
            $table->timestamp('delivered_at')->nullable()->after('rescheduled_by');
            $table->foreignId('delivered_by')->nullable()->after('delivered_at')->constrained('users')->nullOnDelete();

            $table->index(['status', 'returned_at']);
            $table->index(['status', 'rescheduled_at']);
            $table->index(['status', 'delivered_at']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_units', function (Blueprint $table) {
            $table->dropIndex(['status', 'returned_at']);
            $table->dropIndex(['status', 'rescheduled_at']);
            $table->dropIndex(['status', 'delivered_at']);
            $table->dropConstrainedForeignId('returned_by');
            $table->dropConstrainedForeignId('rescheduled_by');
            $table->dropConstrainedForeignId('delivered_by');
            $table->dropColumn(['returned_at', 'rescheduled_at', 'delivered_at']);
        });
    }
};
