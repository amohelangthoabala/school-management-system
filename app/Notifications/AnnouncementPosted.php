<?php

namespace App\Notifications;

use App\Models\Announcement;
use App\Models\School;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * An announcement, emailed to a parent. Sent from the queue (the scheduler
 * works through it every minute), so posting to a big school stays quick.
 */
class AnnouncementPosted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Announcement $announcement, public School $school) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->announcement;
        $mail = (new MailMessage)
            ->from(config('mail.from.address'), $this->school->name.' via Leseli')
            ->subject($a->title)
            ->greeting(__('Dumela :name,', ['name' => Str::before($notifiable->name, ' ')]))
            ->lines(preg_split('/\R{2,}/', trim($a->body)) ?: [$a->body]);

        if ($a->attachment_path) {
            $mail->line(__('There is a :kind with this announcement on Leseli.', ['kind' => str_starts_with((string) $a->attachment_mime, 'image/') ? __('photo') : __('document')]));
        }

        return $mail
            ->action(__('Open Leseli'), route('announcements.index'))
            ->salutation(__('— :school', ['school' => $this->school->name]));
    }
}
