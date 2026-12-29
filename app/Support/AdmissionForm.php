<?php

namespace App\Support;

use App\Models\Application;
use App\Models\GradeLevel;
use App\Models\School;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The admission form every school shares.
 *
 * Every built-in question lives here, grouped into the steps parents go
 * through. A school chooses which of them it asks and which must be
 * answered, and can add a step of its own questions (all kept in
 * schools.admission_form), so every school keeps the same data layout.
 * Answers that have their own column on `applications` are stored there;
 * the rest, the school's own questions included, go into
 * `applications.details`. When a parent sends the form, the school's own
 * questions are copied into the application too, so later changes to the
 * form never change what an old application meant.
 */
final class AdmissionForm
{
    /** Answers kept in their own `applications` column. */
    public const COLUMNS = [
        'first_name', 'middle_name', 'last_name', 'date_of_birth', 'gender', 'grade_level_id',
        'address', 'previous_school', 'guardian_name', 'guardian_phone', 'guardian_email',
        'guardian_relationship', 'message',
    ];

    /**
     * Not asked about a learner already at the school (their parent checks
     * the details the office imported): where they were before, and the
     * grade they're applying for.
     */
    public const NOT_FOR_EXISTING = [
        'grade_level_id', 'been_to_school', 'previous_school', 'previous_school_location',
        'last_grade', 'leaving_reason', 'repeated_grade', 'instruction_language',
    ];

    /** Steps the school can leave out entirely. */
    public const OPTIONAL_SECTIONS = ['second_parent', 'emergency'];

    /** Kinds of question a school can add itself. */
    public const OWN_TYPES = ['text', 'textarea', 'yesno', 'select', 'date', 'phone'];

    public const MAX_OWN_QUESTIONS = 30;

    public const DEFAULT_OWN_TITLE = 'A few more questions';

    /**
     * Worked out from the grade the child is applying for, not asked:
     * "yes" when it is the first grade of a primary school, the only
     * grade where a child may be new to school.
     */
    public const FIRST_GRADE = '_first_grade';

    /** What most schools ask parents to bring. Each school edits the list. */
    public const DEFAULT_DOCUMENTS = [
        'Birth certificate (certified copy)',
        'Latest school report',
        'Transfer letter from the last school',
        'Parent’s ID or passport (copy)',
        'Two passport photos',
    ];

    public const DEFAULT_DECLARATION = 'I declare that the information in this form is true and complete, and I will tell the school about any important changes. I understand that the school will use it for admission, my child’s learning and safety, communication and school administration, and will keep it private.';

