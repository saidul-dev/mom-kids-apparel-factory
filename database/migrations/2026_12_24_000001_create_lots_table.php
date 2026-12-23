<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A garment lot: one size of one production (or one opening / purchase
 * entry), numbered from the product's code — P-001-01-16. It carries its
 * own cost and wholesale price, and every garment stock movement names
 * its lot. See docs/superpowers/specs/2026-12-24-lot-wise-stock-and-pricing-design.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lots', function (Blueprint $table) {
            $table->id();
            $table->string('lot_no')->unique();
            // The production's number without the size — P-001-01.
            $table->string('base_no')->index();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('production_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20); // production | opening | purchase
            $table->decimal('unit_cost', 14, 4)->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->timestamps();
        });

        foreach (['stock_movements', 'sales_order_items', 'stock_transfer_items'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('lot_id')->nullable()->after('product_variant_id')->constrained()->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['stock_movements', 'sales_order_items', 'stock_transfer_items'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('lot_id');
            });
        }

        Schema::dropIfExists('lots');
    }
};
