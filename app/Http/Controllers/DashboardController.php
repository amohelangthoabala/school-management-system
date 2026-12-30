<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToSchool;
use App\Http\Controllers\Setup\SetupJourneyController;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Application;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\ClassSubjectTeacher;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use ScopesToSchool;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $year = AcademicYear::where('is_current', true)->first();
        $term = Term::where('is_current', true)->first();

        $props = [
            'currentYear' => $year?->name,
            'currentTerm' => $term?->name,
            'isAdmin' => $user->hasRole('admin'),
        ];

        if ($props['isAdmin']) {
            $props['stats'] = [
                'students' => Student::where('status', 'active')->count(),
                'staff' => Staff::where('employment_status', 'active')->count(),
                'classes' => $year ? Classroom::where('academic_year_id', $year->id)->count() : 0,
                'guardians' => Guardian::count(),
            ];

            $school = School::findOrFail($this->schoolId());
            $props['setup'] = [
                'complete' => $school->setup_completed_at !== null,
                'steps' => app(SetupJourneyController::class)->steps($school, $user->id),
            ];
            $props['verified'] = $school->isVerified();
            // Until the school picks its colours (or says no), offer the ones
            // in its logo.
            $props['suggestLook'] = $school->brand_color === null && ! in_array('school', $school->setup_skipped ?? [], true);
            $props['pendingApplications'] = Application::where('status', 'pending')->count();
            $props['unfinishedApplications'] = Application::where('status', 'draft')->count();
            $props['publicPage'] = [
                'url' => route('schools.public', $school),
                'published' => $school->isPublic(),
            ];
        }

        $staff = Staff::where('user_id', $user->id)->first();

        if ($staff !== null && $year !== null) {
            $props['myClasses'] = Classroom::query()
                ->where('academic_year_id', $year->id)
                ->where(fn ($q) => $q
                    ->where('class_teacher_id', $staff->id)
                    ->orWhereIn('id', ClassSubjectTeacher::where('staff_id', $staff->id)->select('classroom_id')))
                ->withCount(['enrollments as students_count' => fn ($e) => $e->whereNull('left_on')])
                ->orderBy('name')
                ->get(['id', 'name', 'class_teacher_id'])
                ->map(fn (Classroom $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'students_count' => $c->students_count,
                    'is_class_teacher' => $c->class_teacher_id === $staff->id,
                    // Today's register, for the class teacher.
                    'register_taken' => $c->class_teacher_id === $staff->id
                        ? Attendance::where('classroom_id', $c->id)->whereNull('class_subject_teacher_id')->whereDate('date', today())->exists()
                        : null,
                ]);
        }

        $guardian = Guardian::where('user_id', $user->id)->first();

        if ($guardian !== null) {
            $props['myChildren'] = $guardian->students()
                ->with('currentEnrollment.classroom:id,name')
                ->get()
                ->map(fn (Student $s) => [
                    'id' => $s->id,
                    'full_name' => $s->full_name,
                    'classroom' => $s->currentEnrollment?->classroom?->name,
                ]);
            $props['announcements'] = AnnouncementController::latestFor($user, Announcement::classroomsOf($guardian));
        }

        return Inertia::render('dashboard', $props);
    }
}
