<?php

namespace App\Http\Controllers;

use App\Actions\Admissions\ApplicantAccount;
use App\Actions\People\CheckLearnerDetails;
use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Admissions\ApplicationController;
use App\Http\Middleware\SetCurrentSchool;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Invoice;
use App\Models\School;
use App\Models\SignInLink;
use App\Models\User;
use App\Support\AdmissionForm;
use App\Support\ApplicationNews;
use App\Support\CurrentSchool;
use App\Support\Fees;
use App\Support\LinkPreview;
use App\Support\ParentPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Applying for a place from the school's public page.
 *
 * The parent starts with a few details and gets a private link to their
 * application. They fill it in step by step, can save and come back
 * later (the school can remind them on WhatsApp), and send it when every
 * step is done. The same link then shows the school's decision.
 */
class PublicApplicationController extends Controller
{
    use PasswordValidationRules;

    /**
     * The questions asked to start an application: who is applying, then
     * the child. They are the first questions of the parent and child steps.
     */
    private const START_FIELDS = [
        'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_reach', 'guardian_alt_phone',
        'has_second_parent', 'guardian2_name', 'guardian2_relationship', 'guardian2_phone', 'guardian2_reach',
        'first_name', 'middle_name', 'last_name', 'grade_level_id',
    ];

    /** Start questions that can't be emptied once answered. */
    private const KEEP_FIELDS = ['guardian_name', 'guardian_phone', 'first_name', 'last_name', 'grade_level_id'];

    public function create(School $school): Response
    {
        abort_if($school->status !== 'active', 404);

        $settings = AdmissionForm::settings($school);
        $fields = $this->startFields($school);

        return Inertia::render('public/apply', [
            'preview' => LinkPreview::forSchool($school, __('Apply to :school', ['school' => $school->name]), __('Apply online for a place for your child at :school.', ['school' => $school->name])),
            'school' => $this->brand($school),
            'open' => self::isOpen($school),
            'window' => self::window($school),
            'intro' => $settings['intro'],
            'steps' => collect(AdmissionForm::steps($school))->map(fn ($s) => Arr::only($s, ['key', 'title']))->all(),
            'fields' => $fields,
            'options' => Arr::only(AdmissionForm::options($school), ['grades', 'guardian_relationship', 'phone_reach']),
            'documents' => $settings['documents'],
        ]);
    }

    public function start(Request $request, School $school): RedirectResponse
    {
        abort_unless($school->status === 'active' && self::isOpen($school), 404);

        // A hidden field people never see; bots fill it in.
        if ($request->filled('website')) {
            return to_route('schools.apply', $school);
        }

        $fields = AdmissionForm::showing($this->startFields($school), $request->all());
        $data = $request->validate(
            AdmissionForm::rules($fields, $school, strict: true),
            ['regex' => __('Enter a phone number, e.g. 5812 3456.')],
            AdmissionForm::attributes($fields),
        );

        $application = new Application([
            'school_id' => $school->id,
            'reference' => Application::newReference(),
            'token' => Str::random(40),
            'status' => 'draft',
        ]);
        // The start page answers part of the parent steps; they count as
        // done once nothing they need is missing.
        AdmissionForm::fill($application, $data, 'parent');
        AdmissionForm::fill($application, [], 'second_parent');
        $application->save();

        $progress = AdmissionForm::progress($application, $school);
        $next = collect(AdmissionForm::steps($school))->first(fn ($s) => ! $progress[$s['key']]);

        return to_route('schools.apply.step', [$school, $application->token, $next['key']]);
    }

    /**
     * The registration fee for the parent: what it will be for the grade
     * applied for, or once admitted, the bill and what's left on it.
     *
     * @return array{name: string, amount: float, balance: float|null}|null
     */
    private function joiningFee(Application $application): ?array
    {
        if ($application->isExisting()) {
            return null;
        }

        if ($application->status === 'accepted' && $application->student_id) {
            $bill = Invoice::query()
                ->where('student_id', $application->student_id)
                ->whereNull('term_id')
                ->whereNotNull('title')
                ->where('status', '!=', 'cancelled')
                ->oldest('id')
                ->first();

            return $bill ? ['name' => $bill->title, 'amount' => (float) $bill->total_amount, 'balance' => (float) $bill->balance] : null;
        }

        $year = AcademicYear::query()->orderByDesc('is_current')->orderByDesc('start_date')->first();

        if ($application->status === 'declined' || $year === null || ! $application->grade_level_id) {
            return null;
        }

        $lines = Fees::joiningLines($application->grade_level_id, $year->id);

        return $lines === [] ? null : [
            'name' => count($lines) === 1 ? $lines[0]['description'] : __('Joining fees'),
            'amount' => round(array_sum(array_column($lines, 'amount')), 2),
            'balance' => null,
        ];
    }

