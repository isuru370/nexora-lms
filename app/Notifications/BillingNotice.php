<?php

namespace App\Notifications;

use App\Models\Teacher;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To a site's owner: the trial / paid time is ending, the site is in
 * grace, or it is locked. From the platform (it is our bill).
 */
class BillingNotice extends Notification
{
    /**
     * @param  array{students: int, tier: string, amount: float, cycle: string}  $quote
     */
    public function __construct(public readonly Teacher $site, public readonly string $kind, public readonly array $quote) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$state, $days] = array_pad(explode('-', $this->kind), 2, null);
        $billing = $this->site->url('manage/settings/billing');
        $price = __(':amount / :cycle (:students active students)', [
            'amount' => Money::lkr($this->quote['amount']),
            'cycle' => $this->quote['cycle'] === 'yearly' ? __('year') : __('month'),
            'students' => $this->quote['students'],
        ]);

        $mail = (new MailMessage)->greeting(__('Hello :name,', ['name' => $notifiable->name]));

        $mail = match (true) {
            $state === 'trial' && $days => $mail->subject(__('Your free trial ends in :days days', ['days' => $days]))
                ->line(__('The free trial of :site ends in :days days.', ['site' => $this->site->display_name, 'days' => $days]))
                ->line(__('To keep it open after that: :price.', ['price' => $price])),
            $state === 'active' && $days => $mail->subject(__('Your plan renews in :days days', ['days' => $days]))
                ->line(__(':site is paid until :date.', ['site' => $this->site->display_name, 'date' => $this->site->paid_until?->format('d M Y')]))
                ->line(__('Next payment: :price.', ['price' => $price])),
            $state === 'grace' => $mail->subject(__(':site will be locked soon', ['site' => $this->site->display_name]))
                ->line(__('The trial or paid time is over. Everything still works until :date; after that the site is locked until it is paid.', ['date' => $this->site->grace_ends_on?->format('d M Y')]))
                ->line(__('To pay: :price.', ['price' => $price])),
            default => $mail->subject(__(':site is locked', ['site' => $this->site->display_name]))
                ->line(__('Students cannot use the site until it is paid. Nothing was deleted: it opens again as soon as it is paid.')),
        };

        return $mail->action(__('See the bill and how to pay'), $billing)->salutation(__('— The NexoraLMS team'));
    }
}
