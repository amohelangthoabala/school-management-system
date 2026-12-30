<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Concerns\ScopesToSchool;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\Invoice;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Support\Fees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One-off charges for chosen learners: a camp, holiday classes, a trip.
 * The office picks classes or learners; each gets a bill, and the office
 * sees who has paid.
 */
class ChargeController extends Controller
{
    use ScopesToSchool;

    public function index(): Response
    {
        $charges = Charge::query()
            ->latest('id')
            ->withCount(['invoices as learners' => fn ($q) => $q->where('status', '!=', 'cancelled')])
            ->withCount(['invoices as paid' => fn ($q) => $q->where('status', 'paid')])
            ->withSum(['invoices as collected' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'amount_paid')
            ->withSum(['invoices as owed' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'balance')
            ->get();

        return Inertia::render('fees/charges/index', [
            'charges' => $charges->map(fn (Charge $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'amount' => (float) $c->amount,
                'due_date' => $c->due_date?->format('j F Y'),
                'learners' => $c->learners,
                'paid' => $c->paid,
                'collected' => round((float) $c->collected, 2),
                'owed' => round((float) $c->owed, 2),
            ]),
            ...$this->picker(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'due_date' => ['nullable', 'date'],
            ...$this->whoRules(),
        ]);

        $ids = $this->chosen($data);

        if ($ids->isEmpty()) {
            return back()->withErrors(['who' => __('Choose the classes or learners who pay this.')]);
        }

        $charge = Charge::create([
            'academic_year_id' => AcademicYear::query()->orderByDesc('is_current')->orderByDesc('start_date')->value('id'),
            'title' => trim($data['title']),
            'description' => $data['description'] ?? null,
            'amount' => round((float) $data['amount'], 2),
            'due_date' => $data['due_date'] ?? null,
            'created_by' => $this->staffId($request),
        ]);

        $bills = Fees::billCharge($charge, $ids, $this->staffId($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':title: billed to :count learner.|:title: billed to :count learners.', $bills->count(), ['title' => $charge->title, 'count' => $bills->count()])]);

        return to_route('fees.charges.show', $charge);
    }

    public function show(Charge $charge): Response
    {
        $bills = $charge->invoices()
            ->where('status', '!=', 'cancelled')
            ->with(['student:id,first_name,middle_name,last_name,admission_number', 'student.currentEnrollment.classroom:id,name'])
            ->get()
            ->sortBy(fn (Invoice $i) => [$i->student?->currentEnrollment?->classroom?->name, $i->student?->full_name])
            ->values();

        return Inertia::render('fees/charges/show', [
            'charge' => [
                'id' => $charge->id,
                'title' => $charge->title,
                'description' => $charge->description,
                'amount' => (float) $charge->amount,
                'due_date' => $charge->due_date?->format('j F Y'),
                'collected' => round((float) $bills->sum('amount_paid'), 2),
                'owed' => round((float) $bills->sum('balance'), 2),
            ],
            'bills' => $bills->map(fn (Invoice $i) => [
                'id' => $i->id,
                'student_id' => $i->student_id,
                'name' => $i->student?->full_name,
                'classroom' => $i->student?->currentEnrollment?->classroom?->name,
                'paid' => (float) $i->amount_paid,
                'balance' => (float) $i->balance,
            ]),
            ...$this->picker(),
        ]);
    }

    /**
     * Bill more learners: a child who signed up late.
     */
    public function add(Request $request, Charge $charge): RedirectResponse
    {
        $data = $request->validate($this->whoRules());
        $bills = Fees::billCharge($charge, $this->chosen($data), $this->staffId($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => $bills->isEmpty()
            ? __('They already have this bill.')
            : trans_choice('Billed :count more learner.|Billed :count more learners.', $bills->count(), ['count' => $bills->count()])]);

        return back();
    }

    /**
     * Take a learner off: their bill is cancelled. Only before anything is
     * paid on it; money paid is handled from the learner's fees page.
     */
    public function remove(Charge $charge, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->charge_id === $charge->id, 404);

        if ((float) $invoice->amount_paid > 0) {
            return back()->withErrors(['remove' => __('Something is already paid on this bill. Cancel the payment on the learner’s fees page first.')]);
        }

        $invoice->update(['status' => 'cancelled']);
        $invoice->recalculate();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Taken off. Their bill for :title is cancelled.', ['title' => $charge->title])]);

        return back();
    }

    /**
     * Classes and learners to choose from, this year.
     *
     * @return array<string, mixed>
     */
    private function picker(): array
    {
        $enrolments = StudentEnrollment::query()
            ->whereNull('left_on')
            ->where('status', 'active')
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->with(['student:id,first_name,middle_name,last_name', 'classroom:id,name,grade_level_id', 'classroom.gradeLevel:id,name,sort_order'])
            ->get()
            ->unique('student_id');

        return [
            'classes' => $enrolments->groupBy('classroom_id')
                ->map(fn ($group) => [
                    'id' => $group->first()->classroom->id,
                    'name' => $group->first()->classroom->name,
                    'grade' => $group->first()->classroom->gradeLevel?->name,
                    'sort' => [$group->first()->classroom->gradeLevel?->sort_order ?? 0, $group->first()->classroom->name],
                    'learners' => $group->count(),
                ])
                ->sortBy('sort')
                ->map(fn ($c) => collect($c)->except('sort')->all())
                ->values(),
            'learners' => $enrolments->map(fn (StudentEnrollment $e) => [
                'id' => $e->student_id,
                'name' => $e->student->full_name,
                'classroom' => $e->classroom->name,
            ])->sortBy('name')->values(),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function whoRules(): array
    {
        return [
            'classroom_ids' => ['array'],
            'classroom_ids.*' => ['integer', $this->existsInSchool('classrooms')],
            'student_ids' => ['array'],
            'student_ids.*' => ['integer', $this->existsInSchool('students')],
        ];
    }

    /**
     * The learners chosen: everyone in the chosen classes, and the learners
     * picked by name.
     *
     * @return Collection<int, int>
     */
    private function chosen(array $data): Collection
    {
        $inClasses = StudentEnrollment::query()
            ->whereIn('classroom_id', $data['classroom_ids'] ?? [])
            ->whereNull('left_on')
            ->where('status', 'active')
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->pluck('student_id');

        return $inClasses->merge(Student::whereIn('id', $data['student_ids'] ?? [])->pluck('id'))->unique()->values();
    }

    private function staffId(Request $request): ?int
    {
        return Staff::where('user_id', $request->user()->id)->value('id');
    }
}
