<?php

namespace App\Http\Controllers\Parents;

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\Assessment\ReportCardController;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Guardian;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\Term;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What a parent sees about their own child: class, marks as teachers
 * enter them, and report cards once the school has issued them.
 */
class ChildController extends Controller
{
    public function show(Request $request, Student $student): Response
    {
        $this->authorizeParent($request, $student);

        $student->load('currentEnrollment.classroom.classTeacher.user:id,name', 'currentEnrollment.classroom.gradeLevel:id,name');
        $classroom = $student->currentEnrollment?->classroom;

        // This term's marks; between terms, the last term that has any.
        $term = Term::where('is_current', true)->first()
            ?? Term::whereIn('id', Exam::whereHas('results', fn ($q) => $q->where('student_id', $student->id))->select('term_id'))
                ->orderByDesc('start_date')->first();

        $marks = $term === null ? collect() : ExamResult::query()
            ->where('student_id', $student->id)
            ->whereHas('exam', fn ($q) => $q->where('term_id', $term->id))
            ->with(['exam:id,name,kind,start_date', 'subject:id,name'])
            ->get()
            ->sortByDesc(fn (ExamResult $r) => [$r->exam->start_date?->timestamp ?? 0, $r->exam_id])
            ->map(fn (ExamResult $r) => [
                'id' => $r->id,
                'test' => $r->exam->name,
                'is_exam' => $r->exam->kind === 'exam',
                'subject' => $r->subject?->name,
                'date' => $r->exam->start_date?->format('j M'),
                'score' => (float) $r->score,
                'out_of' => (float) $r->max_score,
                'percentage' => $r->percentage,
                'symbol' => $r->grade_label,
            ])
            ->values();

        $reports = ReportCard::query()
            ->where('student_id', $student->id)
            ->whereNotNull('published_at')
            ->with('term.academicYear:id,name')
            ->get()
            ->sortByDesc(fn (ReportCard $c) => $c->term?->start_date?->timestamp ?? 0)
            ->map(fn (ReportCard $c) => [
                'term_id' => $c->term_id,
                'term' => $c->term?->name,
                'year' => $c->term?->academicYear?->name,
                'average' => $c->overall_average !== null ? (float) $c->overall_average : null,
                'symbol' => $c->overall_grade_label,
                'issued' => $c->published_at->format('j M Y'),
            ])
            ->values();

        return Inertia::render('children/show', [
            'child' => [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'first_name' => $student->first_name,
                'admission_number' => $student->admission_number,
                'photo_url' => $student->photo_url,
                'grade' => $classroom?->gradeLevel?->name,
                'classroom' => $classroom?->name,
                'class_teacher' => $classroom?->classTeacher?->user?->name,
            ],
            'term' => $term?->name,
            'marks' => $marks,
            'reports' => $reports,
            'announcements' => AnnouncementController::latestFor($request->user(), $classroom ? [$classroom->id] : [], 5),
        ]);
    }

    /** An issued report card, ready to read or print. */
    public function report(Request $request, Student $student, Term $term): Response
    {
        $this->authorizeParent($request, $student);

        $card = ReportCard::query()
            ->where('student_id', $student->id)
            ->where('term_id', $term->id)
            ->whereNotNull('published_at')
            ->whereNotNull('classroom_id')
            ->with('classroom')
            ->firstOrFail();

        return ReportCardController::printPage($term, $card->classroom, $student->id, route('children.show', $student));
    }

    private function authorizeParent(Request $request, Student $student): void
    {
        $guardian = Guardian::where('user_id', $request->user()->id)->first();

        abort_unless($guardian !== null && $guardian->students()->whereKey($student->id)->exists(), 403);
    }
}
