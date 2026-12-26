<?php

namespace App\Services\Live;

use App\Models\LiveSeries;
use App\Models\LiveSession;
use App\Models\Offering;
use App\Models\User;
use App\Services\Zoom\ZoomSync;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes and changes live class days.
 *
 * Changing a series only touches days that have not started yet; days that
 * are over (with their attendance and recording) stay as they were. Days
 * changed one by one are left alone unless asked.
 */
class LiveSchedule
{
    public const MAX_DAYS = 2000;

    public const MAX_YEARS = 5;

    public function __construct(private ZoomSync $zoom) {}

    /**
     * Zoom meetings for the days of this class in the next 14 days that
     * have no link (only when the site has Zoom keys).
     */
    public function prepareZoom(Offering $offering): void
    {
        $offering->liveSessions()->notCancelled()
            ->where('ends_at', '>', now())
            ->where('starts_at', '<', now()->addDays((int) config('nexora.zoom.days_ahead')))
            ->whereNull('zoom_join_url')
            ->with('offering.instructor')
            ->each(fn (LiveSession $s) => $this->zoom->ensure($s));
    }

    /**
     * @param  array{starts_on: string, ends_on: string, weekdays: list<int>, start_time: string, end_time: string, title?: ?string, zoom_join_url?: ?string, zoom_meeting_id?: ?string, zoom_passcode?: ?string}  $data
     */
    public function createSeries(Offering $offering, array $data, User $by): LiveSeries
    {
        $days = $this->dates($data);

        $series = DB::transaction(function () use ($offering, $data, $by, $days): LiveSeries {
            $series = $offering->liveSeries()->create([...$this->seriesFields($data), 'created_by' => $by->id]);

            foreach ($days as $date) {
                $this->makeDay($series, $date);
            }

            AuditLogger::log('live.series_created', $series, ['days' => count($days)]);

            return $series;
        });

        $this->prepareZoom($offering);
        $this->syncClassDates($offering);

        return $series;
    }

    /**
     * New settings for the days still to come (from now on).
     *
     * @return array{changed: int, kept: int}
     */
    public function updateSeries(LiveSeries $series, array $data, bool $includeEditedAlone): array
    {
        $this->dates($data); // validates the range

        $result = DB::transaction(function () use ($series, $data, $includeEditedAlone): array {
            $series->update($this->seriesFields($data));
            $now = CarbonImmutable::now();

            $future = $series->sessions()->where('starts_at', '>', $now)->withCount('attendances')->with('offering')->get();
            $kept = $future->filter(fn (LiveSession $s) => ($s->edited_alone && ! $includeEditedAlone) || $s->attendances_count > 0 || $s->lesson_id);
            $removed = $future->diff($kept);
            $removed->each(fn (LiveSession $s) => $this->zoom->delete($s));
            $series->sessions()->whereIn('id', $removed->modelKeys())->delete();

            $keptDays = $kept->map(fn (LiveSession $s) => $s->local()->toDateString())->all();
            $changed = 0;

            foreach ($this->dates($data) as $date) {
                $start = $this->at($date, $series->start_time);

                if ($start->lessThanOrEqualTo($now) || in_array($date, $keptDays, true)) {
                    continue;
                }

                $this->makeDay($series, $date);
                $changed++;
            }

            AuditLogger::log('live.series_updated', $series, ['changed' => $changed, 'kept' => $kept->count()]);

            return ['changed' => $changed, 'kept' => $kept->count()];
        });

        $this->prepareZoom($series->offering);
        $this->syncClassDates($series->offering);

        return $result;
    }

    /**
     * Remove the days still to come; days that are over stay.
     */
    public function endSeries(LiveSeries $series): int
    {
        $days = $series->sessions()->where('starts_at', '>', CarbonImmutable::now())
            ->whereDoesntHave('attendances')->whereNull('lesson_id')->with('offering')->get();
        $days->each(fn (LiveSession $s) => $this->zoom->delete($s));
        $removed = $series->sessions()->whereIn('id', $days->modelKeys())->delete();

        AuditLogger::log('live.series_ended', $series, ['removed' => $removed]);
        $this->syncClassDates($series->offering);

        return $removed;
    }

    /**
     * A live class's "Starts on" / "Ends on" follow its class days: the
     * first and the last day (Sri Lanka dates). Not for videos-only classes.
     */
    public function syncClassDates(Offering $offering): void
    {
        if (! $offering->isLive()) {
            return;
        }

        $first = $offering->liveSessions()->min('starts_at');
        $last = $offering->liveSessions()->max('starts_at');
        $tz = config('nexora.display_timezone');

        $offering->forceFill([
            'starts_on' => $first ? CarbonImmutable::parse($first, 'UTC')->setTimezone($tz)->toDateString() : null,
            'ends_on' => $last ? CarbonImmutable::parse($last, 'UTC')->setTimezone($tz)->toDateString() : null,
        ])->save();
    }

