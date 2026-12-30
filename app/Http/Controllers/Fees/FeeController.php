<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Concerns\ScopesToSchool;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\FeeCategory;
use App\Models\FeeStructureItem;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Term;
use App\Support\Fees;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The office's side of school fees: what each grade pays, billing a term,
 * who owes, recording payments and confirming the ones parents send.
 */
class FeeController extends Controller
{
    use ScopesToSchool;

    public const METHODS = ['cash', 'bank_transfer', 'mobile_money'];

    public const GATEWAYS = ['mpesa', 'ecocash'];

    public function index(): Response
    {
        $term = Term::where('is_current', true)->first() ?? Term::orderByDesc('start_date')->first();
        $school = School::findOrFail($this->schoolId());

        $termInvoices = $term ? Invoice::where('term_id', $term->id)->where('status', '!=', 'cancelled') : null;
        // What each learner owes, and how much of it should be paid by now
        // (parts of a payment plan whose date has passed).
        $balances = Invoice::query()
            ->where('status', '!=', 'cancelled')
            ->where('balance', '>', 0)
            ->get()
            ->groupBy('student_id')
            ->map(fn ($bills) => (object) [
                'owed' => round((float) $bills->sum('balance'), 2),
                'due_now' => round($bills->sum(fn (Invoice $i) => Fees::dueNow($i)), 2),
            ]);

        $enrolments = StudentEnrollment::query()
            ->whereNull('left_on')
            ->where('status', 'active')
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->when($term, fn ($q) => $q->whereHas('classroom', fn ($c) => $c->where('academic_year_id', $term->academic_year_id)))
            ->with(['student:id,first_name,middle_name,last_name,admission_number', 'classroom:id,name,grade_level_id', 'classroom.gradeLevel:id,name,sort_order'])
            ->get()
            ->unique('student_id');

        $learners = $enrolments->map(fn (StudentEnrollment $e) => [
            'id' => $e->student_id,
            'name' => $e->student->full_name,
            'admission_number' => $e->student->admission_number,
            'classroom' => $e->classroom->name,
            'owed' => round((float) ($balances[$e->student_id]->owed ?? 0), 2),
            'due_now' => (float) ($balances[$e->student_id]->due_now ?? 0),
            'overdue' => ($balances[$e->student_id]->due_now ?? 0) > 0,
        ])->sortBy('name')->values();

        $classes = $enrolments
            ->groupBy('classroom_id')
            ->map(function ($group) use ($learners) {
                $classroom = $group->first()->classroom;
                $owing = $learners->whereIn('id', $group->pluck('student_id'))->where('owed', '>', 0)->sortByDesc('owed')->values();

                return [
                    'id' => $classroom->id,
                    'name' => $classroom->name,
                    'sort' => [$classroom->gradeLevel?->sort_order ?? 0, $classroom->name],
                    'learners' => $group->count(),
                    'owing' => $owing,
                    'owed' => round((float) $owing->sum('owed'), 2),
                ];
            })
            ->sortBy('sort')
            ->map(fn ($c) => collect($c)->except('sort')->all())
            ->values();

        $billed = $term ? Invoice::where('term_id', $term->id)->pluck('student_id') : collect();

        $settings = Fees::settings($school);

        return Inertia::render('fees/index', [
            'term' => $term ? ['id' => $term->id, 'name' => $term->name, 'start_date' => $term->start_date?->toDateString()] : null,
            'ready' => FeeStructureItem::where('amount', '>', 0)->exists(),
            'totals' => [
                'billed' => round((float) ($termInvoices?->clone()->sum('total_amount') ?? 0), 2),
                'paid' => round((float) ($termInvoices?->clone()->sum('amount_paid') ?? 0), 2),
                'outstanding' => round((float) $balances->sum('owed'), 2),
                'owing' => $balances->count(),
                'late' => round((float) $balances->sum('due_now'), 2),
            ],
            'toBill' => $term ? $enrolments->whereNotIn('student_id', $billed)->count() : 0,
            'billedCount' => $billed->count(),
            // Paying monthly runs to the end of the term.
            'dueDate' => $settings['plan'] === 'monthly' && $term?->end_date?->isFuture()
                ? $term->end_date->toDateString()
                : now()->max($term?->start_date ?? now())->copy()->addDays($settings['due_days'])->toDateString(),
            'plan' => match ($settings['plan']) {
                'deposit' => __('Parents pay a deposit of :deposit within :days days, the rest by this date.', [
                    'deposit' => $settings['deposit_type'] === 'amount' ? Fees::money((float) $settings['deposit']) : rtrim(rtrim(number_format((float) $settings['deposit'], 2), '0'), '.').'%',
                    'days' => $settings['deposit_days'],
                ]),
                'monthly' => __('Parents pay a part each month up to this date.'),
                default => __('Parents pay the whole bill by this date, in as many payments as they like.'),
            },
            'waiting' => Payment::where('status', 'pending')->count(),
            'classes' => $classes,
            'learners' => $learners,
        ]);
    }

