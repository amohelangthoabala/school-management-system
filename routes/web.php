<?php

use App\Http\Controllers\Admissions\AdmissionFormController;
use App\Http\Controllers\Admissions\ApplicationController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ApplicantController;
use App\Http\Controllers\ApplicationDocumentController;
use App\Http\Controllers\Assessment\ExamController;
use App\Http\Controllers\Assessment\MarkController;
use App\Http\Controllers\Assessment\MarkingScaleController;
use App\Http\Controllers\Assessment\ReportCardController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Fees\ChargeController;
use App\Http\Controllers\Fees\FeeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\Parents\ChildController;
use App\Http\Controllers\People\EnrollmentController;
use App\Http\Controllers\People\LearnerImportController;
use App\Http\Controllers\People\StaffController;
use App\Http\Controllers\People\StaffInvitationController;
use App\Http\Controllers\People\StudentCardController;
use App\Http\Controllers\People\StudentController;
use App\Http\Controllers\People\StudentGuardianController;
use App\Http\Controllers\PublicApplicationController;
use App\Http\Controllers\PublicSchoolController;
use App\Http\Controllers\Setup\AcademicYearController;
use App\Http\Controllers\Setup\BrandingController;
use App\Http\Controllers\Setup\ClassroomController;
use App\Http\Controllers\Setup\ClassStructureController;
use App\Http\Controllers\Setup\ClassSubjectController;
use App\Http\Controllers\Setup\GradeLevelController;
use App\Http\Controllers\Setup\SchoolPageController;
use App\Http\Controllers\Setup\SetupJourneyController;
use App\Http\Controllers\Setup\SubjectController;
use App\Http\Controllers\Setup\TermController;
use App\Http\Controllers\SignInLinkController;
use App\Http\Controllers\UsernameController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// Each school's own page and branded sign-in.
Route::get('s/{school:slug}', [PublicSchoolController::class, 'show'])->name('schools.public');
Route::get('s/{school:slug}/apply', [PublicApplicationController::class, 'create'])->name('schools.apply');
Route::post('s/{school:slug}/apply', [PublicApplicationController::class, 'start'])->middleware('throttle:apply-start')->name('schools.apply.start');
// The parent's private link to their application (saved step by step).
Route::prefix('s/{school:slug}/apply/{token}')->where(['token' => '[A-Za-z0-9]{40}', 'step' => '[a-z_0-9]+'])->group(function () {
    Route::get('/', [PublicApplicationController::class, 'show'])->name('schools.apply.show');
    Route::post('send', [PublicApplicationController::class, 'submit'])->middleware('throttle:apply-send')->name('schools.apply.submit');
    Route::post('documents', [ApplicationDocumentController::class, 'store'])->middleware('throttle:30,1')->name('schools.apply.documents.store');
    Route::get('documents/{upload}', [ApplicationDocumentController::class, 'show'])->whereNumber('upload')->name('schools.apply.documents.show');
    Route::delete('documents/{upload}', [ApplicationDocumentController::class, 'destroy'])->whereNumber('upload')->name('schools.apply.documents.destroy');
    Route::post('password', [PublicApplicationController::class, 'choosePassword'])->middleware('throttle:6,1')->name('schools.apply.password');
    Route::get('{step}', [PublicApplicationController::class, 'editStep'])->name('schools.apply.step');
    Route::put('{step}', [PublicApplicationController::class, 'save'])->middleware('throttle:apply-save')->name('schools.apply.save');
});
Route::get('s/{school:slug}/login', [PublicSchoolController::class, 'login'])->middleware('guest')->name('schools.login');

