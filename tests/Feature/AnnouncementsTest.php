<?php

namespace Tests\Feature;

use App\Actions\People\AddSchoolMember;
use App\Actions\People\CreateGuardian;
use App\Http\Controllers\People\StudentController;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Classroom;
use App\Models\GradeLevel;
use App\Models\NotificationMessage;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Notifications\AnnouncementPosted;
use App\Support\CurrentSchool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesSchools;
use Tests\TestCase;

class AnnouncementsTest extends TestCase
{
    use CreatesSchools, RefreshDatabase;

    private School $school;

    private User $admin;

    private Classroom $grade4a;

    private Classroom $grade4b;

    /** The mother of a learner in 4A (with an email), the father of one in 4B (without). */
    private User $mother;

    private User $father;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        [$this->school, $this->admin] = $this->schoolWithAdmin();
        $this->inSchool($this->school);

        $year = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-15', 'end_date' => '2027-11-30', 'is_current' => true]);
        $grade = GradeLevel::create(['name' => 'Grade 4']);
        $this->grade4a = Classroom::create(['grade_level_id' => $grade->id, 'academic_year_id' => $year->id, 'name' => 'Grade 4A']);
        $this->grade4b = Classroom::create(['grade_level_id' => $grade->id, 'academic_year_id' => $year->id, 'name' => 'Grade 4B']);

        $this->mother = $this->parentIn($this->grade4a, 'Mpho Mokoena', '58123456', 'mpho@example.com');
        $this->father = $this->parentIn($this->grade4b, 'Thabo Nthunya', '58999999', null);

