<?php

namespace App\Support;

use App\Models\Application;
use App\Models\School;
use App\Notifications\ApplicationUpdate;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells the parent by email when their application moves, if they gave an
 * email address. A failed email never stops the school's work; the news is
 * on the parent's page either way.
 */
class ApplicationNews
{
    /**
     * @param  'received'|'accepted'|'declined'|'documents'  $kind
     * @param  list<string>  $documents
     * @return bool whether an email went
     */
    public static function send(Application $application, School $school, string $kind, array $documents = []): bool
    {
        $email = $application->guardian_email ?: $application->user?->email;

        if (blank($email) || ! $application->token) {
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
}
