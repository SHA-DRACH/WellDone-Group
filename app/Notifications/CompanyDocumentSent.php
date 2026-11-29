<?php

namespace App\Notifications;

use App\Models\CompanyDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

/** A company document, attached as Word, with how to check it is genuine. */
class CompanyDocumentSent extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public CompanyDocument $document,
        public ?string $note = null,
        public ?string $name = null,
        public ?string $unsubscribeToken = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $entry = $this->document->registeredDocument()->firstOrFail();

        $mail = (new MailMessage)
            ->subject($this->document->title.' — '.setting('company.name'))
            ->greeting($this->name ? 'Hello '.$this->name.',' : 'Hello,');

        // Plain text from a form: escaped, so it can never become markup.
        foreach (preg_split('/\r?\n\s*\r?\n/', trim((string) $this->note)) as $paragraph) {
            if (filled($paragraph)) {
                $mail->line(e($paragraph));
            }
        }

        $mail->line('Please find attached: **'.e($this->document->title).'**')
            ->line('**Document ID:** '.$entry->doc_id)
            ->action('Check this document', $entry->verify_url)
            ->attachData((string) Storage::disk('local')->get($this->document->file_path), $this->document->file_name, [
                'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ]);

        if ($this->unsubscribeToken) {
            $mail->line('You receive this because you subscribed on our website. [Unsubscribe]('.route('site.newsletter.unsubscribe', $this->unsubscribeToken).').');
        }

        return $mail->salutation('Kind regards,'."\n".setting('company.name'));
    }
}
