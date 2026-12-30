<?php

namespace Tests\Feature;

use App\Actions\People\AddSchoolMember;
use App\Actions\People\CreateGuardian;
use App\Http\Controllers\People\StudentController;
use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\Classroom;
use App\Models\FeeCategory;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\NotificationMessage;
use App\Models\Payment;
use App\Models\School;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Support\CurrentSchool;
use App\Support\Fees;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesSchools;
use Tests\TestCase;

class FeesTest extends TestCase
{
    use CreatesSchools, RefreshDatabase;

    private School $school;

    private User $admin;

    private Term $term;

    private GradeLevel $grade4;

    private GradeLevel $grade7;

    /** Neo (Grade 4) and Lineo (Grade 7), the mother's children; Tumelo, another family's. */
    private Student $neo;

    private Student $lineo;

    private Student $tumelo;

    private User $mother;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        [$this->school, $this->admin] = $this->schoolWithAdmin();
        $this->inSchool($this->school);

        $year = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-15', 'end_date' => '2027-11-30', 'is_current' => true]);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => 'Term 1', 'start_date' => '2027-01-15', 'end_date' => '2027-04-10', 'is_current' => true]);
        $this->grade4 = GradeLevel::create(['name' => 'Grade 4', 'sort_order' => 4]);
        $this->grade7 = GradeLevel::create(['name' => 'Grade 7', 'sort_order' => 7]);
        $class4 = Classroom::create(['grade_level_id' => $this->grade4->id, 'academic_year_id' => $year->id, 'name' => 'Grade 4A']);
        $class7 = Classroom::create(['grade_level_id' => $this->grade7->id, 'academic_year_id' => $year->id, 'name' => 'Grade 7A']);

        $mother = app(CreateGuardian::class)->handle(['name' => 'Mpho Mokoena', 'phone' => '58123456']);
        $other = app(CreateGuardian::class)->handle(['name' => 'Thabo Nthunya', 'phone' => '58999999']);
        $this->neo = $this->learner('Neo', 'Mokoena', $class4, $mother);
        $this->lineo = $this->learner('Lineo', 'Mokoena', $class7, $mother);
        $this->tumelo = $this->learner('Tumelo', 'Nthunya', $class4, $other);
        $this->mother = $mother->user;

