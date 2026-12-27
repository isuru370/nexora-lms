<?php

namespace App\Console\Commands;

use App\Models\Offering;
use App\Models\Teacher;
use App\Services\Reminders\FeeReminders;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Console\Command;

/**
 * On each site's reminder day (Settings -> Payments), remind every student
 * who has not paid this month, in every published monthly class.
 */
class RemindDueFees extends Command
{
    protected $signature = 'payments:remind-due {--site= : Only this site (slug)} {--force : Even if today is not the day}';

    protected $description = 'Send the monthly class fee reminders for sites whose reminder day is today';

    public function handle(FeeReminders $reminders, CurrentTeacher $current): int
    {
        $today = (int) Month::today()->format('j');
        $month = Month::current();
        $total = 0;

        Teacher::query()->where('auto_remind', true)
            ->when($this->option('site'), fn ($q, $slug) => $q->where('slug', $slug))
            ->each(function (Teacher $site) use ($reminders, $current, $today, $month, &$total) {
                if ($site->isLocked() || (! $this->option('force') && (int) $site->auto_remind_day !== $today)) {
                    return;
                }

                $current->runAs($site, function () use ($site, $reminders, $month, &$total) {
                    Offering::query()->published()->get()->filter->isClass()->each(function (Offering $class) use ($site, $reminders, $month, &$total) {
                        // Not someone reminded in the last 3 days.
                        $result = $reminders->send($site, $class, $month, null, FeeReminders::textFor($site), true, $site->auto_remind_sms, null, 3);
                        $total += $result['sent'];
                    });
                });
            });

        $this->info("Reminders sent: {$total}.");

        return self::SUCCESS;
    }
}
