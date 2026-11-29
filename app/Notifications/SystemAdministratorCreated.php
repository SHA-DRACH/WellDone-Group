<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the executive that an account with full control has been created. */
class SystemAdministratorCreated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $name, public string $email, public string $createdBy) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New Super Administrator account created')
            ->greeting('Security notice')
            ->line('An account with full control of the system has been created.')
            ->line('**Account:** '.$this->name.' ('.$this->email.')')
            ->line('**Created by:** '.$this->createdBy)
            ->line('**When:** '.now()->format('d M Y, H:i'))
            ->action('Review accounts', route('admin.users.index'))
            ->line('If this was not expected, deactivate the account straight away.')
            ->salutation('Regards,'."\n".setting('company.name'));
    }
}