    /**
     * Every step and question, with what a school gets before it changes
     * anything. `locked` questions are always asked and always required.
     *
     * @return list<array{key: string, title: string, description: string, fields: list<array<string, mixed>>}>
     */
    public static function catalogue(): array
    {
        // Ask yes or no first, then the details only when they apply, so
        // "No" is an answer rather than an empty box.
        $first = [[self::FIRST_GRADE, ['no']], ['been_to_school', ['yes']]];

        return [
            // Whoever fills in the form starts with themselves, then anyone
            // applying with them, then the child.
            [
                'key' => 'parent',
                'title' => 'You, the parent or guardian',
                'description' => 'If your child is accepted, this phone number becomes your sign-in to see reports and messages.',
                'fields' => self::parentFields('guardian', main: true),
            ],
            [
                'key' => 'second_parent',
                'title' => 'Another parent or guardian',
                'description' => 'If the child’s other parent or a guardian is applying with you, add them here. They get their own sign-in.',
                'fields' => [
                    self::field('has_second_parent', 'Is another parent or guardian applying with you?', 'yesno', required: true, wide: true, answers: ['no' => 'No, just me', 'yes' => 'Yes, add them'], hint: 'You can also add them later in the form.'),
                    ...self::parentFields('guardian2', main: false),
                ],
            ],
            [
                'key' => 'child',
                'title' => 'Your child',
                'description' => 'As written on the birth certificate.',
                'fields' => [
                    self::field('first_name', 'First name', locked: true),
                    self::field('middle_name', 'Middle name'),
                    self::field('last_name', 'Surname', locked: true),
                    self::field('preferred_name', 'Name they like to be called', ask: false),
                    self::field('date_of_birth', 'Date of birth', 'date', required: true),
                    self::field('place_of_birth', 'Place of birth', ask: false),
                    self::field('gender', 'Gender', 'select', required: true, options: 'gender'),
                    self::field('nationality', 'Nationality', ask: false, placeholder: 'Mosotho'),
                    self::field('id_number', 'Birth certificate or ID number'),
                    self::field('grade_level_id', 'Grade applying for', 'select', locked: true, options: 'grades'),
                    self::field('address', 'Home address, village or area', required: true, wide: true),
                    self::field('district', 'District', 'select', required: true, options: 'lesotho_district'),
                ],
            ],
            [
                'key' => 'history',
                'title' => 'School so far',
                'description' => 'The school your child is at now, or went to last.',
                'fields' => [
                    // Only children starting in a primary school's first grade
                    // may be new to school; everyone else has a last school.
                    self::field('been_to_school', 'Has your child been to school before, including pre-school?', 'yesno', required: true, wide: true, when: [[self::FIRST_GRADE, ['yes']]]),
                    self::field('previous_school', 'Current or last school', required: true, when: $first),
                    self::field('previous_school_location', 'Where is that school?', required: true, placeholder: 'Village or town', when: $first),
                    self::field('last_grade', 'Last grade your child was in', 'radio', required: true, options: 'last_grade', wide: true, when: $first),
                    self::field('leaving_reason', 'Reason for leaving', 'textarea', ask: false, when: $first),
                    self::field('repeated_grade', 'Has your child repeated a grade? If yes, which?', ask: false, wide: true, when: $first),
                    self::field('instruction_language', 'Language of teaching at that school', ask: false, when: $first),
                    self::field('needs_learning_support', 'Does your child need extra help with learning?', 'yesno', required: true, wide: true),
                    self::field('learning_support', 'What help do they need?', 'textarea', required: true, when: [['needs_learning_support', ['yes']]]),
                ],
            ],
            [
                'key' => 'health',
                'title' => 'Health',
                'description' => 'Only the school office sees this.',
                'fields' => [
                    ...self::gated('allergies', 'Does your child have any allergies?', 'What are they allergic to?', 'Peanuts, penicillin, bee stings…'),
                    ...self::gated('medical_conditions', 'Does your child have a medical condition the school should know about?', 'Which condition?', 'Asthma, epilepsy, diabetes…'),
                    ...self::gated('medication', 'Does your child need medicine during school hours?', 'Which medicine, and when?'),
                    ...self::gated('dietary_needs', 'Does your child have food needs or restrictions?', 'What should the school know?'),
                    ...self::gated('support_needs', 'Does your child need physical or accessibility support?', 'What support do they need?'),
                    self::field('medical_consent', 'May the school get emergency medical help for your child if needed?', 'yesno', required: true, wide: true),
                ],
            ],
            [
                'key' => 'emergency',
                'title' => 'Emergency contacts',
                'description' => 'People the school can call if they cannot reach you.',
                'fields' => [
                    // Each name takes a full row, so a contact's details sit together.
                    self::field('emergency1_name', 'Contact 1: full name', required: true, wide: true),
                    self::field('emergency1_relationship', 'Relationship to your child', required: true, placeholder: 'Aunt, neighbour…'),
                    self::field('emergency1_phone', 'Phone number', 'phone', required: true),
                    self::field('emergency2_name', 'Contact 2: full name', wide: true),
                    self::field('emergency2_relationship', 'Relationship to your child'),
                    self::field('emergency2_phone', 'Phone number', 'phone'),
                ],
            ],
        ];
    }

