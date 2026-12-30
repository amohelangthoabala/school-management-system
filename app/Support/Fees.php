<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\Classroom;
use App\Models\FeeCategory;
use App\Models\FeeStructure;
use App\Models\FeeStructureItem;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Term;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * School fees as the office works with them.
 *
 * Each grade has an amount per fee for a term (fee_structures: one per
 * grade per year, items per fee). Optional fees (transport) are charged
 * only to learners who take them; a learner's discount comes off the total.
 * Billing a term makes one bill (invoice) per learner. Payments go against
 * the family's oldest unpaid bills first; anything over is credit for the
 * next bill.
 */
class Fees
{
    public const DEFAULT_SETTINGS = [
        'mpesa' => null,
        'ecocash' => null,
        'bank' => null,
        'due_days' => 14,
        // Paying in parts: 'none' (all by the due date), 'deposit' (a
        // deposit soon, the rest by the due date) or 'monthly' (a part each
        // month up to the due date).
        'plan' => 'none',
        'deposit_type' => 'percent', // percent | amount
        'deposit' => 50,
        'deposit_days' => 7,
    ];

    /**
     * @return array{mpesa: string|null, ecocash: string|null, bank: string|null, due_days: int, plan: string, deposit_type: string, deposit: float|int, deposit_days: int}
     */
    public static function settings(School $school): array
    {
        return [...self::DEFAULT_SETTINGS, ...($school->fee_settings ?? [])];
    }

    /**
     * "M1,250.00"
     */
    public static function money(float|string|null $amount): string
    {
        return 'M'.number_format((float) $amount, 2);
    }

    /**
     * The fee structure for a grade in a year, made if it isn't there yet.
     */
    public static function structure(int $yearId, int $gradeLevelId): FeeStructure
    {
        return FeeStructure::firstOrCreate(
            ['academic_year_id' => $yearId, 'grade_level_id' => $gradeLevelId, 'term_id' => null],
            ['name' => 'Fees per term', 'is_active' => true],
        );
    }

    /**
     * What a learner pays for a term: their grade's term fees (this term's
     * amount where it differs by term), the year's fees on their first bill
     * of the year, the extras they take, less their discount.
     *
     * @return list<array{fee_category_id: int|null, fee_structure_item_id: int|null, description: string, amount: float}>
     */
    public static function linesFor(Student $student, int $gradeLevelId, Term $term, ?int $exceptInvoiceId = null): array
    {
        $structure = FeeStructure::query()
            ->where('academic_year_id', $term->academic_year_id)
            ->where('grade_level_id', $gradeLevelId)
            ->whereNull('term_id')
            ->with('items.feeCategory')
            ->first();

        if ($structure === null) {
            return [];
        }

        $extras = $student->feeExtras()->pluck('fee_categories.id')->all();

        // Year fees already on a bill this year aren't charged again.
        $billedThisYear = InvoiceItem::query()
            ->whereNotNull('fee_category_id')
            ->whereHas('invoice', fn ($q) => $q
                ->where('student_id', $student->id)
                ->where('academic_year_id', $term->academic_year_id)
                ->where('status', '!=', 'cancelled')
                ->when($exceptInvoiceId, fn ($q, $id) => $q->whereKeyNot($id)))
            ->pluck('fee_category_id')
            ->all();

        $lines = $structure->items
            ->filter(fn ($item) => $item->feeCategory !== null && $item->feeCategory->charged !== 'joining')
            ->filter(fn ($item) => ! $item->feeCategory->is_optional || in_array($item->fee_category_id, $extras, true))
            ->filter(fn ($item) => $item->feeCategory->charged !== 'year' || ! in_array($item->fee_category_id, $billedThisYear, true))
            ->map(fn ($item) => [
                'item' => $item,
                'amount' => self::amountFor($item, $term),
            ])
            ->filter(fn ($line) => $line['amount'] > 0)
            ->sortBy(fn ($line) => [$line['item']->feeCategory->charged === 'year', $line['item']->feeCategory->is_optional, $line['item']->feeCategory->sort_order, $line['item']->feeCategory->id])
            ->map(fn ($line) => [
                'fee_category_id' => $line['item']->fee_category_id,
                'fee_structure_item_id' => $line['item']->id,
                'description' => $line['item']->feeCategory->charged === 'year'
                    ? __(':fee (for the year)', ['fee' => $line['item']->feeCategory->name])
                    : $line['item']->feeCategory->name,
                'amount' => $line['amount'],
            ])
            ->values()
            ->all();

        $total = array_sum(array_column($lines, 'amount'));
        $discount = self::discount($student, $total);

        if ($discount > 0) {
            $lines[] = [
                'fee_category_id' => null,
                'fee_structure_item_id' => null,
                'description' => $student->fee_discount_reason ?: __('Discount'),
                'amount' => -$discount,
            ];
        }

        return $lines;
    }

