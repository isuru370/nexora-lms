<?php

namespace App\Console\Commands;

use App\Models\LiveSession;
use App\Models\Teacher;
use App\Services\Zoom\ZoomSync;
use App\Tenancy\CurrentTeacher;
use Illuminate\Console\Command;

/**
 * Makes Zoom meetings for class days in the next 14 days that have no link,
 * and retries ones that failed. Runs every hour.
 */
class ZoomPrepare extends Command
{
    protected $signature = 'zoom:prepare';

    protected $description = 'Make Zoom meetings for class days in the next 14 days';

    public function handle(ZoomSync $zoom, CurrentTeacher $current): int
    {
        $made = 0;
        $failed = 0;

        Teacher::query()->each(function (Teacher $site) use ($zoom, $current, &$made, &$failed) {
            if ($site->isLocked() || ! $zoom->canUse($site)) {
                return;
            }

            $current->runAs($site, function () use ($zoom, &$made, &$failed) {
                LiveSession::query()
                    ->notCancelled()
                    ->where('ends_at', '>', now())
                    ->where('starts_at', '<', now()->addDays((int) config('nexora.zoom.days_ahead')))
                    ->where(fn ($q) => $q->whereNull('zoom_join_url')->orWhere(fn ($q) => $q->where('zoom_managed', true)->where('zoom_sync', 'failed')))
                    ->with('offering.instructor')
                    ->orderBy('starts_at')
                    ->each(function (LiveSession $session) use ($zoom, &$made, &$failed) {
                        $zoom->ensure($session) ? $made++ : $failed++;
                    });
            });
        });

        $this->info("Zoom meetings made: {$made}, failed: {$failed}.");

        return self::SUCCESS;
    }
}