    /**
     * A yes/no question and, on yes, the details (required then).
     *
     * @return list<array<string, mixed>>
     */
    private static function gated(string $key, string $question, string $detail, ?string $placeholder = null): array
    {
        return [
            self::field("has_{$key}", $question, 'yesno', required: true, wide: true),
            self::field($key, $detail, 'textarea', required: true, placeholder: $placeholder, when: [["has_{$key}", ['yes']]]),
        ];
    }

    /**
     * The same questions for the main and the second parent. The second
     * parent's questions follow the school's choices for the first, and
     * appear once the parent says someone is applying with them.
     *
     * @return list<array<string, mixed>>
     */
    private static function parentFields(string $p, bool $main): array
    {
        $when = $main ? null : [['has_second_parent', ['yes']]];
        $live = $main ? 'Do you live with the child?' : 'Do they live with the child?';

        return [
            self::field("{$p}_name", $main ? 'Your full name' : 'Their full name', locked: $main, when: $when),
            self::field("{$p}_relationship", 'Relationship to the child', 'select', required: true, options: 'guardian_relationship', when: $when),
            self::field("{$p}_phone", 'Phone number', 'phone', locked: $main, when: $when),
            self::field("{$p}_reach", $main ? 'How can we reach you on this number?' : 'How can we reach them on this number?', 'checks', required: true, options: 'phone_reach', wide: true, hint: 'Tick all that work.', when: $when),
            // A WhatsApp number may not take calls, so offer room for another.
            self::field("{$p}_alt_phone", 'Another number, if you have one', 'phone', when: [...($when ?? []), ["{$p}_reach", ['whatsapp']]], all: ! $main),
            self::field("{$p}_email", 'Email', 'email', when: $when),
            self::field("{$p}_id_number", 'National ID or passport number', ask: false, when: $when),
            self::field("{$p}_lives_with_child", $live, 'yesno', required: true, wide: true, when: $when),
            self::field("{$p}_address", $main ? 'Your home address' : 'Their home address', required: true, wide: true, when: [...($when ?? []), ["{$p}_lives_with_child", ['no']]], all: ! $main),
            self::field("{$p}_chief", 'Chief', required: true, placeholder: 'The chief of your village or area', when: $when),
            self::field("{$p}_chief_phone", 'Chief’s phone number', 'phone', ask: false, when: $when),
            self::field("{$p}_postal_address", 'Postal address', ask: false, when: $when),
            self::field("{$p}_occupation", 'Occupation', required: true, placeholder: 'Nurse, farmer, not working…', when: $when),
            self::field("{$p}_employer", 'Employer or business', ask: false, when: $when),
            self::field("{$p}_work_phone", 'Work phone number', 'phone', ask: false, when: $when),
            self::field("{$p}_contact_method", 'Best way to reach you', 'select', ask: false, options: 'contact_method', when: $when),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function field(
        string $key,
        string $label,
        string $type = 'text',
        bool $ask = true,
        bool $required = false,
        bool $locked = false,
        ?string $options = null,
        bool $wide = false,
        ?string $placeholder = null,
        ?array $when = null,
        bool $all = false,
        ?array $answers = null,
        ?string $hint = null,
        ?array $labels = null,
    ): array {
        return [
            'key' => $key,
            'label' => $label,
            'type' => $type,
            'ask' => $ask || $locked,
            'required' => $required || $locked,
            'locked' => $locked,
            'options' => $options,
            'wide' => $wide || $type === 'textarea',
            'placeholder' => $placeholder,
            // Shown only when another answer is one of these values:
            // [[key, values], …], any of them (or all of them with $all).
            'when' => $when ? ['all' => $all, 'rules' => $when] : null,
            'answers' => $answers,
            'hint' => $hint,
            // The label follows another answer: [key, [value => label]].
            'labels' => $labels ? ['key' => $labels[0], 'map' => $labels[1]] : null,
        ];
    }

    /**
     * The school's choices, with defaults for anything it hasn't set.
     *
     * @return array{fields: array<string, array{ask: bool, required: bool}>, sections: array<string, bool>, intro: string|null, declaration: string, own: array{title: string, description: string|null, questions: list<array{key: string, label: string, type: string, choices: list<string>, required: bool}>}, documents: list<string>}
     */
    public static function settings(School $school): array
    {
        $saved = $school->admission_form ?? [];
        $fields = [];

        foreach (self::catalogue() as $section) {
            if ($section['key'] === 'second_parent') {
                continue; // follows the main parent's choices
            }

            foreach ($section['fields'] as $f) {
                $choice = $saved['fields'][$f['key']] ?? [];
                $ask = $f['locked'] || (bool) ($choice['ask'] ?? $f['ask']);
                $fields[$f['key']] = [
                    'ask' => $ask,
                    'required' => $f['locked'] || ($ask && (bool) ($choice['required'] ?? $f['required'])),
                ];
            }
        }

        return [
            'fields' => $fields,
            'sections' => collect(self::OPTIONAL_SECTIONS)
                ->mapWithKeys(fn ($key) => [$key => (bool) ($saved['sections'][$key] ?? true)])
                ->all(),
            'intro' => $saved['intro'] ?? null,
            'declaration' => ($saved['declaration'] ?? null) ?: self::DEFAULT_DECLARATION,
            'own' => [
                'title' => ($saved['own']['title'] ?? null) ?: self::DEFAULT_OWN_TITLE,
                'description' => $saved['own']['description'] ?? null,
                'questions' => self::cleanQuestions($saved['own']['questions'] ?? []),
            ],
            'documents' => array_values($saved['documents'] ?? self::DEFAULT_DOCUMENTS),
        ];
    }

    /**
     * The school's own questions in a tidy shape (they come from JSON).
     *
     * @param  array<int, mixed>  $questions
     * @return list<array{key: string, label: string, type: string, choices: list<string>, required: bool}>
     */
    public static function cleanQuestions(array $questions): array
    {
        return collect($questions)
            ->filter(fn ($q) => is_array($q) && preg_match('/^c_[a-z0-9]{6}$/', $q['key'] ?? '') && trim($q['label'] ?? '') !== '' && in_array($q['type'] ?? null, self::OWN_TYPES, true))
            ->map(fn ($q) => [
                'key' => $q['key'],
                'label' => trim($q['label']),
                'type' => $q['type'],
                'choices' => $q['type'] === 'select'
                    ? collect($q['choices'] ?? [])->map(fn ($c) => trim((string) $c))->filter()->unique()->values()->all()
                    : [],
                'required' => (bool) ($q['required'] ?? false),
            ])
            ->reject(fn ($q) => $q['type'] === 'select' && $q['choices'] === [])
            ->unique('key')
            ->take(self::MAX_OWN_QUESTIONS)
            ->values()
            ->all();
    }

    /**
     * The step with the school's own questions, if it has any.
     *
     * @return array{key: string, title: string, description: string, fields: list<array<string, mixed>>}|null
     */
    private static function ownStep(array $settings): ?array
    {
        if ($settings['own']['questions'] === []) {
            return null;
        }

        return [
            'key' => 'own',
            'title' => $settings['own']['title'],
            'description' => $settings['own']['description'] ?? '',
            'fields' => array_map(fn ($q) => self::ownField($q), $settings['own']['questions']),
        ];
    }

    /**
     * One of the school's own questions, shaped like a built-in one.
     *
     * @param  array{key: string, label: string, type: string, choices?: list<string>, required?: bool}  $q
     * @return array<string, mixed>
     */
    private static function ownField(array $q): array
    {
        return [
            'key' => $q['key'],
            'label' => $q['label'],
            'type' => $q['type'],
            'required' => (bool) ($q['required'] ?? false),
            'options' => null,
            'choices' => $q['choices'] ?? [],
            'wide' => in_array($q['type'], ['textarea', 'yesno'], true) || mb_strlen($q['label']) > 40,
            'placeholder' => null,
        ];
    }

    /**
     * The steps this school's parents fill in: only the questions it asks,
     * with its required choices applied.
     *
     * @return list<array{key: string, title: string, description: string, fields: list<array<string, mixed>>}>
     */
    public static function steps(School $school, bool $existing = false): array
    {
        $settings = self::settings($school);
        $words = $existing ? self::existingWords() : [];
        $steps = [];

        $own = self::ownStep($settings);

        foreach (self::catalogue() as $section) {
            // The school's own questions come before the emergency contacts.
            if ($section['key'] === 'emergency' && $own) {
                $steps[] = $own;
                $own = null;
            }

            if (in_array($section['key'], self::OPTIONAL_SECTIONS, true) && ! $settings['sections'][$section['key']]) {
                continue;
            }

            $fields = [];

            foreach ($section['fields'] as $f) {
                if ($existing && in_array($f['key'], self::NOT_FOR_EXISTING, true)) {
                    continue;
                }

                $f = [...$f, ...($words['fields'][$f['key']] ?? [])];

                if ($f['key'] === 'has_second_parent') {
                    // asked whenever the step is on
                } elseif ($section['key'] === 'second_parent') {
                    $choice = $settings['fields'][self::mainParentKey($f['key'])];
                    // The second parent usually shares the household's chief.
                    $f['required'] = $choice['required'] && $f['key'] !== 'guardian2_chief';
                    $f['ask'] = $choice['ask'];
                } elseif ($section['key'] === 'emergency') {
                    $f['ask'] = true; // the whole step is on or off
                } else {
                    $f = [...$f, ...$settings['fields'][$f['key']]];
                }

                if ($f['ask']) {
                    $fields[] = Arr::only($f, ['key', 'label', 'type', 'required', 'options', 'wide', 'placeholder', 'when', 'answers', 'hint', 'labels']);
                }
            }

            $fields = self::withoutMissingConditions($fields);

            if ($fields !== []) {
                $steps[] = [...Arr::only($section, ['key', 'title', 'description']), ...($words['sections'][$section['key']] ?? []), 'fields' => $fields];
            }
        }

        if ($own) {
            $steps[] = $own;
        }

        return $steps;
    }

    /**
     * Words for a parent checking the details of a child who is already at
     * the school, in place of the ones about applying.
     *
     * @return array{sections: array<string, array<string, string>>, fields: array<string, array<string, mixed>>}
     */
    private static function existingWords(): array
    {
        return [
            'sections' => [
                'parent' => ['description' => 'This phone number is your sign-in to see your child’s reports and school messages.'],
                'second_parent' => ['description' => 'The child’s other parent or a guardian the school should know about. They get their own sign-in.'],
                'history' => ['title' => 'Learning', 'description' => 'So the teachers know how to help.'],
            ],
            'fields' => [
                'has_second_parent' => ['label' => 'Is there another parent or guardian the school should know about?', 'hint' => null],
            ],
        ];
    }

    /**
     * A question that depends on one the school doesn't ask is always shown.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private static function withoutMissingConditions(array $fields): array
    {
        $asked = array_column($fields, 'key');

        return array_map(function (array $f) use ($asked) {
            if ($f['when'] !== null) {
                $rules = array_values(array_filter($f['when']['rules'], fn ($r) => str_starts_with($r[0], '_') || in_array($r[0], $asked, true)));
                $f['when'] = $rules === [] ? null : [...$f['when'], 'rules' => $rules];
            }

            if ($f['labels'] !== null && ! in_array($f['labels']['key'], $asked, true)) {
                $f['labels'] = null;
            }

            return $f;
        }, $fields);
    }

    /**
     * How a number can be reached, from a "reach" answer: calls, whatsapp
     * and/or sms. Older answers were one choice ("whatsapp_calls" and so on).
     *
     * @return list<string>
     */
    public static function channels(?string $reach): array
    {
        return match ($reach) {
            null, '' => [],
            'whatsapp_calls' => ['calls', 'whatsapp'],
            default => array_values(array_filter(explode(',', $reach))),
        };
    }

    /**
     * Whether a question shows, given the answers so far.
     *
     * @param  array<string, mixed>  $f
     * @param  array<string, mixed>  $values
     */
    public static function shows(array $f, array $values): bool
    {
        if (($f['when'] ?? null) === null) {
            return true;
        }

        $matches = array_map(
            // Tick-box answers hold several values; any one of them counts.
            fn ($rule) => array_intersect(explode(',', (string) ($values[$rule[0]] ?? '')), $rule[1]) !== [],
            $f['when']['rules'],
        );

        return $f['when']['all'] ? ! in_array(false, $matches, true) : in_array(true, $matches, true);
    }

    /**
     * Only the questions that show, given the answers so far.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $values
     * @return list<array<string, mixed>>
     */
    public static function showing(array $fields, array $values): array
    {
        return array_values(array_filter($fields, fn ($f) => self::shows($f, $values)));
    }

    /**
     * Answers worked out rather than asked (see FIRST_GRADE).
     *
     * @return array<string, string>
     */
    public static function derived(?int $gradeId, School $school): array
    {
        $first = $school->hasLevel('primary') && $gradeId !== null && GradeLevel::withoutSchoolScope()
            ->where('school_id', $school->id)
            ->orderBy('sort_order')->orderBy('id')
            ->value('id') === $gradeId;

        return [self::FIRST_GRADE => $first ? 'yes' : 'no'];
    }

    /**
     * The grade before the one applied for, to fill in "last grade
     * completed": the school's previous grade, or "Grade 7" for "Grade 8".
     */
    public static function gradeBefore(?int $gradeId, School $school): ?string
    {
        $grades = GradeLevel::withoutSchoolScope()->where('school_id', $school->id)
            ->orderBy('sort_order')->orderBy('id')->get(['id', 'name']);
        $index = $grades->search(fn (GradeLevel $g) => $g->id === $gradeId);

        if ($index === false) {
            return null;
        }

        if ($index > 0) {
            return $grades[$index - 1]->name;
        }

        return preg_match('/^(Grade|Standard|Std\.?)\s*(\d+)$/i', trim($grades[$index]->name), $m) && (int) $m[2] > 1
            ? $m[1].' '.((int) $m[2] - 1)
            : null;
    }

    /**
     * The two answers to "last grade your child was in": the grade before
     * the one applied for, or the same grade for a child repeating it.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function lastGradeOptions(?int $gradeId, School $school): array
    {
        $grade = GradeLevel::withoutSchoolScope()->where('school_id', $school->id)->find($gradeId);

        if ($grade === null) {
            return [];
        }

        $before = self::gradeBefore($gradeId, $school)
            ?? (self::derived($gradeId, $school)[self::FIRST_GRADE] === 'yes' ? 'Pre-school or Reception' : "The grade before {$grade->name}");

        return [
            ['value' => $before, 'label' => $before],
            ['value' => $grade->name, 'label' => "{$grade->name} (repeating it)"],
        ];
    }

    public static function step(School $school, string $key): ?array
    {
        return collect(self::steps($school))->firstWhere('key', $key);
    }

    private static function mainParentKey(string $key): string
    {
        return preg_replace('/^guardian2_/', 'guardian_', $key);
    }

    /**
     * Choices for select questions, as {value, label}.
     *
     * @return array<string, list<array{value: string, label: string}>>
     */
    public static function options(School $school): array
    {
        return [
            'grades' => GradeLevel::withoutSchoolScope()
                ->where('school_id', $school->id)
                ->orderBy('sort_order')
                ->get(['id', 'name'])
                ->map(fn (GradeLevel $g) => ['value' => (string) $g->id, 'label' => $g->name])
                ->all(),
            'gender' => Constants::selectOptions('gender'),
            'guardian_relationship' => Constants::selectOptions('guardian_relationship'),
            'lesotho_district' => Constants::selectOptions('lesotho_district'),
            'contact_method' => Constants::selectOptions('contact_method'),
            'phone_reach' => Constants::selectOptions('phone_reach'),
        ];
    }

    /**
     * Validation for one step. "Strict" means the parent pressed Continue:
     * required questions must be answered. Saving to finish later only
     * checks that what was typed makes sense.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, list<mixed>>
     */
    public static function rules(array $fields, School $school, bool $strict, array $options = []): array
    {
        $rules = [];

        foreach ($fields as $f) {
            $rule = [$strict && $f['required'] ? 'required' : 'nullable'];

            $rule = [...$rule, ...match ($f['type']) {
                'textarea' => ['string', 'max:1000'],
                'date' => ['date', 'before:today', 'after:1990-01-01'],
                'phone' => ['string', 'max:20', 'regex:/^[+\d][\d\s\-()]{6,}$/'],
                'email' => ['email', 'max:150'],
                'yesno' => ['in:yes,no'],
                'checks' => ['string', fn ($attribute, $value, $fail) => array_diff(explode(',', (string) $value), array_keys(Constants::options($f['options']))) === []
                    ?: $fail(__('Choose from the list.'))],
                'radio' => isset($options[$f['options']])
                    ? [Rule::in(array_column($options[$f['options']], 'value'))]
                    : [Constants::rule($f['options'])],
                'select' => ($f['choices'] ?? []) !== []
                    ? [Rule::in($f['choices'])]
                    : ($f['options'] === 'grades'
                    ? ['integer', fn ($attribute, $value, $fail) => GradeLevel::withoutSchoolScope()
                        ->where('school_id', $school->id)->whereKey($value)->exists() ?: $fail(__('Choose a grade from the list.'))]
                    : [Constants::rule($f['options'])]),
                default => ['string', 'max:150'],
            }];

            $rules[$f['key']] = $rule;
        }

        // A second parent or emergency contact needs a number to be useful.
        foreach (['guardian2', 'emergency1', 'emergency2'] as $p) {
            if ($strict && isset($rules["{$p}_phone"], $rules["{$p}_name"]) && $rules["{$p}_phone"][0] !== 'required') {
                // Keep nullable: an empty phone with no name is fine.
                array_unshift($rules["{$p}_phone"], "required_with:{$p}_name");
            }
        }

        return $rules;
    }

    /**
     * Friendlier names in validation messages.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, string>
     */
    public static function attributes(array $fields): array
    {
        return collect($fields)->mapWithKeys(fn ($f) => [$f['key'] => mb_strtolower(rtrim($f['label'], '?'))])->all();
    }

    /**
     * Store a step's answers: main ones in their columns, the rest in details.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $fields  the step's questions, for the school's own ones
     */
    public static function fill(Application $application, array $data, string $step, array $fields = []): void
    {
        $details = $application->details ?? [];
        $types = collect($fields)->pluck('type', 'key');

        foreach ($data as $key => $value) {
            $value = is_string($value) ? trim($value) : $value;
            $value = $value === '' ? null : $value;

            if ($value !== null && (self::typeOf($key) ?? $types[$key] ?? null) === 'phone') {
                $value = PhoneNumber::normalize($value);
            }

            if (in_array($key, self::COLUMNS, true)) {
                $application->{$key} = $value;
            } elseif ($value === null) {
                unset($details[$key]);
            } else {
                $details[$key] = $value;
            }
        }

        $details['_saved_steps'] = array_values(array_unique([...($details['_saved_steps'] ?? []), $step]));
        $application->details = $details;
    }

    /**
     * Every answer so far, by question key (for filling the form back in).
     *
     * @return array<string, string>
     */
    public static function values(Application $application): array
    {
        $values = collect($application->details ?? [])
            ->reject(fn ($v, $key) => str_starts_with($key, '_') || ! is_scalar($v))
            ->all();

        foreach (self::COLUMNS as $column) {
            $value = $application->{$column};

            if ($value !== null) {
                $values[$column] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value;
            }
        }

        return array_map(fn ($v) => (string) $v, $values);
    }

    /**
     * Which steps are done: saved at least once with every required answer.
     *
     * @return array<string, bool>
     */
    public static function progress(Application $application, School $school): array
    {
        $values = [...self::values($application), ...self::derived($application->grade_level_id, $school)];
        $saved = $application->details['_saved_steps'] ?? [];

        return collect(self::steps($school, $application->isExisting()))->mapWithKeys(function (array $step) use ($values, $saved) {
            $missing = collect(self::showing($step['fields'], $values))->contains(fn ($f) => $f['required'] && ($values[$f['key']] ?? '') === '');

            foreach (['guardian2', 'emergency1', 'emergency2'] as $p) {
                if (($values["{$p}_name"] ?? '') !== '' && ($values["{$p}_phone"] ?? '') === '' && collect($step['fields'])->contains('key', "{$p}_phone")) {
                    $missing = true;
                }
            }

            return [$step['key'] => in_array($step['key'], $saved, true) && ! $missing];
        })->all();
    }

    /**
     * The answers as the school reads them: each step's questions and the
     * parent's answers, in words.
     *
     * @return list<array{key: string, title: string, rows: list<array{label: string, value: string}>}>
     */
    public static function answers(Application $application, School $school): array
    {
        $values = self::values($application);
        $options = collect(self::options($school))->map(fn ($list) => collect($list)->pluck('label', 'value'));
        $sections = [];

        foreach (self::catalogue() as $section) {
            $rows = [];

            foreach ($section['fields'] as $f) {
                $value = $values[$f['key']] ?? null;

                if ($value === null || $value === '') {
                    continue;
                }

                $rows[] = ['label' => $f['label'], 'value' => match (true) {
                    $f['type'] === 'yesno' => $value === 'yes' ? 'Yes' : 'No',
                    in_array($f['type'], ['select', 'radio'], true) => (string) ($options[$f['options']][$value] ?? $value),
                    $f['type'] === 'checks' => collect(self::channels($value))->map(fn ($v) => $options[$f['options']][$v] ?? $v)->implode(', '),
                    $f['type'] === 'date' => Carbon::parse($value)->format('j M Y'),
                    default => $value,
                }];
            }

            if ($rows !== []) {
                $sections[] = ['key' => $section['key'], 'title' => $section['title'], 'rows' => $rows];
            }
        }

        // The school's own questions as they were when the parent sent the
        // form, or as they are now while it is still being filled in.
        $own = $application->details['_own'] ?? ['title' => self::settings($school)['own']['title'], 'questions' => self::settings($school)['own']['questions']];
        $rows = [];

        foreach ($own['questions'] as $q) {
            $value = $values[$q['key']] ?? '';

            if ($value !== '') {
                $rows[] = ['label' => $q['label'], 'value' => match ($q['type']) {
                    'yesno' => $value === 'yes' ? 'Yes' : 'No',
                    'date' => Carbon::parse($value)->format('j M Y'),
                    default => $value,
                }];
            }
        }

        if ($rows !== []) {
            $emergency = collect($sections)->search(fn ($s) => $s['key'] === 'emergency');
            array_splice($sections, $emergency === false ? count($sections) : $emergency, 0, [['key' => 'own', 'title' => $own['title'], 'rows' => $rows]]);
        }

        if (($values['message'] ?? '') !== '') {
            $sections[] = ['key' => 'message', 'title' => 'Anything else', 'rows' => [['label' => 'Message', 'value' => $values['message']]]];
        }

        return $sections;
    }

    /**
     * Keep a copy of the school's own questions with the application, so
     * its answers still make sense after the school changes its form.
     */
    public static function keepQuestions(Application $application, School $school): void
    {
        $own = self::settings($school)['own'];

        $application->details = [
            ...($application->details ?? []),
            '_own' => [
                'title' => $own['title'],
                'questions' => array_map(fn ($q) => Arr::only($q, ['key', 'label', 'type']), $own['questions']),
            ],
        ];
    }

    /**
     * @return Collection<string, array<string, mixed>>
     */
    private static function allFields(): Collection
    {
        static $fields = null;

        return $fields ??= collect(self::catalogue())->flatMap(fn ($s) => $s['fields'])->keyBy('key');
    }

    private static function typeOf(string $key): ?string
    {
        return self::allFields()[$key]['type'] ?? null;
    }
}
