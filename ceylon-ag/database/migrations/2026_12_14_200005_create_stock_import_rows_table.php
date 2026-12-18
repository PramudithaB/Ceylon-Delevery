<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_import_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('raw')->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('product_name')->nullable();
            $table->string('sku', 50)->nullable();
            $table->string('variant', 100)->nullable();
            $table->unsignedInteger('quantity')->nullable();
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->string('batch_number', 100)->nullable();
            $table->string('supplier_name')->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference_number', 100)->nullable();
            $table->date('received_date')->nullable();
            $table->text('notes')->nullable();
            $table->string('external_reference', 100)->nullable();
            $table->string('status', 20)->default('draft');
            $table->json('errors')->nullable();
            $table->json('warnings')->nullable();
            $table->unsignedInteger('duplicate_of_row')->nullable();
            $table->timestamps();

            $table->unique(['stock_import_batch_id', 'row_number']);
            $table->index(['stock_import_batch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_import_rows');
    }
};
