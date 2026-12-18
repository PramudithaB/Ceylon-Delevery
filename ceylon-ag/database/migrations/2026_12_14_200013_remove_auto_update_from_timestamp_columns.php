<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * On MySQL/MariaDB with explicit_defaults_for_timestamp=OFF (MariaDB 10.4's default),
 * the first NOT NULL TIMESTAMP column of a table silently gets
 * "ON UPDATE CURRENT_TIMESTAMP". Every later update of the row then overwrote these
 * times (e.g. when a payment was received) with the database server's local time.
 * This removes the auto-update; values are always set by the application.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'stock_print_jobs' => 'opened_at',
        'payments' => 'received_at',
        'delivery_assignments' => 'assigned_at',
        'delivery_attempts' => 'attempted_at',
        'delivery_man_settlements' => 'submitted_at',
    ];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::COLUMNS as $table => $column) {
            DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
        }
    }

    public function down(): void
    {
        // Intentionally empty: restoring the auto-update would bring the bug back.
    }
};