    /**
     * A fee's amount for a term: the term's own amount where it differs by
     * term, otherwise the one amount.
     */
    public static function amountFor(FeeStructureItem $item, Term $term): float
    {
        if ($item->feeCategory?->varies_by_term && $item->feeCategory->charged === 'term') {
            return round((float) ($item->term_amounts[$term->id] ?? $item->term_amounts[(string) $term->id] ?? 0), 2);
        }

        return round((float) $item->amount, 2);
    }

    public static function discount(Student $student, float $total): float
    {
        $value = (float) $student->fee_discount;

        return match ($student->fee_discount_type) {
            'percent' => round($total * min($value, 100) / 100, 2),
            'amount' => min($value, $total),
            default => 0.0,
        };
    }

    /**
     * Learners in a class this term's year, with their grade.
     *
     * @return Collection<int, StudentEnrollment>
     */
    public static function enrolled(Term $term): Collection
    {
        return StudentEnrollment::query()
            ->whereNull('left_on')
            ->where('status', 'active')
            ->whereHas('classroom', fn ($q) => $q->where('academic_year_id', $term->academic_year_id))
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->with(['classroom:id,grade_level_id,name', 'student'])
            ->get()
            ->unique('student_id')
            ->values();
    }

    /**
     * One bill per learner for the term (learners already billed are left
     * as they are). Credit from earlier payments goes on the new bills.
     *
     * @return Collection<int, Invoice> the new bills
     */
    public static function billTerm(Term $term, string $dueDate, ?int $staffId = null): Collection
    {
        $billed = Invoice::where('term_id', $term->id)->pluck('student_id')->all();

        return self::enrolled($term)
            ->reject(fn (StudentEnrollment $e) => in_array($e->student_id, $billed, true))
            ->map(function (StudentEnrollment $e) use ($term, $dueDate, $staffId) {
                $lines = self::linesFor($e->student, $e->classroom->grade_level_id, $term);

                if ($lines === [] || array_sum(array_column($lines, 'amount')) <= 0) {
                    return null;
                }

                return DB::transaction(function () use ($e, $term, $dueDate, $staffId, $lines) {
                    $invoice = Invoice::create([
                        'student_id' => $e->student_id,
                        'academic_year_id' => $term->academic_year_id,
                        'term_id' => $term->id,
                        'invoice_number' => self::nextInvoiceNumber(),
                        'due_date' => $dueDate,
                        'status' => 'pending',
                        'issued_by' => $staffId,
                    ]);

                    foreach ($lines as $line) {
                        $invoice->items()->create($line);
                    }

                    $invoice->recalculate();
                    $invoice->update(['instalments' => self::schedule((float) $invoice->total_amount, now(), CarbonImmutable::parse($dueDate), self::settings(School::findOrFail($invoice->school_id))) ?: null]);
                    self::applyCredit($e->student);

                    return $invoice->fresh();
                });
            })
            ->filter()
            ->values();
    }

    /**
     * The fees a learner pays once, on joining the school (registration,
     * admission), for their grade.
     *
     * @return list<array{fee_category_id: int, fee_structure_item_id: int, description: string, amount: float}>
     */
    public static function joiningLines(int $gradeLevelId, int $academicYearId): array
    {
        return FeeStructureItem::query()
            ->whereHas('feeStructure', fn ($q) => $q->where('academic_year_id', $academicYearId)->where('grade_level_id', $gradeLevelId)->whereNull('term_id'))
            ->whereHas('feeCategory', fn ($q) => $q->where('charged', 'joining')->whereNull('retired_at'))
            ->with('feeCategory')
            ->get()
            ->filter(fn ($item) => (float) $item->amount > 0)
            ->sortBy(fn ($item) => [$item->feeCategory->sort_order, $item->feeCategory->id])
            ->map(fn ($item) => [
                'fee_category_id' => $item->fee_category_id,
                'fee_structure_item_id' => $item->id,
                'description' => $item->feeCategory->name,
                'amount' => round((float) $item->amount, 2),
            ])
            ->values()
            ->all();
    }

