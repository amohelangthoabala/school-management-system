<?php

namespace App\Http\Controllers\Admissions;

use App\Actions\People\SaveParentAnswers;
use App\Http\Controllers\ApplicationDocumentController;
use App\Http\Controllers\Concerns\ScopesToSchool;
use App\Http\Controllers\Controller;
use App\Http\Controllers\People\StudentController;
use App\Http\Controllers\PublicApplicationController;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Classroom;
use App\Models\School;
use App\Models\SignInLink;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Support\AdmissionForm;
use App\Support\ApplicationNews;
use App\Support\ClassPlacements;
use App\Support\Constants;
use App\Support\Fees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Applications parents sent from the school's public page. Accepting one
 * admits the child into a class and creates the parent's account.
 */
class ApplicationController extends Controller
{
    use ScopesToSchool;

    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), Constants::codes('application_status'), true)
            ? $request->query('status')
            : 'pending';
        $school = School::findOrFail($this->schoolId());
        $documents = AdmissionForm::settings($school)['documents'];

        $applications = Application::query()
            ->where('status', $status)
            ->with(['gradeLevel:id,name', 'student:id,first_name,last_name', 'decider:id,name', 'uploads'])
            ->when(in_array($status, ['pending', 'documents'], true), fn ($q) => $q->oldest('submitted_at'))
            ->when($status === 'draft', fn ($q) => $q->latest('updated_at'))
            ->when(in_array($status, ['accepted', 'declined'], true), fn ($q) => $q->latest('decided_at'))
            ->limit(200)
            ->get();

        $counts = Application::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Inertia::render('applications/index', [
            'status' => $status,
            'statuses' => Constants::selectOptions('application_status'),
            'counts' => (object) $counts->map(fn ($n) => (int) $n)->all(),
            'applications' => $applications->map(fn (Application $a) => $this->present($a, $school, $documents)),
            'documents' => $documents,
            'nextAdmissionNumber' => Student::suggestAdmissionNumber(),
            'joiningFees' => Fees::joiningSummary(),
            'placements' => ClassPlacements::grades(),
            'acceptsApplications' => $school->accepts_applications,
            'isOpen' => PublicApplicationController::isOpen($school),
            'applicationsState' => $school->applicationsState(),
            'window' => [
                'open_on' => $school->applications_open_on?->toDateString(),
                'close_on' => $school->applications_close_on?->toDateString(),
                'closed_note' => $school->applications_closed_note,
            ],
            'applyUrl' => route('schools.apply', $school),
        ]);
    }

    /**
     * One application on its own page: the answers, the office's checklist
     * and notes, and what to do next.
     */
    public function show(Request $request, Application $application): Response
    {
        $school = School::findOrFail($this->schoolId());
        $documents = AdmissionForm::settings($school)['documents'];
        $application->load(['gradeLevel:id,name', 'student:id,first_name,last_name', 'decider:id,name', 'uploads']);

        return Inertia::render('applications/show', [
            'application' => $this->present($application, $school, $documents),
            'status' => $application->status,
            'statusLabel' => Constants::label('application_status', $application->status),
            'documents' => $documents,
            'nextAdmissionNumber' => Student::suggestAdmissionNumber(),
            'joiningFees' => Fees::joiningSummary(),
            'placements' => ClassPlacements::grades(),
            'backUrl' => route('applications.index', ['status' => $application->status]),
        ]);
    }

    /**
     * @param  list<string>  $documents
     * @return array<string, mixed>
     */
    private function present(Application $a, School $school, array $documents): array
    {
        return [
            ...$this->progressOf($a, $school),
            'id' => $a->id,
            'reference' => $a->reference,
            'full_name' => $a->full_name,
            'date_of_birth' => $a->date_of_birth?->toDateString(),
            'gender' => Constants::label('gender', $a->gender),
            'grade' => $a->gradeLevel ? ['id' => $a->gradeLevel->id, 'name' => $a->gradeLevel->name] : null,
            'previous_school' => $a->previous_school,
            'guardian_name' => $a->guardian_name,
            'guardian_phone' => $a->guardian_phone,
            'whatsapp_phone' => $a->whatsAppNumber(),
            'guardian_email' => $a->guardian_email,
            'guardian_relationship' => Constants::label('guardian_relationship', $a->guardian_relationship),
            'address' => $a->address,
            'message' => $a->message,
            'received_at' => ($a->submitted_at ?? $a->created_at)->toIso8601String(),
            'saved_at' => $a->updated_at->toIso8601String(),
            'reminded_at' => $a->reminded_at?->toIso8601String(),
            // A draft shows what the parent has filled in so far.
            'answers' => AdmissionForm::answers($a, $school),
            'decided_at' => $a->decided_at?->toIso8601String(),
            'decided_by' => $a->decider?->name,
            'decline_reason' => $a->decline_reason,
            'student_url' => $a->student ? route('students.show', $a->student) : null,
            'whatsapp_url' => in_array($a->status, ['accepted', 'declined'], true) && $a->whatsAppNumber() ? route('applications.tell', $a) : null,
            'remind_url' => $a->status === 'draft' ? route('applications.remind', $a) : null,
            'documents_received' => $a->documents_received ?? [],
            'uploads' => self::uploadsOf($a, fn (ApplicationDocument $d) => route('applications.upload', [$a, $d])),
            'documents_requested_at' => $a->documents_requested_at?->toIso8601String(),
            'documents_whatsapp_url' => $a->isUndecided() || $a->status === 'accepted' ? $this->documentsWhatsAppLink($a, $school, $documents) : null,
            'office_notes' => $a->office_notes,
            'link' => $a->token ? route('schools.apply.show', [$school, $a->token]) : null,
            'url' => route('applications.show', $a),
        ];
    }

    public function accept(Request $request, Application $application, SaveParentAnswers $saveParent): RedirectResponse
    {
        abort_unless($application->isUndecided(), 409);

        $data = $request->validate([
            'classroom_id' => ['required', $this->existsInSchool('classrooms')],
            'admission_number' => ['required', 'string', 'max:30', Rule::unique('students')->where('school_id', $this->schoolId())],
            'charge_joining' => ['boolean'],
        ], [], ['classroom_id' => 'class']);

        $school = School::findOrFail($this->schoolId());
        $answers = AdmissionForm::values($application);

        $student = DB::transaction(function () use ($application, $data, $saveParent, $request, $school, $answers) {
            $district = Constants::label('lesotho_district', $answers['district'] ?? null);

            $student = Student::create([
                'first_name' => $application->first_name,
                'middle_name' => $application->middle_name,
                'last_name' => $application->last_name,
                'date_of_birth' => $application->date_of_birth,
                'gender' => $application->gender,
                'address' => collect([$application->address, $district])->filter()->implode(', ') ?: null,
                'birth_certificate_number' => $answers['id_number'] ?? null,
                // Everything the parent wrote, as they wrote it, for the
                // learner's page (health, school history, contacts…).
                'admission_details' => [
                    'reference' => $application->reference,
                    'sections' => [
                        ...AdmissionForm::answers($application, $school),
                        ...$this->officeSection($application),
                    ],
                ],
                'admission_number' => $data['admission_number'],
                'admission_date' => now()->toDateString(),
                'status' => 'active',
            ]);

            StudentController::enroll($student, Classroom::findOrFail($data['classroom_id']));

            $guardian = $saveParent->handle($answers, 'guardian', $application->user);
            StudentController::link($student, $guardian, ['relationship' => $application->guardian_relationship], true);

            if (($answers['guardian2_name'] ?? '') !== '' && ($answers['guardian2_phone'] ?? '') !== '') {
                $second = $saveParent->handle($answers, 'guardian2');
                StudentController::link($student, $second, ['relationship' => $answers['guardian2_relationship'] ?? null]);
            }

            $application->update([
                'status' => 'accepted',
                'student_id' => $student->id,
                // Whose sign-in link goes with the good news.
                'details' => [...($application->details ?? []), '_parent_user_id' => $guardian->user_id],
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ]);

            return $student;
        });

        // The registration fee, unless the office waived it.
        if ($request->boolean('charge_joining', true)) {
            Fees::billJoining($student, Classroom::findOrFail($data['classroom_id']), Staff::where('user_id', $request->user()->id)->value('id'));
        }

        $emailed = ApplicationNews::send($application->fresh(), $school, 'accepted');

        Inertia::flash('toast', ['type' => 'success', 'message' => $emailed
            ? __(':name is admitted. We emailed the parent, and they see it when they sign in. You can also tell them on WhatsApp from the Accepted list.', ['name' => $student->full_name])
            : __(':name is admitted. The parent sees it when they sign in. Tell them on WhatsApp from the Accepted list.', ['name' => $student->full_name])]);

        return back();
    }

    /**
     * Open WhatsApp with a reminder to the parent to finish their
     * application, and note when they were last reminded.
     */
    public function remind(Application $application): RedirectResponse
    {
        abort_unless($application->status === 'draft' && $application->token && $application->whatsAppNumber(), 409);

        $school = School::findOrFail($this->schoolId());
        $application->forceFill(['reminded_at' => now()])->saveQuietly();

        $text = __('Dumela :parent. Your application for :child at :school is not finished yet. You can continue where you left off here: :url', [
            'parent' => strtok($application->guardian_name, ' '),
            'child' => $application->first_name,
            'school' => $school->name,
            'url' => route('schools.apply.show', [$school, $application->token]),
        ]);

        return redirect()->away('https://wa.me/'.ltrim((string) $application->whatsAppNumber(), '+').'?text='.rawurlencode($text));
    }

    /**
     * The office's checklist of documents received, and its own notes.
     */
    public function office(Request $request, Application $application): RedirectResponse
    {
        abort_if($application->status === 'draft', 409);

        $data = $request->validate([
            'documents_received' => ['sometimes', 'array', 'max:30'],
            'documents_received.*' => ['string', 'max:120'],
            'office_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if (array_key_exists('documents_received', $data)) {
            $data['documents_received'] = array_values(array_unique($data['documents_received']));
        }

        $application->update($data);

        return back();
    }

    /**
     * Mark the application as waiting for documents. The page opens
     * WhatsApp with the list of what is still missing at the same time.
     * An accepted learner stays accepted; the office just notes it asked.
     */
    public function askForDocuments(Application $application): RedirectResponse
    {
        abort_unless($application->isUndecided() || $application->status === 'accepted', 409);

        // One email a day at most, however often the button is pressed.
        $emailToday = $application->documents_requested_at === null || $application->documents_requested_at->isBefore(now()->subDay());

        $application->update([
            ...($application->isUndecided() ? ['status' => 'documents'] : []),
            'documents_requested_at' => now(),
        ]);

        $school = School::findOrFail($this->schoolId());
        $missing = array_values(array_diff(AdmissionForm::settings($school)['documents'], $application->documents_received ?? []));

        if ($emailToday && $missing !== []) {
            ApplicationNews::send($application, $school, 'documents', $missing);
        }

        return back();
    }

    /**
     * Open a document the parent sent.
     */
    public function upload(Application $application, ApplicationDocument $upload): StreamedResponse
    {
        abort_unless($upload->application_id === $application->id, 404);

        return ApplicationDocumentController::stream($upload);
    }

    /**
     * The parent's files, for a list beside each document's name.
     *
     * @param  callable(ApplicationDocument): string  $url
     * @return list<array{id: int, document: string, name: string, size: int, is_image: bool, url: string, added_at: string}>
     */
    public static function uploadsOf(Application $application, callable $url): array
    {
        return $application->uploads->map(fn (ApplicationDocument $d) => [
            'id' => $d->id,
            'document' => $d->document,
            'name' => $d->original_name,
            'size' => $d->size,
            'is_image' => $d->isImage(),
            'url' => $url($d),
            'added_at' => $d->created_at->toIso8601String(),
        ])->values()->all();
    }

    public function decline(Request $request, Application $application): RedirectResponse
    {
        abort_unless($application->isUndecided(), 409);

        $data = $request->validate(['decline_reason' => ['nullable', 'string', 'max:500']]);

        $application->update([
            'status' => 'declined',
            'decline_reason' => $data['decline_reason'] ?? null,
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
        ]);

        ApplicationNews::send($application, School::findOrFail($this->schoolId()), 'declined');

        return back();
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'accepts_applications' => ['sometimes', 'required', 'boolean'],
            'applications_open_on' => ['sometimes', 'nullable', 'date'],
            'applications_close_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:applications_open_on'],
            'applications_closed_note' => ['sometimes', 'nullable', 'string', 'max:300'],
        ], [
            'applications_close_on.after_or_equal' => __('The closing date must be on or after the opening date.'),
        ]);

        if (array_key_exists('applications_closed_note', $data)) {
            $data['applications_closed_note'] = trim((string) $data['applications_closed_note']) ?: null;
        }

        School::findOrFail($this->schoolId())->update($data);

        return back();
    }

    /**
     * How far a parent has got with the form.
     *
     * @return array{steps_done: int, steps_total: int}
     */
    private function progressOf(Application $application, School $school): array
    {
        $progress = AdmissionForm::progress($application, $school);

        return ['steps_done' => count(array_filter($progress)), 'steps_total' => count($progress)];
    }

    /**
     * The parent's account, with the extra answers about them kept on
     * their guardian record.
     *
     * @param  array<string, string>  $answers
     */
    /**
     * A WhatsApp message asking the parent for the documents the office
     * hasn't ticked off yet.
     *
     * @param  list<string>  $documents
     */
    private function documentsWhatsAppLink(Application $application, School $school, array $documents): ?string
    {
        $missing = array_values(array_diff($documents, $application->documents_received ?? []));

        if ($missing === [] || ! $application->token || ! $application->whatsAppNumber()) {
            return null;
        }

        $text = __($application->status === 'accepted'
            ? "Dumela :parent. :child is now a learner at :school. We still need these documents at the school office:\n:list\n\nReference :ref. Your application: :url"
            : "Dumela :parent. Thank you for applying to :school for :child. Before we can decide, please bring these documents to the school office:\n:list\n\nReference :ref. You can check your application here: :url", [
                'parent' => strtok($application->guardian_name, ' '),
                'school' => $school->name,
                'child' => $application->first_name,
                'list' => collect($missing)->map(fn ($d) => "• {$d}")->implode("\n"),
                'ref' => $application->reference,
                'url' => route('schools.apply.show', [$school, $application->token]),
            ]);

        return 'https://wa.me/'.ltrim((string) $application->whatsAppNumber(), '+').'?text='.rawurlencode($text);
    }

    /**
     * What the office recorded, kept with the learner's application answers.
     *
     * @return list<array{key: string, title: string, rows: list<array{label: string, value: string}>}>
     */
    private function officeSection(Application $application): array
    {
        $rows = array_values(array_filter([
            $application->documents_received ? ['label' => 'Documents received', 'value' => implode("\n", $application->documents_received)] : null,
            $application->office_notes ? ['label' => 'Office notes', 'value' => $application->office_notes] : null,
        ]));

        return $rows === [] ? [] : [['key' => 'office', 'title' => 'Office use', 'rows' => $rows]];
    }

    /**
     * Open WhatsApp with the decision for the parent. An acceptance carries
     * a fresh sign-in link while the parent hasn't signed in yet.
     */
    public function tell(Request $request, Application $application): RedirectResponse
    {
        abort_unless(in_array($application->status, ['accepted', 'declined'], true) && $application->whatsAppNumber(), 409);

        $school = School::findOrFail($this->schoolId());
        $parent = $application->status === 'accepted' ? User::find($application->details['_parent_user_id'] ?? null) : null;
        $link = $parent && $parent->last_login_at === null
            ? SignInLink::issue($parent, $school->id, $request->user()->id)
            : null;

        return redirect()->away($this->whatsAppLink($application, $school, $link?->url(), $parent?->last_login_at !== null));
    }

    private function whatsAppLink(Application $application, School $school, ?string $signInUrl = null, bool $hasAccount = false): string
    {
        $parent = strtok($application->guardian_name, ' ');
        $text = $application->status === 'accepted'
            ? __('Dumela :parent. Good news: :child has been accepted at :school. We will be in touch about the first day. Reference :ref.', [
                'parent' => $parent, 'child' => $application->first_name, 'school' => $school->name, 'ref' => $application->reference,
            ])
            : __('Dumela :parent. Thank you for applying to :school for :child. Unfortunately we cannot offer a place this time.:reason Reference :ref.', [
                'parent' => $parent, 'child' => $application->first_name, 'school' => $school->name, 'ref' => $application->reference,
                'reason' => $application->decline_reason ? ' '.$application->decline_reason : '',
            ]);

        if ($signInUrl !== null) {
            $text .= "\n\n".__('To see :child’s reports and school messages, choose your password here (the link works for :days days): :url', [
                'child' => $application->first_name, 'days' => SignInLink::DAYS_VALID, 'url' => $signInUrl,
            ]);
        } elseif ($hasAccount) {
            // Already on Leseli (staff, or a parent of another child).
            $text .= "\n\n".__('Sign in to Leseli as usual to see :child’s reports and school messages.', ['child' => $application->first_name]);
        }

        return 'https://wa.me/'.ltrim((string) $application->whatsAppNumber(), '+').'?text='.rawurlencode($text);
    }
}
