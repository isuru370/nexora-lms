<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A one-time code sent to an email address (verify email, reset password).
 */
class EmailCode extends Notification
{
    public function __construct(public readonly string $siteName, public readonly string $code, public readonly int $minutes) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your :site code: :code', ['site' => $this->siteName, 'code' => $this->code]))
            ->line(__('Your code is **:code**.', ['code' => $this->code]))
            ->line(__('It works for :minutes minutes. Do not share it with anyone.', ['minutes' => $this->minutes]))
            ->line(__('If you did not ask for this, ignore this email.'))
            ->salutation(__('— :site', ['site' => $this->siteName]));
    }
}
