<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_stock_sync_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_stock_sync_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_reference', 100);
            $table->string('product_sku', 50)->nullable();
            $table->unsignedInteger('quantity')->default(0);
            $table->string('status', 20);        // created | duplicate | failed
            $table->text('error')->nullable();
            $table->foreignId('stock_import_row_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['api_client_id', 'external_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_stock_sync_items');
    }
};
