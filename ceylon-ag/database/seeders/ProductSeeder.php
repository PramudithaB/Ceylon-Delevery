<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Only facts that appear on the real product record or packaging are used here.
 *
 * PESTO: SKU, price and stock come from the Ceylon AG sales system record; size and
 * "100% Organic / Made in Sri Lanka" from the bottle.
 * BEEVER: everything comes from the product label. No price or SKU exists yet, so
 * BEEVER cannot be added to a parcel until the Admin sets a price.
 *
 * firstOrCreate never overwrites changes the Admin has made since.
 */
class ProductSeeder extends Seeder
{
    public function run(): void
    {
        Product::withTrashed()->firstOrCreate(['name' => 'PESTO'], [
            'sku' => 'CAM-01',
            'size' => '200 ml',
            'description' => '100% organic spray. Made in Sri Lanka.',
            'price' => '1890.00',
            'image_path' => 'images/products/pesto.jpg',
            'is_active' => true,
        ]);

        Product::withTrashed()->firstOrCreate(['name' => 'BEEVER'], [
            'sku' => null,
            'size' => '100 ml',
            'description' => 'BEEVER Spray, 100% organic. Contains mint, almond, capsicum, lemongrass, garlic and basil oils. '
                .'Repels rats, cockroaches, lizards and ants. Made in Sri Lanka.',
            'price' => null,
            'image_path' => 'images/products/beever-label.png',
            'is_active' => true,
        ]);
    }
}
