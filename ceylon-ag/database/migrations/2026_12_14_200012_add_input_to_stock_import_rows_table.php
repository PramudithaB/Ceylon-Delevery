<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_import_rows', function (Blueprint $table) {
            // `raw` keeps the file row exactly as uploaded; `input` holds the values after
            // column mapping and any corrections the Admin made. Validation reads `input`.
            $table->json('input')->nullable()->after('raw');
            $table->boolean('edited')->default(false)->after('input');
        });
    }

    public function down(): void
    {
        Schema::table('stock_import_rows', function (Blueprint $table) {
            $table->dropColumn(['input', 'edited']);
        });
    }
};