// Staff invitation links: the person registers themselves.
Route::get('invite/{token}', [InvitationController::class, 'show'])->name('invitations.show');
Route::post('invite/{token}', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invitations.accept');
Route::get('invite/{token}/login', [InvitationController::class, 'login'])->middleware('guest')->name('invitations.login');

// Checks a username as it is typed (sign-up and invitations).
Route::get('usernames/check', UsernameController::class)->middleware('throttle:60,1')->name('usernames.check');

// A parent's link from their school to choose a password.
Route::get('welcome/{token}', [SignInLinkController::class, 'show'])->name('sign-in-links.show');
Route::post('welcome/{token}', [SignInLinkController::class, 'store'])->middleware('throttle:10,1')->name('sign-in-links.store');

Route::middleware(['auth'])->group(function () {
    // A parent's own applications, before (and after) a child is admitted.
    Route::get('my/applications', [ApplicantController::class, 'index'])->name('applicant.home');

    // Anyone can set up their own school; they become its administrator.
    Route::get('onboarding/school', [OnboardingController::class, 'create'])->name('onboarding.create');
    Route::post('onboarding/school', [OnboardingController::class, 'store'])->name('onboarding.store');
    Route::post('schools/{school}/switch', [OnboardingController::class, 'switch'])->name('schools.switch');
});

Route::middleware(['auth', 'school'])->group(function () {
    // Scanning the QR on a student ID card.
    Route::get('c/{code}', [StudentCardController::class, 'check'])->name('cards.check');

    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Any member of the student's school (the student lookup is limited to
    // the current school).
    Route::get('students/{student}/photo', [StudentController::class, 'photo'])->name('students.photo');

    // Announcements: everyone reads them; admins and teachers write them.
    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('announcements/{announcement}/attachment', [AnnouncementController::class, 'attachment'])->name('announcements.attachment');
    Route::middleware('role:admin|teacher')->group(function () {
        Route::get('announcements/create', [AnnouncementController::class, 'create'])->name('announcements.create');
        Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::get('announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('announcements.edit');
        Route::post('announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
        Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    });

    // Parents: their own children (checked in the controller).
    Route::get('children/{student}', [ChildController::class, 'show'])->name('children.show');
    Route::get('children/{student}/reports/{term}', [ChildController::class, 'report'])->name('children.report');
    Route::post('children/{student}/payments', [ChildController::class, 'pay'])->middleware('throttle:10,1')->name('children.pay');

    // Receipts and payment slips: the office, or the learner's parents
    // (checked in the controller).
    Route::get('fees/receipts/{payment}', [FeeController::class, 'receipt'])->name('fees.receipt');
    Route::get('fees/payments/{payment}/proof', [FeeController::class, 'proof'])->name('fees.proof');

    // Marks: teachers enter them for the subjects they teach.
    Route::middleware('role:admin|teacher')->group(function () {
        Route::get('marks', [MarkController::class, 'index'])->name('marks.index');
        Route::post('marks/tests', [ExamController::class, 'store'])->name('marks.tests.store');
        Route::post('marks/tests/bring-forward', [ExamController::class, 'bringForward'])->name('marks.tests.bringForward');
        Route::put('marks/tests/{exam}', [ExamController::class, 'update'])->name('marks.tests.update');
        Route::delete('marks/tests/{exam}', [ExamController::class, 'destroy'])->name('marks.tests.destroy');
        Route::get('marks/{exam}/{classroom}/{subject}', [MarkController::class, 'show'])->name('marks.show');
        Route::put('marks/{exam}/{classroom}/{subject}', [MarkController::class, 'save'])->name('marks.save');

        // The morning register: class teachers (and admins) take it.
        Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('attendance/{classroom}/{date?}', [AttendanceController::class, 'show'])->whereNumber('classroom')->name('attendance.show');
        Route::put('attendance/{classroom}/{date}', [AttendanceController::class, 'save'])->whereNumber('classroom')->name('attendance.save');

        // Class teachers see their own class's reports and write remarks.
        Route::get('reports', [ReportCardController::class, 'index'])->name('reports.index');
        Route::get('reports/print', [ReportCardController::class, 'print'])->name('reports.print');
        Route::put('reports/{term}/students/{student}/remarks', [ReportCardController::class, 'remarks'])->name('reports.remarks');
    });

    // School setup and people management: administrators only.
    Route::middleware('role:admin')->group(function () {
        Route::put('school-page', [SchoolPageController::class, 'update'])->name('school-page.update');

        Route::put('reports/{term}/{classroom}/publish', [ReportCardController::class, 'publish'])->name('reports.publish');
        Route::put('reports/settings', [ReportCardController::class, 'settings'])->name('reports.settings');

        Route::get('marking-scales', [MarkingScaleController::class, 'index'])->name('scales.index');
        Route::post('marking-scales', [MarkingScaleController::class, 'store'])->name('scales.store');
        Route::post('marking-scales/presets', [MarkingScaleController::class, 'install'])->name('scales.install');
        Route::put('marking-scales/{scale}', [MarkingScaleController::class, 'update'])->name('scales.update');
        Route::put('marking-scales/{scale}/default', [MarkingScaleController::class, 'makeDefault'])->name('scales.makeDefault');
        Route::delete('marking-scales/{scale}', [MarkingScaleController::class, 'destroy'])->name('scales.destroy');

        Route::prefix('setup')->name('setup.')->group(function () {
            // The guided setup journey with the chalkboard.
            Route::get('/', [SetupJourneyController::class, 'show'])->name('journey');
            Route::post('journey/school', [SetupJourneyController::class, 'saveSchool'])->name('journey.school');
            Route::post('journey/calendar', [SetupJourneyController::class, 'saveCalendar'])->name('journey.calendar');
            Route::post('journey/grades', [SetupJourneyController::class, 'saveGrades'])->name('journey.grades');
            Route::post('journey/subjects', [SetupJourneyController::class, 'saveSubjects'])->name('journey.subjects');
            Route::post('journey/skip', [SetupJourneyController::class, 'skip'])->name('journey.skip');

            Route::get('branding', [BrandingController::class, 'show'])->name('branding');
            Route::post('branding', [BrandingController::class, 'update'])->name('branding.update');

            Route::get('years', [AcademicYearController::class, 'index'])->name('years.index');
            Route::post('years', [AcademicYearController::class, 'store'])->name('years.store');
            Route::put('years/{academicYear}', [AcademicYearController::class, 'update'])->name('years.update');
            Route::delete('years/{academicYear}', [AcademicYearController::class, 'destroy'])->name('years.destroy');

            Route::post('terms', [TermController::class, 'store'])->name('terms.store');
            Route::put('terms/{term}', [TermController::class, 'update'])->name('terms.update');
            Route::delete('terms/{term}', [TermController::class, 'destroy'])->name('terms.destroy');

            Route::get('classes', ClassStructureController::class)->name('classes');
            Route::post('grades', [GradeLevelController::class, 'store'])->name('grades.store');
            Route::put('grades/{gradeLevel}', [GradeLevelController::class, 'update'])->name('grades.update');
            Route::delete('grades/{gradeLevel}', [GradeLevelController::class, 'destroy'])->name('grades.destroy');
            Route::post('classrooms', [ClassroomController::class, 'store'])->name('classrooms.store');
            Route::put('classrooms/{classroom}', [ClassroomController::class, 'update'])->name('classrooms.update');
            Route::delete('classrooms/{classroom}', [ClassroomController::class, 'destroy'])->name('classrooms.destroy');
            Route::put('classrooms/{classroom}/subjects', [ClassSubjectController::class, 'update'])->name('classrooms.subjects');

            Route::get('subjects', [SubjectController::class, 'index'])->name('subjects.index');
            Route::post('subjects', [SubjectController::class, 'store'])->name('subjects.store');
            Route::put('subjects/{subject}', [SubjectController::class, 'update'])->name('subjects.update');
            Route::delete('subjects/{subject}', [SubjectController::class, 'destroy'])->name('subjects.destroy');
        });

        Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
        Route::put('staff/{staff}', [StaffController::class, 'update'])->name('staff.update');
        Route::post('staff/invitations', [StaffInvitationController::class, 'store'])->name('staff.invitations.store');
        Route::get('staff/invitations/template', [StaffInvitationController::class, 'template'])->name('staff.invitations.template');
        Route::post('staff/invitations/{invitation}/resend', [StaffInvitationController::class, 'resend'])->name('staff.invitations.resend');
        Route::delete('staff/invitations/{invitation}', [StaffInvitationController::class, 'destroy'])->name('staff.invitations.destroy');

        Route::get('applications', [ApplicationController::class, 'index'])->name('applications.index');
        Route::get('applications/form', [AdmissionFormController::class, 'edit'])->name('applications.form');
        Route::put('applications/form', [AdmissionFormController::class, 'update'])->name('applications.form.update');
        Route::get('applications/{application}/remind', [ApplicationController::class, 'remind'])->name('applications.remind');
        Route::get('applications/{application}/tell', [ApplicationController::class, 'tell'])->name('applications.tell');
        Route::put('applications/settings', [ApplicationController::class, 'settings'])->name('applications.settings');
        Route::get('applications/{application}', [ApplicationController::class, 'show'])->whereNumber('application')->name('applications.show');
        Route::put('applications/{application}/accept', [ApplicationController::class, 'accept'])->name('applications.accept');
        Route::put('applications/{application}/decline', [ApplicationController::class, 'decline'])->name('applications.decline');
        Route::put('applications/{application}/office', [ApplicationController::class, 'office'])->name('applications.office');
        Route::put('applications/{application}/documents', [ApplicationController::class, 'askForDocuments'])->name('applications.documents');
        Route::get('applications/{application}/uploads/{upload}', [ApplicationController::class, 'upload'])->name('applications.upload');

        Route::prefix('fees')->name('fees.')->group(function () {
            Route::get('/', [FeeController::class, 'index'])->name('index');
            Route::get('setup', [FeeController::class, 'setup'])->name('setup');
            Route::put('setup', [FeeController::class, 'saveSetup'])->name('setup.save');
            Route::post('bill', [FeeController::class, 'bill'])->name('bill');
            Route::post('remind', [FeeController::class, 'remind'])->name('remind');
            Route::get('waiting', [FeeController::class, 'waiting'])->name('waiting');
            Route::get('students/{student}', [FeeController::class, 'student'])->name('students.show');
            Route::put('students/{student}', [FeeController::class, 'saveStudent'])->name('students.save');
            Route::post('students/{student}/payments', [FeeController::class, 'pay'])->name('students.pay');
            Route::put('payments/{payment}/confirm', [FeeController::class, 'confirm'])->name('payments.confirm');
            Route::put('payments/{payment}/reject', [FeeController::class, 'reject'])->name('payments.reject');
            Route::put('payments/{payment}/cancel', [FeeController::class, 'cancel'])->name('payments.cancel');
            Route::get('charges', [ChargeController::class, 'index'])->name('charges.index');
            Route::post('charges', [ChargeController::class, 'store'])->name('charges.store');
            Route::get('charges/{charge}', [ChargeController::class, 'show'])->name('charges.show');
            Route::post('charges/{charge}/learners', [ChargeController::class, 'add'])->name('charges.add');
            Route::delete('charges/{charge}/bills/{invoice}', [ChargeController::class, 'remove'])->name('charges.remove');
        });

        Route::get('students', [StudentController::class, 'index'])->name('students.index');
        Route::get('students/cards', [StudentCardController::class, 'index'])->name('students.cards');
        Route::get('students/import', [LearnerImportController::class, 'index'])->name('students.import');
        Route::post('students/import', [LearnerImportController::class, 'store'])->name('students.import.store');
        Route::get('students/import/template', [LearnerImportController::class, 'template'])->name('students.import.template');
        Route::get('students/import/{application}/send', [LearnerImportController::class, 'send'])->name('students.import.send');
        Route::get('students/create', [StudentController::class, 'create'])->name('students.create');
        Route::post('students', [StudentController::class, 'store'])->name('students.store');
        Route::get('students/{student}', [StudentController::class, 'show'])->name('students.show');
        Route::put('students/{student}', [StudentController::class, 'update'])->name('students.update');
        Route::post('students/{student}/photo', [StudentController::class, 'updatePhoto'])->name('students.photo.update');

        Route::post('students/{student}/guardians', [StudentGuardianController::class, 'store'])->name('students.guardians.store');
        Route::put('students/{student}/guardians/{guardian}', [StudentGuardianController::class, 'update'])->name('students.guardians.update');
        Route::delete('students/{student}/guardians/{guardian}', [StudentGuardianController::class, 'destroy'])->name('students.guardians.destroy');
        Route::post('students/{student}/guardians/{guardian}/sign-in-link', [StudentGuardianController::class, 'signInLink'])->name('students.guardians.sign-in-link');

        Route::post('students/{student}/enrollments', [EnrollmentController::class, 'store'])->name('students.enrollments.store');
    });
});

require __DIR__.'/settings.php';