    /**
     * The parent's own page for their application: what's done, what's
     * left, and once sent, what the school decided.
     */
    public function show(School $school, string $token): Response
    {
        $application = $this->find($school, $token);
        $steps = AdmissionForm::steps($school, $application->isExisting());
        $progress = AdmissionForm::progress($application, $school);
        $url = route('schools.apply.show', [$school, $application->token]);
        $documents = AdmissionForm::settings($school)['documents'];

        return Inertia::render('public/application', [
            // Pasted into a chat, the private link shows only the school.
            'preview' => $this->preview($application, $school),
            'school' => $this->brand($school),
            'application' => [
                'reference' => $application->reference,
                'token' => $application->token,
                'status' => $application->status,
                'existing' => $application->isExisting(),
                'child' => $application->full_name,
                'child_first_name' => $application->first_name,
                'parent_first_name' => strtok($application->guardian_name, ' '),
                'submitted_at' => $application->submitted_at?->toIso8601String(),
                'decided_at' => $application->decided_at?->toIso8601String(),
                'decline_reason' => $application->status === 'declined' ? $application->decline_reason : null,
                'url' => $url,
                'whatsapp_self_url' => $application->whatsAppNumber() === null ? null : 'https://wa.me/'.ltrim($application->whatsAppNumber(), '+').'?text='.rawurlencode(__($application->isExisting() ? ':child’s details for :school. Continue here: :url' : 'My application for :child at :school. Continue it here: :url', [
                    'child' => $application->first_name, 'school' => $school->name, 'url' => $url,
                ])),
            ],
            'steps' => collect($steps)->map(fn ($s) => [
                'key' => $s['key'],
                'title' => $s['title'],
                'done' => $progress[$s['key']],
            ])->values(),
            'joiningFee' => app(CurrentSchool::class)->runAs($school->id, fn () => $this->joiningFee($application)),
            'answers' => AdmissionForm::answers($application, $school),
            'declaration' => AdmissionForm::settings($school)['declaration'],
            // What to bring, and once the school is waiting for documents,
            // which ones it still needs.
            'documents' => $documents,
            'uploads' => ApplicationController::uploadsOf($application->load('uploads'), fn ($d) => route('schools.apply.documents.show', [$school, $application->token, $d->id])),
            'takesDocuments' => $application->takesDocuments() && ! $application->isExisting(),
            'missingDocuments' => $application->status === 'documents'
                ? array_values(array_diff($documents, $application->documents_received ?? []))
                : [],
            'account' => $this->account($application),
            // Who sends it: the account it will go with.
            'sender' => $application->status === 'draft' ? app(ApplicantAccount::class)->state($application) : null,
            // Signed in as the parent who sent it: their list of applications.
            'mineUrl' => Auth::check() && Auth::id() === $application->user_id ? route('applicant.home') : null,
        ]);
    }

    /**
     * Once a child is admitted, the application link is how the parent gets
     * into Leseli: straight to the child's page if they're signed in on this
     * phone, a password to choose if they've never signed in (for the first
     * days, like the link the school sends), or the sign-in page otherwise.
     *
     * @return array{state: string, child_url?: string, phone?: string|null, username?: string}|null
     */
    private function account(Application $application): ?array
    {
        $parent = $this->admittedParent($application);

        if ($parent === null) {
            return null;
        }

        if (Auth::id() === $parent->id) {
            return ['state' => 'signed_in', 'child_url' => route('children.show', $application->student_id)];
        }

        return [
            'state' => $this->canChoosePassword($application, $parent) ? 'choose_password' : 'sign_in',
            'phone' => $parent->phone,
            'username' => $parent->username,
        ];
    }

    private function admittedParent(Application $application): ?User
    {
        $id = $application->details['_parent_user_id'] ?? null;

        return in_array($application->status, ['accepted', 'checked'], true) && $application->student_id && $id ? User::find($id) : null;
    }

    /**
     * Only someone who has never signed in, and only in the first days
     * after the decision (or after the school sent the link).
     */
    private function canChoosePassword(Application $application, User $parent): bool
    {
        $since = collect([$application->decided_at, $application->reminded_at])->filter()->max();

        return $parent->last_login_at === null
            && $since?->isAfter(now()->subDays(SignInLink::DAYS_VALID));
    }

    /**
     * Leseli makes the admitted parent's password from the application link;
     * they stay signed in on this phone and see it once.
     */
    public function choosePassword(Request $request, School $school, string $token): RedirectResponse
    {
        $application = $this->find($school, $token);
        $parent = $this->admittedParent($application);
        abort_if($parent === null || ! $this->canChoosePassword($application, $parent), 403);

        $password = ParentPassword::issue($parent);

        if (Auth::check()) {
            Auth::logout();
        }

        Auth::login($parent, remember: true);
        $request->session()->regenerate();
        $request->session()->put(SetCurrentSchool::SESSION_KEY, $school->id);

        Inertia::flash('signIn', ParentPassword::card($parent, $password));

        return to_route('schools.apply.show', [$school, $token]);
    }

