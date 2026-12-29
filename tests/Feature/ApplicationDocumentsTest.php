<?php

namespace Tests\Feature;

use App\Actions\People\AddSchoolMember;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Classroom;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Notifications\ApplicationUpdate;
use App\Support\CurrentSchool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesSchools;
use Tests\TestCase;

class ApplicationDocumentsTest extends TestCase
{
    use CreatesSchools, RefreshDatabase;

    private School $school;

    private User $admin;

    private Classroom $class;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        [$this->school, $this->admin] = $this->schoolWithAdmin();
        $this->inSchool($this->school);
        $year = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-15', 'end_date' => '2027-11-30', 'is_current' => true]);
        $grade = GradeLevel::create(['name' => 'Grade 4']);
        $this->class = Classroom::create(['grade_level_id' => $grade->id, 'academic_year_id' => $year->id, 'name' => 'Grade 4A']);
        app(CurrentSchool::class)->set(null);

        $this->school->forceFill(['verified_at' => now(), 'published_at' => now()])->save();

        $this->post(route('schools.apply.start', $this->school), [
            'first_name' => 'Palesa', 'last_name' => 'Mokoena', 'grade_level_id' => $grade->id,
            'guardian_name' => 'Mpho Mokoena', 'guardian_relationship' => 'mother',
            'guardian_phone' => '5812 3456', 'guardian_reach' => 'calls,whatsapp', 'has_second_parent' => 'no',
        ]);
        $this->application = Application::withoutSchoolScope()->latest('id')->firstOrFail();
    }

    private function args(...$more): array
    {
        return [$this->school, $this->application->token, ...$more];
    }

    private function add(string $document, ?UploadedFile $file = null)
    {
        return $this->post(route('schools.apply.documents.store', $this->args()), [
            'document' => $document,
            'file' => $file ?? UploadedFile::fake()->image('certificate.jpg', 1200, 900),
        ]);
    }

    public function test_a_parent_adds_photos_and_pdfs_of_the_schools_documents(): void
    {
        $this->add('Birth certificate (certified copy)')->assertSessionHasNoErrors();
        $this->add('Latest school report', UploadedFile::fake()->create('report.pdf', 300, 'application/pdf'))->assertSessionHasNoErrors();

        $upload = ApplicationDocument::withoutSchoolScope()->firstOrFail();
        $this->assertSame($this->school->id, $upload->school_id);
        Storage::disk('local')->assertExists($upload->path);

        $this->get(route('schools.apply.show', $this->args()))
            ->assertInertia(fn (Assert $page) => $page
                ->where('takesDocuments', true)
                ->has('uploads', 2)
                ->where('uploads.0.document', 'Birth certificate (certified copy)')
                ->where('uploads.0.is_image', true));

        // The parent can open and remove their own file.
        $this->get(route('schools.apply.documents.show', $this->args($upload->id)))->assertOk();
        $this->delete(route('schools.apply.documents.destroy', $this->args($upload->id)));
        Storage::disk('local')->assertMissing($upload->path);
        $this->assertSame(1, ApplicationDocument::withoutSchoolScope()->count());
    }

    public function test_only_the_schools_documents_and_sensible_files_are_taken(): void
    {
        $this->add('Something else')->assertSessionHasErrors('document');
        $this->add('Two passport photos', UploadedFile::fake()->create('virus.exe', 10))->assertSessionHasErrors('file');
        $this->add('Two passport photos', UploadedFile::fake()->create('huge.pdf', 9000, 'application/pdf'))->assertSessionHasErrors('file');

        foreach (range(1, 3) as $i) {
            $this->add('Two passport photos')->assertSessionHasNoErrors();
        }
        $this->add('Two passport photos')->assertSessionHasErrors('file');

        $this->assertSame(3, ApplicationDocument::withoutSchoolScope()->count());
    }

    public function test_the_office_opens_them_and_they_stay_on_the_learners_page(): void
    {
        $this->add('Birth certificate (certified copy)');
        $upload = ApplicationDocument::withoutSchoolScope()->firstOrFail();

        // Another application's link can't open it.
        $other = Application::withoutSchoolScope()->create([...$this->application->only(['school_id', 'first_name', 'last_name', 'guardian_name', 'guardian_phone']), 'reference' => 'AP-ZZZZZ', 'token' => str_repeat('b', 40), 'status' => 'draft']);
        $this->get(route('schools.apply.documents.show', [$this->school, $other->token, $upload->id]))->assertNotFound();

        $this->application->forceFill(['status' => 'pending', 'submitted_at' => now()])->save();
        $this->withSession(['current_school_id' => $this->school->id]);

        $this->actingAs($this->admin)->get(route('applications.show', $this->application))
            ->assertInertia(fn (Assert $page) => $page
                ->where('application.uploads.0.document', 'Birth certificate (certified copy)')
                ->where('application.uploads.0.url', route('applications.upload', [$this->application, $upload])));

        $this->get(route('applications.upload', [$this->application, $upload]))->assertOk();

        // A learner accepted from it keeps the documents on their page.
        $student = Student::withoutSchoolScope()->create(['school_id' => $this->school->id, 'first_name' => 'Palesa', 'last_name' => 'Mokoena', 'admission_number' => 'A1']);
        $this->application->forceFill(['status' => 'accepted', 'student_id' => $student->id])->save();

        $this->get(route('students.show', $student))
            ->assertInertia(fn (Assert $page) => $page->has('student.documents', 1));

        // A declined application takes no more.
        $this->application->forceFill(['status' => 'declined'])->save();
        auth()->logout();
        $this->add('Latest school report')->assertStatus(409);
    }

    public function test_only_admins_open_documents(): void
    {
        $this->add('Birth certificate (certified copy)');
        $upload = ApplicationDocument::withoutSchoolScope()->firstOrFail();

        $teacher = User::factory()->create();
        $this->inSchool($this->school);
        app(AddSchoolMember::class)->handle($teacher, ['teacher']);
        app(CurrentSchool::class)->set(null);

        $this->withSession(['current_school_id' => $this->school->id])
            ->actingAs($teacher)
            ->get(route('applications.upload', [$this->application, $upload]))
            ->assertForbidden();
    }

    public function test_asking_for_documents_emails_the_parent_once_a_day(): void
    {
        Notification::fake();
        $this->application->forceFill(['status' => 'pending', 'submitted_at' => now(), 'guardian_email' => 'mpho@example.com', 'documents_received' => ['Two passport photos']])->save();
        $this->withSession(['current_school_id' => $this->school->id])->actingAs($this->admin);

        $this->put(route('applications.documents', $this->application));
        $this->put(route('applications.documents', $this->application));

        Notification::assertSentOnDemandTimes(ApplicationUpdate::class, 1);
        Notification::assertSentOnDemand(ApplicationUpdate::class, fn ($n) => $n->kind === 'documents'
            && ! in_array('Two passport photos', $n->documents, true)
            && in_array('Latest school report', $n->documents, true));
        $this->assertSame('documents', $this->application->fresh()->status);
    }
}