    /**
     * What each grade pays per term, the optional extras, and how parents
     * pay.
     */
    public function setup(): Response
    {
        $year = AcademicYear::query()->orderByDesc('is_current')->orderByDesc('start_date')->first();
        $grades = $year ? GradeLevel::query()
            ->whereIn('id', Classroom::where('academic_year_id', $year->id)->select('grade_level_id'))
            ->orderBy('sort_order')
            ->get(['id', 'name']) : collect();
        $terms = $year ? Term::where('academic_year_id', $year->id)->orderBy('start_date')->get(['id', 'name']) : collect();

        $items = $year ? FeeStructureItem::query()
            ->whereHas('feeStructure', fn ($q) => $q->where('academic_year_id', $year->id)->whereNull('term_id'))
            ->with('feeStructure:id,grade_level_id')
            ->get() : collect();

        $school = School::findOrFail($this->schoolId());

        return Inertia::render('fees/setup', [
            'year' => $year?->name,
            'grades' => $grades,
            'terms' => $terms,
            'fees' => Fees::categories()->map(function (FeeCategory $c) use ($grades, $terms, $items) {
                $item = fn ($gradeId) => $items->first(fn ($i) => $i->fee_category_id === $c->id && $i->feeStructure->grade_level_id === $gradeId);

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'charged' => $c->charged,
                    'is_optional' => $c->is_optional,
                    'varies_by_term' => $c->varies_by_term,
                    'takers' => $c->is_optional ? DB::table('student_fee_extras')->where('fee_category_id', $c->id)->count() : null,
                    'amounts' => $grades->mapWithKeys(fn ($g) => [$g->id => (float) ($item($g->id)?->amount ?? 0)]),
                    'term_amounts' => $grades->mapWithKeys(fn ($g) => [
                        $g->id => $terms->mapWithKeys(fn ($t) => [$t->id => (float) ($item($g->id)?->term_amounts[$t->id] ?? $item($g->id)?->amount ?? 0)]),
                    ]),
                ];
            }),
            'settings' => Fees::settings($school),
        ]);
    }

    public function saveSetup(Request $request): RedirectResponse
    {
        $year = AcademicYear::query()->orderByDesc('is_current')->orderByDesc('start_date')->first();
        abort_if($year === null, 409, 'Set up the school year first.');

        $data = $request->validate([
            'fees' => ['array', 'max:30'],
            'fees.*.id' => ['nullable', 'integer'],
            'fees.*.name' => ['required', 'string', 'max:80'],
            'fees.*.charged' => ['required', Rule::in(array_keys(config('constants.fee_charged')))],
            'fees.*.is_optional' => ['boolean'],
            'fees.*.varies_by_term' => ['boolean'],
            'fees.*.amounts' => ['array'],
            'fees.*.amounts.*' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'fees.*.term_amounts' => ['array'],
            'fees.*.term_amounts.*' => ['array'],
            'fees.*.term_amounts.*.*' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'settings.mpesa' => ['nullable', 'string', 'max:40'],
            'settings.ecocash' => ['nullable', 'string', 'max:40'],
            'settings.bank' => ['nullable', 'string', 'max:300'],
            'settings.due_days' => ['required', 'integer', 'min:0', 'max:120'],
            'settings.plan' => ['required', 'in:none,deposit,monthly'],
            'settings.deposit_type' => ['required_if:settings.plan,deposit', 'nullable', 'in:percent,amount'],
            'settings.deposit' => ['required_if:settings.plan,deposit', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'settings.deposit_days' => ['required_if:settings.plan,deposit', 'nullable', 'integer', 'min:0', 'max:90'],
        ], [], ['fees.*.name' => 'fee name']);

        $grades = Classroom::where('academic_year_id', $year->id)->pluck('grade_level_id')->unique()->all();
        $termIds = Term::where('academic_year_id', $year->id)->pluck('id')->all();

        DB::transaction(function () use ($data, $year, $grades, $termIds) {
            $keep = [];

            foreach (array_values($data['fees'] ?? []) as $i => $fee) {
                $category = isset($fee['id']) ? FeeCategory::find($fee['id']) : null;
                $category ??= new FeeCategory;
                $varies = $fee['charged'] === 'term' && (bool) ($fee['varies_by_term'] ?? false) && $termIds !== [];
                $category->fill([
                    'name' => trim($fee['name']),
                    'charged' => $fee['charged'],
                    'is_optional' => $fee['charged'] !== 'joining' && (bool) ($fee['is_optional'] ?? false),
                    'varies_by_term' => $varies,
                    'sort_order' => $i,
                    'retired_at' => null,
                ])->save();
                $keep[] = $category->id;

                foreach ($grades as $gradeId) {
                    $termAmounts = $varies
                        ? collect($termIds)->mapWithKeys(fn ($t) => [$t => round((float) ($fee['term_amounts'][$gradeId][$t] ?? 0), 2)])->all()
                        : null;

                    FeeStructureItem::updateOrCreate(
                        ['fee_structure_id' => Fees::structure($year->id, $gradeId)->id, 'fee_category_id' => $category->id],
                        // With different amounts per term, "amount" is the
                        // first term's, for anything that needs one figure.
                        ['amount' => $varies ? (float) (reset($termAmounts) ?: 0) : round((float) ($fee['amounts'][$gradeId] ?? 0), 2), 'term_amounts' => $termAmounts],
                    );
                }
            }

            // Fees taken off the list: no longer charged. Bills already sent
            // keep their lines.
            $gone = FeeCategory::whereNotIn('id', $keep)->pluck('id');
            FeeStructureItem::whereIn('fee_category_id', $gone)->delete();
            DB::table('student_fee_extras')->whereIn('fee_category_id', $gone)->delete();
            $onBills = DB::table('invoice_items')->whereIn('fee_category_id', $gone)->distinct()->pluck('fee_category_id');
            FeeCategory::whereIn('id', $onBills)->update(['retired_at' => now()]);
            FeeCategory::whereIn('id', $gone->diff($onBills))->delete();
        });

        $school = School::findOrFail($this->schoolId());
        $school->update(['fee_settings' => [
            'mpesa' => $data['settings']['mpesa'] ?? null,
            'ecocash' => $data['settings']['ecocash'] ?? null,
            'bank' => $data['settings']['bank'] ?? null,
            'due_days' => (int) $data['settings']['due_days'],
            'plan' => $data['settings']['plan'],
            'deposit_type' => $data['settings']['deposit_type'] ?? 'percent',
            'deposit' => (float) ($data['settings']['deposit'] ?? 50),
            'deposit_days' => (int) ($data['settings']['deposit_days'] ?? 7),
        ]]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Fees saved.')]);

        return to_route('fees.index');
    }

    /**
     * One bill per learner for the term, and a WhatsApp message to each
     * family.
     */
    public function bill(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'term_id' => ['required', 'integer', $this->existsInSchool('terms')],
            'due_date' => ['required', 'date'],
        ]);

        $term = Term::findOrFail($data['term_id']);
        $school = School::findOrFail($this->schoolId());
        $invoices = Fees::billTerm($term, $data['due_date'], Staff::where('user_id', $request->user()->id)->value('id'));

        if ($invoices->isEmpty()) {
            throw ValidationException::withMessages(['term_id' => __('Everyone is already billed for :term, or no fees are set for their grades.', ['term' => $term->name])]);
        }

        $due = $invoices->first()->due_date->format('j F');
        $invoices->each(fn (Invoice $invoice) => Fees::tell($invoice->student, 'fees_billed', [
            $school->name,
            $invoice->student->first_name,
            $term->name,
            Fees::money($invoice->total_amount),
            $due,
            route('children.show', $invoice->student_id),
        ], $invoice));

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count learner billed for :term. Their parents hear on WhatsApp.|:count learners billed for :term. Their parents hear on WhatsApp.', $invoices->count(), ['term' => $term->name])]);

        return to_route('fees.index');
    }

    /**
     * A WhatsApp reminder to the families who still owe (at most every
     * three days).
     */
    public function remind(Request $request): RedirectResponse
    {
        $data = $request->validate(['classroom_id' => ['nullable', 'integer', $this->existsInSchool('classrooms')]]);
        $school = School::findOrFail($this->schoolId());

        $invoices = Invoice::query()
            ->where('status', '!=', 'cancelled')
            ->where('balance', '>', 0)
            ->when($data['classroom_id'] ?? null, fn ($q, $id) => $q->whereHas('student.enrollments', fn ($e) => $e->whereNull('left_on')->where('classroom_id', $id)))
            ->with('student')
            ->get()
            ->groupBy('student_id');

        $sent = 0;

        foreach ($invoices as $bills) {
            if ($bills->contains(fn (Invoice $i) => $i->reminded_at?->isAfter(now()->subDays(3)))) {
                continue;
            }

            // Only what should be paid by now: a part of a plan whose date
            // passed, or a bill past its due date.
            $dueNow = $bills->sum(fn (Invoice $i) => Fees::dueNow($i));

            if ($dueNow <= 0) {
                continue;
            }

            $student = $bills->first()->student;

            if (Fees::tell($student, 'fee_reminder', [$school->name, $student->first_name, Fees::money($dueNow), route('children.show', $student->id)], $bills->first())) {
                Invoice::whereKey($bills->modelKeys())->update(['reminded_at' => now()]);
                $sent++;
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $sent > 0
            ? trans_choice('Reminder going to :count family on WhatsApp.|Reminders going to :count families on WhatsApp.', $sent)
            : __('No one to remind: nothing is due yet, they were reminded in the last three days, or have no phone number.')]);

        return back();
    }

    /**
     * A learner's fees, with their brothers' and sisters': bills, payments,
     * extras and discount, and recording a payment.
     */
    public function student(Student $student): Response
    {
        $student->load('currentEnrollment.classroom:id,name', 'feeExtras:id');
        $family = Fees::family($student);
        $school = School::findOrFail($this->schoolId());

        return Inertia::render('fees/student', [
            'student' => [
                'id' => $student->id,
                'name' => $student->full_name,
                'first_name' => $student->first_name,
                'admission_number' => $student->admission_number,
                'classroom' => $student->currentEnrollment?->classroom?->name,
                'extras' => $student->feeExtras->pluck('id'),
                'discount_type' => $student->fee_discount_type,
                'discount' => $student->fee_discount !== null ? (float) $student->fee_discount : null,
                'discount_reason' => $student->fee_discount_reason,
            ],
            'account' => self::account($family),
            'optionalFees' => FeeCategory::where('is_optional', true)->whereNull('retired_at')->orderBy('sort_order')->get(['id', 'name']),
            'contact' => ($contact = Fees::contact($student)) ? ['name' => $contact->name, 'phone' => PhoneNumber::display($contact->phone)] : null,
            'settings' => Fees::settings($school),
        ]);
    }

    public function saveStudent(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate([
            'extras' => ['array'],
            'extras.*' => ['integer', Rule::exists('fee_categories', 'id')->where('school_id', $this->schoolId())->where('is_optional', true)],
            'discount_type' => ['nullable', 'in:percent,amount'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'discount_reason' => ['nullable', 'string', 'max:100'],
        ]);

        if (($data['discount_type'] ?? null) === 'percent' && (float) $data['discount'] > 100) {
            throw ValidationException::withMessages(['discount' => __('A percentage is 100 at most.')]);
        }

        $student->feeExtras()->syncWithPivotValues($data['extras'] ?? [], ['school_id' => $student->school_id]);
        $student->update([
            'fee_discount_type' => ($data['discount'] ?? 0) > 0 ? $data['discount_type'] : null,
            'fee_discount' => ($data['discount'] ?? 0) > 0 ? $data['discount'] : null,
            'fee_discount_reason' => ($data['discount'] ?? 0) > 0 ? ($data['discount_reason'] ?? null) : null,
        ]);

        // This term's bill follows the change while nothing is paid on it.
        $message = __('Saved. It applies from the next bill.');
        $term = Term::where('is_current', true)->first();
        $invoice = $term ? Invoice::where('term_id', $term->id)->where('student_id', $student->id)->first() : null;
        $grade = $student->currentEnrollment()->with('classroom')->first()?->classroom?->grade_level_id;

        if ($invoice !== null && $grade !== null && (float) $invoice->amount_paid === 0.0) {
            DB::transaction(function () use ($invoice, $student, $grade, $term) {
                $invoice->items()->delete();

                foreach (Fees::linesFor($student, $grade, $term, $invoice->id) as $line) {
                    $invoice->items()->create($line);
                }

                $invoice->recalculate();
                $invoice->update(['instalments' => Fees::schedule((float) $invoice->total_amount, $invoice->created_at, $invoice->due_date ?? now(), Fees::settings(School::findOrFail($invoice->school_id))) ?: null]);
            });
            $message = __('Saved. :term’s bill is now :amount.', ['term' => $term->name, 'amount' => Fees::money($invoice->total_amount)]);
        } elseif ($invoice !== null) {
            $message = __('Saved. :term’s bill already has payments, so it applies from the next bill.', ['term' => $term->name]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /**
     * The office records money it received: cash at the desk, a bank slip,
     * an M-Pesa or EcoCash message.
     */
    public function pay(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'for_invoice_id' => ['nullable', 'integer'],
            'method' => ['required', Rule::in(self::METHODS)],
            'gateway' => ['nullable', 'required_if:method,mobile_money', Rule::in(self::GATEWAYS)],
            'reference' => ['nullable', 'string', 'max:60'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'payer_name' => ['nullable', 'string', 'max:120'],
        ], ['gateway.required_if' => __('Choose M-Pesa or EcoCash.')]);

        $payment = DB::transaction(function () use ($data, $student, $request) {
            $payment = Payment::create([
                'receipt_number' => Fees::nextReceiptNumber(),
                'student_id' => $student->id,
                'payer_name' => $data['payer_name'] ?? null,
                'amount' => $data['amount'],
                'for_invoice_id' => self::billOfFamily($student, $data['for_invoice_id'] ?? null),
                'method' => $data['method'],
                'gateway' => $data['method'] === 'mobile_money' ? $data['gateway'] : ($data['method'] === 'bank_transfer' ? 'bank' : null),
                'gateway_reference' => $data['reference'] ?? null,
                'status' => 'successful',
                'paid_at' => $data['paid_on'],
                'recorded_by' => Staff::where('user_id', $request->user()->id)->value('id'),
            ]);
            Fees::allocate($payment);

            return $payment;
        });

        self::tellReceived($payment);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment of :amount recorded, receipt :receipt.', ['amount' => Fees::money($payment->amount), 'receipt' => $payment->receipt_number])]);
        Inertia::flash('receiptUrl', route('fees.receipt', $payment));

        return back();
    }

    /**
     * A payment recorded by mistake: off the bills again.
     */
    public function cancel(Request $request, Payment $payment): RedirectResponse
    {
        abort_unless($payment->status === 'successful', 409);

        DB::transaction(function () use ($payment, $request) {
            $invoices = $payment->allocations()->with('invoice')->get()->pluck('invoice')->filter();
            $payment->allocations()->delete();
            $payment->update(['status' => 'refunded', 'note' => __('Cancelled by :name', ['name' => $request->user()->name])]);
            $invoices->each->recalculate();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Receipt :receipt cancelled.', ['receipt' => $payment->receipt_number])]);

        return back();
    }

    /**
     * Payments parents sent with a photo of the slip or message, for the
     * office to check against the bank or phone.
     */
    public function waiting(): Response
    {
        return Inertia::render('fees/waiting', [
            'payments' => Payment::query()
                ->where('status', 'pending')
                ->with(['student:id,first_name,middle_name,last_name,admission_number', 'payer:id,name,phone'])
                ->oldest()
                ->get()
                ->map(fn (Payment $p) => [
                    ...self::presentPayment($p),
                    'student' => ['id' => $p->student_id, 'name' => $p->student?->full_name, 'admission_number' => $p->student?->admission_number],
                    'payer' => $p->payer?->name ?? $p->payer_name,
                    'payer_phone' => $p->payer?->phone,
                    'owed' => $p->student ? round((float) Fees::unpaid(Fees::family($p->student)->pluck('id'))->sum('balance'), 2) : 0,
                ]),
        ]);
    }

    public function confirm(Request $request, Payment $payment): RedirectResponse
    {
        abort_unless($payment->isWaiting(), 409);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:1000000']]);

        DB::transaction(function () use ($payment, $data, $request) {
            $payment->update([
                'amount' => $data['amount'],
                'status' => 'successful',
                'receipt_number' => Fees::nextReceiptNumber(),
                'recorded_by' => Staff::where('user_id', $request->user()->id)->value('id'),
            ]);
            Fees::allocate($payment);
        });

        self::tellReceived($payment);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Confirmed: receipt :receipt. The parent hears on WhatsApp.', ['receipt' => $payment->receipt_number])]);

        return back();
    }

    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        abort_unless($payment->isWaiting(), 409);
        $data = $request->validate(['note' => ['required', 'string', 'max:300']], [], ['note' => 'reason']);

        $payment->update(['status' => 'failed', 'note' => $data['note']]);

        if ($payment->student) {
            $school = School::findOrFail($this->schoolId());
            Fees::tell($payment->student, 'payment_not_confirmed', [$school->name, Fees::money($payment->amount), $payment->student->first_name, $data['note'], route('children.show', $payment->student_id)], $payment);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Turned down. The parent sees why.')]);

        return back();
    }

    /**
     * A receipt to print or keep: for the office, and for the learner's
     * parents.
     */
    public function receipt(Request $request, Payment $payment): Response
    {
        abort_unless($payment->status === 'successful' || $payment->status === 'refunded', 404);
        self::authorizeFamily($request, $payment);

        $payment->load(['student', 'allocations.invoice.term:id,name', 'allocations.invoice.student:id,first_name,last_name', 'recorder.user:id,name']);
        $school = School::findOrFail($payment->school_id);

        return Inertia::render('fees/receipt', [
            'school' => ['name' => $school->name, 'logo_url' => $school->logo_url, 'phone' => $school->phone, 'address' => $school->address ?? null],
            'payment' => [
                ...self::presentPayment($payment),
                'student' => $payment->student?->full_name,
                'admission_number' => $payment->student?->admission_number,
                'recorded_by' => $payment->recorder?->user?->name,
                'lines' => $payment->allocations->map(fn ($a) => [
                    'description' => trim(($a->invoice?->title ?? $a->invoice?->term?->name ?? __('Fees')).' · '.$a->invoice?->student?->first_name.' '.$a->invoice?->student?->last_name).' ('.$a->invoice?->invoice_number.')',
                    'amount' => (float) $a->amount_allocated,
                ]),
                'credit' => round((float) $payment->amount - (float) $payment->allocations->sum('amount_allocated'), 2),
            ],
            'owed' => $payment->student ? round((float) Fees::unpaid(Fees::family($payment->student)->pluck('id'))->sum('balance'), 2) : 0,
            'backUrl' => $request->user()->hasRole('admin') ? route('fees.students.show', $payment->student_id) : route('children.show', $payment->student_id),
        ]);
    }

    /**
     * The photo or PDF a parent sent with a payment.
     */
    public function proof(Request $request, Payment $payment): StreamedResponse
    {
        abort_if($payment->proof_path === null, 404);
        self::authorizeFamily($request, $payment);

        abort_unless(Storage::disk('local')->exists($payment->proof_path), 404);

        return Storage::disk('local')->response($payment->proof_path, $payment->proof_name ?? 'proof', [
            'Content-Type' => $payment->proof_mime ?? 'application/octet-stream',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    /**
     * Staff (admins), or a parent of the learner or their brothers and sisters.
     */
    public static function authorizeFamily(Request $request, Payment $payment): void
    {
        $user = $request->user();

        if ($user->hasRole('admin')) {
            return;
        }

        $allowed = $payment->student_id !== null && DB::table('student_guardians')
            ->join('guardians', 'guardians.id', '=', 'student_guardians.guardian_id')
            ->where('guardians.user_id', $user->id)
            ->whereIn('student_guardians.student_id', Fees::family($payment->student)->pluck('id'))
            ->exists();

        abort_unless($allowed, 403);
    }

    private static function tellReceived(Payment $payment): void
    {
        $student = $payment->student;

        if ($student === null) {
            return;
        }

        $school = School::findOrFail($payment->school_id);
        $owed = Fees::unpaid(Fees::family($student)->pluck('id'))->sum('balance');

        Fees::tell($student, 'payment_received', [
            $school->name,
            Fees::money($payment->amount),
            $student->first_name,
            $payment->receipt_number,
            Fees::money($owed),
            route('fees.receipt', $payment),
        ], $payment);
    }

    /**
     * Bills and payments of a family, for the office and for parents.
     *
     * @param  Collection<int, Student>  $family
     * @return array<string, mixed>
     */
    public static function account($family): array
    {
        $ids = $family->pluck('id');

        $invoices = Invoice::query()
            ->whereIn('student_id', $ids)
            ->where('status', '!=', 'cancelled')
            ->with(['items', 'term:id,name', 'academicYear:id,name'])
            ->orderByDesc('id')
            ->get();

        $payments = Payment::query()
            ->whereIn('student_id', $ids)
            ->with('student:id,first_name')
            ->latest('id')
            ->get();

        return [
            'owed' => round((float) $invoices->sum('balance'), 2),
            'due_now' => round($invoices->sum(fn (Invoice $i) => Fees::dueNow($i)), 2),
            // The soonest part still to pay, across the family's bills.
            'next' => $invoices->map(fn (Invoice $i) => Fees::nextPart($i))->filter()->sortBy(fn ($p) => $p['due_date'] ?? '9999')->first(),
            'credit' => Fees::credit($ids),
            'children' => $family->map(fn (Student $s) => [
                'id' => $s->id,
                'name' => $s->full_name,
                'owed' => round((float) $invoices->where('student_id', $s->id)->sum('balance'), 2),
            ])->values(),
            'invoices' => $invoices->map(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => $i->invoice_number,
                'student_id' => $i->student_id,
                'child' => $family->firstWhere('id', $i->student_id)?->first_name,
                'term' => $i->title ?? trim(($i->term?->name ?? '').($i->academicYear ? ', '.$i->academicYear->name : ''), ', '),
                'due_date' => $i->due_date?->format('j F Y'),
                'overdue' => Fees::dueNow($i) > 0,
                'due_now' => Fees::dueNow($i),
                'parts' => $i->instalments ? collect(Fees::parts($i))->map(fn ($p) => [...$p, 'due_date' => $p['due_date'] ? Carbon::parse($p['due_date'])->format('j F') : null])->all() : [],
                'total' => (float) $i->total_amount,
                'paid' => (float) $i->amount_paid,
                'balance' => (float) $i->balance,
                'status' => $i->status,
                'items' => $i->items->map(fn ($item) => ['description' => $item->description, 'amount' => (float) $item->amount])->values(),
            ])->values(),
            'payments' => $payments->map(fn (Payment $p) => [
                ...self::presentPayment($p),
                'child' => $p->student?->first_name,
            ])->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentPayment(Payment $p): array
    {
        return [
            'id' => $p->id,
            'receipt_number' => $p->receipt_number,
            'amount' => (float) $p->amount,
            'status' => $p->status,
            'how' => match (true) {
                $p->gateway === 'mpesa' => 'M-Pesa',
                $p->gateway === 'ecocash' => 'EcoCash',
                $p->method === 'bank_transfer' => __('Bank'),
                $p->method === 'cash' => __('Cash'),
                default => config("constants.payment_method.{$p->method}", $p->method),
            },
            'reference' => $p->gateway_reference,
            'paid_on' => ($p->paid_at ?? $p->created_at)?->format('j M Y'),
            'note' => $p->note,
            'payer' => $p->payer_name,
            'proof_url' => $p->proof_path ? route('fees.proof', $p) : null,
            'proof_is_image' => $p->proof_mime !== null && str_starts_with($p->proof_mime, 'image/'),
            'receipt_url' => in_array($p->status, ['successful', 'refunded'], true) ? route('fees.receipt', $p) : null,
        ];
    }

    /**
     * A bill a payment is for, if it belongs to the learner's family.
     */
    public static function billOfFamily(Student $student, mixed $invoiceId): ?int
    {
        if (! $invoiceId) {
            return null;
        }

        return Invoice::query()
            ->whereKey($invoiceId)
            ->whereIn('student_id', Fees::family($student)->pluck('id'))
            ->value('id');
    }
}