    public function editStep(School $school, string $token, string $step): Response|RedirectResponse
    {
        $application = $this->find($school, $token);

        if (! $this->isOpenForAnswers($application)) {
            return to_route('schools.apply.show', [$school, $token]);
        }

        $steps = AdmissionForm::steps($school, $application->isExisting());
        $index = collect($steps)->search(fn ($s) => $s['key'] === $step);
        abort_if($index === false, 404);

        return Inertia::render('public/application-step', [
            // Pasted into a chat, the private link shows only the school.
            'preview' => $this->preview($application, $school),
            'school' => $this->brand($school),
            'application' => [
                'existing' => $application->isExisting(),
                'reference' => $application->reference,
                'token' => $application->token,
                'child_first_name' => $application->first_name,
            ],
            'step' => $steps[$index],
            'position' => ['index' => $index, 'total' => count($steps)],
            'previous' => $steps[$index - 1]['key'] ?? null,
            // The last one to fill in: its button says what comes next.
            'lastToDo' => collect(AdmissionForm::progress($application, $school))->except($step)->every(fn ($done) => $done),
            // Asked on the start page already: folded away on the steps.
            'started' => self::START_FIELDS,
            'values' => $this->valuesFor($application, $school),
            'options' => [
                ...AdmissionForm::options($school),
                'last_grade' => AdmissionForm::lastGradeOptions($application->grade_level_id, $school),
            ],
        ]);
    }

    public function save(Request $request, School $school, string $token, string $step): RedirectResponse
    {
        $application = $this->find($school, $token);
        abort_unless($this->isOpenForAnswers($application), 409);

        $steps = AdmissionForm::steps($school, $application->isExisting());
        $index = collect($steps)->search(fn ($s) => $s['key'] === $step);
        abort_if($index === false, 404);

        $stepFields = $steps[$index]['fields'];
        $finishLater = $request->input('intent') === 'later';

        // Only the questions that show for these answers count; the others
        // are cleared (a "No" removes the details given after a "Yes").
        $answers = [
            ...AdmissionForm::values($application),
            ...$request->only(array_column($stepFields, 'key')),
        ];
        $fields = AdmissionForm::showing($stepFields, [
            ...$answers,
            ...AdmissionForm::derived(isset($answers['grade_level_id']) ? (int) $answers['grade_level_id'] : null, $school),
        ]);

        $data = $request->validate(
            AdmissionForm::rules($fields, $school, strict: ! $finishLater, options: [
                'last_grade' => AdmissionForm::lastGradeOptions($application->grade_level_id, $school),
            ]),
            [
                'regex' => __('Enter a phone number, e.g. 5812 3456.'),
                'required_with' => __('Add a phone number for this person.'),
            ],
            AdmissionForm::attributes($fields),
        );

        // Keep every question of the step, so a cleared answer is cleared.
        $data = collect($stepFields)->mapWithKeys(fn ($f) => [$f['key'] => $data[$f['key']] ?? null])->all();

        // The main details can't be emptied, even when finishing later.
        foreach (self::KEEP_FIELDS as $key) {
            if (array_key_exists($key, $data) && $data[$key] === null) {
                unset($data[$key]);
            }
        }

        AdmissionForm::fill($application, $data, $finishLater ? 'later' : $step, $stepFields);
        $application->save();

        if ($finishLater) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved. Keep your link to finish later.')]);

            return to_route('schools.apply.show', [$school, $token]);
        }

        $progress = AdmissionForm::progress($application, $school);
        $next = collect($steps)->slice($index + 1)->first(fn ($s) => ! $progress[$s['key']])
            ?? collect($steps)->first(fn ($s) => ! $progress[$s['key']]);

        if ($next) {
            return to_route('schools.apply.step', [$school, $token, $next['key']]);
        }

        // Every step done: straight to the declaration, so it gets sent.
        Inertia::flash('toast', ['type' => 'success', 'message' => $application->isExisting()
            ? __('All steps done. Agree and send them to the school.')
            : __('All steps done. Agree to the declaration and send it.')]);

