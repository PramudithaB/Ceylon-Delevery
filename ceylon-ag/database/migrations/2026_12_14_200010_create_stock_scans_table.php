<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every scan is logged, including unknown or rejected barcodes.
        Schema::create('stock_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_unit_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('scanned_code', 64);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('scan_type', 20);
            $table->string('result', 20)->index();
            $table->string('status_at_scan', 30)->nullable();
            $table->string('notes')->nullable();
            $table->timestamp('scanned_at')->useCurrent();

            $table->index(['stock_unit_id', 'scan_type']);
            $table->index(['user_id', 'scanned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_scans');
    }
};