    /**
     * Bill a new learner the joining fees for their class's grade, and tell
     * the parent. Nothing happens when the school has no joining fees.
     */
    public static function billJoining(Student $student, Classroom $classroom, ?int $staffId = null): ?Invoice
    {
        $lines = self::joiningLines($classroom->grade_level_id, $classroom->academic_year_id);

        if ($lines === []) {
            return null;
        }

        $school = School::findOrFail($student->school_id);
        $settings = self::settings($school);
        $title = count($lines) === 1 ? $lines[0]['description'] : __('Joining fees');

        $invoice = DB::transaction(function () use ($student, $classroom, $staffId, $lines, $settings, $title) {
            $invoice = Invoice::create([
                'student_id' => $student->id,
                'academic_year_id' => $classroom->academic_year_id,
                'term_id' => null,
                'invoice_number' => self::nextInvoiceNumber(),
                'title' => $title,
                'due_date' => now()->addDays($settings['due_days'])->toDateString(),
                'status' => 'pending',
                'issued_by' => $staffId,
            ]);

            foreach ($lines as $line) {
                $invoice->items()->create($line);
            }

            $invoice->recalculate();
            self::applyCredit($student);

            return $invoice->fresh();
        });

        self::tell($student, 'fees_billed', [
            $school->name,
            $student->first_name,
            Str::lower($title),
            self::money((float) $invoice->total_amount),
            $invoice->due_date->format('j F'),
            route('children.show', $student->id),
        ], $invoice);

        return $invoice;
    }

    /**
     * Bill chosen learners for a one-off charge, each once, and tell their
     * parents. Returns the new bills.
     *
     * @param  iterable<int>  $studentIds
     * @return Collection<int, Invoice>
     */
    public static function billCharge(Charge $charge, iterable $studentIds, ?int $staffId = null): Collection
    {
        $already = $charge->invoices()->where('status', '!=', 'cancelled')->pluck('student_id')->all();
        $school = School::findOrFail($charge->school_id);

        return Student::query()
            ->whereIn('id', collect($studentIds)->diff($already)->all())
            ->get()
            ->map(function (Student $student) use ($charge, $staffId, $school) {
                $invoice = DB::transaction(function () use ($student, $charge, $staffId) {
                    $invoice = Invoice::create([
                        'student_id' => $student->id,
                        'academic_year_id' => $charge->academic_year_id,
                        'term_id' => null,
                        'charge_id' => $charge->id,
                        'invoice_number' => self::nextInvoiceNumber(),
                        'title' => $charge->title,
                        'due_date' => $charge->due_date,
                        'status' => 'pending',
                        'issued_by' => $staffId,
                    ]);
                    $invoice->items()->create(['description' => $charge->title, 'amount' => (float) $charge->amount]);
                    $invoice->recalculate();
                    self::applyCredit($student);

                    return $invoice->fresh();
                });

                self::tell($student, 'fees_billed', [
                    $school->name,
                    $student->first_name,
                    $charge->title,
                    self::money((float) $invoice->total_amount),
                    $invoice->due_date?->format('j F') ?? __('as soon as you can'),
                    route('children.show', $student->id),
                ], $invoice);

                return $invoice;
            });
    }

    /**
     * The joining fees by grade for parents deciding to apply: one amount
     * when every grade pays the same.
     *
     * @return array{total: float|null, by_grade: list<array{grade: string, amount: float}>, names: list<string>}|null
     */
    public static function joiningSummary(): ?array
    {
        $year = AcademicYear::query()->orderByDesc('is_current')->orderByDesc('start_date')->first();

        if ($year === null) {
            return null;
        }

        $items = FeeStructureItem::query()
            ->whereHas('feeStructure', fn ($q) => $q->where('academic_year_id', $year->id)->whereNull('term_id'))
            ->whereHas('feeCategory', fn ($q) => $q->where('charged', 'joining')->whereNull('retired_at'))
            ->with(['feeCategory', 'feeStructure.gradeLevel'])
            ->get()
            ->filter(fn ($item) => (float) $item->amount > 0);

        if ($items->isEmpty()) {
            return null;
        }

        $byGrade = $items->groupBy(fn ($item) => $item->feeStructure->grade_level_id)
            ->map(fn ($group) => [
                'grade' => $group->first()->feeStructure->gradeLevel?->name ?? '',
                'sort' => $group->first()->feeStructure->gradeLevel?->sort_order ?? 0,
                'amount' => round((float) $group->sum('amount'), 2),
            ])
            ->sortBy('sort')
            ->map(fn ($g) => ['grade' => $g['grade'], 'amount' => $g['amount']])
            ->values();

        return [
            'total' => $byGrade->pluck('amount')->unique()->count() === 1 ? $byGrade->first()['amount'] : null,
            'by_grade' => $byGrade->all(),
            'names' => $items->pluck('feeCategory.name')->unique()->values()->all(),
        ];
    }

