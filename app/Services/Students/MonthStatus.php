<?php

namespace App\Services\Students;

use App\Models\AccessOverride;
use App\Models\Enrolment;
use App\Models\PaymentPeriod;
use App\Services\Access\AccessService;
use App\Support\Month;
use Carbon\CarbonImmutable;

/**
 * Month by month, is a monthly class open for this student? For the staff
 * Students page. The answer comes from AccessService, so it matches what
 * the student can really watch.
 */
class MonthStatus
{
    public const PAID = 'paid';

    public const MARKED = 'marked';     // marked paid by staff (cash, Phase 3)

    public const FREE = 'free';

    public const GRANT = 'grant';       // temporary access

    public const GRACE = 'grace';

    public const UNPAID = 'unpaid';

    public const FREE_CARD = 'free_card'; // a free card (or a free class)

    public const SHOW_MONTHS = 6;

    public function __construct(private AccessService $access) {}

    /**
     * The last few months up to this month, newest first. The enrolment must
     * have its offering, periods and overrides loaded.
     *
     * @return list<array{month: string, status: string, period: ?PaymentPeriod}>
     */
    public function months(Enrolment $enrolment): array
    {
        $offering = $enrolment->offering;
        $current = Month::current();

        // From the month they joined (or the class started, if later).
        $joined = Month::of($enrolment->enrolled_at ?? $enrolment->created_at ?? CarbonImmutable::now());
        $from = $offering->starts_on && Month::of($offering->starts_on) > $joined ? Month::of($offering->starts_on) : $joined;

        $months = [];
        for ($month = $current; $month >= $from && count($months) < self::SHOW_MONTHS; $month = Month::previous($month)) {
            $months[] = $this->status($enrolment, $month);
        }

        return $months;
    }

    /**
     * @return array{month: string, status: string, period: ?PaymentPeriod}
     */
    public function status(Enrolment $enrolment, string $month): array
    {
        if ($enrolment->isFree()) {
            return ['month' => $month, 'status' => self::FREE_CARD, 'period' => null];
        }

        /** @var PaymentPeriod|null $period */
        $period = $enrolment->periods->firstWhere('month', $month);

        if ($period !== null) {
            $status = match ($period->source) {
                PaymentPeriod::SOURCE_FREE => self::FREE,
                PaymentPeriod::SOURCE_MANUAL => self::MARKED,
                default => self::PAID,
            };

            return ['month' => $month, 'status' => $status, 'period' => $period];
        }

        if ($this->access->covers($enrolment, $enrolment->offering, $month)) {
            $granted = $enrolment->overrides->contains(fn (AccessOverride $o) => $o->type === AccessOverride::GRANT && $o->isActive());

            return ['month' => $month, 'status' => $granted ? self::GRANT : self::GRACE, 'period' => null];
        }

        return ['month' => $month, 'status' => self::UNPAID, 'period' => null];
    }
}
