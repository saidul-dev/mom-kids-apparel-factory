<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One cutting of one finished item in several sizes. Each size cut
        // becomes its own production lot (production_orders.cutting_id).
        // See docs/garments-production.md.
        Schema::create('cuttings', function (Blueprint $table) {
            $table->id();
            $table->string('cutting_no')->unique();
            $table->foreignId('site_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->date('cutting_date');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        // Fabric used by the cutting, as issued from stock, with an
        // optional photo of the fabric.
        Schema::create('cutting_fabrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cutting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 4);
            // Weighted-average cost at the moment of issue.
            $table->decimal('unit_cost', 14, 4)->nullable();
            $table->string('image_path')->nullable();
            $table->timestamps();
        });

        // Hand-written costing of one size lot: per-piece amounts by name
        // (Fabric 210, Lace 20, Sewing 25...). Locked once the lot's first
        // pieces reach Blister/Poly.
        Schema::create('production_cost_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_order_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('amount', 14, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('production_orders', function (Blueprint $table) {
            $table->foreignId('cutting_id')->nullable()->after('production_no')->constrained()->restrictOnDelete();
            $table->string('design_image_path')->nullable()->after('note');
        });

        Schema::table('company_settings', function (Blueprint $table) {
            // Newline-separated names offered in the costing dropdown.
            $table->text('costing_items')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', fn (Blueprint $table) => $table->dropColumn('costing_items'));
        Schema::table('production_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cutting_id');
            $table->dropColumn('design_image_path');
        });
        Schema::dropIfExists('production_cost_lines');
        Schema::dropIfExists('cutting_fabrics');
        Schema::dropIfExists('cuttings');
    }
};
