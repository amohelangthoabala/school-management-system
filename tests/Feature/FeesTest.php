<?php

namespace Tests\Feature;

use App\Actions\People\AddSchoolMember;
use App\Actions\People\CreateGuardian;
use App\Http\Controllers\People\StudentController;
use App\Models\AcademicYear;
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
                ['name' => 'Tuition', 'is_optional' => false, 'amounts' => [$this->grade4->id => 1500, $this->grade7->id => 1800]],
                ['name' => 'Sports', 'is_optional' => false, 'amounts' => [$this->grade4->id => 100, $this->grade7->id => 100]],
                ['name' => 'Transport', 'is_optional' => true, 'amounts' => [$this->grade4->id => 400, $this->grade7->id => 400]],
            ],
            'settings' => ['mpesa' => '5800 1122', 'ecocash' => null, 'bank' => 'Standard Lesotho Bank 0123', 'due_days' => 14],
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
