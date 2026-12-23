<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Part of a customer's due let go when they pay ("baki ta moukuf"):
 * credited to their receivable along with the cash, charged to Discount
 * Allowed — see CollectionController::store().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->decimal('waiver', 14, 2)->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table) {
            $table->dropColumn('waiver');
        });
    }
};
