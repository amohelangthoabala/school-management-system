<?php

namespace Tests\Feature;

use App\Actions\People\AddSchoolMember;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Classroom;
use App\Models\GradeLevel;
use App\Models\NotificationMessage;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Support\CurrentSchool;
use App\Support\LearnerSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesSchools;
use Tests\TestCase;

class LearnerImportTest extends TestCase
{
    use CreatesSchools, RefreshDatabase;

    private School $school;

    private User $admin;

    private Classroom $class;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->school, $this->admin] = $this->schoolWithAdmin();
        $this->inSchool($this->school);

        $year = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-15', 'end_date' => '2027-11-30', 'is_current' => true]);
        $grade = GradeLevel::create(['name' => 'Grade 4']);
        $this->class = Classroom::create(['grade_level_id' => $grade->id, 'academic_year_id' => $year->id, 'name' => 'Grade 4A']);
        Classroom::create(['grade_level_id' => $grade->id, 'academic_year_id' => $year->id, 'name' => 'Grade 4B']);

        app(CurrentSchool::class)->set(null);
        $this->withSession(['current_school_id' => $this->school->id]);
    }

    private function sheet(string $rows): UploadedFile
    {
        $header = 'First name,Middle name,Surname,Date of birth,Gender,Class,Admission number,Parent or guardian name,Parent phone number,Relationship to the learner';

        return UploadedFile::fake()->createWithContent('learners.csv', $header."\n".$rows);
    }

    private function upload(string $rows)
    {
        return $this->actingAs($this->admin)->post(route('students.import.store'), ['file' => $this->sheet($rows)]);
    }

    public function test_the_sheet_is_ready_to_download_with_the_schools_classes(): void
    {
        $this->actingAs($this->admin)->get(route('students.import.template'))
            ->assertOk()
            ->assertDownload('learners.xlsx');

        $this->get(route('students.import'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('students/import')
                ->where('classes', ['Grade 4A', 'Grade 4B'])
                ->has('parents', 0));
    }

    public function test_nothing_is_added_while_a_row_has_a_mistake(): void
    {
        $this->upload("Neo,,Mokoena,02/03/2017,F,Grade 4A,,Mpho Mokoena,5812 3456,Mother\nThabo,,Nthunya,31/02/2016,X,Grade 9Z,,,,")
            ->assertSessionHasErrors(['rows.0']);

        $this->assertSame(0, Student::withoutSchoolScope()->count());
        $message = session('errors')->get('rows.0')[0];
        $this->assertStringContainsString('Row 3 (Thabo Nthunya)', $message);
        $this->assertStringContainsString('Grade 4A, Grade 4B', $message);
    }

    public function test_learners_are_added_in_their_classes_with_one_login_per_parent(): void
    {
        $this->upload(implode("\n", [
            'Neo,,Mokoena,02/03/2017,F,grade 4a,,Mpho Mokoena,5812 3456,Mother',
            'Tumelo,,Mokoena,2015-06-11,M,Grade 4B,2019014,Mpho Mokoena,+266 5812 3456,mom',
            'Lerato Palesa Sello,,,,,Grade 4A,,Lineo Sello,6212 3456,',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(3, Student::withoutSchoolScope()->count());

        $neo = Student::withoutSchoolScope()->where('first_name', 'Neo')->sole();
        $this->assertSame('2017-03-02', $neo->date_of_birth->toDateString());
        $this->assertSame('female', $neo->gender);
        $this->assertSame($this->class->id, $neo->enrollments()->sole()->classroom_id);

        $lerato = Student::withoutSchoolScope()->where('first_name', 'Lerato')->sole();
        $this->assertSame(['Palesa', 'Sello'], [$lerato->middle_name, $lerato->last_name]);

        // The brothers and sisters share one parent login.
        $this->assertSame(1, User::where('phone', '+26658123456')->count());
        $this->assertSame('2019014', Student::withoutSchoolScope()->where('first_name', 'Tumelo')->value('admission_number'));

        // Each child has a link for the parent to check, not an application.
        $this->assertSame(3, Application::withoutSchoolScope()->where('status', 'update')->count());
        $this->get(route('applications.index', ['status' => 'pending']))
            ->assertInertia(fn (Assert $page) => $page->has('applications', 0));

        // Uploading the same sheet again leaves them as they are.
        $this->upload('Neo,,Mokoena,02/03/2017,F,Grade 4A,,Mpho Mokoena,5812 3456,Mother')->assertSessionHasNoErrors();
        $this->assertSame(3, Student::withoutSchoolScope()->count());
    }

    public function test_the_office_sends_the_link_and_the_parent_checks_the_details(): void
    {
        $this->upload('Neo,,Mokoena,02/03/2017,F,Grade 4A,,Mpho Mokoena,5812 3456,Mother')->assertSessionHasNoErrors();
        $record = Application::withoutSchoolScope()->sole();
        $link = route('schools.apply.show', [$this->school, $record->token]);

        $this->get(route('students.import.send', $record))
            ->assertRedirectContains('https://wa.me/26658123456?text=')
            ->assertRedirectContains(rawurlencode($link));
        $this->assertNotNull($record->fresh()->reminded_at);

        // The parent opens the link, not signed in.
        auth()->logout();
        $this->flushSession();

        $this->get($link)->assertInertia(fn (Assert $page) => $page
            ->component('public/application')
            ->where('application.existing', true)
            ->where('application.status', 'update')
            ->where('account', null)
            ->where('steps', fn ($steps) => collect($steps)->pluck('key')->all() === ['parent', 'second_parent', 'child', 'history', 'health', 'emergency']));

        // Nothing about the school they were at before or the grade.
        $this->get(route('schools.apply.step', [$this->school, $record->token, 'history']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('step.title', 'Learning')
                ->where('step.fields', fn ($fields) => collect($fields)->pluck('key')->all() === ['needs_learning_support', 'learning_support']));
        $this->get(route('schools.apply.step', [$this->school, $record->token, 'child']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('values.date_of_birth', '2017-03-02')
                ->where('step.fields', fn ($fields) => ! collect($fields)->contains('key', 'grade_level_id')));

        $steps = [
            'parent' => [
                'guardian_name' => 'Mpho Mokoena', 'guardian_relationship' => 'mother', 'guardian_phone' => '5812 3456',
                'guardian_reach' => 'calls,whatsapp', 'guardian_lives_with_child' => 'yes',
                'guardian_chief' => 'Chief Lerotholi', 'guardian_occupation' => 'Nurse',
            ],
            'second_parent' => [
                'has_second_parent' => 'yes', 'guardian2_name' => 'Thabo Mokoena', 'guardian2_relationship' => 'father',
                'guardian2_phone' => '6299 0011', 'guardian2_reach' => 'calls', 'guardian2_lives_with_child' => 'yes',
                'guardian2_occupation' => 'Miner',
            ],
            'child' => [
                'first_name' => 'Neo', 'last_name' => 'Mokoena', 'date_of_birth' => '2017-03-02', 'gender' => 'female',
                'id_number' => 'BC-77', 'address' => 'Ha Thetsane', 'district' => 'maseru',
            ],
            'history' => ['needs_learning_support' => 'no'],
            'health' => [
                'has_allergies' => 'yes', 'allergies' => 'Peanuts', 'has_medical_conditions' => 'no', 'has_medication' => 'no',
                'has_dietary_needs' => 'no', 'has_support_needs' => 'no', 'medical_consent' => 'yes',
            ],
            'emergency' => ['emergency1_name' => 'Lineo Sello', 'emergency1_relationship' => 'Aunt', 'emergency1_phone' => '5700 1122'],
        ];

        foreach ($steps as $step => $answers) {
            $this->put(route('schools.apply.save', [$this->school, $record->token, $step]), $answers)->assertSessionHasNoErrors();
        }

        $this->post(route('schools.apply.submit', [$this->school, $record->token]), ['agree' => '1', 'declaration_name' => 'Mpho Mokoena'])
            ->assertSessionHasNoErrors()
            ->assertRedirect($link);

        $this->assertSame('checked', $record->fresh()->status);

        $neo = Student::withoutSchoolScope()->where('first_name', 'Neo')->sole();
        $this->assertSame('Ha Thetsane, Maseru', $neo->address);
        $this->assertSame('BC-77', $neo->birth_certificate_number);
        $this->assertTrue($neo->admission_details['from_parent']);
        $this->assertContains('health', array_column($neo->admission_details['sections'], 'key'));

        // The second parent has their own login; the first keeps theirs.
        $guardians = $neo->guardians()->withoutGlobalScopes()->with('user')->get();
        $this->assertEqualsCanonicalizing(['Mpho Mokoena', 'Thabo Mokoena'], $guardians->pluck('user.name')->all());
        $this->assertSame('Chief Lerotholi', $guardians->firstWhere('user.name', 'Mpho Mokoena')->details['chief']);

        // Then Leseli makes the parent's password from the same link.
        $this->get($link)->assertInertia(fn (Assert $page) => $page
            ->where('application.status', 'checked')
            ->where('account.state', 'choose_password'));

        $this->post(route('schools.apply.password', [$this->school, $record->token]))
            ->assertRedirect($link)
            ->assertSessionHas('inertia.flash_data.signIn.password');
        $this->assertAuthenticatedAs(User::where('phone', '+26658123456')->sole());
    }

    public function test_only_admins_import_learners(): void
    {
        $teacher = User::factory()->create();
        $this->inSchool($this->school);
        app(AddSchoolMember::class)->handle($teacher, ['teacher']);
        app(CurrentSchool::class)->set(null);

        $this->actingAs($teacher)->get(route('students.import'))->assertForbidden();
    }

    public function test_dates_and_headings_are_read_the_way_schools_write_them(): void
    {
        $this->assertSame('2015-03-02', LearnerSheet::date('02/03/2015'));
        $this->assertSame('2015-03-02', LearnerSheet::date('2.3.2015'));
        $this->assertSame('2015-03-02', LearnerSheet::date('2 March 2015'));
        $this->assertSame('2015-03-02', LearnerSheet::date('42065'));
        $this->assertNull(LearnerSheet::date('31/02/2015'));

        $columns = LearnerSheet::columns(['learner name', 'class', 'adm no', 'mother', 'cell number', 'dob']);
        $this->assertEquals(['first_name' => 0, 'class' => 1, 'admission_number' => 2, 'parent_name' => 3, 'parent_phone' => 4, 'date_of_birth' => 5], $columns);
    }

    public function test_learners_from_the_paper_register_are_added_one_by_one_with_their_parents_link(): void
    {
        $add = fn (string $first, string $last) => $this->actingAs($this->admin)->post(route('students.store'), [
            'first_name' => $first,
            'last_name' => $last,
            'admission_number' => 'A'.(Student::withoutSchoolScope()->count() + 1),
            'classroom_id' => $this->class->id,
            'guardians' => [['name' => 'Mpho Mokoena', 'phone' => '5812 3456', 'relationship' => 'mother', 'can_pickup' => true]],
            'next' => '1',
        ]);

        $add('Neo', 'Mokoena')->assertRedirect(route('students.create', ['added' => Student::withoutSchoolScope()->first()->id, 'class' => $this->class->id]));

        $neo = Student::withoutSchoolScope()->where('first_name', 'Neo')->first();

        // The parent's link waits in the WhatsApp outbox.
        $message = NotificationMessage::withoutSchoolScope()->where('template', 'check_details')->sole();
        $this->assertSame('26658123456', $message->payload['to']);
        $this->assertStringContainsString(route('schools.apply.show', [$this->school, Application::withoutSchoolScope()->sole()->token]), $message->payload['text']);

        $this->get(route('students.create', ['added' => $neo->id, 'class' => $this->class->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('lastClass.id', $this->class->id)
                ->where('added.name', 'Neo Mokoena')
                ->where('added.parent', 'Mpho Mokoena'));

        $add('Lerato', 'Mokoena');

        // One login for the mother of both, and a link for each child in the list.
        $this->assertSame(1, User::where('name', 'Mpho Mokoena')->count());
        $links = Application::withoutSchoolScope()->where('status', 'update')->get();
        $this->assertCount(2, $links);
        $this->assertSame($this->class->grade_level_id, $links->first()->grade_level_id);

        $this->get(route('students.import'))->assertInertia(fn (Assert $page) => $page->has('parents', 2));

        $this->get(route('students.import.send', $links->first()))
            ->assertRedirectContains('wa.me/26658123456');
    }

    public function test_a_learner_without_a_parent_gets_no_link(): void
    {
        $this->actingAs($this->admin)->post(route('students.store'), [
            'first_name' => 'Neo',
            'last_name' => 'Mokoena',
            'admission_number' => 'A1',
        ])->assertRedirect();

        $this->assertSame(0, Application::withoutSchoolScope()->count());
    }
}
