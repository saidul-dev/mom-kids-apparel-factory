<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A piece rate can be set for one size of an item. A row without a size is
 * the item's rate, used for every size that has none of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('piece_rates', function (Blueprint $table) {
            $table->foreignId('product_variant_id')->nullable()->after('product_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('piece_rates', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'stage']);
            $table->unique(['product_id', 'product_variant_id', 'stage']);
        });
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::table('piece_rates')->whereNotNull('product_variant_id')->delete();

        Schema::table('piece_rates', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'product_variant_id', 'stage']);
            $table->dropConstrainedForeignId('product_variant_id');
            $table->unique(['product_id', 'stage']);
        });
    }
};
