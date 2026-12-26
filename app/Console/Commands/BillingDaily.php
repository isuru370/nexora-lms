<?php

namespace App\Console\Commands;

use App\Models\Teacher;
use App\Services\Billing\Billing;
use Illuminate\Console\Command;

/**
 * Every night: trial / paid time ending -> reminders; over -> Grace and a
 * bill; grace over -> Locked. Nothing is deleted.
 */
class BillingDaily extends Command
{
    protected $signature = 'billing:daily';

    protected $description = 'Move sites from trial / paid to grace to locked, and send reminders';

    public function handle(Billing $billing): int
    {
        $before = Teacher::query()->pluck('status', 'id')->map(fn ($s) => $s->value);

        Teacher::query()->each(fn (Teacher $site) => $billing->refresh($site));

        $changed = Teacher::query()->get(['id', 'status'])->filter(fn ($t) => $before[$t->id] !== $t->status->value)->count();
        $this->info("Sites checked: {$before->count()}, changed: {$changed}.");

        return self::SUCCESS;
    }
}
