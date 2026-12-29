<?php

namespace App\Actions\People;

use App\Http\Controllers\People\StudentController;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Classroom;
use App\Models\Student;
use App\Support\LearnerSheet;
use App\Support\PhoneNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds the learners a school already has, from its spreadsheet: each one in
 * their class, with their parent's login, and a private link for the parent
 * to check the child's details (an "update" record, see
 * Application::isExisting). Every row is checked first; nothing is added
 * while any row has a mistake. Learners already on Leseli (same names and
 * date of birth) are skipped, so a corrected sheet can be uploaded again.
 */
class ImportLearners
{
    /** How many row mistakes to show at once. */
    private const MAX_ERRORS = 20;

    public function __construct(private CreateGuardian $createGuardian) {}

    /**
     * @param  list<array<string, mixed>>  $rows  from LearnerSheet
     * @return array{added: int, skipped: list<string>}
     */
    public function handle(array $rows): array
    {
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('We found no learners in that file. Keep the headings in the first row and one learner per row.')]);
        }

        $classes = $this->classes();

        if ($classes->isEmpty()) {
            throw ValidationException::withMessages(['file' => __('Add this year’s classes first, so we know where to place each learner.')]);
        }

        [$learners, $skipped, $errors] = $this->check($rows, $classes);

        if ($errors !== []) {
            $shown = array_slice($errors, 0, self::MAX_ERRORS);

            if (count($errors) > self::MAX_ERRORS) {
                $shown[] = __('…and :count more. Fix these and upload the file again.', ['count' => count($errors) - self::MAX_ERRORS]);
            }

            throw ValidationException::withMessages(collect($shown)->mapWithKeys(fn ($message, $i) => ["rows.{$i}" => $message])->all());
        }

        DB::transaction(function () use ($learners) {
            foreach ($learners as $learner) {
                $this->add($learner);
            }
        });

        return ['added' => count($learners), 'skipped' => $skipped];
    }

    /**
     * This year's classes by a simple form of their name ("grade 8a").
     *
     * @return Collection<string, Classroom>
     */
    private function classes(): Collection
    {
        $year = AcademicYear::query()->orderByDesc('is_current')->orderByDesc('start_date')->first();

        if ($year === null) {
            return collect();
        }

        return Classroom::query()
            ->where('academic_year_id', $year->id)
            ->get()
            ->keyBy(fn (Classroom $c) => self::simple($c->name));
    }

    private static function simple(string $name): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($name)) ?? '';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<string, Classroom>  $classes
     * @return array{0: list<array<string, mixed>>, 1: list<string>, 2: list<string>}
     */
    private function check(array $rows, Collection $classes): array
    {
        $learners = [];
        $skipped = [];
        $errors = [];
        $numbers = [];
        $classNames = $classes->map(fn (Classroom $c) => $c->name)->sort()->implode(', ');

        foreach ($rows as $r) {
            $row = $r['row'];
            $problems = [];

            // A single "Name" column: first name … surname.
            if ($r['last_name'] === '' && str_contains($r['first_name'], ' ')) {
                $parts = preg_split('/\s+/', $r['first_name']) ?: [];
                $r['last_name'] = (string) array_pop($parts);
                $r['first_name'] = (string) array_shift($parts);
                $r['middle_name'] = $r['middle_name'] ?: implode(' ', $parts);
            }

            $name = trim("{$r['first_name']} {$r['last_name']}") ?: __('Row :row', ['row' => $row]);
            $dob = LearnerSheet::date($r['date_of_birth']);
            $gender = LearnerSheet::gender($r['gender']);
            $class = $classes->get(self::simple($r['class']));
            $phone = PhoneNumber::normalize($r['parent_phone']);

            if ($r['first_name'] === '' || $r['last_name'] === '') {
                $problems[] = __('the first name and surname');
            }

            if ($r['date_of_birth'] !== '' && ($dob === null || $dob >= now()->toDateString())) {
                $problems[] = __('a date of birth we can read, like 02/03/2015');
            }

            if ($r['gender'] !== '' && $gender === null) {
                $problems[] = __('the gender as M or F');
            }

            if ($class === null) {
                $problems[] = $r['class'] === ''
                    ? __('their class')
                    : __('a class we know (“:class” isn’t one of: :classes)', ['class' => $r['class'], 'classes' => $classNames]);
            }

            if ($r['parent_name'] === '') {
                $problems[] = __('the parent or guardian’s name');
            }

            if ($r['parent_phone'] === '' || ! PhoneNumber::looksLikePhone($r['parent_phone']) || $phone === null) {
                $problems[] = __('the parent’s phone number, like 5812 3456');
            }

            if ($problems !== []) {
                $errors[] = __('Row :row (:name): add :what.', ['row' => $row, 'name' => $name, 'what' => implode(', ', $problems)]);

                continue;
            }

            $exists = Student::query()
                ->whereRaw('lower(first_name) = ?', [strtolower($r['first_name'])])
                ->whereRaw('lower(last_name) = ?', [strtolower($r['last_name'])])
                ->when($dob, fn ($q) => $q->whereDate('date_of_birth', $dob))
                ->exists();

            if ($exists) {
                $skipped[] = $name;

                continue;
            }

            $number = $r['admission_number'];

            if ($number !== '') {
                if (in_array($number, $numbers, true) || Student::withTrashed()->where('admission_number', $number)->exists()) {
                    $errors[] = __('Row :row (:name): admission number :number is already used.', ['row' => $row, 'name' => $name, 'number' => $number]);

                    continue;
                }

                $numbers[] = $number;
            }

            $learners[] = [
                ...$r,
                'date_of_birth' => $dob,
                'gender' => $gender,
                'classroom' => $class,
                'parent_phone' => $phone,
                'relationship' => LearnerSheet::relationship($r['relationship']),
            ];
        }

        return [$learners, $skipped, $errors];
    }

    /**
     * @param  array<string, mixed>  $l
     */
    private function add(array $l): void
    {
        /** @var Classroom $classroom */
        $classroom = $l['classroom'];

        $student = Student::create([
            'first_name' => $l['first_name'],
            'middle_name' => $l['middle_name'] ?: null,
            'last_name' => $l['last_name'],
            'date_of_birth' => $l['date_of_birth'],
            'gender' => $l['gender'],
            'admission_number' => $l['admission_number'] ?: Student::suggestAdmissionNumber(),
            'admission_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        StudentController::enroll($student, $classroom);

        $guardian = $this->createGuardian->handle(['name' => $l['parent_name'], 'phone' => $l['parent_phone']]);
        StudentController::link($student, $guardian, ['relationship' => $l['relationship']], true);

        // The parent's link to check the child's details.
        Application::create([
            'school_id' => $student->school_id,
            'reference' => Application::newReference(),
            'token' => Str::random(40),
            'status' => 'update',
            'student_id' => $student->id,
            'first_name' => $student->first_name,
            'middle_name' => $student->middle_name,
            'last_name' => $student->last_name,
            'date_of_birth' => $student->date_of_birth,
            'gender' => $student->gender,
            'grade_level_id' => $classroom->grade_level_id,
            'guardian_name' => $l['parent_name'],
            'guardian_phone' => $l['parent_phone'],
            'guardian_relationship' => $l['relationship'],
            'details' => ['_parent_user_id' => $guardian->user_id],
            'decided_at' => now(),
        ]);
    }
}
