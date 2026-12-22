<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A raw material is either Fabric (picked on a Cutting) or an Accessory
 * (thread, button, elastic, poly…). Finished goods leave it null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('material_kind', 20)->nullable()->after('type');
        });

        // Existing raw materials: anything named like a fabric is Fabric.
        DB::table('products')->where('type', 'raw_material')->update(['material_kind' => 'accessory']);
        DB::table('products')->where('type', 'raw_material')
            ->where(fn ($q) => $q->where('name', 'like', '%fabric%')->orWhere('name', 'like', '%kapor%'))
            ->update(['material_kind' => 'fabric']);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('material_kind');
        });
    }
};
