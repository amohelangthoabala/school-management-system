<?php

namespace App\Notifications;

use App\Models\Application;
use App\Models\School;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An email to the parent when their application moves: received, admitted,
 * not admitted, or the school needs documents. The same news is on their
 * application page and in their account; email is one more way to hear it.
 */
class ApplicationUpdate extends Notification
{
    use Queueable;

    public function __construct(
        public Application $application,
        public School $school,
        public string $kind,
        /** @var list<string> */
        public array $documents = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->application;
        $words = [
            'parent' => strtok($a->guardian_name, ' '),
            'child' => $a->first_name,
            'school' => $this->school->name,
            'ref' => $a->reference,
        ];
        $url = route('schools.apply.show', [$this->school, $a->token]);

        $mail = (new MailMessage)
            ->from(config('mail.from.address'), $this->school->name.' via Leseli')
            ->greeting(__('Dumela :parent,', $words));

        return match ($this->kind) {
            'received' => $mail
                ->subject(__(':school has your application for :child', $words))
                ->line(__(':school has your application for :child (reference :ref). They will let you know what they decide.', $words))
                ->line(__('Sign in to Leseli with your phone number and the password you got when you sent it, to follow it or add documents.'))
                ->action(__('See the application'), $url),
            'accepted' => $mail
                ->subject(__(':child is admitted to :school', $words))
                ->line(__('Good news: :child is admitted to :school.', $words))
                ->line(__('Sign in to Leseli with your phone number and password to see :child’s class, and later reports and messages from the school.', $words))
                ->action(__('Open Leseli'), $url),
            'declined' => $mail
                ->subject(__('Your application for :child at :school', $words))
                ->line(__(':school could not offer :child a place this time.', $words))
                ->when($a->decline_reason, fn (MailMessage $m) => $m->line(__('The school wrote: “:reason”', ['reason' => $a->decline_reason])))
                ->line(__('Your application stays on Leseli. If you have questions, please contact the school.'))
                ->action(__('See the application'), $url),
            'documents' => $mail
                ->subject(__(':school needs some documents for :child', $words))
                ->line(__(':school needs these documents for :child:', $words))
                ->lines(collect($this->documents)->map(fn ($d) => "• {$d}")->all())
                ->line(__('Add a photo or PDF of each one on the application page, or bring them to the school office.'))
                ->action(__('Add the documents'), $url),
        };
    }
}
