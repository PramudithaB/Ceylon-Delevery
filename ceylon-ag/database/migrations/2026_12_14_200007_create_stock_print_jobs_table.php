<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each print attempt is one row, so this table is also the print history.
        Schema::create('stock_print_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_code', 30)->unique();
            $table->foreignId('stock_import_batch_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);          // initial | reprint
            $table->string('scope', 10);         // batch | selected
            $table->string('label_size', 10);
            $table->unsignedInteger('units_count');
            $table->string('status', 20)->index();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('opened_at')->useCurrent(); // explicit default: stops MySQL/MariaDB adding ON UPDATE CURRENT_TIMESTAMP
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedInteger('labels_confirmed')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['stock_import_batch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_print_jobs');
    }
};
