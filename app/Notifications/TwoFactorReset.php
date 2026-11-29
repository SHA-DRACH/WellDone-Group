<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells somebody their two-step sign-in was reset, in case they did not ask. */
class TwoFactorReset extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $by) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your two-step sign-in was reset')
            ->greeting('Security notice')
            ->line($this->by.' has reset two-step sign-in on your account. You will be asked to set it up again when you next sign in.')
            ->line('If you did not ask for this, change your password and tell your administrator at once.')
            ->salutation('Regards,'."\n".setting('company.name'));
    }
}