        app(CurrentSchool::class)->set(null);
    }

    private function learner(string $first, string $last, Classroom $class, $guardian): Student
    {
        $student = Student::create(['first_name' => $first, 'last_name' => $last, 'admission_number' => 'A-'.$first, 'status' => 'active']);
        StudentController::enroll($student, $class);
        StudentController::link($student, $guardian, [], true);

        return $student;
    }

    private function setFees(): void
    {
        $this->actingAs($this->admin)->put(route('fees.setup.save'), [
            'fees' => [
                ['name' => 'Tuition', 'charged' => 'term', 'is_optional' => false, 'amounts' => [$this->grade4->id => 1500, $this->grade7->id => 1800]],
                ['name' => 'Sports', 'charged' => 'term', 'is_optional' => false, 'amounts' => [$this->grade4->id => 100, $this->grade7->id => 100]],
                ['name' => 'Transport', 'charged' => 'term', 'is_optional' => true, 'amounts' => [$this->grade4->id => 400, $this->grade7->id => 400]],
            ],
            'settings' => ['mpesa' => '5800 1122', 'ecocash' => null, 'bank' => 'Standard Lesotho Bank 0123', 'due_days' => 14, 'plan' => 'none'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('fees.index'));
    }

    private function bill(): void
    {
        $this->actingAs($this->admin)->post(route('fees.bill'), ['term_id' => $this->term->id, 'due_date' => '2027-01-29'])
            ->assertSessionHasNoErrors();
    }

    private function invoiceOf(Student $student): Invoice
    {
        return Invoice::withoutSchoolScope()->where('student_id', $student->id)->sole();
    }

    public function test_the_office_sets_the_fees_and_bills_the_term(): void
    {
        $this->actingAs($this->admin)->get(route('fees.index'))->assertInertia(fn (Assert $page) => $page->where('ready', false));
        $this->setFees();

        $this->get(route('fees.setup'))->assertInertia(fn (Assert $page) => $page
            ->component('fees/setup')
            ->has('fees', 3)
            ->where("fees.0.amounts.{$this->grade7->id}", 1800)
            ->where('settings.mpesa', '5800 1122'));

        // Neo takes the bus; Lineo has a 10% bursary.
        $transport = FeeCategory::withoutSchoolScope()->where('name', 'Transport')->sole();
        $this->put(route('fees.students.save', $this->neo), ['extras' => [$transport->id]])->assertSessionHasNoErrors();
        $this->put(route('fees.students.save', $this->lineo), ['discount_type' => 'percent', 'discount' => 10, 'discount_reason' => 'Bursary'])->assertSessionHasNoErrors();

        $this->get(route('fees.index'))->assertInertia(fn (Assert $page) => $page->where('ready', true)->where('toBill', 3));
        $this->bill();

        $this->assertSame(2000.0, (float) $this->invoiceOf($this->neo)->total_amount);
        $this->assertSame(1710.0, (float) $this->invoiceOf($this->lineo)->total_amount);
        $this->assertSame(['Tuition', 'Sports', 'Bursary'], $this->invoiceOf($this->lineo)->items()->pluck('description')->all());
        $this->assertSame(1600.0, (float) $this->invoiceOf($this->tumelo)->total_amount);

        // Each family hears on WhatsApp.
        $this->assertSame(3, NotificationMessage::withoutSchoolScope()->where('template', 'fees_billed')->count());

        // Billing again bills no one twice.
        $this->post(route('fees.bill'), ['term_id' => $this->term->id, 'due_date' => '2027-01-29'])->assertSessionHasErrors('term_id');

        $this->get(route('fees.index'))->assertInertia(fn (Assert $page) => $page
            ->where('totals.billed', 5310)
            ->where('totals.outstanding', 5310)
            ->where('toBill', 0)
            ->where('classes.0.name', 'Grade 4A')
            ->has('classes.0.owing', 2));
    }

    public function test_a_payment_covers_the_familys_oldest_bills_and_comes_with_a_receipt(): void
    {
        $this->setFees();
        $this->bill();

        // M2,000 for both children: Neo's bill (1,600) first, then 400 on Lineo's.
        $this->actingAs($this->admin)->post(route('fees.students.pay', $this->neo), [
            'amount' => 2000, 'method' => 'mobile_money', 'gateway' => 'mpesa', 'reference' => 'QX12', 'paid_on' => now()->toDateString(), 'payer_name' => 'Mpho Mokoena',
        ])->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.receiptUrl');

        $payment = Payment::withoutSchoolScope()->sole();
        $this->assertMatchesRegularExpression('/^R-\d{2}-0001$/', $payment->receipt_number);
        $this->assertSame('paid', $this->invoiceOf($this->neo)->status);
        $this->assertSame(1500.0, (float) $this->invoiceOf($this->lineo)->balance);

        $message = NotificationMessage::withoutSchoolScope()->where('template', 'payment_received')->sole();
        $this->assertSame($this->mother->id, $message->user_id);
        $this->assertStringContainsString('Still to pay: M1,500.00', $message->payload['text']);

        $this->get(route('fees.students.show', $this->lineo))->assertInertia(fn (Assert $page) => $page
            ->component('fees/student')
            ->where('account.owed', 1500)
            ->has('account.children', 2));

        // The mother sees the receipt; another parent can't.
        $this->actingAs($this->mother)->get(route('fees.receipt', $payment))->assertInertia(fn (Assert $page) => $page
            ->component('fees/receipt')
            ->where('payment.amount', 2000)
            ->has('payment.lines', 2)
            ->where('owed', 1500));
        $outsider = User::where('phone', '+26658999999')->sole();
        $this->actingAs($outsider)->get(route('fees.receipt', $payment))->assertForbidden();

        // Recorded by mistake: cancelled, the bills are owed again.
        $this->actingAs($this->admin)->put(route('fees.payments.cancel', $payment))->assertRedirect();
        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertSame(1600.0, (float) $this->invoiceOf($this->neo)->balance);
    }

    public function test_money_paid_in_advance_goes_on_the_next_bill(): void
    {
        $this->setFees();
        $this->actingAs($this->admin)->post(route('fees.students.pay', $this->tumelo), ['amount' => 500, 'method' => 'cash', 'paid_on' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->get(route('fees.students.show', $this->tumelo))->assertInertia(fn (Assert $page) => $page->where('account.credit', 500));

        $this->bill();
        $this->assertSame(1100.0, (float) $this->invoiceOf($this->tumelo)->balance);
    }

    public function test_parents_see_their_fees_and_send_proof_for_the_office_to_confirm(): void
    {
        $this->setFees();
        $this->bill();

        $this->actingAs($this->mother)->get(route('children.show', $this->neo))->assertInertia(fn (Assert $page) => $page
            ->where('fees.owed', 3500)
            ->where('fees.how.mpesa', '5800 1122')
            ->has('fees.invoices', 2));

        $this->post(route('children.pay', $this->neo), ['amount' => 1000, 'gateway' => 'mpesa', 'paid_on' => now()->toDateString()])
            ->assertSessionHasErrors('proof');
        $this->post(route('children.pay', $this->neo), [
            'amount' => 1000, 'gateway' => 'mpesa', 'reference' => 'QX99', 'paid_on' => now()->toDateString(),
            'proof' => UploadedFile::fake()->image('mpesa.jpg'),
        ])->assertSessionHasNoErrors();

        $first = Payment::withoutSchoolScope()->sole();
        $this->assertSame(['pending', $this->mother->id], [$first->status, $first->payer_id]);
        Storage::disk('local')->assertExists($first->proof_path);
        $this->get(route('fees.proof', $first))->assertOk();
        $this->actingAs(User::where('phone', '+26658999999')->sole())->get(route('fees.proof', $first))->assertForbidden();

        // The office sees it waiting, and confirms the amount on the statement.
        $this->actingAs($this->admin)->get(route('fees.waiting'))->assertInertia(fn (Assert $page) => $page
            ->component('fees/waiting')
            ->has('payments', 1)
            ->where('payments.0.owed', 3500));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('feesWaiting', 1));
        $this->put(route('fees.payments.confirm', $first), ['amount' => 1000])->assertSessionHasNoErrors();
        $this->assertSame('successful', $first->fresh()->status);
        $this->assertNotNull($first->fresh()->receipt_number);
        $this->assertSame(600.0, (float) $this->invoiceOf($this->neo)->balance);

        // A second one isn't on the statement: turned down, with the reason.
        $this->actingAs($this->mother)->post(route('children.pay', $this->neo), [
            'amount' => 600, 'gateway' => 'bank', 'paid_on' => now()->toDateString(), 'proof' => UploadedFile::fake()->create('slip.pdf', 100, 'application/pdf'),
        ]);
        $second = Payment::withoutSchoolScope()->where('status', 'pending')->sole();
        $this->actingAs($this->admin)->put(route('fees.payments.reject', $second), ['note' => 'Not on the bank statement'])->assertSessionHasNoErrors();
        $this->assertSame('failed', $second->fresh()->status);
        $this->assertStringContainsString('Not on the bank statement', NotificationMessage::withoutSchoolScope()->where('template', 'payment_not_confirmed')->sole()->payload['text']);
    }

    public function test_reminders_go_to_families_who_owe_at_most_every_three_days(): void
    {
        $this->setFees();
        $this->bill();
        $this->actingAs($this->admin)->post(route('fees.students.pay', $this->tumelo), ['amount' => 1600, 'method' => 'cash', 'paid_on' => now()->toDateString()]);

        // Nothing is due until the pay-by date.
        $this->post(route('fees.remind'))->assertRedirect();
        $this->assertSame(0, NotificationMessage::withoutSchoolScope()->where('template', 'fee_reminder')->count());

        $this->travelTo('2027-02-01');
        $this->post(route('fees.remind'))->assertRedirect();
        // Mpho's family owes (one message for both children); Tumelo is paid up.
        $reminders = NotificationMessage::withoutSchoolScope()->where('template', 'fee_reminder')->get();
        $this->assertCount(2, $reminders);
        $this->assertSame([$this->mother->id], $reminders->pluck('user_id')->unique()->values()->all());

        $this->post(route('fees.remind'));
        $this->assertSame(2, NotificationMessage::withoutSchoolScope()->where('template', 'fee_reminder')->count());
    }

    public function test_a_change_to_a_learners_fees_updates_this_terms_unpaid_bill(): void
    {
        $this->setFees();
        $this->bill();
        $transport = FeeCategory::withoutSchoolScope()->where('name', 'Transport')->sole();

        $this->actingAs($this->admin)->put(route('fees.students.save', $this->tumelo), ['extras' => [$transport->id]])->assertSessionHasNoErrors();
        $this->assertSame(2000.0, (float) $this->invoiceOf($this->tumelo)->total_amount);

        $this->post(route('fees.students.pay', $this->tumelo), ['amount' => 100, 'method' => 'cash', 'paid_on' => now()->toDateString()]);
        $this->put(route('fees.students.save', $this->tumelo), ['extras' => []]);
        $this->assertSame(2000.0, (float) $this->invoiceOf($this->tumelo)->total_amount);
    }

    public function test_year_fees_come_once_and_a_fee_can_differ_by_term(): void
    {
        $this->inSchool($this->school);
        $term2 = Term::create(['academic_year_id' => $this->term->academic_year_id, 'name' => 'Term 2', 'start_date' => '2027-04-25', 'end_date' => '2027-07-10']);
        app(CurrentSchool::class)->set(null);
        $g4 = $this->grade4->id;
        $g7 = $this->grade7->id;

        $this->actingAs($this->admin)->put(route('fees.setup.save'), [
            'fees' => [
                // Term 1 costs more.
                ['name' => 'Tuition', 'charged' => 'term', 'varies_by_term' => true, 'amounts' => [], 'term_amounts' => [
                    $g4 => [$this->term->id => 2000, $term2->id => 1500],
                    $g7 => [$this->term->id => 2400, $term2->id => 1800],
                ]],
                ['name' => 'Books', 'charged' => 'year', 'amounts' => [$g4 => 600, $g7 => 900]],
            ],
            'settings' => ['due_days' => 14, 'plan' => 'none'],
        ])->assertSessionHasNoErrors();

        $this->get(route('fees.setup'))->assertInertia(fn (Assert $page) => $page
            ->has('terms', 2)
            ->where('fees.0.varies_by_term', true)
            ->where("fees.0.term_amounts.{$g7}.{$term2->id}", 1800)
            ->where('fees.1.charged', 'year'));

        $this->bill();
        $neo = $this->invoiceOf($this->neo);
        $this->assertSame(2600.0, (float) $neo->total_amount);
        $this->assertSame(['Tuition', 'Books (for the year)'], $neo->items()->pluck('description')->all());

        // Term 2: its own tuition, and no books again.
        $this->post(route('fees.bill'), ['term_id' => $term2->id, 'due_date' => '2027-05-09'])->assertSessionHasNoErrors();
        $term2Bill = Invoice::withoutSchoolScope()->where('student_id', $this->neo->id)->where('term_id', $term2->id)->sole();
        $this->assertSame(1500.0, (float) $term2Bill->total_amount);
        $this->assertSame(['Tuition'], $term2Bill->items()->pluck('description')->all());

        // A fee on bills, taken off the list, is retired, not shown again.
        $this->put(route('fees.setup.save'), ['fees' => [['name' => 'Tuition', 'charged' => 'term', 'amounts' => [$g4 => 1500, $g7 => 1800]]], 'settings' => ['due_days' => 14, 'plan' => 'none']]);
        $this->get(route('fees.setup'))->assertInertia(fn (Assert $page) => $page->has('fees', 1));
        $this->assertNotNull(FeeCategory::withoutSchoolScope()->where('name', 'Books')->value('retired_at'));
    }

    public function test_a_deposit_plan_says_what_is_due_when_and_reminds_only_for_that(): void
    {
        $this->travelTo('2027-01-15');
        $g4 = $this->grade4->id;
        $g7 = $this->grade7->id;
        $this->actingAs($this->admin)->put(route('fees.setup.save'), [
            'fees' => [['name' => 'Tuition', 'charged' => 'term', 'amounts' => [$g4 => 1600, $g7 => 1600]]],
            'settings' => ['due_days' => 14, 'plan' => 'deposit', 'deposit_type' => 'percent', 'deposit' => 50, 'deposit_days' => 7],
        ])->assertSessionHasNoErrors();

        $this->post(route('fees.bill'), ['term_id' => $this->term->id, 'due_date' => '2027-03-15'])->assertSessionHasNoErrors();
        $tumelo = $this->invoiceOf($this->tumelo);
        $this->assertSame([['due_date' => '2027-01-22', 'amount' => 800], ['due_date' => '2027-03-15', 'amount' => 800]], $tumelo->instalments);

        // Tumelo's family pays M500 of the M800 deposit.
        $this->post(route('fees.students.pay', $this->tumelo), ['amount' => 500, 'method' => 'cash', 'paid_on' => '2027-01-15']);

        // Before the deposit date nothing is late and no one is reminded.
        $this->post(route('fees.remind'));
        $this->assertSame(0, NotificationMessage::withoutSchoolScope()->where('template', 'fee_reminder')->count());

        $this->travelTo('2027-01-25');
        $this->get(route('fees.students.show', $this->tumelo))->assertInertia(fn (Assert $page) => $page
            ->where('account.due_now', 300)
            ->where('account.invoices.0.parts.0.paid', 500)
            ->where('account.invoices.0.parts.0.late', true)
            ->where('account.invoices.0.parts.1.late', false));
        $this->get(route('fees.index'))->assertInertia(fn (Assert $page) => $page->where('totals.late', 300 + 800 + 800));

        $this->post(route('fees.remind'));
        $reminder = NotificationMessage::withoutSchoolScope()->where('template', 'fee_reminder')->where('user_id', '!=', $this->mother->id)->sole();
        $this->assertStringContainsString('M300.00', $reminder->payload['text']);
    }

    public function test_a_monthly_plan_splits_the_bill_by_month(): void
    {
        $parts = Fees::schedule(1000, CarbonImmutable::parse('2027-01-15'), CarbonImmutable::parse('2027-04-10'), [...Fees::DEFAULT_SETTINGS, 'plan' => 'monthly']);

        $this->assertSame(['2027-02-10', '2027-03-10', '2027-04-10'], array_column($parts, 'due_date'));
        $this->assertSame([333.33, 333.33, 333.34], array_column($parts, 'amount'));
        $this->assertSame([], Fees::schedule(1000, CarbonImmutable::parse('2027-01-15'), CarbonImmutable::parse('2027-01-29'), [...Fees::DEFAULT_SETTINGS, 'plan' => 'monthly']));
    }

    public function test_a_one_off_charge_bills_chosen_learners_and_a_payment_can_be_for_it(): void
    {
        $this->setFees();
        $this->bill();
        $class7 = Classroom::withoutSchoolScope()->where('name', 'Grade 7A')->value('id');

        // Grade 7 winter classes, plus Tumelo from Grade 4.
        $this->post(route('fees.charges.store'), [
            'title' => 'Winter classes', 'amount' => 450, 'due_date' => '2027-06-20',
            'classroom_ids' => [$class7], 'student_ids' => [$this->tumelo->id],
        ])->assertSessionHasNoErrors();

        $charge = Charge::withoutSchoolScope()->sole();
        $this->assertEqualsCanonicalizing([$this->lineo->id, $this->tumelo->id], $charge->invoices()->withoutGlobalScopes()->pluck('student_id')->all());
        $this->assertSame(2, NotificationMessage::withoutSchoolScope()->where('template', 'fees_billed')->where('related_id', '!=', null)->whereIn('related_id', $charge->invoices()->withoutGlobalScopes()->pluck('id'))->count());

        // Billing again skips who already has it.
        $this->post(route('fees.charges.add', $charge), ['classroom_ids' => [$class7]])->assertSessionHasNoErrors();
        $this->assertSame(2, $charge->invoices()->withoutGlobalScopes()->count());

        // The mother pays for the classes: it goes there, not to the older term bills.
        $camp = $charge->invoices()->withoutGlobalScopes()->where('student_id', $this->lineo->id)->sole();
        $this->post(route('fees.students.pay', $this->lineo), ['amount' => 450, 'method' => 'cash', 'paid_on' => now()->toDateString(), 'for_invoice_id' => $camp->id])->assertSessionHasNoErrors();
        $this->assertSame('paid', $camp->fresh()->status);
        $this->assertSame(0.0, (float) $this->invoiceOf($this->neo)->amount_paid);

        $this->get(route('fees.charges.show', $charge))->assertInertia(fn (Assert $page) => $page
            ->component('fees/charges/show')
            ->has('bills', 2)
            ->where('charge.collected', 450)
            ->where('charge.owed', 450));

        // Tumelo isn't going: his bill is cancelled. A paid bill can't be.
        $tumelo = $charge->invoices()->withoutGlobalScopes()->where('student_id', $this->tumelo->id)->sole();
        $this->delete(route('fees.charges.remove', [$charge, $tumelo]))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $tumelo->fresh()->status);
        $this->delete(route('fees.charges.remove', [$charge, $camp]))->assertSessionHasErrors('remove');

        $this->get(route('fees.charges.index'))->assertInertia(fn (Assert $page) => $page
            ->where('charges.0.learners', 1)
            ->where('charges.0.paid', 1));

        // Term billing is untouched by the charge.
        $this->assertSame(1, Invoice::withoutSchoolScope()->where('student_id', $this->lineo->id)->whereNotNull('term_id')->count());
    }

    public function test_only_admins_handle_fees(): void
    {
        $teacher = User::factory()->create();
        $this->inSchool($this->school);
        app(AddSchoolMember::class)->handle($teacher, ['teacher']);
        app(CurrentSchool::class)->set(null);

        $this->actingAs($teacher)->get(route('fees.index'))->assertForbidden();
        $this->actingAs($this->mother)->get(route('fees.students.show', $this->neo))->assertForbidden();
        $this->actingAs($this->mother)->post(route('children.pay', $this->tumelo), [])->assertForbidden();
    }
}