    /**
     * The parts a bill is paid in, from the school's plan.
     *
     * @return list<array{due_date: string, amount: float}>
     */
    public static function schedule(float $total, CarbonInterface $billed, CarbonInterface $due, array $settings): array
    {
        $billed = CarbonImmutable::parse($billed)->startOfDay();
        $due = CarbonImmutable::parse($due)->startOfDay();

        if ($total <= 0 || $due->lessThanOrEqualTo($billed)) {
            return [];
        }

        if ($settings['plan'] === 'deposit') {
            $deposit = $settings['deposit_type'] === 'amount'
                ? min((float) $settings['deposit'], $total)
                : round($total * min((float) $settings['deposit'], 100) / 100, 2);
            $depositDate = $billed->addDays((int) $settings['deposit_days'])->min($due);

            if ($deposit <= 0 || $deposit >= $total || $depositDate->equalTo($due)) {
                return [];
            }

            return [
                ['due_date' => $depositDate->toDateString(), 'amount' => $deposit],
                ['due_date' => $due->toDateString(), 'amount' => round($total - $deposit, 2)],
            ];
        }

        if ($settings['plan'] === 'monthly') {
            // One part a month, the last on the due date.
            $parts = max(1, (int) ceil($billed->diffInMonths($due, true)));

            if ($parts === 1) {
                return [];
            }

            $each = floor($total / $parts * 100) / 100;

            return collect(range(1, $parts))->map(fn ($n) => [
                'due_date' => $due->subMonthsNoOverflow($parts - $n)->toDateString(),
                // The last part takes the cents left over.
                'amount' => $n === $parts ? round($total - $each * ($parts - 1), 2) : $each,
            ])->all();
        }

        return [];
    }

    /**
     * The parts of a bill with what's paid on each (payments fill them in
     * order), or the whole bill as one part.
     *
     * @return list<array{due_date: string|null, amount: float, paid: float, late: bool}>
     */
    public static function parts(Invoice $invoice): array
    {
        $parts = $invoice->instalments ?: [['due_date' => $invoice->due_date?->toDateString(), 'amount' => (float) $invoice->total_amount]];
        $paid = (float) $invoice->amount_paid;
        $today = now()->toDateString();

        return array_map(function ($part) use (&$paid, $today) {
            $covered = min($paid, (float) $part['amount']);
            $paid = round($paid - $covered, 2);

            return [
                'due_date' => $part['due_date'],
                'amount' => (float) $part['amount'],
                'paid' => round($covered, 2),
                'late' => $covered < (float) $part['amount'] && $part['due_date'] !== null && $part['due_date'] < $today,
            ];
        }, $parts);
    }

    /**
     * What should be paid by now: the parts whose date has passed, less
     * what's paid.
     */
    public static function dueNow(Invoice $invoice): float
    {
        return round(collect(self::parts($invoice))->where('late', true)->sum(fn ($p) => $p['amount'] - $p['paid']), 2);
    }

    /**
     * The next part still to pay: how much and by when.
     *
     * @return array{due_date: string|null, amount: float}|null
     */
    public static function nextPart(Invoice $invoice): ?array
    {
        $part = collect(self::parts($invoice))->first(fn ($p) => $p['paid'] < $p['amount']);

        return $part ? ['due_date' => $part['due_date'], 'amount' => round($part['amount'] - $part['paid'], 2)] : null;
    }

