<?php

namespace App\Support;

use App\Models\Application;
use App\Models\School;
use App\Notifications\ApplicationUpdate;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells the parent when their application moves: a WhatsApp message (into
 * the outbox, sent once WhatsApp is switched on) and an email if they gave
 * an address. A failed message never stops the school's work; the news is
 * on the parent's page either way.
 */
class ApplicationNews
{
    /**
     * @param  'received'|'accepted'|'declined'|'documents'  $kind
     * @param  list<string>  $documents
     * @param  string|null  $password  a new account's password, for the
     *                                 "received" WhatsApp message
     * @return bool whether an email went
     */
    public static function send(Application $application, School $school, string $kind, array $documents = [], ?string $password = null): bool
    {
        if (! $application->token) {
            return false;
        }

        self::whatsApp($application, $school, $kind, $documents, $password);

        $email = $application->guardian_email ?: $application->user?->email;

        if (blank($email)) {
            return false;
        }

        try {
            Notification::route('mail', $email)->notify(new ApplicationUpdate($application, $school, $kind, $documents));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * @param  list<string>  $documents
     */
    private static function whatsApp(Application $application, School $school, string $kind, array $documents, ?string $password): void
    {
        $parent = $application->user;

        if ($parent === null) {
            return;
        }

        $name = strtok(trim($application->guardian_name ?: $parent->name), ' ') ?: $parent->name;
        $link = route('schools.apply.show', [$school, $application->token]);

        [$template, $params] = match ($kind) {
            'received' => ['application_received', [$name, $school->name, $application->first_name, $application->reference, self::signIn($parent->phone, $password), $link]],
            'accepted' => ['admitted', [$name, $application->first_name, $school->name, $link]],
            'declined' => ['not_admitted', [$name, $school->name, $application->first_name, $link]],
            'documents' => ['documents_needed', [$name, $school->name, $application->first_name, implode(', ', $documents) ?: __('the documents on your application'), $link]],
        };

        WhatsApp::queue($parent, $template, $params, $school->id, $application);
    }

    /**
     * The sentence that tells a parent how to sign in.
     */
    public static function signIn(?string $phone, ?string $password): string
    {
        return $password !== null
            ? __('To sign in: phone :phone, password :password.', ['phone' => PhoneNumber::display($phone), 'password' => $password])
            : __('Sign in with your phone number and your Leseli password.');
    }
}
