<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cuttings go back to CUT-000001 numbers; their size lots keep the item-code
 * numbers (P-001-01-14-16) they were made with. Renumbers, in order, the
 * cuttings that were saved under the lot series.
 */
return new class extends Migration
{
    public function up(): void
    {
        $next = 1 + (int) DB::table('cuttings')->where('cutting_no', 'like', 'CUT-%')->count();

        DB::table('cuttings')->where('cutting_no', 'not like', 'CUT-%')->orderBy('id')->pluck('id')
            ->each(function ($id) use (&$next) {
                do {
                    $no = 'CUT-'.str_pad((string) $next++, 6, '0', STR_PAD_LEFT);
                } while (DB::table('cuttings')->where('cutting_no', $no)->exists());

                DB::table('cuttings')->where('id', $id)->update(['cutting_no' => $no]);
            });
    }

    public function down(): void
    {
        // The old numbers live on as each size lot's base_no; nothing to undo.
    }
};
