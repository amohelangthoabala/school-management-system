<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\School;
use App\Support\AdmissionForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
     * The parent's own page for their application: what's done, what's
     * left, and once sent, what the school decided.
     */
    public function show(School $school, string $token): Response
    {
        $application = $this->find($school, $token);
        $steps = AdmissionForm::steps($school);
        $progress = AdmissionForm::progress($application, $school);
        $url = route('schools.apply.show', [$school, $application->token]);
        $documents = AdmissionForm::settings($school)['documents'];

        return Inertia::render('public/application', [
            'school' => $this->brand($school),
            'application' => [
                'reference' => $application->reference,
                'token' => $application->token,
                'status' => $application->status,
                'child' => $application->full_name,
                'child_first_name' => $application->first_name,
                'parent_first_name' => strtok($application->guardian_name, ' '),
                'submitted_at' => $application->submitted_at?->toIso8601String(),
                'decided_at' => $application->decided_at?->toIso8601String(),
                'decline_reason' => $application->status === 'declined' ? $application->decline_reason : null,
                'url' => $url,
                'whatsapp_self_url' => $application->whatsAppNumber() === null ? null : 'https://wa.me/'.ltrim($application->whatsAppNumber(), '+').'?text='.rawurlencode(__('My application for :child at :school. Continue it here: :url', [
                    'child' => $application->first_name, 'school' => $school->name, 'url' => $url,
                ])),
            ],
            'steps' => collect($steps)->map(fn ($s) => [
                'key' => $s['key'],
                'title' => $s['title'],
                'done' => $progress[$s['key']],
            ])->values(),
            'answers' => AdmissionForm::answers($application, $school),
            'declaration' => AdmissionForm::settings($school)['declaration'],
            // What to bring, and once the school is waiting for documents,
            // which ones it still needs.
            'documents' => $documents,
            'missingDocuments' => $application->status === 'documents'
                ? array_values(array_diff($documents, $application->documents_received ?? []))
                : [],
        ]);
    }

    public function editStep(School $school, string $token, string $step): Response|RedirectResponse
    {
        $application = $this->find($school, $token);

        if ($application->status !== 'draft') {
            return to_route('schools.apply.show', [$school, $token]);
        }

        $steps = AdmissionForm::steps($school);
        $index = collect($steps)->search(fn ($s) => $s['key'] === $step);
        abort_if($index === false, 404);

        return Inertia::render('public/application-step', [
            'school' => $this->brand($school),
            'application' => [
                'reference' => $application->reference,
                'token' => $application->token,
                'child_first_name' => $application->first_name,
            ],
            'step' => $steps[$index],
            'position' => ['index' => $index, 'total' => count($steps)],
            'previous' => $steps[$index - 1]['key'] ?? null,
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
        abort_unless($application->status === 'draft', 409);

        $steps = AdmissionForm::steps($school);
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

        return $next
            ? to_route('schools.apply.step', [$school, $token, $next['key']])
            : to_route('schools.apply.show', [$school, $token]);
    }

    public function submit(Request $request, School $school, string $token): RedirectResponse
    {
        $application = $this->find($school, $token);
        abort_unless($application->status === 'draft', 409);

        if (in_array(false, AdmissionForm::progress($application, $school), true)) {
            throw ValidationException::withMessages(['steps' => __('Finish every step before sending.')]);
        }

        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:1000'],
            'agree' => ['accepted'],
            'declaration_name' => ['required', 'string', 'max:150'],
        ], [
            'agree.accepted' => __('Tick the box to confirm the declaration.'),
        ], ['declaration_name' => 'your name']);

        $application->message = $data['message'] ?? null;
        $application->details = [
            ...($application->details ?? []),
            'declaration_name' => trim($data['declaration_name']),
            'declared_at' => now()->toIso8601String(),
        ];
        AdmissionForm::keepQuestions($application, $school);
        $application->status = 'pending';
        $application->submitted_at = now();
        $application->save();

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
        return [...AdmissionForm::values($application), ...AdmissionForm::derived($application->grade_level_id, $school)];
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
