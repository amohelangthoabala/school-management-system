<?php

use App\Models\NotificationMessage;
use App\Models\School;
use App\Models\SignInLink;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\WhatsApp;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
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

    // Production blocks migrate:fresh by default (AppServiceProvider); this
    // command is the deliberate way to do it, after the question above.
    DB::prohibitDestructiveCommands(false);

    if ($this->call('migrate:fresh', ['--force' => true]) !== 0) {
        $this->error('The database could not be emptied, so nothing else was deleted.');

        return 1;
    }

    foreach (['schools', 'students', 'applications'] as $folder) {
        Storage::disk('public')->deleteDirectory($folder);
        Storage::disk('local')->deleteDirectory($folder);
    }

    $this->call('optimize:clear');
    $this->info('Leseli is empty. The first person to register creates the first school.');

    return 0;
})->purpose('Delete all data and uploads after testing');

Artisan::command('leseli:prune-applicants', function () {
    // Parents whose child wasn't admitted: their account goes a month after
    // the last decision. The applications stay, for the schools' records.
    // Anyone who is at a school (a parent, staff) keeps theirs.
    $users = User::query()
        ->whereHas('applications')
        ->whereDoesntHave('applications', fn ($q) => $q->where(fn ($w) => $w
            ->where('status', '!=', 'declined')
            ->orWhere('decided_at', '>', now()->subDays(30))))
        ->whereDoesntHave('schools')
        ->whereNotExists(fn ($q) => $q->from('guardians')->whereColumn('guardians.user_id', 'users.id'))
        ->get();

    $users->each->delete();
    $this->info(trans_choice(':count account removed.|:count accounts removed.', $users->count()));
})->purpose('Remove the accounts of parents whose children were not admitted, 30 days after the decision');

Schedule::command('leseli:prune-applicants')->dailyAt('02:30');

// No queue worker runs on the server: the scheduler sends what's waiting
// (announcement emails) every minute.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping();

/*
 * The WhatsApp outbox. Every message to a parent waits here until WhatsApp
 * is switched on (config/whatsapp.php says how).
 *
 *   php artisan leseli:whatsapp            what is waiting, sent, failed
 *   php artisan leseli:whatsapp templates  the texts to create in Meta
 *   php artisan leseli:whatsapp send       send everything waiting
 *   php artisan leseli:whatsapp retry      send the failed ones again
 */
Artisan::command('leseli:whatsapp {action=status}', function (string $action) {
    $outbox = fn () => NotificationMessage::withoutSchoolScope()->where('channel', 'whatsapp');

    if ($action === 'templates') {
        foreach (config('whatsapp.templates') as $template) {
            $this->line("<info>{$template['name']}</info> (Utility, English)");
            $this->line($template['text']);
            $this->newLine();
        }

        return 0;
    }

    if ($action === 'status') {
        $counts = $outbox()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $this->table(['Waiting', 'Sent', 'Failed'], [[(int) ($counts['queued'] ?? 0), (int) ($counts['sent'] ?? 0), (int) ($counts['failed'] ?? 0)]]);
        $this->line(WhatsApp::canSend()
            ? 'Sending is on: the scheduler sends new messages every minute.'
            : 'Sending is off. Set WHATSAPP_TOKEN, WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_SEND=true in .env, then run: php artisan leseli:whatsapp send');

        $outbox()->where('status', 'failed')->latest('failed_at')->limit(5)->get()
            ->each(fn ($m) => $this->warn("#{$m->id} {$m->template}: {$m->error}"));

        return 0;
    }

    if (! in_array($action, ['send', 'retry'], true)) {
        $this->error('Use: status, templates, send or retry.');

        return 1;
    }

    if (! WhatsApp::canSend()) {
        $this->error('Sending is off. Set WHATSAPP_TOKEN, WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_SEND=true in .env (then php artisan config:cache).');

        return 1;
    }

    if ($action === 'retry') {
        $this->info($outbox()->where('status', 'failed')->update(['status' => 'queued', 'error' => null, 'failed_at' => null]).' failed messages back in the outbox.');
    }

    $total = ['sent' => 0, 'failed' => 0];

    do {
        $batch = WhatsApp::sendQueued();
        $total['sent'] += $batch['sent'];
        $total['failed'] += $batch['failed'];
        $this->line("Sent {$total['sent']}, failed {$total['failed']}…");
    } while ($batch['sent'] + $batch['failed'] > 0 && $outbox()->where('status', 'queued')->exists());

    $this->info("Done: {$total['sent']} sent, {$total['failed']} failed.");

    return $total['failed'] > 0 ? 1 : 0;
})->purpose('See, and send, the WhatsApp messages waiting for parents');

// Once WhatsApp is switched on, new messages go out within a minute.
Schedule::call(fn () => WhatsApp::sendQueued(100))
    ->name('whatsapp-outbox')
    ->everyMinute()
    ->withoutOverlapping()
    ->when(fn () => WhatsApp::canSend());