    /**
     * One day on its own (not in a series), or a change to one day.
     *
     * @param  array{date: string, start_time: string, end_time: string, title?: ?string, zoom_join_url?: ?string, zoom_meeting_id?: ?string, zoom_passcode?: ?string}  $data
     */
    public function saveDay(Offering $offering, array $data, ?LiveSession $session = null): LiveSession
    {
        [$start, $end] = $this->times($data['date'], $data['start_time'], $data['end_time']);

        $fields = [
            'starts_at' => $start->utc(),
            'ends_at' => $end->utc(),
            'title' => $data['title'] ?? null,
            'zoom_join_url' => $data['zoom_join_url'] ?? null,
            'zoom_meeting_id' => $data['zoom_meeting_id'] ?? null,
            'zoom_passcode' => $data['zoom_passcode'] ?? null,
        ];

        if ($session === null) {
            $session = $offering->liveSessions()->create($fields);
            AuditLogger::log('live.day_added', $session);
            $this->prepareZoom($offering);
            $this->syncClassDates($offering);

            return $session->refresh();
        }

        // A meeting NexoraLMS made: kept (with its ID and passcode) unless a
        // different link is typed in, which replaces it.
        if ($session->zoom_managed) {
            if ($fields['zoom_join_url'] && $fields['zoom_join_url'] !== $session->zoom_join_url) {
                $this->zoom->delete($session);
                $fields['zoom_managed'] = false;
            } else {
                unset($fields['zoom_join_url'], $fields['zoom_meeting_id'], $fields['zoom_passcode']);
            }
        }

        $session->update([...$fields, 'edited_alone' => $session->live_series_id !== null]);
        AuditLogger::log('live.day_changed', $session, array_keys($session->getChanges()));

        $this->zoom->update($session);
        $this->prepareZoom($offering);
        $this->syncClassDates($offering);

        return $session->refresh();
    }

    /**
     * The dates of a series, checked.
     *
     * @return list<string> Y-m-d
     */
    public function dates(array $data): array
    {
        $from = CarbonImmutable::parse($data['starts_on']);
        $to = CarbonImmutable::parse($data['ends_on']);
        $this->times($data['starts_on'], $data['start_time'], $data['end_time']);

        if ($to->lessThan($from)) {
            throw ValidationException::withMessages(['ends_on' => __('The end date must be on or after the start date.')]);
        }

        if ($to->greaterThan($from->addYears(self::MAX_YEARS))) {
            throw ValidationException::withMessages(['ends_on' => __('A schedule can be at most :years years long.', ['years' => self::MAX_YEARS])]);
        }

        $weekdays = array_map('intval', $data['weekdays']);
        $dates = [];

        foreach (CarbonPeriod::create($from, $to) as $day) {
            if (in_array($day->isoWeekday(), $weekdays, true)) {
                $dates[] = $day->toDateString();
            }
        }

        if ($dates === []) {
            throw ValidationException::withMessages(['weekdays' => __('No class days fall between these dates.')]);
        }

        if (count($dates) > self::MAX_DAYS) {
            throw ValidationException::withMessages(['ends_on' => __('That is more than :max class days.', ['max' => self::MAX_DAYS])]);
        }

        return $dates;
    }

    private function makeDay(LiveSeries $series, string $date): LiveSession
    {
        [$start, $end] = $this->times($date, $series->start_time, $series->end_time);

        return $series->sessions()->create([
            'offering_id' => $series->offering_id,
            'starts_at' => $start->utc(),
            'ends_at' => $end->utc(),
            'title' => $series->title,
            'zoom_join_url' => $series->zoom_join_url,
            'zoom_meeting_id' => $series->zoom_meeting_id,
            'zoom_passcode' => $series->zoom_passcode,
        ]);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} in Sri Lanka time
     */
    private function times(string $date, string $startTime, string $endTime): array
    {
        $start = $this->at($date, $startTime);
        $end = $this->at($date, $endTime);

        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['end_time' => __('The end time must be after the start time.')]);
        }

        return [$start, $end];
    }

    private function at(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($date, 0, 10).' '.substr($time, 0, 5), config('nexora.display_timezone'));
    }

    /**
     * @return array<string, mixed>
     */
    private function seriesFields(array $data): array
    {
        return [
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'weekdays' => array_values(array_unique(array_map('intval', $data['weekdays']))),
            'start_time' => substr($data['start_time'], 0, 5),
            'end_time' => substr($data['end_time'], 0, 5),
            'title' => $data['title'] ?? null,
            'zoom_join_url' => $data['zoom_join_url'] ?? null,
            'zoom_meeting_id' => $data['zoom_meeting_id'] ?? null,
            'zoom_passcode' => $data['zoom_passcode'] ?? null,
        ];
    }
}
