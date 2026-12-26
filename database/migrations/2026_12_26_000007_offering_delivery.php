<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How a class is taught, chosen when it is made:
 *  live      Zoom days on a schedule (recordings added after each day)
 *  recorded  videos only, no schedule
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offerings', function (Blueprint $table) {
            $table->string('delivery', 10)->default('recorded')->after('type');
        });

        // Classes that already have a schedule are live.
        DB::table('offerings')->whereIn('id', DB::table('live_series')->select('offering_id'))->update(['delivery' => 'live']);
    }

    public function down(): void
    {
        Schema::table('offerings', function (Blueprint $table) {
            $table->dropColumn('delivery');
        });
    }
};