        app(CurrentSchool::class)->set(null);
    }

    private function parentIn(Classroom $class, string $name, string $phone, ?string $email): User
    {
        $student = Student::create(['first_name' => 'Child', 'last_name' => $name, 'admission_number' => 'A-'.$phone, 'status' => 'active']);
        StudentController::enroll($student, $class);
        $guardian = app(CreateGuardian::class)->handle(['name' => $name, 'phone' => $phone, 'email' => $email]);
        StudentController::link($student, $guardian, [], true);

        return $guardian->user;
    }

    private function teacherOf(Classroom $class): User
    {
        $this->inSchool($this->school);
        $user = User::factory()->create(['name' => 'Teacher Lineo']);
        app(AddSchoolMember::class)->handle($user, ['teacher']);
        $staff = Staff::create(['user_id' => $user->id, 'staff_number' => Staff::nextNumber()]);
        $class->update(['class_teacher_id' => $staff->id]);
        app(CurrentSchool::class)->set(null);

        return $user;
    }

    public function test_an_admin_posts_to_the_whole_school_and_parents_hear_about_it(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)->post(route('announcements.store'), [
            'title' => 'Schools open on 15 January',
            'body' => "Dear parents,\n\nSchool opens on Wednesday 15 January at 7:30.",
            'whole_school' => '1',
            'pinned' => '1',
            'email_parents' => '1',
            'whatsapp_parents' => '1',
            'attachment' => UploadedFile::fake()->create('calendar.pdf', 200, 'application/pdf'),
        ])->assertRedirect(route('announcements.index'))
            ->assertSessionHas('inertia.flash_data.shareUrl', fn ($url) => str_starts_with($url, 'https://wa.me/?text='));

        $announcement = Announcement::withoutSchoolScope()->firstOrFail();
        $this->assertTrue($announcement->pinned && $announcement->whole_school);
        Storage::disk('local')->assertExists($announcement->attachment_path);

        // Only parents with an email get one; the father has none.
        Notification::assertSentTo($this->mother, AnnouncementPosted::class);
        Notification::assertNotSentTo($this->father, AnnouncementPosted::class);
        $this->assertNotNull($announcement->fresh()->emailed_at);

        // Both parents get it on WhatsApp once sending is on.
        $this->assertEqualsCanonicalizing(
            [$this->mother->id, $this->father->id],
            NotificationMessage::withoutSchoolScope()->where('template', 'announcement')->pluck('user_id')->all(),
        );

        $this->get(route('announcements.index'))->assertInertia(fn (Assert $page) => $page
            ->component('announcements/index')
            ->where('announcements.0.title', 'Schools open on 15 January')
            ->where('announcements.0.read_count', 0)
            ->where('announcements.0.parent_count', 2));

        // The father: a badge, then the announcement, now read.
        $this->actingAs($this->father)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('unreadAnnouncements', 1)
            ->where('announcements.0.is_new', true));
        $this->get(route('announcements.index'))->assertInertia(fn (Assert $page) => $page
            ->component('announcements/feed')
            ->where('announcements.0.is_new', true)
            ->where('announcements.0.attachment.name', 'calendar.pdf'));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('unreadAnnouncements', 0));
        $this->get(route('announcements.attachment', $announcement))->assertOk();

        $this->actingAs($this->admin)->get(route('announcements.index'))
            ->assertInertia(fn (Assert $page) => $page->where('announcements.0.read_count', 1));
    }

    public function test_a_class_announcement_reaches_only_that_class(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)->post(route('announcements.store'), [
            'title' => 'Grade 4A trip',
            'body' => 'We visit Thaba-Bosiu on Friday.',
            'whole_school' => '0',
            'classroom_ids' => [$this->grade4a->id],
            'attachment' => UploadedFile::fake()->image('form.jpg'),
        ])->assertSessionHasNoErrors();
        $announcement = Announcement::withoutSchoolScope()->firstOrFail();

        $this->actingAs($this->mother)->get(route('announcements.index'))
            ->assertInertia(fn (Assert $page) => $page->has('announcements', 1));
        $this->actingAs($this->father)->get(route('announcements.index'))
            ->assertInertia(fn (Assert $page) => $page->has('announcements', 0));
        $this->get(route('announcements.attachment', $announcement))->assertForbidden();

        // On the child's page, too.
        $child = Student::withoutSchoolScope()->where('last_name', 'Mpho Mokoena')->first();
        $this->actingAs($this->mother)->get(route('children.show', $child))
            ->assertInertia(fn (Assert $page) => $page->where('announcements.0.title', 'Grade 4A trip'));

        // No email unless asked.
        Notification::assertNothingSent();
    }

    public function test_teachers_write_to_their_own_classes_only(): void
    {
        Notification::fake();
        $teacher = $this->teacherOf($this->grade4a);

        $this->actingAs($teacher)->get(route('announcements.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('isAdmin', false)
                ->has('grades.0.classes', 1)
                ->where('grades.0.classes.0.name', 'Grade 4A'));

        // Not the whole school, not another class.
        $this->post(route('announcements.store'), ['title' => 'Hi', 'body' => 'All', 'whole_school' => '1'])
            ->assertSessionHasErrors('classroom_ids');
        $this->post(route('announcements.store'), ['title' => 'Hi', 'body' => '4B', 'classroom_ids' => [$this->grade4b->id]])
            ->assertSessionHasErrors('classroom_ids');

        $this->post(route('announcements.store'), ['title' => 'Science projects', 'body' => 'Bring them on Friday.', 'classroom_ids' => [$this->grade4a->id], 'pinned' => '1'])
            ->assertSessionHasNoErrors();
        $mine = Announcement::withoutSchoolScope()->firstOrFail();
        $this->assertFalse($mine->pinned);

        // They edit their own; an admin's they can't.
        $this->post(route('announcements.update', $mine), ['title' => 'Science projects (Monday)', 'body' => 'Bring them on Monday.', 'classroom_ids' => [$this->grade4a->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame('Science projects (Monday)', $mine->fresh()->title);

        $this->actingAs($this->admin)->post(route('announcements.store'), ['title' => 'Fees', 'body' => 'Due soon.', 'whole_school' => '1']);
        $theirs = Announcement::withoutSchoolScope()->where('title', 'Fees')->firstOrFail();
        $this->actingAs($teacher)->delete(route('announcements.destroy', $theirs))->assertForbidden();
        $this->delete(route('announcements.destroy', $mine))->assertRedirect();
        $this->assertNull($mine->fresh());

        // Parents can't write.
        $this->actingAs($this->mother)->get(route('announcements.create'))->assertForbidden();
    }

    public function test_another_schools_announcements_stay_there(): void
    {
        [$other, $otherAdmin] = $this->schoolWithAdmin('Other School');
        $this->actingAs($otherAdmin)->post(route('announcements.store'), ['title' => 'Other news', 'body' => 'Hello', 'whole_school' => '1']);
        $announcement = Announcement::withoutSchoolScope()->firstOrFail();
        $this->assertSame($other->id, $announcement->school_id);

        $this->withSession(['current_school_id' => $this->school->id]);
        $this->actingAs($this->father)->get(route('announcements.index'))
            ->assertInertia(fn (Assert $page) => $page->has('announcements', 0));
        $this->actingAs($this->admin)->get(route('announcements.attachment', $announcement))->assertNotFound();
    }
}
