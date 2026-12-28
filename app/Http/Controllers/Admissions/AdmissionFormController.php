<?php

namespace App\Http\Controllers\Admissions;

use App\Http\Controllers\Concerns\ScopesToSchool;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Support\AdmissionForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The school chooses which of the shared admission questions it asks,
 * which must be answered, adds questions of its own, lists the documents
 * parents must bring, and sets the words at the start and end of the form.
 */
class AdmissionFormController extends Controller
{
    use ScopesToSchool;

    public function edit(): Response
    {
        $school = School::findOrFail($this->schoolId());
        $settings = AdmissionForm::settings($school);

        return Inertia::render('applications/form', [
            'sections' => collect(AdmissionForm::catalogue())->map(fn ($section) => [
                ...Arr::only($section, ['key', 'title', 'description']),
                'optional' => in_array($section['key'], AdmissionForm::OPTIONAL_SECTIONS, true),
                // The second parent mirrors the first; emergency contacts are
                // one switch for the whole step.
                'fields' => in_array($section['key'], AdmissionForm::OPTIONAL_SECTIONS, true)
                    ? []
                    : collect($section['fields'])->map(fn ($f) => Arr::only($f, ['key', 'label', 'locked']))->all(),
            ]),
            'settings' => $settings,
            'defaultDeclaration' => AdmissionForm::DEFAULT_DECLARATION,
            'defaultOwnTitle' => AdmissionForm::DEFAULT_OWN_TITLE,
            'ownTypes' => AdmissionForm::OWN_TYPES,
            'maxOwnQuestions' => AdmissionForm::MAX_OWN_QUESTIONS,
            'applyUrl' => route('schools.apply', $school),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fields' => ['array'],
            'fields.*.ask' => ['boolean'],
            'fields.*.required' => ['boolean'],
            'sections' => ['array'],
            'sections.*' => ['boolean'],
            'intro' => ['nullable', 'string', 'max:1000'],
            'declaration' => ['nullable', 'string', 'max:2000'],
            'own' => ['array'],
            'own.title' => ['nullable', 'string', 'max:80'],
            'own.description' => ['nullable', 'string', 'max:300'],
            'own.questions' => ['array', 'max:'.AdmissionForm::MAX_OWN_QUESTIONS],
            'own.questions.*.key' => ['nullable', 'string', 'regex:/^c_[a-z0-9]{6}$/'],
            'own.questions.*.label' => ['required', 'string', 'max:200'],
            'own.questions.*.type' => ['required', Rule::in(AdmissionForm::OWN_TYPES)],
            'own.questions.*.choices' => ['array', 'max:20', 'required_if:own.questions.*.type,select'],
            'own.questions.*.choices.*' => ['nullable', 'string', 'max:100'],
            'own.questions.*.required' => ['boolean'],
            'documents' => ['array', 'max:20'],
            'documents.*' => ['nullable', 'string', 'max:120'],
        ], [
            'own.questions.*.label.required' => __('Write the question.'),
            'own.questions.*.choices.required_if' => __('Add the choices parents pick from.'),
        ]);

        $school = School::findOrFail($this->schoolId());
        $known = array_keys(AdmissionForm::settings($school)['fields']);

        $school->admission_form = [
            'fields' => collect($data['fields'] ?? [])
                ->only($known)
                ->map(fn ($f) => [
                    'ask' => (bool) ($f['ask'] ?? false),
                    'required' => (bool) ($f['ask'] ?? false) && (bool) ($f['required'] ?? false),
                ])
                ->all(),
            'sections' => collect($data['sections'] ?? [])
                ->only(AdmissionForm::OPTIONAL_SECTIONS)
                ->map(fn ($on) => (bool) $on)
                ->all(),
            'intro' => $data['intro'] ?? null,
            'declaration' => $data['declaration'] ?? null,
            'own' => [
                'title' => $data['own']['title'] ?? null,
                'description' => $data['own']['description'] ?? null,
                // New questions get a key that never changes, so answers
                // stay linked when a question is reworded or moved.
                'questions' => AdmissionForm::cleanQuestions(collect($data['own']['questions'] ?? [])
                    ->map(fn ($q) => [...$q, 'key' => ($q['key'] ?? null) ?: 'c_'.Str::lower(Str::random(6))])
                    ->all()),
            ],
            'documents' => collect($data['documents'] ?? [])->map(fn ($d) => trim((string) $d))->filter()->unique()->values()->all(),
        ];
        $school->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your application form is saved.')]);

        return back();
    }
}
