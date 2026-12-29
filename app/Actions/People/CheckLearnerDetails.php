<?php

namespace App\Actions\People;

use App\Http\Controllers\People\StudentController;
use App\Models\Application;
use App\Models\School;
use App\Models\Student;
use App\Support\AdmissionForm;
use App\Support\Constants;
use App\Support\CurrentSchool;
use Illuminate\Support\Facades\DB;

/**
 * A parent sent the details of a child already at the school (see
 * ImportLearners): they go onto the learner's file, the parent's own
 * details onto their record, and a second parent gets their own login.
 */
class CheckLearnerDetails
{
    public function __construct(private SaveParentAnswers $saveParent, private CurrentSchool $currentSchool) {}

    public function handle(Application $application, School $school): void
    {
        // The parent isn't signed in: work inside the school.
        $this->currentSchool->runAs($school->id, fn () => DB::transaction(function () use ($application, $school) {
            $student = Student::query()->findOrFail($application->student_id);
            $answers = AdmissionForm::values($application);
            $district = Constants::label('lesotho_district', $answers['district'] ?? null);

            $student->fill([
                'middle_name' => ($answers['middle_name'] ?? '') ?: $student->middle_name,
                'date_of_birth' => ($answers['date_of_birth'] ?? '') ?: $student->date_of_birth,
                'gender' => ($answers['gender'] ?? '') ?: $student->gender,
                'address' => collect([$answers['address'] ?? null, $district])->filter()->implode(', ') ?: $student->address,
                'birth_certificate_number' => ($answers['id_number'] ?? '') ?: $student->birth_certificate_number,
                'admission_details' => [
                    'reference' => $application->reference,
                    'from_parent' => true,
                    'sections' => AdmissionForm::answers($application, $school),
                ],
            ])->save();

            $main = $this->saveParent->handle($answers, 'guardian');
            StudentController::link($student, $main, ['relationship' => $answers['guardian_relationship'] ?? null], true);

            if (($answers['guardian2_name'] ?? '') !== '' && ($answers['guardian2_phone'] ?? '') !== '') {
                $second = $this->saveParent->handle($answers, 'guardian2');
                StudentController::link($student, $second, ['relationship' => $answers['guardian2_relationship'] ?? null]);
            }
        }));
    }
}
