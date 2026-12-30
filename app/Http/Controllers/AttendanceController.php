<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\ClassSubjectTeacher;
use App\Models\NotificationMessage;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Term;
use App\Models\User;
use App\Support\Fees;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The morning register: the class teacher marks who is here, absent, late
 * or excused, in a minute on their phone. Parents of an absent child hear
 * on WhatsApp the same morning. The office sees the whole school's day.
 */
class AttendanceController extends Controller
{
    public const STATUSES = ['present', 'absent', 'late', 'excused'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $date = $this->date($request->query('date'));
        // Empty classes have no register to take.
        $classes = $this->classes($user)->filter(fn (Classroom $c) => $c->learners > 0)->values();

        $records = Attendance::query()
            ->whereNull('class_subject_teacher_id')
            ->whereDate('date', $date)
            ->whereIn('classroom_id', $classes->pluck('id'))
            ->with('recorder.user:id,name')
            ->get();

        $isAdmin = $user->hasRole('admin');

        return Inertia::render('attendance/index', [
            'date' => $date->toDateString(),
            'today' => now()->toDateString(),
            'isAdmin' => $isAdmin,
            'classes' => $classes->map(function (Classroom $c) use ($records) {
                $taken = $records->where('classroom_id', $c->id);

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'learners' => (int) $c->learners,
                    'taken' => $taken->isNotEmpty(),
                    'present' => $taken->whereIn('status', ['present', 'late'])->count(),
                    'absent' => $taken->where('status', 'absent')->count(),
                    'late' => $taken->where('status', 'late')->count(),
                    'taken_by' => $taken->sortByDesc('updated_at')->first()?->recorder?->user?->name,
                ];
            })->values(),
            'absentees' => $isAdmin ? $records->where('status', 'absent')
                ->load('student:id,first_name,middle_name,last_name')
                ->map(fn (Attendance $a) => [
                    'id' => $a->student_id,
                    'name' => $a->student?->full_name,
                    'classroom' => $classes->firstWhere('id', $a->classroom_id)?->name,
                    'remarks' => $a->remarks,
                ])->sortBy('classroom')->values() : [],
            // Learners away often lately, for the office to follow up.
            'often' => $isAdmin ? $this->oftenAway() : [],
        ]);
    }

    public function show(Request $request, Classroom $classroom, ?string $date = null): Response
    {
        $this->authorizeClass($request->user(), $classroom);
        $day = $this->date($date);

        $records = Attendance::query()
            ->whereNull('class_subject_teacher_id')
            ->where('classroom_id', $classroom->id)
            ->whereDate('date', $day)
            ->with('recorder.user:id,name')
            ->get()
            ->keyBy('student_id');

        return Inertia::render('attendance/register', [
            'classroom' => ['id' => $classroom->id, 'name' => $classroom->name],
            'date' => $day->toDateString(),
            'today' => now()->toDateString(),
            'taken' => $records->isNotEmpty(),
            'takenBy' => $records->sortByDesc('updated_at')->first()?->recorder?->user?->name,
            'learners' => $this->learners($classroom, $day)->map(fn (Student $s) => [
                'id' => $s->id,
                'name' => $s->full_name,
                'photo_url' => $s->photo_url,
                'status' => $records[$s->id]->status ?? 'present',
                'remarks' => $records[$s->id]->remarks ?? null,
            ])->values(),
        ]);
    }

    public function save(Request $request, Classroom $classroom, string $date): RedirectResponse
    {
        $this->authorizeClass($request->user(), $classroom);
        $day = $this->date($date);
        $learnerIds = $this->learners($classroom, $day)->pluck('id')->all();

        $data = $request->validate([
            'marks' => ['required', 'array'],
            'marks.*.student_id' => ['required', 'integer', Rule::in($learnerIds)],
            'marks.*.status' => ['required', Rule::in(self::STATUSES)],
            'marks.*.remarks' => ['nullable', 'string', 'max:200'],
        ]);

        $staffId = Staff::where('user_id', $request->user()->id)->value('id');
        $newlyAbsent = collect();

        DB::transaction(function () use ($data, $classroom, $day, $staffId, &$newlyAbsent) {
            foreach ($data['marks'] as $mark) {
                $record = Attendance::query()
                    ->whereNull('class_subject_teacher_id')
                    ->where('student_id', $mark['student_id'])
                    ->whereDate('date', $day)
                    ->first() ?? new Attendance(['student_id' => $mark['student_id'], 'date' => $day->toDateString()]);

                $wasAbsent = $record->exists && $record->status === 'absent';
                $record->fill([
                    'classroom_id' => $classroom->id,
                    'status' => $mark['status'],
                    'remarks' => $mark['remarks'] ?? null,
                    'recorded_by' => $staffId ?? $record->recorded_by,
                ])->save();

                if ($mark['status'] === 'absent' && ! $wasAbsent) {
                    $newlyAbsent->push($record);
                }

                // Marked absent by mistake and the message hasn't gone yet:
                // it doesn't go.
                if ($wasAbsent && $mark['status'] !== 'absent') {
                    NotificationMessage::withoutSchoolScope()
                        ->where('related_type', $record->getMorphClass())
                        ->where('related_id', $record->id)
                        ->where('status', 'queued')
                        ->delete();
                }
            }
        });

        // Parents hear the same day only; a register filled in later
        // doesn't send old news.
        $told = 0;

        if ($day->isToday()) {
            $school = School::findOrFail($classroom->school_id);

            foreach ($newlyAbsent as $record) {
                $student = Student::find($record->student_id);
                $told += $student && Fees::tell($student, 'absent', [$student->first_name, $school->name, $day->format('l j F')], $record) ? 1 : 0;
            }
        }

        $counts = collect($data['marks'])->countBy('status');
        $summary = __(':present here, :absent absent', [
            'present' => ($counts['present'] ?? 0) + ($counts['late'] ?? 0),
            'absent' => $counts['absent'] ?? 0,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Register saved for :class: :summary.', ['class' => $classroom->name, 'summary' => $summary])
            .($told > 0 ? ' '.trans_choice('The parent of :count absent learner hears on WhatsApp.|The parents of :count absent learners hear on WhatsApp.', $told) : '')]);

        return to_route('attendance.index', ['date' => $day->toDateString()]);
    }

    /**
     * A child's attendance this term, for their parents.
     *
     * @return array{present: int, absent: int, late: int, excused: int, days: list<array{date: string, status: string}>}|null
     */
    public static function forChild(Student $student, ?Term $term): ?array
    {
        $records = Attendance::query()
            ->where('student_id', $student->id)
            ->whereNull('class_subject_teacher_id')
            ->when($term?->start_date && $term?->end_date, fn ($q) => $q->whereBetween('date', [$term->start_date->toDateString(), $term->end_date->toDateString()]))
            ->orderByDesc('date')
            ->get(['date', 'status']);

        if ($records->isEmpty()) {
            return null;
        }

        $counts = $records->countBy('status');

        return [
            'present' => (int) ($counts['present'] ?? 0),
            'absent' => (int) ($counts['absent'] ?? 0),
            'late' => (int) ($counts['late'] ?? 0),
            'excused' => (int) ($counts['excused'] ?? 0),
            'days' => $records->where('status', '!=', 'present')->take(10)->map(fn ($r) => [
                'date' => $r->date->format('l j F'),
                'status' => $r->status,
            ])->values()->all(),
        ];
    }

    /**
     * The classes this person takes the register for: every class for an
     * admin; their own class for a class teacher; a class with no class
     * teacher, for the teachers who teach it.
     *
     * @return Collection<int, Classroom>
     */
    private function classes(User $user): Collection
    {
        $year = AcademicYear::query()->orderByDesc('is_current')->orderByDesc('start_date')->first();

        if ($year === null) {
            return collect();
        }

        $query = Classroom::query()
            ->where('academic_year_id', $year->id)
            ->withCount(['enrollments as learners' => fn ($q) => $q->whereNull('left_on')->where('status', 'active')])
            ->with('gradeLevel:id,sort_order');

        if (! $user->hasRole('admin')) {
            $staffId = Staff::where('user_id', $user->id)->value('id');

            if ($staffId === null) {
                return collect();
            }

            $query->where(fn ($q) => $q
                ->where('class_teacher_id', $staffId)
                ->orWhere(fn ($q) => $q
                    ->whereNull('class_teacher_id')
                    ->whereIn('id', ClassSubjectTeacher::where('staff_id', $staffId)->select('classroom_id'))));
        }

        return $query->get()->sortBy(fn (Classroom $c) => [$c->gradeLevel?->sort_order ?? 0, $c->name])->values();
    }

    private function authorizeClass(User $user, Classroom $classroom): void
    {
        abort_unless($this->classes($user)->contains('id', $classroom->id), 403);
    }

    /**
     * Learners in the class on that day.
     *
     * @return Collection<int, Student>
     */
    private function learners(Classroom $classroom, CarbonImmutable $day): Collection
    {
        $ids = StudentEnrollment::query()
            ->where('classroom_id', $classroom->id)
            ->whereDate('enrolled_on', '<=', $day)
            ->where(fn ($q) => $q->whereNull('left_on')->orWhereDate('left_on', '>', $day))
            ->pluck('student_id');

        return Student::whereIn('id', $ids)->where('status', 'active')->orderBy('first_name')->orderBy('last_name')->get();
    }

    private function date(?string $value): CarbonImmutable
    {
        try {
            $day = $value ? CarbonImmutable::parse($value)->startOfDay() : CarbonImmutable::today();
        } catch (\Throwable) {
            abort(404);
        }

        // No registers for days still to come.
        abort_if($day->isFuture(), 404);

        return $day;
    }

    /**
     * @return list<array{id: int, name: string, classroom: string|null, absent: int}>
     */
    private function oftenAway(): array
    {
        $rows = Attendance::query()
            ->whereNull('class_subject_teacher_id')
            ->where('status', 'absent')
            ->whereDate('date', '>=', now()->subDays(30))
            ->selectRaw('student_id, count(*) as days')
            ->groupBy('student_id')
            ->having('days', '>=', 3)
            ->orderByDesc('days')
            ->limit(20)
            ->get();

        $students = Student::whereIn('id', $rows->pluck('student_id'))->with('currentEnrollment.classroom:id,name')->get()->keyBy('id');

        return $rows->map(fn ($r) => [
            'id' => (int) $r->student_id,
            'name' => $students[$r->student_id]?->full_name,
            'classroom' => $students[$r->student_id]?->currentEnrollment?->classroom?->name,
            'absent' => (int) $r->days,
        ])->values()->all();
    }
}