    public static function nextInvoiceNumber(): string
    {
        $prefix = 'INV-'.now()->format('y').'-';
        $last = Invoice::where('invoice_number', 'like', $prefix.'%')->orderByDesc('id')->value('invoice_number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }

    public static function nextReceiptNumber(): string
    {
        $prefix = 'R-'.now()->format('y').'-';
        $last = Payment::where('receipt_number', 'like', $prefix.'%')->orderByDesc('id')->value('receipt_number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * The learner and their brothers and sisters (learners who share a
     * parent), whose fees are often paid together.
     *
     * @return Collection<int, Student>
     */
    public static function family(Student $student): Collection
    {
        $guardianIds = DB::table('student_guardians')->where('student_id', $student->id)->pluck('guardian_id');

        $ids = DB::table('student_guardians')
            ->whereIn('guardian_id', $guardianIds)
            ->pluck('student_id')
            ->push($student->id)
            ->unique();

        return Student::whereIn('id', $ids)->orderByDesc('date_of_birth')->orderBy('first_name')->get()
            // The learner first.
            ->sortBy(fn (Student $s) => $s->id === $student->id ? 0 : 1)
            ->values();
    }

    /**
     * What the family still owes, oldest bills first.
     *
     * @param  Collection<int, int>|list<int>  $studentIds
     * @return Collection<int, Invoice>
     */
    public static function unpaid(Collection|array $studentIds): Collection
    {
        return Invoice::query()
            ->whereIn('student_id', $studentIds)
            ->where('status', '!=', 'cancelled')
            ->where('balance', '>', 0)
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Put a confirmed payment against the family's oldest unpaid bills.
     * Whatever is left over stays as credit for the next bill.
     */
    public static function allocate(Payment $payment): void
    {
        if ($payment->status !== 'successful' || $payment->student === null) {
            return;
        }

        $left = round((float) $payment->amount - (float) $payment->allocations()->sum('amount_allocated'), 2);

        // The bill it's for first (a camp, say), then the oldest.
        $bills = self::unpaid(self::family($payment->student)->pluck('id'))
            ->sortBy(fn (Invoice $i) => $i->id === $payment->for_invoice_id ? 0 : 1)
            ->values();

        foreach ($bills as $invoice) {
            if ($left <= 0) {
                break;
            }

            $amount = min($left, (float) $invoice->balance);
            PaymentAllocation::create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount_allocated' => $amount]);
            $invoice->recalculate();
            $left = round($left - $amount, 2);
        }
    }

    /**
     * Earlier payments that were more than was owed, put on new bills.
     */
    public static function applyCredit(Student $student): void
    {
        Payment::query()
            ->whereIn('student_id', self::family($student)->pluck('id'))
            ->where('status', 'successful')
            ->withSum('allocations', 'amount_allocated')
            ->orderBy('paid_at')
            ->get()
            ->filter(fn (Payment $p) => (float) $p->amount - (float) $p->allocations_sum_amount_allocated > 0.004)
            ->each(fn (Payment $p) => self::allocate($p));
    }

    /**
     * Money paid but not yet against a bill.
     */
    public static function credit(Collection $studentIds): float
    {
        $paid = (float) Payment::whereIn('student_id', $studentIds)->where('status', 'successful')->sum('amount');
        $allocated = (float) PaymentAllocation::whereHas('payment', fn ($q) => $q->whereIn('student_id', $studentIds)->where('status', 'successful'))->sum('amount_allocated');

        return max(round($paid - $allocated, 2), 0);
    }

    /**
     * The parent who hears about a learner's fees: the main contact if they
     * take the school's messages, otherwise any parent who does.
     */
    public static function contact(Student $student): ?User
    {
        $guardian = $student->guardians()
            ->wherePivot('receives_notifications', true)
            ->with('user')
            ->get()
            ->sortByDesc(fn ($g) => (bool) $g->pivot->is_primary_contact)
            ->first();

        return $guardian?->user;
    }

    /**
     * A WhatsApp message about a learner's fees to their parent.
     *
     * @param  list<string>  $params
     */
    public static function tell(Student $student, string $template, array $params, ?object $related = null): bool
    {
        $parent = self::contact($student);

        return $parent !== null
            && WhatsApp::queue($parent, $template, [strtok(trim($parent->name), ' ') ?: $parent->name, ...$params], $student->school_id, $related) !== null;
    }

    /**
     * Fee lines for the setup screen: the school's fees in order.
     *
     * @return Collection<int, FeeCategory>
     */
    public static function categories(): Collection
    {
        return FeeCategory::query()->whereNull('retired_at')->orderBy('sort_order')->orderBy('id')->get();
    }
}
