<?php

namespace App\Http\Controllers\People;

use App\Actions\People\ImportLearners;
use App\Http\Controllers\Concerns\ScopesToSchool;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Classroom;
use App\Models\School;
use App\Support\LearnerSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The learners a school already has, from a spreadsheet: the office uploads
 * it, then sends each parent their link on WhatsApp to check the child's
 * details and choose a password.
 */
class LearnerImportController extends Controller
{
    use ScopesToSchool;

    public function index(): Response
    {
        $records = Application::query()
            ->whereIn('status', Application::EXISTING)
            ->with(['student' => fn ($q) => $q->with(['enrollments' => fn ($e) => $e->whereNull('left_on')->with('classroom:id,name')])])
            ->orderByRaw("case when status = 'update' then 0 else 1 end")
            ->orderBy('reminded_at')
            ->orderBy('last_name')
            ->limit(1000)
            ->get();

        return Inertia::render('students/import', [
            'classes' => $this->classNames(),
            'parents' => $records->map(fn (Application $a) => [
                'id' => $a->id,
                'child' => $a->full_name,
                'student_id' => $a->student_id,
                'class' => $a->student?->enrollments->first()?->classroom?->name,
                'parent' => $a->guardian_name,
                'phone' => $a->guardian_phone,
                'status' => $a->status,
                'sent_at' => $a->reminded_at?->toIso8601String(),
                'checked_at' => $a->submitted_at?->toIso8601String(),
            ])->values(),
            'maxRows' => LearnerSheet::MAX_ROWS,
        ]);
    }

    public function store(Request $request, ImportLearners $import): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
        ], ['file.mimes' => __('Upload the Excel sheet (.xlsx) or a CSV file.')]);

        $result = $import->handle(LearnerSheet::fromUpload($request->file('file')));

        $message = trans_choice(':count learner added.|:count learners added.', $result['added'], ['count' => $result['added']]);

        if ($result['skipped'] !== []) {
            $message .= ' '.trans_choice(':count was already on Leseli and was left as it is.|:count were already on Leseli and were left as they are.', count($result['skipped']), ['count' => count($result['skipped'])]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /**
     * Open WhatsApp with the parent's link, and note that it was sent.
     */
    public function send(Application $application): RedirectResponse
    {
        abort_unless($application->status === 'update' && $application->whatsAppNumber(), 409);

        $school = School::findOrFail($this->schoolId());
        $application->forceFill(['reminded_at' => now()])->saveQuietly();

        $text = __('Dumela :parent. :school now uses Leseli for reports and school messages. Please check :child’s details here and add what’s missing (it takes a few minutes). At the end you choose your password: :url', [
            'parent' => strtok((string) $application->guardian_name, ' '),
            'school' => $school->name,
            'child' => $application->first_name,
            'url' => route('schools.apply.show', [$school, $application->token]),
        ]);

        return redirect()->away('https://wa.me/'.ltrim((string) $application->whatsAppNumber(), '+').'?text='.rawurlencode($text));
    }

    /**
     * A ready-made Excel sheet: the headings, two sample rows and this
     * year's class names.
     */
    public function template(): BinaryFileResponse
    {
        $classes = $this->classNames();
        $path = sys_get_temp_dir().'/learners-sheet-'.bin2hex(random_bytes(8)).'.xlsx';

        $heading = (new Style)->withFontBold(true)->withFontColor(Color::WHITE)->withBackgroundColor('1F3A2E');
        $text = (new Style)->withFormat('@');

        $writer = new Writer;
        $writer->openToFile($path);

        $sheet = $writer->getCurrentSheet()->setName('Learners');

        foreach ([16, 16, 16, 16, 10, 14, 18, 28, 22, 24] as $i => $width) {
            $sheet->setColumnWidth($width, $i + 1);
        }

        $writer->addRow(Row::fromValuesWithStyle(array_values(LearnerSheet::HEADINGS), $heading));
        $writer->addRow(Row::fromValuesWithStyles(['Neo', '', 'Mokoena', '02/03/2015', 'F', $classes[0] ?? 'Grade 4A', '', 'Mpho Mokoena', '5812 3456', 'Mother'], [3 => $text, 6 => $text, 8 => $text]));
        $writer->addRow(Row::fromValuesWithStyles(['Thabo', 'Paul', 'Nthunya', '17/11/2013', 'M', $classes[1] ?? $classes[0] ?? 'Grade 6B', '2019014', 'Lineo Nthunya', '6212 3456', 'Grandparent'], [3 => $text, 6 => $text, 8 => $text]));

        $writer->addNewSheetAndMakeItCurrent()->setName('How to fill it');
        $writer->getCurrentSheet()->setColumnWidth(100, 1);
        $help = [
            'One learner per row. Replace the two sample rows with your learners. Keep the headings in the first row.',
            'Needed: first name, surname, class, the parent or guardian’s name and phone number.',
            'Class: as it is called on Leseli. This year’s classes: '.($classes === [] ? '(add your classes first)' : implode(', ', $classes)).'.',
            'Date of birth: day/month/year, like 02/03/2015. Gender: M or F. Both can be left empty; the parent fills them in.',
            'Admission number: leave it empty and Leseli gives the next number.',
            'Phone: local numbers like 5812 3456 are fine. Brothers and sisters with the same parent: use the same number, and the parent gets one login.',
            'Relationship: Mother, Father, Grandparent, Guardian or Other.',
            'Up to '.LearnerSheet::MAX_ROWS.' learners per file. Learners already on Leseli are left as they are, so you can upload a corrected file again.',
        ];

        foreach ($help as $line) {
            $writer->addRow(Row::fromValues([$line]));
        }

        $writer->setCurrentSheet($writer->getSheets()[0]);
        $writer->close();

        return response()->download($path, 'learners.xlsx')->deleteFileAfterSend();
    }

    /**
     * @return list<string>
     */
    private function classNames(): array
    {
        $year = AcademicYear::query()->orderByDesc('is_current')->orderByDesc('start_date')->first();

        // In grade order (Grade 2 before Grade 10), then by name.
        return $year === null ? [] : Classroom::query()
            ->where('academic_year_id', $year->id)
            ->with('gradeLevel:id,sort_order')
            ->get()
            ->sortBy([fn ($a, $b) => ($a->gradeLevel?->sort_order ?? 0) <=> ($b->gradeLevel?->sort_order ?? 0), fn ($a, $b) => strnatcasecmp($a->name, $b->name)])
            ->pluck('name')
            ->values()
            ->all();
    }
}
