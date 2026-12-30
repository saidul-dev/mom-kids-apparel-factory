<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Printed on the sales cash memo: the business name in Bangla, the line
 * saying what it makes and sells, and the proprietor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('name_bn')->nullable()->after('name');
            $table->string('business_line')->nullable()->after('name_bn');
            $table->string('proprietor')->nullable()->after('business_line');
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn(['name_bn', 'business_line', 'proprietor']);
        });
    }
};
