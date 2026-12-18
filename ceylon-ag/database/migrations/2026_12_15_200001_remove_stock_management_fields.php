<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Item registration only: no stock quantities, stock levels, stock value or suppliers.
 *
 * Every uploaded record is now one item with its own Item ID, Waybill ID and barcode,
 * so the per-row quantity and every price/value column go, as do suppliers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['stock_quantity', 'minimum_stock']);
        });

        Schema::table('stock_import_rows', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
        Schema::table('stock_import_rows', function (Blueprint $table) {
            $table->dropColumn(['quantity', 'unit_price', 'supplier_name']);
        });

        Schema::table('stock_units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
        Schema::table('stock_units', function (Blueprint $table) {
            $table->dropColumn('unit_price');
        });

        Schema::table('stock_import_batches', function (Blueprint $table) {
            $table->dropColumn('total_value');
        });

        Schema::table('api_stock_sync_items', function (Blueprint $table) {
            $table->dropColumn('quantity');
        });

        Schema::dropIfExists('suppliers');
    }

    public function down(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('contact_name')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->unsignedInteger('minimum_stock')->default(0);
        });

        Schema::table('stock_import_rows', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->nullable();
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->string('supplier_name')->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('stock_units', function (Blueprint $table) {
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('stock_import_batches', function (Blueprint $table) {
            $table->decimal('total_value', 14, 2)->default(0);
        });

        Schema::table('api_stock_sync_items', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->default(0);
        });
    }
};
