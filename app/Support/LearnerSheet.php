<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Reads the learners a school already has from its spreadsheet (one learner
 * per row, headings in the first row). Columns are found by their heading,
 * so their order doesn't matter.
 */
class LearnerSheet
{
    public const MAX_ROWS = 1000;

    /** The headings of the ready-made sheet, in its order. */
    public const HEADINGS = [
        'first_name' => 'First name',
        'middle_name' => 'Middle name',
        'last_name' => 'Surname',
        'date_of_birth' => 'Date of birth',
        'gender' => 'Gender',
        'class' => 'Class',
        'admission_number' => 'Admission number',
        'parent_name' => 'Parent or guardian name',
        'parent_phone' => 'Parent phone number',
        'relationship' => 'Relationship to the learner',
    ];

    /** Words in a heading that tell which column it is (checked in this order). */
    private const FIND = [
        'admission_number' => ['admission', 'adm no', 'student number', 'learner number'],
        'parent_phone' => ['phone', 'number', 'cell', 'whatsapp', 'contact'],
        'relationship' => ['relationship', 'relation'],
        'parent_name' => ['parent', 'guardian', 'mother', 'father'],
        'date_of_birth' => ['birth', 'dob', 'born'],
        'middle_name' => ['middle', 'second name'],
        'last_name' => ['surname', 'last name', 'family name'],
        'first_name' => ['first name', 'first', 'name'],
        'gender' => ['gender', 'sex'],
        'class' => ['class', 'grade', 'stream', 'form'],
    ];

    /**
     * Each learner's row with its row number in the sheet (from 2).
     *
     * @return list<array{row: int, first_name: string, middle_name: string, last_name: string, date_of_birth: string, gender: string, class: string, admission_number: string, parent_name: string, parent_phone: string, relationship: string}>
     */
    public static function fromUpload(UploadedFile $file): array
    {
        $reader = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? new XlsxReader : new CsvReader;
        $reader->open($file->getRealPath() ?: $file->getPathname());

        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn ($cell) => match (true) {
                    $cell instanceof DateTimeInterface => $cell->format('Y-m-d'),
                    is_scalar($cell) => trim((string) $cell),
                    default => '',
                }, array_values($row->toArray()));

                if (count($rows) > self::MAX_ROWS + 1) {
                    break 2;
                }
            }

            break; // first sheet only
        }

        $reader->close();

        return self::fromRows($rows);
    }

    /**
     * @param  list<list<string>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function fromRows(array $rows): array
    {
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rows) ?? []);
        $columns = self::columns($header);
        $learners = [];

        foreach ($rows as $index => $row) {
            $learner = ['row' => $index + 2];

            foreach (array_keys(self::HEADINGS) as $key) {
                $learner[$key] = isset($columns[$key]) ? trim((string) ($row[$columns[$key]] ?? '')) : '';
            }

            if (implode('', array_slice($learner, 1)) === '') {
                continue; // an empty row
            }

            $learners[] = $learner;
        }

        return array_slice($learners, 0, self::MAX_ROWS);
    }

    /**
     * Which column holds what, from the headings. A "Name" column alone
     * holds the full name (first name … surname).
     *
     * @param  list<string>  $header
     * @return array<string, int>
     */
    public static function columns(array $header): array
    {
        $columns = [];

        foreach ($header as $index => $heading) {
            if ($heading === '') {
                continue;
            }

            foreach (self::FIND as $key => $words) {
                if (isset($columns[$key])) {
                    continue;
                }

                foreach ($words as $word) {
                    if (str_contains($heading, $word)) {
                        $columns[$key] = $index;

                        continue 3;
                    }
                }
            }
        }

        return $columns;
    }

    /**
     * A date as written in a sheet: 2015-03-02, 02/03/2015, 2.3.2015 or
     * 2 March 2015 (day before month). Null when it can't be read.
     */
    public static function date(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        // An Excel date that came through as a number of days.
        if (preg_match('/^\d{5}$/', $value)) {
            return Carbon::create(1899, 12, 30)->addDays((int) $value)->toDateString();
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'j/n/Y', 'j-n-Y', 'j.n.Y', 'd/m/y', 'j F Y', 'j M Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
            } catch (Throwable) {
                continue;
            }

            if ($date !== null && $date->format($format) === $value) {
                return $date->toDateString();
            }
        }

        return null;
    }

    /** "M", "Boy", "male" → male; "F", "Girl" → female. */
    public static function gender(string $value): ?string
    {
        return match (strtolower(trim($value))) {
            'm', 'male', 'boy', 'b' => 'male',
            'f', 'female', 'girl', 'g' => 'female',
            default => null,
        };
    }

    /** "Mother", "mom", "Grandmother" … to the relationship codes. */
    public static function relationship(string $value): ?string
    {
        $value = strtolower(trim($value));

        return match (true) {
            $value === '' => null,
            str_contains($value, 'grand') => 'grandparent',
            in_array($value, ['mother', 'mom', 'mum', 'mme'], true) => 'mother',
            in_array($value, ['father', 'dad', 'ntate'], true) => 'father',
            str_contains($value, 'guardian') => 'guardian',
            default => 'other',
        };
    }
}
