<?php

use App\Models\School;
use App\Models\SignInLink;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Until the platform admin area exists, schools are approved from the
 * command line. Approving also publishes the school's page; the school's
 * admin can hide it again from their dashboard.
 */
Artisan::command('school:verify {school : The school id or slug} {--undo : Remove the verification}', function (string $school) {
    $record = School::query()
        ->where(is_numeric($school) ? 'id' : 'slug', $school)
        ->first();

    if ($record === null) {
        $this->error("No school found for \"{$school}\".");
        $this->line('Schools: '.School::query()->orderBy('id')->get(['id', 'slug'])->map(fn (School $s) => "{$s->id} ({$s->slug})")->implode(', '));

        return 1;
    }

    if ($this->option('undo')) {
        $record->forceFill(['verified_at' => null, 'published_at' => null])->save();
        $this->info("{$record->name} is no longer verified; its page is hidden.");

        return 0;
    }

    $record->forceFill([
        'verified_at' => $record->verified_at ?? now(),
        'published_at' => $record->published_at ?? now(),
    ])->save();

    $this->info("{$record->name} is verified and its page is live:");
    $this->line(route('schools.public', $record));

    return 0;
})->purpose('Approve (verify) a school and publish its page');

/*
 * Until email is set up, a forgotten password is reset with a one-time link
 * (the same "choose your password" page parents get). Send the printed link
 * to the person on WhatsApp. Their old password keeps working until they
 * choose a new one; the link works once, for 14 days.
 */
Artisan::command('leseli:reset-link {login : Their username, phone number or email}', function (string $login) {
    $login = trim($login);

    $users = match (true) {
        str_contains($login, '@') => User::query()->where('email', strtolower($login))->get(),
        PhoneNumber::looksLikePhone($login) => User::query()->where('phone', PhoneNumber::normalize($login))->get(),
        default => User::query()->where('username', strtolower($login))->get(),
    };

    if ($users->isEmpty()) {
        $this->error("No account found for \"{$login}\".");

        return 1;
    }

    if ($users->count() > 1) {
        $this->error('This number is used by more than one account. Use one of these usernames instead:');
        $users->each(fn (User $u) => $this->line("  {$u->username} ({$u->name})"));

        return 1;
    }

    $user = $users->first();
    $school = $user->schools()->orderByPivot('joined_at', 'desc')->first();

    if ($school === null) {
        $this->error("{$user->name} doesn't belong to a school yet, so there is no page to send them to.");

        return 1;
    }

    $link = SignInLink::issue($user, $school->id);

    $this->info("Reset link for {$user->name} (username {$user->username}, {$school->name}):");
    $this->line($link->url());
    $this->newLine();
    $this->line('Message to send on WhatsApp:');
    $this->line(__('Dumela :name. Here is your link to choose a new password for :school on Leseli (it works once, for :days days): :url', [
        'name' => strtok($user->name, ' '),
        'school' => $school->name,
        'days' => SignInLink::DAYS_VALID,
        'url' => $link->url(),
    ]));

    return 0;
})->purpose('Make a one-time link for someone to choose a new password');

/*
 * After a round of testing on the server: removes every school, account,
 * learner and uploaded file (logos, learner photos) and starts the
 * database again, empty. There is no undo.
 */
Artisan::command('leseli:wipe {--force : Skip the question (for scripts)}', function () {
    $this->warn('This deletes every school, account, learner, mark and uploaded file. There is no undo.');

    if (! $this->option('force') && $this->ask('Type WIPE to go ahead') !== 'WIPE') {
        $this->info('Nothing was deleted.');

        return 1;
    }

    $this->call('migrate:fresh', ['--force' => true]);

    foreach (['schools', 'students'] as $folder) {
        Storage::disk('public')->deleteDirectory($folder);
        Storage::disk('local')->deleteDirectory($folder);
    }

    $this->call('optimize:clear');
    $this->info('Leseli is empty. The first person to register creates the first school.');

    return 0;
})->purpose('Delete all data and uploads after testing');
