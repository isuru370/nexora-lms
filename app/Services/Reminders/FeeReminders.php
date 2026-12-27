<?php

namespace App\Services\Reminders;

use App\Models\Announcement;
use App\Models\FeeReminder;
use App\Models\Offering;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Reports\ClassMonthReport;
use App\Services\Sms\SmsSender;
use App\Support\AuditLogger;
use App\Support\Money;
use App\Support\Month;
use Illuminate\Support\Collection;

/**
 * Remind students who have not paid a class month: in the app (the bell)
 * and / or by SMS to their login mobile. Students who paid, are free,
 * have a slip waiting, or were reminded today are skipped.
 */
class FeeReminders
{
    public const DEFAULT_TEXT = '{name}, the {month} fee for {class} ({amount}) is not paid yet. Please pay: {link}';

    public const PLACEHOLDERS = ['{name}', '{class}', '{month}', '{amount}', '{link}'];

    public function __construct(private ClassMonthReport $report, private SmsSender $sms) {}

    public static function textFor(Teacher $site): string
    {
        return $site->remind_text ?: self::DEFAULT_TEXT;
    }

    /**
     * Unpaid students of this class month (rows of the class report).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function unpaid(Offering $offering, string $month): Collection
    {
        if (! $offering->isClass()) {
            return collect();
        }

        return $this->report->build($offering, $month, null)['rows']->where('group', 'unpaid')->values();
    }

    /**
     * @param  list<int>|null  $studentIds  null: every unpaid student
     * @param  int  $quietDays  skip students reminded in these last days (0: only today)
     * @return array{sent: int, sms: int, skipped: int}
     */
    public function send(Teacher $site, Offering $offering, string $month, ?array $studentIds, string $text, bool $inApp, bool $sms, ?User $by, int $quietDays = 0): array
    {
        $rows = $this->unpaid($offering, $month);
        $wanted = $studentIds === null ? $rows : $rows->whereIn('student_id', $studentIds);
        $since = now(config('nexora.display_timezone'))->subDays($quietDays)->startOfDay();
        $skipped = ($studentIds === null ? 0 : count(array_unique($studentIds)) - $wanted->count());
        $sent = 0;
        $texts = 0;

        foreach ($wanted as $row) {
            if ($row['reminded'] && $row['reminded']->greaterThanOrEqualTo($since)) {
                $skipped++;

                continue;
            }

            $message = $this->render($text, $site, $offering, $month, $row);
            $announcement = null;

            if ($inApp) {
                $announcement = Announcement::create([
                    'author_id' => $by?->id, 'audience' => Announcement::STUDENTS, 'kind' => Announcement::REMINDER,
                    'title' => __('Fee reminder: :class · :month', ['class' => $offering->title, 'month' => Month::label($month)]),
                    'body' => $message, 'link_type' => 'page', 'page' => 'pay', 'button_text' => __('Pay now'),
                    'publish_at' => now(), 'expires_on' => Month::today()->addDays(14)->toDateString(),
                ]);
                $announcement->students()->sync([$row['student_id']]);
            }

            $phone = $row['enrolment']->student?->user?->phone;
            $smsSent = $sms && $phone;
            if ($smsSent) {
                $this->sms->send($phone, $message);
                $texts++;
            }

            FeeReminder::create([
                'student_id' => $row['student_id'], 'offering_id' => $offering->id, 'month' => $month,
                'in_app' => $inApp, 'sms' => $smsSent, 'announcement_id' => $announcement?->id,
                'sent_by' => $by?->id, 'sent_at' => now(),
            ]);
            $sent++;
        }

        AuditLogger::log('fee.reminders', $offering, ['month' => $month, 'sent' => $sent, 'sms' => $texts, 'skipped' => $skipped, 'auto' => $by === null]);

        return ['sent' => $sent, 'sms' => $texts, 'skipped' => $skipped];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function render(string $text, Teacher $site, Offering $offering, string $month, array $row): string
    {
        return trim(strtr($text, [
            '{name}' => $row['name'],
            '{class}' => $offering->title,
            '{month}' => Month::label($month),
            '{amount}' => Money::lkr($row['fee'] ?? 0),
            '{link}' => $site->url('/pay?class='.$offering->slug),
        ]));
    }

    /**
     * SMS go out only when a provider is set (not "log").
     */
    public static function smsReady(): bool
    {
        return config('nexora.sms.driver') !== 'log';
    }
}
