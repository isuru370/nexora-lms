<?php

namespace App\Services\Billing;

use App\Enums\EnrolmentStatus;
use App\Enums\TeacherStatus;
use App\Models\Invoice;
use App\Models\PlatformSetting;
use App\Models\Teacher;
use App\Notifications\BillingNotice;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A site's life:  Trial --(ends)--> Grace --(ends)--> Locked
 *                 paid --> Active (until paid_until) --(passes)--> Grace ...
 *
 * - Grace: everything still works; the owner sees a red banner.
 * - Locked: students see "not available"; staff see only the lock page
 *   (the owner also Billing). Nothing is deleted.
 * - A manual block (blocked_reason) stays until the Super Admin unblocks.
 *
 * Price: the tier for the number of active students (at least one active
 * enrolment, login not deactivated) on the day the bill is made; yearly =
 * 12 months less the yearly discount; a site's own price / discount wins.
 */
class Billing
{
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('nexora.display_timezone'))->startOfDay();
    }

    public function activeStudents(Teacher $site): int
    {
        return (int) DB::table('enrolments')
            ->join('students', 'students.id', '=', 'enrolments.student_id')
            ->join('users', 'users.id', '=', 'students.user_id')
            ->where('enrolments.teacher_id', $site->id)
            ->where('enrolments.status', EnrolmentStatus::Active->value)
            ->whereNull('students.deleted_at')->whereNull('users.deleted_at')
            ->where('users.status', 'active')
            ->distinct()->count('enrolments.student_id');
    }

    /**
     * The tier for a number of students: the last one whose "from" it reaches.
     *
     * @return array{label: string, monthly: float, from: int, to: ?int}
     */
    public function tier(int $students): array
    {
        $tiers = array_values(PlatformSetting::pricing()['tiers']);
        $index = 0;
        foreach ($tiers as $i => $tier) {
            if ($students >= (int) $tier['from']) {
                $index = $i;
            }
        }

        $from = (int) $tiers[$index]['from'];
        $to = isset($tiers[$index + 1]) ? (int) $tiers[$index + 1]['from'] - 1 : null;

        return [
            'label' => $to ? __(':from–:to students', ['from' => $from, 'to' => $to]) : __(':from+ students', ['from' => $from]),
            'monthly' => (float) $tiers[$index]['price'],
            'from' => $from,
            'to' => $to,
        ];
    }

    /**
     * What a site pays for one period now.
     *
     * @return array{students: int, tier: string, base: float, discount: int, amount: float, cycle: string}
     */
    public function quote(Teacher $site, ?string $cycle = null): array
    {
        $cycle = $cycle ?? ($site->billing_cycle ?: 'monthly');
        $students = $this->activeStudents($site);
        $tier = $this->tier($students);
        $monthly = $site->price_override !== null ? (float) $site->price_override : $tier['monthly'];

        $base = $cycle === 'yearly' ? $monthly * 12 : $monthly;
        $discount = $cycle === 'yearly' ? (int) PlatformSetting::pricing()['yearly_discount'] : 0;
        if ($site->discount_percent && (! $site->discount_until || $site->discount_until->gte($this->today()))) {
            $discount += (int) $site->discount_percent;
        }
        $discount = min($discount, 100);

        return [
            'students' => $students,
            'tier' => $site->price_override !== null ? __('Special price') : $tier['label'],
            'base' => $base,
            'discount' => $discount,
            'amount' => round($base * (100 - $discount) / 100),
            'cycle' => $cycle,
        ];
    }

    /**
     * The open bill, made if there is none: for the period after the trial
     * or the last paid day.
     */
    public function openInvoice(Teacher $site): Invoice
    {
        $open = $site->invoices()->where('status', 'unpaid')->latest('id')->first();
        if ($open) {
            return $open;
        }

        $from = $this->nextPeriodStart($site);
        $quote = $this->quote($site);
        $to = $quote['cycle'] === 'yearly' ? $from->addYear()->subDay() : $from->addMonth()->subDay();

        $invoice = $site->invoices()->create([
            'number' => $this->nextNumber(),
            'period_from' => $from->toDateString(), 'period_to' => $to->toDateString(),
            'cycle' => $quote['cycle'], 'students_count' => $quote['students'], 'tier_label' => $quote['tier'],
            'base_amount' => $quote['base'], 'discount_percent' => $quote['discount'], 'amount' => $quote['amount'],
        ]);
        AuditLogger::log('billing.invoice_made', $invoice, ['amount' => $quote['amount']], $site->id);

        return $invoice;
    }

    /**
     * Moves a site along by the date. Run every night; safe to run often.
     */
    public function refresh(Teacher $site): void
    {
        if ($site->isBlocked()) {
            return;
        }

        $today = $this->today();
        $graceDays = (int) PlatformSetting::pricing()['grace_days'];

        $endsOn = match ($site->status) {
            TeacherStatus::Trial => $site->trial_ends_on,
            TeacherStatus::Active => $site->paid_until,
            default => null,
        };

        if ($endsOn && $today->gt($endsOn)) {
            $this->openInvoice($site);
            $site->forceFill([
                'status' => TeacherStatus::Grace,
                'grace_ends_on' => CarbonImmutable::parse($endsOn->toDateString())->addDays($graceDays)->toDateString(),
            ])->save();
            AuditLogger::log('billing.grace', $site, [], $site->id);
            $this->notify($site, 'grace');
        }

        if ($site->status === TeacherStatus::Grace && $site->grace_ends_on && $today->gt($site->grace_ends_on)) {
            $site->forceFill(['status' => TeacherStatus::Locked, 'locked_at' => now()])->save();
            AuditLogger::log('billing.locked', $site, [], $site->id);
            $this->notify($site, 'locked');
        }

        // Reminders before the end: 7, 3 and 1 days.
        $until = match ($site->status) {
            TeacherStatus::Trial => $site->trial_ends_on,
            TeacherStatus::Active => $site->paid_until,
            default => null,
        };
        if ($until) {
            $left = (int) $today->diffInDays(CarbonImmutable::parse($until->toDateString()), false);
            if (in_array($left, [7, 3, 1], true)) {
                $this->notify($site, $site->status->value.'-'.$left);
            }
        }
    }

    /**
     * Super Admin: the site paid. The open bill is closed (or a new one is
     * written), paid_until moves on, and a lock (not a block) ends.
     */
    public function markPaid(Teacher $site, string $cycle, float $amount, ?string $ref, ?string $note): Invoice
    {
        return DB::transaction(function () use ($site, $cycle, $amount, $ref, $note) {
            $site->forceFill(['billing_cycle' => $cycle])->save();
            $invoice = $site->invoices()->where('status', 'unpaid')->latest('id')->first();
            $from = $invoice ? CarbonImmutable::parse($invoice->period_from->toDateString()) : $this->nextPeriodStart($site);
            $to = $cycle === 'yearly' ? $from->addYear()->subDay() : $from->addMonth()->subDay();
            $quote = $this->quote($site, $cycle);

            $fields = [
                'period_from' => $from->toDateString(), 'period_to' => $to->toDateString(), 'cycle' => $cycle,
                'students_count' => $quote['students'], 'tier_label' => $quote['tier'], 'base_amount' => $quote['base'],
                'discount_percent' => $quote['discount'], 'amount' => $amount,
                'status' => 'paid', 'paid_at' => now(), 'paid_ref' => $ref, 'note' => $note,
                'created_by' => auth()->id(),
            ];

            if ($invoice) {
                $invoice->update($fields);
            } else {
                $invoice = $site->invoices()->create([...$fields, 'number' => $this->nextNumber()]);
            }

            $site->forceFill([
                'paid_until' => $to->toDateString(), 'grace_ends_on' => null, 'billing_notice' => null,
                ...($site->isBlocked() ? [] : ['status' => TeacherStatus::Active, 'locked_at' => null]),
            ])->save();
            AuditLogger::log('billing.paid', $invoice, ['amount' => $amount, 'until' => $to->toDateString(), 'ref' => $ref], $site->id);

            return $invoice;
        });
    }

    public function extendTrial(Teacher $site, string $until): void
    {
        $site->forceFill([
            'trial_ends_on' => $until, 'grace_ends_on' => null, 'billing_notice' => null,
            ...($site->isBlocked() ? [] : ['status' => TeacherStatus::Trial, 'locked_at' => null]),
        ])->save();
        $site->invoices()->where('status', 'unpaid')->update(['status' => 'void', 'note' => 'Trial extended']);
        AuditLogger::log('billing.trial_extended', $site, ['until' => $until], $site->id);
    }

    public function block(Teacher $site, string $reason): void
    {
        $site->forceFill(['status' => TeacherStatus::Locked, 'blocked_reason' => $reason, 'locked_at' => now()])->save();
        AuditLogger::log('billing.blocked', $site, ['reason' => $reason], $site->id);
    }

    /**
     * Back to what the dates say: paid / trial time left -> open; else Grace
     * for the grace days from today, then the usual lock.
     */
    public function unblock(Teacher $site): void
    {
        $today = $this->today();
        $status = match (true) {
            $site->paid_until && $site->paid_until->gte($today) => TeacherStatus::Active,
            ! $site->paid_until && $site->trial_ends_on && $site->trial_ends_on->gte($today) => TeacherStatus::Trial,
            default => TeacherStatus::Grace,
        };

        $site->forceFill([
            'status' => $status, 'blocked_reason' => null, 'locked_at' => null,
            'grace_ends_on' => $status === TeacherStatus::Grace ? $today->addDays((int) PlatformSetting::pricing()['grace_days'])->toDateString() : null,
        ])->save();

        if ($status === TeacherStatus::Grace) {
            $this->openInvoice($site);
        }

        AuditLogger::log('billing.unblocked', $site, ['status' => $status->value], $site->id);
    }

    /**
     * Tells the owner, once per kind of notice.
     */
    private function notify(Teacher $site, string $kind): void
    {
        if ($site->billing_notice === $kind) {
            return;
        }

        $site->forceFill(['billing_notice' => $kind])->save();
        $owner = $site->owner()->first();

        if ($owner?->email) {
            try {
                $owner->notify(new BillingNotice($site, $kind, $this->quote($site)));
            } catch (\Throwable $e) {
                report($e); // a mail problem never stops the nightly run
            }
        }
    }

    private function nextPeriodStart(Teacher $site): CarbonImmutable
    {
        if ($site->status === TeacherStatus::Locked && ! $site->paid_until) {
            return $this->today();
        }

        $last = $site->paid_until ?? $site->trial_ends_on;

        return $last ? CarbonImmutable::parse($last->toDateString())->addDay() : $this->today();
    }

    private function nextNumber(): string
    {
        $year = $this->today()->format('Y');
        $count = Invoice::query()->where('number', 'like', "INV-{$year}-%")->count() + 1;

        return sprintf('INV-%s-%05d', $year, $count);
    }
}
