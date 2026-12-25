<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a new registration wait without a role ('pending') until an Admin chooses Admin or
 * Delivery Man. Only the allowed values and the default change; no existing row is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['pending', 'admin', 'delivery_man'])->default('pending')->change();
        });
    }

    public function down(): void
    {
        // The old column has no 'pending'. These accounts stay unapproved, so they gain no access.
        DB::table('users')->where('role', 'pending')->update(['role' => 'delivery_man']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'delivery_man'])->default('delivery_man')->change();
        });
    }
};