        return redirect()->to(route('schools.apply.show', [$school, $token]).'#send');
    }

    public function submit(Request $request, School $school, string $token, CheckLearnerDetails $checkDetails, ApplicantAccount $account): RedirectResponse
    {
        $application = $this->find($school, $token);
        abort_unless($this->isOpenForAnswers($application), 409);

        if (in_array(false, AdmissionForm::progress($application, $school), true)) {
            throw ValidationException::withMessages(['steps' => __('Finish every step before sending.')]);
        }

        // A new application comes with the parent's account: their password
        // if they have one, a new one otherwise.
        $sender = $application->isExisting() ? null : $account->state($application)['state'];

        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:1000'],
            'agree' => ['accepted'],
            'declaration_name' => ['required', 'string', 'max:150'],
            ...match ($sender) {
                'existing' => ['password' => ['required', 'string']],
                default => [],
            },
        ], [
            'agree.accepted' => __('Tick the box to confirm the declaration.'),
        ], ['declaration_name' => 'your name']);

        // Leseli makes a new parent's password: shown once on the next
        // screen, and sent to them on WhatsApp.
        $newPassword = $sender === 'new' ? ParentPassword::make() : null;

        if ($sender !== null) {
            $parent = $account->attach($application, $newPassword ?? $data['password'] ?? null);

            if ($newPassword !== null) {
                Inertia::flash('signIn', ParentPassword::card($parent, $newPassword));
            }
        }

        $application->message = $data['message'] ?? null;
        $application->details = [
            ...($application->details ?? []),
            'declaration_name' => trim($data['declaration_name']),
            'declared_at' => now()->toIso8601String(),
        ];
        AdmissionForm::keepQuestions($application, $school);
        $application->submitted_at = now();

        if ($application->isExisting()) {
            // Already at the school: the details go straight onto the
            // learner's file; nothing for the office to decide.
            $application->status = 'checked';
            $application->save();
            $checkDetails->handle($application, $school);

            Inertia::flash('toast', ['type' => 'success', 'message' => __('Thank you. :school has :child’s details.', ['school' => $school->name, 'child' => $application->first_name])]);

            return to_route('schools.apply.show', [$school, $token]);
        }

        $application->status = 'pending';
        $application->save();
        ApplicationNews::send($application, $school, 'received', password: $newPassword);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Application sent to :school.', ['school' => $school->name])]);

        return to_route('schools.apply.show', [$school, $token]);
    }

    /**
     * Applications open once the school's page is public, the school takes
     * them, and today falls within its application dates (if it set any).
     * Parents who started before they closed can still finish and send.
     */
    public static function isOpen(School $school): bool
    {
        return $school->applicationsState() === 'open';
    }

    /**
     * What parents see about the application dates: when they open or
     * close, and the school's note while they're closed.
     *
     * @return array{state: string, open_on: string|null, close_on: string|null, closed_note: string|null}
     */
    public static function window(School $school): array
    {
        $state = $school->applicationsState();

        return [
            'state' => $state,
            'open_on' => $state === 'not_yet' ? $school->applications_open_on?->toDateString() : null,
            'close_on' => $state === 'open' ? $school->applications_close_on?->toDateString() : null,
            'closed_note' => $state === 'open' ? null : $school->applications_closed_note,
        ];
    }

    /** A new application not sent yet, or a learner's details to check. */
    private function isOpenForAnswers(Application $application): bool
    {
        return in_array($application->status, ['draft', 'update'], true);
    }

    /**
     * @return array{title: string, description: string, image: string|null}
     */
    private function preview(Application $application, School $school): array
    {
        return $application->isExisting()
            ? LinkPreview::forSchool($school, __(':school on Leseli', ['school' => $school->name]), __('Check your child’s details for :school.', ['school' => $school->name]))
            : LinkPreview::forSchool($school, __('Application to :school', ['school' => $school->name]), __('Continue or check an application for a place at :school.', ['school' => $school->name]));
    }

    private function find(School $school, string $token): Application
    {
        abort_if($school->status !== 'active', 404);

        return Application::withoutSchoolScope()
            ->where('school_id', $school->id)
            ->where('token', $token)
            ->firstOrFail();
    }

    /**
     * The answers so far for filling the form back in, with what we work
     * out ourselves: whether the grade is a primary school's first grade.
     *
     * @return array<string, string>
     */
    private function valuesFor(Application $application, School $school): array
    {
        $values = [...AdmissionForm::values($application), ...AdmissionForm::derived($application->grade_level_id, $school)];

        // Most families live near the school: start with its district.
        if (! isset($values['district']) && $school->district !== null) {
            $values['district'] = $school->district;
        }

        return $values;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function startFields(School $school): array
    {
        return collect(AdmissionForm::steps($school))
            ->flatMap(fn ($s) => $s['fields'])
            ->filter(fn ($f) => in_array($f['key'], self::START_FIELDS, true))
            ->sortBy(fn ($f) => array_search($f['key'], self::START_FIELDS, true))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function brand(School $school): array
    {
        return [
            'name' => $school->name,
            'slug' => $school->slug,
            'logo_url' => $school->logo_url,
            'phone' => $school->isPublic() ? $school->phone : null,
        ];
    }
}
