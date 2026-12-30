<?php

namespace Tests\Feature;

use App\Actions\People\AddSchoolMember;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Classroom;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\NotificationMessage;
use App\Models\School;
use App\Models\SignInLink;
use App\Models\Student;
use App\Models\User;
use App\Notifications\ApplicationUpdate;
use App\Support\AdmissionForm;
use App\Support\CurrentSchool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesSchools;
use Tests\TestCase;

class ApplicationsTest extends TestCase
{
    use CreatesSchools, RefreshDatabase;

    /** The password a parent chooses when sending. */
    private const PASSWORD = ['password' => 'Mme-Palesa-27', 'password_confirmation' => 'Mme-Palesa-27'];

    private School $school;

    private User $admin;

    private GradeLevel $grade;

    private Classroom $class;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->school, $this->admin] = $this->schoolWithAdmin();
        $this->inSchool($this->school);

        $year = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-15', 'end_date' => '2027-11-30', 'is_current' => true]);
        $this->grade = GradeLevel::create(['name' => 'Grade 4']);
        $this->class = Classroom::create(['grade_level_id' => $this->grade->id, 'academic_year_id' => $year->id, 'name' => 'Grade 4A', 'capacity' => 30]);
        Student::create(['first_name' => 'Old', 'last_name' => 'Learner', 'admission_number' => 'MPS-0041']);

        app(CurrentSchool::class)->set(null);
    }

    /**
     * The few questions asked to start an application.
     *
     * @return array<string, mixed>
     */
    private function startForm(array $extra = []): array
    {
        return [
            'first_name' => 'Palesa',
            'last_name' => 'Mokoena',
            'grade_level_id' => $this->grade->id,
            'guardian_name' => 'Mpho Mokoena',
            'guardian_relationship' => 'mother',
            'guardian_phone' => '5812 3456',
            'guardian_reach' => 'calls,whatsapp',
            'has_second_parent' => 'no',
            ...$extra,
        ];
    }

    /**
     * Answers for every step, with the school's default questions.
     *
     * @return array<string, array<string, mixed>>
     */
    private function answers(): array
    {
        return [
            'child' => [
                'first_name' => 'Palesa', 'last_name' => 'Mokoena', 'grade_level_id' => $this->grade->id,
                'date_of_birth' => '2017-03-02', 'gender' => 'female', 'place_of_birth' => 'Maseru',
                'id_number' => 'BC-123', 'address' => 'Ha Abia', 'district' => 'maseru',
            ],
            'history' => [
                'been_to_school' => 'yes', 'previous_school' => 'Lesotho Primary', 'previous_school_location' => 'Maseru', 'last_grade' => 'Grade 3',
                'needs_learning_support' => 'no',
            ],
            'health' => [
                'has_allergies' => 'yes', 'allergies' => 'Peanuts', 'has_medical_conditions' => 'no', 'has_medication' => 'no',
                'has_dietary_needs' => 'no', 'has_support_needs' => 'no', 'medical_consent' => 'yes',
            ],
            'parent' => [
                'guardian_name' => 'Mpho Mokoena', 'guardian_relationship' => 'mother', 'guardian_phone' => '5812 3456',
                'guardian_reach' => 'calls,whatsapp', 'guardian_alt_phone' => '6212 3456', 'guardian_lives_with_child' => 'yes',
                'guardian_chief' => 'Chief Lerotholi', 'guardian_occupation' => 'Nurse',
            ],
            'second_parent' => [
                'has_second_parent' => 'yes', 'guardian2_name' => 'Thabo Mokoena', 'guardian2_relationship' => 'father',
                'guardian2_phone' => '6299 0011', 'guardian2_reach' => 'calls,sms', 'guardian2_lives_with_child' => 'yes',
                'guardian2_occupation' => 'Miner',
            ],
            // A browser sends the empty optional contact too.
            'emergency' => [
                'emergency1_name' => 'Lineo Sello', 'emergency1_relationship' => 'Aunt', 'emergency1_phone' => '5700 1122',
                'emergency2_name' => '', 'emergency2_relationship' => '', 'emergency2_phone' => '',
            ],
        ];
    }

    private function publish(): void
    {
        $this->school->forceFill(['verified_at' => now(), 'published_at' => now()])->save();
    }

    private function start(array $extra = []): Application
    {
        $this->post(route('schools.apply.start', $this->school), $this->startForm($extra));

        return Application::withoutSchoolScope()->latest('id')->firstOrFail();
    }

    /** Fill in every step and send it. */
    private function applyFully(): Application
    {
        $application = $this->start();

        foreach ($this->answers() as $step => $answers) {
            $this->put(route('schools.apply.save', [$this->school, $application->token, $step]), $answers)
                ->assertSessionHasNoErrors();
        }

        $this->post(route('schools.apply.submit', [$this->school, $application->token]), ['agree' => '1', 'declaration_name' => 'Mpho Mokoena', ...self::PASSWORD])
            ->assertSessionHasNoErrors();
        auth()->logout();

        return $application->fresh();
    }

    public function test_parents_can_only_start_once_the_school_page_is_public(): void
    {
        $this->get(route('schools.apply', $this->school))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('public/apply')->where('open', false));
        $this->post(route('schools.apply.start', $this->school), $this->startForm())->assertNotFound();

        $this->publish();

        $this->get(route('schools.public', $this->school))
            ->assertInertia(fn (Assert $page) => $page->where('page.applications_open', true));
        $this->get(route('schools.apply', $this->school))
            ->assertInertia(fn (Assert $page) => $page
                ->where('open', true)
                ->has('options.grades', 1)
                ->has('fields', 14)
                ->where('fields.0.key', 'guardian_name')
                ->where('fields.3.key', 'guardian_reach')
                ->where('fields.5.key', 'has_second_parent')
                ->where('fields.6.when.rules', [['has_second_parent', ['yes']]])
                ->where('fields.11.key', 'middle_name')
                ->has('options.guardian_relationship')
                ->has('options.phone_reach', 3)
                ->where('steps.0.title', 'You, the parent or guardian')
                ->where('steps.1.title', 'Another parent or guardian')
                ->where('steps.2.title', 'Your child'));

        $this->school->update(['accepts_applications' => false]);
        $this->post(route('schools.apply.start', $this->school), $this->startForm())->assertNotFound();
    }

    public function test_a_school_sets_dates_for_taking_applications(): void
    {
        $this->publish();
        $this->travelTo(now('Africa/Maseru')->setDate(2027, 6, 15)->setTime(9, 0));

        $this->actingAs($this->admin)->put(route('applications.settings'), [
            'applications_open_on' => '2027-07-01',
            'applications_close_on' => '2027-06-30',
        ])->assertSessionHasErrors('applications_close_on');

        $this->actingAs($this->admin)->put(route('applications.settings'), [
            'applications_open_on' => '2027-07-01',
            'applications_close_on' => '2027-08-31',
            'applications_closed_note' => '  Ask the office about the waiting list.  ',
        ])->assertSessionHasNoErrors();
        $this->school->refresh();
        $this->assertTrue($this->school->accepts_applications, 'the switch is left alone');
        $this->assertSame('Ask the office about the waiting list.', $this->school->applications_closed_note);
        auth()->logout();

        // Before the opening date parents see when it opens.
        $this->get(route('schools.apply', $this->school))
            ->assertInertia(fn (Assert $page) => $page
                ->where('open', false)
                ->where('window.state', 'not_yet')
                ->where('window.open_on', '2027-07-01')
                ->where('window.closed_note', 'Ask the office about the waiting list.'));
        $this->post(route('schools.apply.start', $this->school), $this->startForm())->assertNotFound();

        // While open they see the closing date, up to the end of that day.
        $this->travelTo(now('Africa/Maseru')->setDate(2027, 8, 31)->setTime(23, 30));
        $this->get(route('schools.public', $this->school))
            ->assertInertia(fn (Assert $page) => $page
                ->where('page.applications_open', true)
                ->where('page.window.close_on', '2027-08-31')
                ->where('page.window.closed_note', null));
        $application = $this->start();

        // After it closes nobody new can start, but a started form can still be sent.
        $this->travelTo(now('Africa/Maseru')->setDate(2027, 9, 1)->setTime(8, 0));
        $this->get(route('schools.public', $this->school))
            ->assertInertia(fn (Assert $page) => $page
                ->where('page.applications_open', false)
                ->where('page.window.state', 'closed'));
        $this->post(route('schools.apply.start', $this->school), $this->startForm())->assertNotFound();
        $this->put(route('schools.apply.save', [$this->school, $application->token, 'history']), ['intent' => 'later', 'previous_school' => 'Lesotho Primary'])
            ->assertSessionHasNoErrors();

        // Clearing the dates opens them all year again.
        $this->actingAs($this->admin)->put(route('applications.settings'), [
            'applications_open_on' => null, 'applications_close_on' => null,
        ])->assertSessionHasNoErrors();
        $this->assertSame('open', $this->school->fresh()->applicationsState());
    }

    public function test_the_form_asks_only_what_applies_to_the_family(): void
    {
        $this->publish();
        $this->inSchool($this->school);
        $grade3 = GradeLevel::create(['name' => 'Grade 3', 'sort_order' => 3]);
        $this->grade->update(['sort_order' => 4]);
        $grade1 = GradeLevel::create(['name' => 'Grade 1', 'sort_order' => 1]);
        app(CurrentSchool::class)->set(null);

        // Someone applying with you: their details are needed then.
        $this->post(route('schools.apply.start', $this->school), $this->startForm(['has_second_parent' => 'yes']))
            ->assertSessionHasErrors(['guardian2_name', 'guardian2_phone', 'guardian2_reach']);
        $together = $this->start([
            'has_second_parent' => 'yes', 'guardian2_name' => 'Thabo Mokoena', 'guardian2_relationship' => 'father',
            'guardian2_phone' => '6299 0011', 'guardian2_reach' => 'whatsapp',
        ]);
        $this->assertSame('Thabo Mokoena', $together->details['guardian2_name']);

        // Starting school: "No" to being at school before skips the details.
        $starter = $this->start(['grade_level_id' => $grade1->id]);
        $step = fn (Application $a, string $key) => route('schools.apply.save', [$this->school, $a->token, $key]);
        $this->get(route('schools.apply.step', [$this->school, $starter->token, 'history']))
            ->assertInertia(fn (Assert $page) => $page->where('values._first_grade', 'yes')
                ->where('options.last_grade.0.value', 'Pre-school or Reception'));
        $this->put($step($starter, 'history'), ['been_to_school' => 'no', 'previous_school' => 'Ignored', 'needs_learning_support' => 'no'])
            ->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('previous_school', $starter->fresh()->details);

        // Any later grade has a last school: the grade before, or the same
        // grade for a child repeating it, and nothing else.
        $older = $this->start();
        $this->get(route('schools.apply.step', [$this->school, $older->token, 'history']))
            ->assertInertia(fn (Assert $page) => $page->where('values._first_grade', 'no')->where('options.last_grade', [
                ['value' => 'Grade 3', 'label' => 'Grade 3'],
                ['value' => 'Grade 4', 'label' => 'Grade 4 (repeating it)'],
            ]));
        $this->put($step($older, 'history'), ['been_to_school' => 'no', 'needs_learning_support' => 'no'])
            ->assertSessionHasErrors(['previous_school', 'previous_school_location', 'last_grade']);
        $this->put($step($older, 'history'), [...$this->answers()['history'], 'last_grade' => 'Grade 2'])
            ->assertSessionHasErrors('last_grade');
        $this->put($step($older, 'history'), [...$this->answers()['history'], 'last_grade' => 'Grade 4'])
            ->assertSessionHasNoErrors();

        // A high school's first grade is not a first school year.
        $this->school->update(['levels' => ['high_school']]);
        $this->assertSame('no', AdmissionForm::derived($grade1->id, $this->school)[AdmissionForm::FIRST_GRADE]);
        $this->assertSame('Grade 3', AdmissionForm::gradeBefore($this->grade->id, $this->school));
        $this->assertNull(AdmissionForm::gradeBefore($grade1->id, $this->school));
        $grade1->update(['name' => 'Grade 8']);
        $this->assertSame('Grade 7', AdmissionForm::gradeBefore($grade1->id, $this->school));

        // A "Yes" needs the details; a later "No" clears them.
        $this->put($step($older, 'health'), ['has_allergies' => 'yes', 'has_medical_conditions' => 'no', 'has_medication' => 'no', 'has_dietary_needs' => 'no', 'has_support_needs' => 'no', 'medical_consent' => 'yes'])
            ->assertSessionHasErrors('allergies');
        $this->put($step($older, 'health'), [...$this->answers()['health']])->assertSessionHasNoErrors();
        $this->put($step($older, 'health'), [...$this->answers()['health'], 'has_allergies' => 'no'])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('allergies', $older->fresh()->details);

        // Parents tick how their number works. Without WhatsApp they are
        // called, and the "another number" question doesn't show.
        $this->assertSame('+26658123456', $older->fresh()->whatsAppNumber());
        $this->put($step($older, 'parent'), [...$this->answers()['parent'], 'guardian_reach' => 'calls,fax'])
            ->assertSessionHasErrors('guardian_reach');
        $callsOnly = $this->start(['guardian_reach' => 'calls,sms', 'guardian_alt_phone' => '6212 3456']);
        $this->assertNull($callsOnly->whatsAppNumber());
        $this->assertArrayNotHasKey('guardian_alt_phone', $callsOnly->details);
        $withOther = $this->start(['guardian_reach' => 'whatsapp', 'guardian_alt_phone' => '6212 3456']);
        $this->assertSame('+26658123456', $withOther->whatsAppNumber());
        $this->assertSame('+26662123456', $withOther->details['guardian_alt_phone']);

        $this->withSession(['current_school_id' => $this->school->id]);
        $this->actingAs($this->admin)->get(route('applications.remind', $callsOnly))->assertStatus(409);
        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('pendingApplications', 0)->where('unfinishedApplications', 5));
        $this->actingAs($this->admin)->get(route('applications.index', ['status' => 'draft']))
            ->assertInertia(fn (Assert $page) => $page->where(
                'applications',
                fn ($list) => collect($list)->firstWhere('id', $callsOnly->id)['whatsapp_phone'] === null,
            ));
    }

    public function test_starting_an_application_gives_a_private_link(): void
    {
        $this->publish();

        $this->post(route('schools.apply.start', $this->school), $this->startForm(['guardian_phone' => 'abc', 'first_name' => '']))
            ->assertSessionHasErrors(['guardian_phone', 'first_name']);

        // A bot filling the hidden field saves nothing.
        $this->post(route('schools.apply.start', $this->school), $this->startForm(['website' => 'spam']));
        $this->assertSame(0, Application::withoutSchoolScope()->count());

        // A grade from another school is refused.
        [$other] = $this->schoolWithAdmin('Other School');
        $otherGrade = GradeLevel::withoutSchoolScope()->create(['school_id' => $other->id, 'name' => 'Grade 9']);
        $this->post(route('schools.apply.start', $this->school), $this->startForm(['grade_level_id' => $otherGrade->id]))
            ->assertSessionHasErrors('grade_level_id');

        $response = $this->post(route('schools.apply.start', $this->school), $this->startForm());
        $application = Application::withoutSchoolScope()->sole();
        $response->assertRedirect(route('schools.apply.step', [$this->school, $application->token, 'parent']));
        $this->assertSame('mother', $application->guardian_relationship);

        $this->assertSame('draft', $application->status);
        $this->assertSame($this->school->id, $application->school_id);
        $this->assertSame('+26658123456', $application->guardian_phone);
        $this->assertSame(40, strlen($application->token));
        $this->assertMatchesRegularExpression('/^AP-[A-Z2-9]{5}$/', $application->reference);

        // Only the right school and the exact link open it.
        $this->get(route('schools.apply.show', [$this->school, str_repeat('x', 40)]))->assertNotFound();
        $this->get(route('schools.apply.show', [$other, $application->token]))->assertNotFound();
        $this->get(route('schools.apply.show', [$this->school, $application->token]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/application')
                ->where('application.status', 'draft')
                ->has('steps', 6)
                ->where('steps.0.done', false));
    }

    public function test_a_parent_saves_steps_finishes_later_and_sends(): void
    {
        $this->publish();
        $application = $this->start();
        $step = fn (string $key) => route('schools.apply.save', [$this->school, $application->token, $key]);

        $this->get(route('schools.apply.step', [$this->school, $application->token, 'child']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/application-step')
                ->where('step.key', 'child')
                ->where('values.first_name', 'Palesa')
                ->where('position', ['index' => 2, 'total' => 6]));
        $this->get(route('schools.apply.step', [$this->school, $application->token, 'nope']))->assertNotFound();

        // Continuing needs the required answers; finishing later doesn't.
        $this->put($step('child'), ['first_name' => 'Palesa', 'last_name' => 'Mokoena', 'grade_level_id' => $this->grade->id])
            ->assertSessionHasErrors(['date_of_birth', 'gender', 'address']);
        $this->put($step('child'), ['intent' => 'later', 'date_of_birth' => '2017-03-02', 'gender' => 'other'])
            ->assertSessionHasErrors('gender');
        $this->put($step('child'), ['intent' => 'later', 'first_name' => '', 'date_of_birth' => '2017-03-02', 'id_number' => 'BC-123'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('schools.apply.show', [$this->school, $application->token]));

        $application->refresh();
        $this->assertSame('Palesa', $application->first_name, 'the main details cannot be emptied');
        $this->assertSame('2017-03-02', $application->date_of_birth->toDateString());
        $this->assertSame('BC-123', $application->details['id_number']);

        // Sending before every step is done is refused.
        $this->post(route('schools.apply.submit', [$this->school, $application->token]), ['agree' => '1', 'declaration_name' => 'Mpho', ...self::PASSWORD])
            ->assertSessionHasErrors('steps');

        // Each "Save and continue" moves to the next unfinished step.
        $answers = $this->answers();
        $this->put($step('child'), $answers['child'])
            ->assertRedirect(route('schools.apply.step', [$this->school, $application->token, 'history']));

        // A second parent needs a phone number once they have a name.
        $this->put($step('second_parent'), ['has_second_parent' => 'yes', 'guardian2_name' => 'Thabo Mokoena'])
            ->assertSessionHasErrors(['guardian2_phone', 'guardian2_reach']);

        foreach (['history', 'health', 'parent', 'second_parent', 'emergency'] as $key) {
            $this->put($step($key), $answers[$key])->assertSessionHasNoErrors();
        }

        // With every step done, the next stop is the declaration.
        $this->put($step('emergency'), $answers['emergency'])
            ->assertRedirect(route('schools.apply.show', [$this->school, $application->token]).'#send');

        $this->get(route('schools.apply.show', [$this->school, $application->token]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('steps', fn ($steps) => collect($steps)->every('done'))
                ->where('answers.0.title', 'You, the parent or guardian')
                ->where('answers.2.title', 'Your child'));

        $this->post(route('schools.apply.submit', [$this->school, $application->token]), ['declaration_name' => 'Mpho'])
            ->assertSessionHasErrors('agree');
        $this->post(route('schools.apply.submit', [$this->school, $application->token]), ['agree' => '1', 'declaration_name' => 'Mpho Mokoena', 'message' => 'She loves reading.', ...self::PASSWORD])
            ->assertSessionHasNoErrors();

        $application->refresh();
        $this->assertSame('pending', $application->status);
        $this->assertNotNull($application->submitted_at);
        $this->assertSame('Mpho Mokoena', $application->details['declaration_name']);
        $this->assertSame('She loves reading.', $application->message);
        $this->assertSame('+26662990011', $application->details['guardian2_phone']);

        // Once sent it can't be changed; the link shows where it stands.
        $this->get(route('schools.apply.step', [$this->school, $application->token, 'child']))
            ->assertRedirect(route('schools.apply.show', [$this->school, $application->token]));
        $this->put($step('child'), $answers['child'])->assertStatus(409);
    }

    public function test_the_school_reminds_parents_who_have_not_finished(): void
    {
        $this->publish();
        $draft = $this->start(['first_name' => 'Lerato']);
        $this->put(route('schools.apply.save', [$this->school, $draft->token, 'child']), [...$this->answers()['child'], 'first_name' => 'Lerato']);

        $this->withSession(['current_school_id' => $this->school->id]);
        $this->actingAs($this->admin)
            ->get(route('applications.index', ['status' => 'draft']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.draft', 1)
                ->where('applications.0.full_name', 'Lerato Mokoena')
                ->where('applications.0.steps_done', 2)
                ->where('applications.0.steps_total', 6)
                ->where('applications.0.url', route('applications.show', $draft))
                ->where('applications.0.link', route('schools.apply.show', [$this->school, $draft->token])));

        $response = $this->get(route('applications.remind', $draft));
        $this->assertStringStartsWith('https://wa.me/26658123456?text=', $response->headers->get('Location'));
        $this->assertStringContainsString(rawurlencode(route('schools.apply.show', [$this->school, $draft->token])), $response->headers->get('Location'));
        $this->assertNotNull($draft->fresh()->reminded_at);

        // Waiting applications don't show unfinished ones.
        $this->get(route('applications.index'))->assertInertia(fn (Assert $page) => $page->has('applications', 0));

        // Each application opens on its own page, a draft with its answers so far.
        $this->get(route('applications.show', $draft))
            ->assertInertia(fn (Assert $page) => $page
                ->component('applications/show')
                ->where('status', 'draft')
                ->where('application.full_name', 'Lerato Mokoena')
                ->where('application.answers', fn ($sections) => collect($sections)->contains('key', 'child')));
    }

    public function test_steps_fold_the_start_answers_and_start_with_the_schools_district(): void
    {
        $this->publish();
        $this->school->update(['district' => 'leribe']);
        $draft = $this->start();

        $this->get(route('schools.apply.step', [$this->school, $draft->token, 'child']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('values.district', 'leribe')
                ->where('started', fn ($keys) => collect($keys)->contains('first_name') && collect($keys)->contains('guardian_phone')));
    }

    public function test_an_admin_admits_an_applicant_into_a_class(): void
    {
        $this->publish();
        $application = $this->applyFully();

        $this->withSession(['current_school_id' => $this->school->id]);
        $this->inSchool($this->school);

        $this->actingAs($this->admin)
            ->get(route('applications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('applications/index')
                ->has('applications', 1)
                ->where('applications.0.full_name', 'Palesa Mokoena')
                ->where('applications.0.answers', fn ($sections) => collect($sections)->contains(fn ($s) => $s['key'] === 'health'
                    && in_array(['label' => 'What are they allergic to?', 'value' => 'Peanuts'], $s['rows'], true)))
                ->where('counts.pending', 1)
                ->where('nextAdmissionNumber', 'MPS-0042')
                ->where('placements.0.name', 'Grade 4')
                ->where('placements.0.classes.0', ['id' => $this->class->id, 'name' => 'Grade 4A', 'learners' => 0, 'capacity' => 30])
                ->where('isOpen', true));

        $this->put(route('applications.accept', $application), ['classroom_id' => $this->class->id, 'admission_number' => 'MPS-0041'])
            ->assertSessionHasErrors('admission_number');

        $this->put(route('applications.accept', $application), ['classroom_id' => $this->class->id, 'admission_number' => 'MPS-0042'])
            ->assertSessionHasNoErrors();

        $student = Student::firstWhere('admission_number', 'MPS-0042');
        $this->assertSame('Palesa', $student->first_name);
        $this->assertSame($this->class->id, $student->currentEnrollment->classroom_id);
        $this->assertSame('Ha Abia, Maseru', $student->address);
        $this->assertSame('BC-123', $student->birth_certificate_number);
        $this->assertSame($application->reference, $student->admission_details['reference']);
        $this->assertContains('Health', array_column($student->admission_details['sections'], 'title'));

        $guardians = $student->guardians()->with('user')->get()->keyBy(fn ($g) => $g->pivot->relationship);
        $mother = $guardians['mother'];
        $this->assertSame('+26658123456', $mother->user->phone);
        $this->assertTrue($mother->user->hasRole('parent'));
        $this->assertTrue((bool) $mother->pivot->is_primary_contact);
        $this->assertSame('Nurse', $mother->occupation);
        $this->assertSame('Chief Lerotholi', $mother->details['chief']);
        $this->assertSame('+26662123456', $mother->details['alt_phone']);

        // The second parent gets their own account.
        $this->assertSame('+26662990011', $guardians['father']->user->phone);
        $this->assertFalse((bool) $guardians['father']->pivot->is_primary_contact);

        $application->refresh();
        $this->assertSame('accepted', $application->status);
        $this->assertSame($student->id, $application->student_id);

        $this->get(route('students.show', $student))
            ->assertInertia(fn (Assert $page) => $page->where('student.admission_details.reference', $application->reference));

        // Can't be decided twice; the accepted list offers a WhatsApp message.
        $this->put(route('applications.decline', $application))->assertStatus(409);
        $this->get(route('applications.index', ['status' => 'accepted']))
            ->assertInertia(fn (Assert $page) => $page->where('applications.0.whatsapp_url', route('applications.tell', $application)));

        // For a parent who has never signed in (sent before accounts came
        // with applications), the good news carries a sign-in link.
        $guardians['mother']->user->forceFill(['last_login_at' => null])->save();
        $location = urldecode($this->get(route('applications.tell', $application))->headers->get('Location'));
        $this->assertStringStartsWith('https://wa.me/26658123456?text=', $location);
        $this->assertMatchesRegularExpression('~/welcome/([A-Za-z0-9]{48})~', $location);
        preg_match('~/welcome/([A-Za-z0-9]{48})~', $location, $m);
        $mother = $guardians['mother']->user;

        // The parent's link now shows the good news.
        auth()->logout();
        $this->get(route('schools.apply.show', [$this->school, $application->token]))
            ->assertInertia(fn (Assert $page) => $page->where('application.status', 'accepted'));

        // They open the sign-in link; Leseli makes their password and signs them in.
        $this->get(route('sign-in-links.show', $m[1]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('invite/sign-in')
                ->where('status', 'ready')
                ->where('person.first_name', 'Mpho')
                ->where('person.phone', '+26658123456'));
        $this->post(route('sign-in-links.store', $m[1]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('inertia.flash_data.signIn.phone', '5812 3456');
        $password = session('inertia.flash_data.signIn.password');
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]+-\d{4}$/', $password);
        $this->assertAuthenticatedAs($mother);
        $this->assertSame($this->school->id, session('current_school_id'));
        $this->assertNotNull($mother->fresh()->phone_verified_at);

        // The link works once; afterwards they sign in with their number.
        auth()->logout();
        $this->post(route('sign-in-links.store', $m[1]))->assertStatus(410);
        $this->get(route('sign-in-links.show', $m[1]))->assertInertia(fn (Assert $page) => $page->where('status', 'expired'));
        $this->post(route('login.store'), ['login' => '5812 3456', 'password' => $password]);
        $this->assertAuthenticatedAs($mother);
        auth()->logout();

        // Once they've signed in, the message no longer needs a link.
        $mother->forceFill(['last_login_at' => now()])->save();
        $this->withSession(['current_school_id' => $this->school->id]);
        $location = urldecode($this->actingAs($this->admin)->get(route('applications.tell', $application))->headers->get('Location'));
        $this->assertStringNotContainsString('/welcome/', $location);
    }

    public function test_leseli_makes_the_parents_password_when_they_send_and_they_follow_the_application(): void
    {
        Notification::fake();
        $this->publish();
        $application = $this->start();
        $show = route('schools.apply.show', [$this->school, $application->token]);

        $steps = $this->answers();
        $steps['parent']['guardian_email'] = 'mpho@example.com';
        foreach ($steps as $step => $answers) {
            $this->put(route('schools.apply.save', [$this->school, $application->token, $step]), $answers)->assertSessionHasNoErrors();
        }

        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('sender.state', 'new')
            ->where('sender.phone', '+26658123456'));

        // Nothing to choose: Leseli makes the password and shows it once.
        $this->post(route('schools.apply.submit', [$this->school, $application->token]), ['agree' => '1', 'declaration_name' => 'Mpho Mokoena'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.signIn.phone', '5812 3456')
            ->assertSessionHas('inertia.flash_data.signIn.whatsapp_url', fn ($url) => str_starts_with($url, 'https://wa.me/26658123456?text='));
        $password = session('inertia.flash_data.signIn.password');
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]+-\d{4}$/', $password);

        // A new account, signed in, at no school yet.
        $parent = User::firstWhere('phone', '+26658123456');
        $this->assertAuthenticatedAs($parent);
        $this->assertSame($parent->id, $application->fresh()->user_id);
        $this->assertSame([], $parent->activeSchoolIds());
        Notification::assertSentOnDemand(ApplicationUpdate::class, fn ($n, $channels, $notifiable) => $n->kind === 'received' && $notifiable->routes['mail'] === 'mpho@example.com');

        // The WhatsApp message, with the password, waits in the outbox.
        $message = NotificationMessage::withoutSchoolScope()->where('template', 'application_received')->sole();
        $this->assertSame(['queued', $parent->id, '26658123456'], [$message->status, $message->user_id, $message->payload['to']]);
        $this->assertStringContainsString("password {$password}", $message->payload['text']);
        $this->assertStringNotContainsString($password, (string) DB::table('notification_messages')->value('payload'));

        // Signing in later lands on their applications.
        $this->get(route('dashboard'))->assertRedirect(route('applicant.home'));
        $this->get(route('applicant.home'))->assertInertia(fn (Assert $page) => $page
            ->component('public/my-applications')
            ->has('applications', 1)
            ->where('applications.0.child', 'Palesa Mokoena')
            ->where('applications.0.status', 'pending')
            ->where('applications.0.url', $show));
        $this->get($show)->assertInertia(fn (Assert $page) => $page->where('mineUrl', route('applicant.home')));
        auth()->logout();

        // Admitted: the same account becomes the parent, and hears by email.
        $this->withSession(['current_school_id' => $this->school->id]);
        $this->actingAs($this->admin)
            ->put(route('applications.accept', $application), ['classroom_id' => $this->class->id, 'admission_number' => 'MPS-0042'])
            ->assertSessionHasNoErrors();
        Notification::assertSentOnDemand(ApplicationUpdate::class, fn ($n) => $n->kind === 'accepted');
        $this->assertTrue(NotificationMessage::withoutSchoolScope()->where('template', 'admitted')->where('user_id', $parent->id)->exists());
        auth()->logout();

        $student = Student::withoutGlobalScopes()->firstWhere('admission_number', 'MPS-0042');
        $this->inSchool($this->school);
        $this->assertSame($parent->id, $student->guardians()->wherePivot('is_primary_contact', true)->first()->user_id);
        app(CurrentSchool::class)->set(null);

        // No second password to choose: they sign in with the one they have.
        $this->get($show)->assertInertia(fn (Assert $page) => $page->where('account.state', 'sign_in'));
        $this->post(route('login.store'), ['login' => 'mphom', 'password' => $password]);
        $this->assertAuthenticatedAs($parent);
        $this->get($show)->assertInertia(fn (Assert $page) => $page
            ->where('account.state', 'signed_in')
            ->where('account.child_url', route('children.show', $student)));
    }

    public function test_declined_applicants_lose_their_account_after_a_month(): void
    {
        Notification::fake();
        $this->publish();
        $application = $this->applyFully();
        $parent = User::firstWhere('phone', '+26658123456');

        $application->update(['guardian_email' => 'mpho@example.com']);
        $this->withSession(['current_school_id' => $this->school->id]);
        $this->actingAs($this->admin)->put(route('applications.decline', $application), ['decline_reason' => 'The class is full.']);
        Notification::assertSentOnDemand(ApplicationUpdate::class, fn ($n) => $n->kind === 'declined');

        $this->artisan('leseli:prune-applicants');
        $this->assertNotNull($parent->fresh());

        $this->travel(31)->days();
        $this->artisan('leseli:prune-applicants');
        $this->assertNull($parent->fresh());
        $this->assertNull($application->fresh()->user_id);
        $this->assertSame('declined', $application->fresh()->status);

        // Someone at a school keeps theirs.
        $this->assertNotNull($this->admin->fresh());
    }

    public function test_the_registration_fee_shows_before_applying_and_is_billed_on_admission(): void
    {
        $this->publish();
        $this->withSession(['current_school_id' => $this->school->id]);
        $this->actingAs($this->admin)->put(route('fees.setup.save'), [
            'fees' => [
                ['name' => 'Registration', 'charged' => 'joining', 'amounts' => [$this->grade->id => 350]],
                ['name' => 'Tuition', 'charged' => 'term', 'amounts' => [$this->grade->id => 1500]],
            ],
            'settings' => ['due_days' => 14, 'plan' => 'none'],
        ])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get(route('schools.public', $this->school))->assertInertia(fn (Assert $page) => $page
            ->where('page.joining.total', 350)
            ->where('page.joining.names', ['Registration']));

        $application = $this->applyFully();
        $this->get(route('schools.apply.show', [$this->school, $application->token]))
            ->assertInertia(fn (Assert $page) => $page->where('joiningFee', ['name' => 'Registration', 'amount' => 350, 'balance' => null]));

        $this->actingAs($this->admin)->put(route('applications.accept', $application), ['classroom_id' => $this->class->id, 'admission_number' => 'MPS-0042', 'charge_joining' => '1'])
            ->assertSessionHasNoErrors();

        $student = Student::withoutSchoolScope()->firstWhere('admission_number', 'MPS-0042');
        $bill = Invoice::withoutSchoolScope()->where('student_id', $student->id)->sole();
        $this->assertSame('Registration', $bill->title);
        $this->assertNull($bill->term_id);
        $this->assertSame(350.0, (float) $bill->total_amount);
        $this->assertStringContainsString('registration are M350.00', NotificationMessage::withoutSchoolScope()->where('template', 'fees_billed')->sole()->payload['text']);

        $this->get(route('schools.apply.show', [$this->school, $application->token]))
            ->assertInertia(fn (Assert $page) => $page->where('joiningFee.balance', 350));

        // A waived fee bills nothing.
        $second = Application::withoutSchoolScope()->create([...$application->only(['school_id', 'user_id', 'grade_level_id', 'first_name', 'guardian_name', 'guardian_phone']), 'last_name' => 'Two', 'reference' => 'APP-2', 'token' => 'second-token', 'status' => 'pending', 'submitted_at' => now()]);
        $this->put(route('applications.accept', $second), ['classroom_id' => $this->class->id, 'admission_number' => 'MPS-0043', 'charge_joining' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, Invoice::withoutSchoolScope()->where('student_id', Student::withoutSchoolScope()->firstWhere('admission_number', 'MPS-0043')->id)->count());
    }

    public function test_a_teacher_whose_child_is_admitted_keeps_one_account(): void
    {
        $this->publish();
        $this->inSchool($this->school);
        $teacher = User::factory()->create(['name' => 'Mpho Mokoena', 'email' => 'mpho@example.com', 'phone' => '+26650000000']);
        app(AddSchoolMember::class)->handle($teacher, ['teacher']);
        app(CurrentSchool::class)->set(null);

        $application = $this->start();
        $answers = $this->answers();
        // She gives her usual email (a different phone); the father uses the same family address.
        $answers['parent']['guardian_email'] = 'MPHO@example.com';
        $answers['second_parent']['guardian2_email'] = 'mpho@example.com';
        foreach ($answers as $step => $stepAnswers) {
            $this->put(route('schools.apply.save', [$this->school, $application->token, $step]), $stepAnswers)->assertSessionHasNoErrors();
        }
        // Leseli knows her by her email: she sends it with her own password.
        $this->get(route('schools.apply.show', [$this->school, $application->token]))
            ->assertInertia(fn (Assert $page) => $page->where('sender.state', 'existing'));
        $this->post(route('schools.apply.submit', [$this->school, $application->token]), ['agree' => '1', 'declaration_name' => 'Mpho Mokoena', 'password' => 'wrong'])
            ->assertSessionHasErrors('password');
        $this->post(route('schools.apply.submit', [$this->school, $application->token]), ['agree' => '1', 'declaration_name' => 'Mpho Mokoena', 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame($teacher->id, $application->fresh()->user_id);
        auth()->logout();

        $this->withSession(['current_school_id' => $this->school->id]);
        $this->actingAs($this->admin)
            ->put(route('applications.accept', $application), ['classroom_id' => $this->class->id, 'admission_number' => 'MPS-0042'])
            ->assertSessionHasNoErrors();

        $this->inSchool($this->school);
        $guardians = Student::firstWhere('admission_number', 'MPS-0042')->guardians()->with('user')->get()->keyBy(fn ($g) => $g->pivot->relationship);

        // The teacher is now a parent too, on the same login, still a member once.
        $this->assertSame($teacher->id, $guardians['mother']->user_id);
        $teacher->unsetRelation('roles');
        $this->assertTrue($teacher->hasRole('teacher') && $teacher->hasRole('parent'));
        $this->assertSame(1, $this->school->users()->whereKey($teacher->id)->count());

        // A shared family email doesn't merge the father into her account.
        $this->assertNotSame($teacher->id, $guardians['father']->user_id);
        $this->assertNull($guardians['father']->user->email);
    }

    public function test_the_office_sends_a_parent_a_new_sign_in_link(): void
    {
        $this->publish();
        $application = $this->applyFully();
        $this->withSession(['current_school_id' => $this->school->id]);
        $this->actingAs($this->admin)->put(route('applications.accept', $application), ['classroom_id' => $this->class->id, 'admission_number' => 'MPS-0050']);
        $student = $application->fresh()->student;
        $this->inSchool($this->school);
        $guardians = $student->guardians()->with('user')->get()->keyBy(fn ($g) => $g->pivot->relationship);
        app(CurrentSchool::class)->set(null);

        $this->get(route('students.show', $student))
            // The mother signed in when she sent the application; the father never has.
            ->assertInertia(fn (Assert $page) => $page->where('student.guardians', fn ($g) => collect($g)->firstWhere('relationship', 'father')['last_signed_in_at'] === null
                && collect($g)->firstWhere('relationship', 'mother')['last_signed_in_at'] !== null));

        // The father said calls and SMS only, so the office copies the message.
        $this->post(route('students.guardians.sign-in-link', [$student, $guardians['father']]))
            ->assertSessionHas('inertia.flash_data.signInLink', fn ($link) => $link['whatsapp_url'] === null
                && str_contains($link['message'], $link['url']));

        $this->post(route('students.guardians.sign-in-link', [$student, $guardians['mother']]))
            ->assertSessionHas('inertia.flash_data.signInLink', fn ($link) => str_starts_with($link['whatsapp_url'], 'https://wa.me/26658123456?text='));
        $first = SignInLink::withoutSchoolScope()->where('user_id', $guardians['mother']->user_id)->latest('id')->first();

        // A newer link replaces the older one.
        $this->post(route('students.guardians.sign-in-link', [$student, $guardians['mother']]));
        $this->assertFalse($first->fresh()->isUsable());

        // Only for parents of this learner, and only for the school's staff.
        [$other, $otherAdmin] = $this->schoolWithAdmin('Other School');
        $this->withSession(['current_school_id' => $other->id]);
        $this->actingAs($otherAdmin)->post(route('students.guardians.sign-in-link', [$student, $guardians['mother']]))->assertNotFound();
    }

    public function test_a_school_chooses_its_questions(): void
    {
        $this->publish();
        $this->withSession(['current_school_id' => $this->school->id]);

        $this->actingAs($this->admin)->get(route('applications.form'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('applications/form')
                ->where('settings.fields.guardian_chief', ['ask' => true, 'required' => true])
                ->where('settings.fields.leaving_reason', ['ask' => false, 'required' => false])
                ->where('settings.sections.emergency', true));

        $this->put(route('applications.form.update'), [
            'fields' => [
                'nationality' => ['ask' => false, 'required' => false],
                'district' => ['ask' => true, 'required' => true],
                'first_name' => ['ask' => false, 'required' => false], // always asked
                'not_a_question' => ['ask' => true, 'required' => true],
            ],
            'sections' => ['emergency' => false],
            'intro' => 'Grade 1 places are full this year.',
        ])->assertSessionHasNoErrors();

        $this->school->refresh();
        $this->assertArrayNotHasKey('not_a_question', $this->school->admission_form['fields']);

        auth()->logout();
        $application = $this->start();
        $this->get(route('schools.apply.step', [$this->school, $application->token, 'child']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('position.total', 5)
                ->where('step.fields', fn ($fields) => ! collect($fields)->contains('key', 'nationality')
                    && collect($fields)->firstWhere('key', 'district')['required'] === true
                    && collect($fields)->firstWhere('key', 'first_name')['required'] === true));
        $this->get(route('schools.apply', $this->school))
            ->assertInertia(fn (Assert $page) => $page->where('intro', 'Grade 1 places are full this year.'));
        $this->get(route('schools.apply.step', [$this->school, $application->token, 'emergency']))->assertNotFound();
    }

    public function test_an_admin_declines_and_only_admins_see_applications(): void
    {
        $this->publish();
        $application = $this->applyFully();
        $this->inSchool($this->school);

        $this->actingAs($this->admin)
            ->put(route('applications.decline', $application), ['decline_reason' => 'Grade 4 is full.'])
            ->assertSessionHasNoErrors();

        $this->assertSame('declined', $application->fresh()->status);
        $this->assertSame(0, Student::where('first_name', 'Palesa')->count());

        $this->put(route('applications.settings'), ['accepts_applications' => false]);
        $this->assertFalse($this->school->fresh()->accepts_applications);

        $parent = User::factory()->create();
        app(AddSchoolMember::class)->handle($parent, ['parent']);
        $this->actingAs($parent)->get(route('applications.index'))->assertForbidden();
        $this->get(route('applications.form'))->assertForbidden();
        $this->get(route('applications.remind', $application))->assertForbidden();
    }

    public function test_a_school_adds_its_own_questions(): void
    {
        $this->publish();
        $this->withSession(['current_school_id' => $this->school->id]);
        $this->actingAs($this->admin);

        $own = fn (array $questions) => ['own' => ['title' => 'School transport', 'questions' => $questions]];

        $this->put(route('applications.form.update'), $own([
            ['label' => 'Pick-up time', 'type' => 'select', 'choices' => [], 'required' => false],
            ['label' => '', 'type' => 'text'],
        ]))->assertSessionHasErrors(['own.questions.0.choices', 'own.questions.1.label']);

        $this->put(route('applications.form.update'), $own([
            ['label' => 'Will your child use the school transport?', 'type' => 'yesno', 'required' => true],
            ['label' => 'Pick-up time', 'type' => 'select', 'choices' => ['Morning', 'Afternoon', ''], 'required' => false],
            ['label' => 'Driver’s phone', 'type' => 'phone'],
        ]))->assertSessionHasNoErrors();

        $questions = $this->school->fresh()->admission_form['own']['questions'];
        $this->assertCount(3, $questions);
        $this->assertMatchesRegularExpression('/^c_[a-z0-9]{6}$/', $questions[0]['key']);
        $this->assertSame(['Morning', 'Afternoon'], $questions[1]['choices']);
        [$transport, $time, $driver] = array_column($questions, 'key');

        auth()->logout();
        $application = $this->start();
        $this->get(route('schools.apply.show', [$this->school, $application->token]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('steps.5.key', 'own')
                ->where('steps.5.title', 'School transport')
                ->where('steps.6.key', 'emergency'));

        $save = fn (array $answers) => $this->put(route('schools.apply.save', [$this->school, $application->token, 'own']), $answers);
        $save([$time => 'Evening'])->assertSessionHasErrors([$transport, $time]);
        $save([$transport => 'yes', $time => 'Morning', $driver => '5811 0000'])->assertSessionHasNoErrors();
        $this->assertSame('+26658110000', $application->fresh()->details[$driver]);

        foreach ($this->answers() as $step => $answers) {
            $this->put(route('schools.apply.save', [$this->school, $application->token, $step]), $answers);
        }
        $this->post(route('schools.apply.submit', [$this->school, $application->token]), ['agree' => '1', 'declaration_name' => 'Mpho Mokoena', ...self::PASSWORD])
            ->assertSessionHasNoErrors();

        // The school rewords and removes questions later; the sent
        // application keeps the questions it was answered with.
        $this->actingAs($this->admin)->put(route('applications.form.update'), $own([
            ['key' => $transport, 'label' => 'Bus?', 'type' => 'yesno'],
        ]))->assertSessionHasNoErrors();

        $this->inSchool($this->school);
        $this->get(route('applications.index'))
            ->assertInertia(fn (Assert $page) => $page->where('applications.0.answers', function ($sections) {
                $own = collect($sections)->firstWhere('key', 'own');

                return $own['title'] === 'School transport' && $own['rows'] === [
                    ['label' => 'Will your child use the school transport?', 'value' => 'Yes'],
                    ['label' => 'Pick-up time', 'value' => 'Morning'],
                    ['label' => 'Driver’s phone', 'value' => '+26658110000'],
                ];
            }));
    }

    public function test_the_office_tracks_documents_and_notes(): void
    {
        $this->publish();
        $this->withSession(['current_school_id' => $this->school->id]);
        $this->actingAs($this->admin)->put(route('applications.form.update'), [
            'documents' => ['Birth certificate', 'Last report', ' '],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Birth certificate', 'Last report'], $this->school->fresh()->admission_form['documents']);

        auth()->logout();
        $this->get(route('schools.apply', $this->school))
            ->assertInertia(fn (Assert $page) => $page->where('documents', ['Birth certificate', 'Last report']));
        $application = $this->applyFully();

        $this->inSchool($this->school);
        $this->actingAs($this->admin)
            ->put(route('applications.office', $application), ['documents_received' => ['Birth certificate'], 'office_notes' => 'Interview on Friday.'])
            ->assertSessionHasNoErrors();
        $this->get(route('applications.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('applications.0.documents_received', ['Birth certificate'])
                ->where('applications.0.office_notes', 'Interview on Friday.')
                ->where('applications.0.documents_whatsapp_url', fn ($url) => str_contains(urldecode($url), '• Last report')
                    && ! str_contains(urldecode($url), '• Birth certificate')));

        $this->put(route('applications.documents', $application))->assertSessionHasNoErrors();
        $this->assertSame('documents', $application->fresh()->status);
        $this->get(route('applications.index', ['status' => 'documents']))
            ->assertInertia(fn (Assert $page) => $page->has('applications', 1)->where('counts.documents', 1));

        // The parent sees what is still missing, but never the notes.
        auth()->logout();
        $this->get(route('schools.apply.show', [$this->school, $application->token]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('application.status', 'documents')
                ->where('missingDocuments', ['Last report'])
                ->missing('application.office_notes'));

        $this->actingAs($this->admin)->put(route('applications.office', $application), ['documents_received' => ['Birth certificate', 'Last report']]);
        $this->put(route('applications.accept', $application), ['classroom_id' => $this->class->id, 'admission_number' => 'MPS-0042'])
            ->assertSessionHasNoErrors();

        $office = collect(Student::firstWhere('admission_number', 'MPS-0042')->admission_details['sections'])->firstWhere('key', 'office');
        $this->assertSame([
            ['label' => 'Documents received', 'value' => "Birth certificate\nLast report"],
            ['label' => 'Office notes', 'value' => 'Interview on Friday.'],
        ], $office['rows']);

        // Accepted learners can still owe documents; asking keeps them accepted.
        $this->put(route('applications.office', $application), ['documents_received' => ['Birth certificate']])->assertSessionHasNoErrors();
        $this->get(route('applications.index', ['status' => 'accepted']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('applications.0.documents_whatsapp_url', fn ($url) => str_contains(urldecode($url), 'is now a learner')
                    && str_contains(urldecode($url), '• Last report')));
        $this->put(route('applications.documents', $application))->assertSessionHasNoErrors();
        $this->assertSame('accepted', $application->fresh()->status);

        $parent = User::factory()->create();
        app(AddSchoolMember::class)->handle($parent, ['parent']);
        $this->actingAs($parent)->put(route('applications.office', $application), ['office_notes' => 'x'])->assertForbidden();
    }
}
