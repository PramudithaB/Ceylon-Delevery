<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk Order Entry: a pasted (or API) order is registered as one item, so it gets
 * its own Item ID, Waybill ID and barcode and goes through the same label printing.
 *
 * - Batches get a kind: "items" (product rows, as before) or "orders".
 * - Items keep the order details; order items have no product.
 * - Rows keep the checked order values in `details` until they are saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_import_batches', function (Blueprint $table) {
            $table->string('kind', 10)->default('items')->after('source')->index();
        });

        Schema::table('stock_import_rows', function (Blueprint $table) {
            $table->json('details')->nullable()->after('notes');
        });

        Schema::table('stock_units', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->change();

            $table->string('order_number', 50)->nullable()->unique()->after('external_reference');
            $table->string('customer_name', 150)->nullable()->after('order_number');
            $table->text('customer_address')->nullable()->after('customer_name');
            $table->string('city', 100)->nullable()->index()->after('customer_address');
            $table->string('customer_phone', 20)->nullable()->index()->after('city');
            $table->string('customer_phone_2', 20)->nullable()->after('customer_phone');
            $table->decimal('cod_amount', 12, 2)->nullable()->after('customer_phone_2');
            $table->string('order_description', 500)->nullable()->after('cod_amount');
            $table->string('remarks', 500)->nullable()->after('order_description');
        });
    }

    public function down(): void
    {
        Schema::table('stock_units', function (Blueprint $table) {
            $table->dropUnique(['order_number']);
            $table->dropIndex(['city']);
            $table->dropIndex(['customer_phone']);
            $table->dropColumn(['order_number', 'customer_name', 'customer_address', 'city', 'customer_phone', 'customer_phone_2', 'cod_amount', 'order_description', 'remarks']);
        });

        Schema::table('stock_import_rows', function (Blueprint $table) {
            $table->dropColumn('details');
        });

        Schema::table('stock_import_batches', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};
