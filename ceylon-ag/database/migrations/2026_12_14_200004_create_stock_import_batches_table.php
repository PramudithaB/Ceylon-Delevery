<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_code', 30)->unique();
            $table->string('source', 10)->index();
            $table->string('status', 30)->index();
            $table->string('original_filename')->nullable();
            // Hash of the uploaded file: the same file can't be imported twice.
            $table->string('file_hash', 64)->nullable()->unique();
            $table->string('stored_path')->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->foreignId('api_stock_sync_id')->nullable()->constrained()->nullOnDelete();
            $table->json('column_mapping')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->unsignedInteger('excluded_rows')->default(0);
            $table->unsignedInteger('total_units')->default(0);
            $table->decimal('total_value', 14, 2)->default(0);
            $table->unsignedInteger('units_created')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->foreignId('printed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_import_batches');
    }
};
