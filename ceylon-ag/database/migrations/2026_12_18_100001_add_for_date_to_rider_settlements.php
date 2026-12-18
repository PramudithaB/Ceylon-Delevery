<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily reconciliation: which delivery day (Sri Lanka date) a handover is for, so each
 * rider's day can be settled on its own. Nullable: earlier handovers simply have no day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rider_settlements', function (Blueprint $table) {
            $table->date('for_date')->nullable()->after('rider_id');
            $table->index(['rider_id', 'for_date']);
        });
    }

    public function down(): void
    {
        Schema::table('rider_settlements', function (Blueprint $table) {
            $table->dropIndex(['rider_id', 'for_date']);
            $table->dropColumn('for_date');
        });
    }
};
