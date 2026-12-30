<?php

namespace Tests\Feature;

use App\Actions\People\AddSchoolMember;
use App\Actions\People\CreateGuardian;
use App\Http\Controllers\People\StudentController;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\GradeLevel;
use App\Models\NotificationMessage;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Support\CurrentSchool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesSchools;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use CreatesSchools, RefreshDatabase;

    private School $school;

    private User $admin;

    private User $teacher;

    private Classroom $class4a;

    private Classroom $class4b;

    private Student $neo;

    private Student $palesa;

    private User $mother;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school, $this->admin] = $this->schoolWithAdmin();
        $this->inSchool($this->school);

        $year = AcademicYear::create(['name' => '2027', 'start_date' => now()->subMonth(), 'end_date' => now()->addMonths(9), 'is_current' => true]);
        Term::create(['academic_year_id' => $year->id, 'name' => 'Term 1', 'start_date' => now()->subMonth(), 'end_date' => now()->addMonths(2), 'is_current' => true]);
        $grade = GradeLevel::create(['name' => 'Grade 4']);
        $this->class4a = Classroom::create(['grade_level_id' => $grade->id, 'academic_year_id' => $year->id, 'name' => 'Grade 4A']);
        $this->class4b = Classroom::create(['grade_level_id' => $grade->id, 'academic_year_id' => $year->id, 'name' => 'Grade 4B']);

        $this->teacher = User::factory()->create(['name' => 'Lineo Teacher']);
        app(AddSchoolMember::class)->handle($this->teacher, ['teacher']);
        $staff = Staff::create(['user_id' => $this->teacher->id, 'staff_number' => Staff::nextNumber()]);
        $this->class4a->update(['class_teacher_id' => $staff->id]);

        $mother = app(CreateGuardian::class)->handle(['name' => 'Mpho Mokoena', 'phone' => '58123456']);
        $this->neo = $this->learner('Neo', $mother);
        $this->palesa = $this->learner('Palesa', app(CreateGuardian::class)->handle(['name' => 'Thabo Nthunya', 'phone' => '58999999']));
        $this->mother = $mother->user;

        app(CurrentSchool::class)->set(null);
    }

    private function learner(string $first, $guardian): Student
    {
        $student = Student::create(['first_name' => $first, 'last_name' => 'Learner', 'admission_number' => 'A-'.$first, 'status' => 'active']);
        StudentController::enroll($student, $this->class4a);
        $student->enrollments()->update(['enrolled_on' => now()->subMonth()]);
        StudentController::link($student, $guardian, [], true);

        return $student;
    }

    private function take(string $date, string $neo, string $palesa = 'present', ?string $note = null)
    {
        return $this->put(route('attendance.save', [$this->class4a, $date]), ['marks' => [
            ['student_id' => $this->neo->id, 'status' => $neo, 'remarks' => $note],
            ['student_id' => $this->palesa->id, 'status' => $palesa],
        ]]);
    }

    public function test_the_class_teacher_takes_the_register_and_parents_of_absent_children_hear(): void
    {
        $today = now()->toDateString();

        $this->actingAs($this->teacher)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('myClasses.0.register_taken', false));
        $this->get(route('attendance.index'))->assertInertia(fn (Assert $page) => $page
            ->component('attendance/index')
            ->has('classes', 1)
            ->where('classes.0.taken', false));
        $this->get(route('attendance.show', [$this->class4a, $today]))->assertInertia(fn (Assert $page) => $page
            ->component('attendance/register')
            ->has('learners', 2)
            ->where('learners.0.status', 'present'));

        $this->take($today, 'absent', note: 'Sick')->assertRedirect(route('attendance.index', ['date' => $today]));

        $this->assertSame(['absent', 'Sick'], [Attendance::withoutSchoolScope()->where('student_id', $this->neo->id)->value('status'), Attendance::withoutSchoolScope()->where('student_id', $this->neo->id)->value('remarks')]);
        $message = NotificationMessage::withoutSchoolScope()->where('template', 'absent')->sole();
        $this->assertSame($this->mother->id, $message->user_id);
        $this->assertStringContainsString('Neo was marked absent at', $message->payload['text']);

        // Saved again: no second message, and the dashboard knows.
        $this->take($today, 'absent');
        $this->assertSame(1, NotificationMessage::withoutSchoolScope()->where('template', 'absent')->count());
        $this->assertSame(2, Attendance::withoutSchoolScope()->count());
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('myClasses.0.register_taken', true));

        // He walks in late: the message that hasn't gone yet doesn't go.
        $this->take($today, 'late');
        $this->assertSame(0, NotificationMessage::withoutSchoolScope()->where('template', 'absent')->count());
    }

    public function test_a_register_filled_in_later_sends_no_messages_and_none_for_days_to_come(): void
    {
        $this->actingAs($this->teacher);
        $this->take(now()->subDays(2)->toDateString(), 'absent')->assertSessionHasNoErrors();
        $this->assertSame(0, NotificationMessage::withoutSchoolScope()->count());

        $this->get(route('attendance.show', [$this->class4a, now()->addDay()->toDateString()]))->assertNotFound();
    }

    public function test_teachers_take_only_their_own_class_and_the_office_sees_every_class(): void
    {
        $today = now()->toDateString();
        $this->actingAs($this->teacher)->get(route('attendance.show', [$this->class4b, $today]))->assertForbidden();

        // Someone not in the class can't be marked.
        $this->put(route('attendance.save', [$this->class4a, $today]), ['marks' => [['student_id' => 999, 'status' => 'absent']]])
            ->assertSessionHasErrors('marks.0.student_id');

        $this->take($today, 'absent');

        // Grade 4B has a learner too (classes with none have no register).
        $this->inSchool($this->school);
        StudentController::enroll(Student::create(['first_name' => 'Tumelo', 'last_name' => 'B', 'admission_number' => 'B-1', 'status' => 'active']), $this->class4b);
        app(CurrentSchool::class)->set(null);

        $this->actingAs($this->admin)->get(route('attendance.index'))->assertInertia(fn (Assert $page) => $page
            ->has('classes', 2)
            ->where('classes.0.taken', true)
            ->where('classes.0.absent', 1)
            ->where('classes.0.taken_by', 'Lineo Teacher')
            ->where('classes.1.taken', false)
            ->where('absentees.0.name', 'Neo Learner'));

        $this->actingAs($this->mother)->get(route('attendance.index'))->assertForbidden();
    }

    public function test_the_office_sees_who_is_often_away_and_parents_see_the_term(): void
    {
        $this->actingAs($this->teacher);
        foreach ([1, 2, 3] as $daysAgo) {
            $this->take(now()->subDays($daysAgo)->toDateString(), 'absent');
        }
        $this->take(now()->toDateString(), 'present', 'late');

        $this->actingAs($this->admin)->get(route('attendance.index'))->assertInertia(fn (Assert $page) => $page
            ->has('often', 1)
            ->where('often.0.name', 'Neo Learner')
            ->where('often.0.absent', 3));

        $this->actingAs($this->mother)->get(route('children.show', $this->neo))->assertInertia(fn (Assert $page) => $page
            ->where('attendance.present', 1)
            ->where('attendance.absent', 3)
            ->has('attendance.days', 3));
    }
}
