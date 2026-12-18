<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_print_job_units', function (Blueprint $table) {
            $table->foreignId('stock_print_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_unit_id')->constrained()->restrictOnDelete();

            $table->primary(['stock_print_job_id', 'stock_unit_id']);
            $table->index('stock_unit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_print_job_units');
    }
};
