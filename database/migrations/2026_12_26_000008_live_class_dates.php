<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Live classes: "Starts on" / "Ends on" = their first and last class day.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tz = config('nexora.display_timezone');

        DB::table('offerings')->where('delivery', 'live')->pluck('id')->each(function ($id) use ($tz) {
            $days = DB::table('live_sessions')->where('offering_id', $id);
            $first = (clone $days)->min('starts_at');
            $last = (clone $days)->max('starts_at');

            DB::table('offerings')->where('id', $id)->update([
                'starts_on' => $first ? CarbonImmutable::parse($first, 'UTC')->setTimezone($tz)->toDateString() : null,
                'ends_on' => $last ? CarbonImmutable::parse($last, 'UTC')->setTimezone($tz)->toDateString() : null,
            ]);
        });
    }

    public function down(): void
    {
        // Dates set this way stay; nothing to undo.
    }
};
