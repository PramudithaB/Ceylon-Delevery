<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In Warehouse → Shipping, and Admin delete.
 *
 * - Who confirmed the label print (and when: printed_at), who scanned the item into Shipping and when.
 * - Delete is a soft delete: the item and its history stay, it just leaves every list. Its order
 *   number is moved to deleted_order_number so the order can be entered again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_units', function (Blueprint $table) {
            $table->foreignId('print_confirmed_by')->nullable()->after('printed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('shipped_at')->nullable()->after('dispatched_at');
            $table->foreignId('shipped_by')->nullable()->after('shipped_at')->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('deleted_order_number', 50)->nullable();

            $table->index(['status', 'shipped_at']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_units', function (Blueprint $table) {
            $table->dropIndex(['status', 'shipped_at']);
            $table->dropConstrainedForeignId('print_confirmed_by');
            $table->dropConstrainedForeignId('shipped_by');
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropSoftDeletes();
            $table->dropColumn(['shipped_at', 'deleted_order_number']);
        });
    }
};
