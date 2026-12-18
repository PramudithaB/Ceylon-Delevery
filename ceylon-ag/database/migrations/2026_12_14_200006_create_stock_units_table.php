<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per physical item.
        Schema::create('stock_units', function (Blueprint $table) {
            $table->id();
            // Three permanent identifiers for one physical item, each unique.
            $table->string('unit_code', 20)->unique();      // STOCK-000001
            $table->string('waybill_code', 30)->unique();   // WAY-20261214-000001
            $table->string('barcode', 20)->unique();        // STK00000018 (Code 128)
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('variant', 100)->nullable();
            $table->foreignId('stock_import_batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_import_row_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('batch_number', 100)->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->string('external_reference', 100)->nullable();
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->date('received_date');
            $table->string('status', 30);
            $table->timestamp('printed_at')->nullable();
            $table->unsignedSmallInteger('print_count')->default(0);
            $table->foreignId('parcel_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('allocated_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'product_id']);
            $table->index(['stock_import_batch_id', 'status']);
            $table->index(['parcel_id', 'status']);
            $table->index('received_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_units');
    }
};
