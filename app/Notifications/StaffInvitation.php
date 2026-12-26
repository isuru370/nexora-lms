<?php

namespace App\Notifications;

use App\Models\Teacher;
use App\Services\Auth\PasswordLinks;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when a site owner adds a teacher or an assistant (or resends the link).
 */
class StaffInvitation extends Notification
{
    public function __construct(public readonly Teacher $site, public readonly string $link) {}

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
            ->subject(__(':site added you', ['site' => $this->site->display_name]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__(':site added you as :role.', [
                'site' => $this->site->display_name,
                'role' => $notifiable->roleLabel(),
            ]))
            ->line(__('**Panel:** :url', ['url' => $this->site->url('manage')]))
            ->line(__('**Login:** :email (or your mobile number)', ['email' => $notifiable->email]))
            ->action(__('Accept and set your password'), $this->link)
            ->line(__('If you did not expect this, ignore this email: nothing happens until you open the link.'))
            ->line(__('This link works once and expires in :hours hours.', ['hours' => PasswordLinks::INVITE_HOURS]))
            ->salutation(__('— :site', ['site' => $this->site->display_name]));
    }
}
