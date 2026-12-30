<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Support\AdmissionForm;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A parent's application for their child, sent from the school's public
 * page. Accepting it admits the child (see ApplicationController).
 */
class Application extends Model
{
    use BelongsToSchool;

    /** Statuses of an imported learner's record (see isExisting). */
    public const EXISTING = ['update', 'checked'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'decided_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reminded_at' => 'datetime',
            'details' => 'array',
            'documents_received' => 'array',
            'documents_requested_at' => 'datetime',
        ];
    }

    /**
     * A short code the parent can quote, e.g. "AP-7K4QX".
     */
    public static function newReference(): string
    {
        do {
            $reference = 'AP-'.Str::upper(Str::random(5));
        } while (static::withoutSchoolScope()->where('reference', $reference)->exists() || preg_match('/[O0I1]/', substr($reference, 3)));

        return $reference;
    }

    /** The parent's account, from when they sent the application. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class)->orderBy('id');
    }

    /**
     * The parent can add documents until the school decides, and after an
     * acceptance too (the school may still be waiting for some).
     */
    public function takesDocuments(): bool
    {
        return in_array($this->status, ['draft', 'pending', 'documents', 'accepted'], true);
    }

    /**
     * The parent's link to check a learner's details: for a learner the
     * office added from a spreadsheet or the paper register.
     */
    public static function forExistingLearner(Student $student, ?Classroom $classroom, Guardian $guardian, ?string $relationship): self
    {
        $application = static::create([
            'school_id' => $student->school_id,
            'reference' => static::newReference(),
            'token' => Str::random(40),
            'status' => 'update',
            'student_id' => $student->id,
            'first_name' => $student->first_name,
            'middle_name' => $student->middle_name,
            'last_name' => $student->last_name,
            'date_of_birth' => $student->date_of_birth,
            'gender' => $student->gender,
            'grade_level_id' => $classroom?->grade_level_id,
            'guardian_name' => $guardian->user->name,
            'guardian_phone' => $guardian->user->phone,
            'guardian_relationship' => $relationship,
            'details' => ['_parent_user_id' => $guardian->user_id],
            'decided_at' => now(),
        ]);

        // The parent's link, on WhatsApp once sending is switched on.
        $school = School::withoutGlobalScopes()->find($student->school_id);
        WhatsApp::queue($guardian->user, 'check_details', [
            strtok(trim($guardian->user->name), ' ') ?: $guardian->user->name,
            $school->name,
            $student->first_name,
            route('schools.apply.show', [$school, $application->token]),
        ], $school->id, $application);

        return $application;
    }

    /**
     * Sent and waiting for the school's decision (new, or waiting for
     * documents).
     */
    public function isUndecided(): bool
    {
        return in_array($this->status, ['pending', 'documents'], true);
    }

    /**
     * A learner who was already at the school when it joined Leseli: the
     * office imported them, and the parent checks their details from this
     * link ("update" until they send it, then "checked"). These never show
     * among the applications.
     */
    public function isExisting(): bool
    {
        return in_array($this->status, self::EXISTING, true);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => collect([$this->first_name, $this->middle_name, $this->last_name])->filter()->implode(' '));
    }

    /**
     * @return BelongsTo<GradeLevel, $this>
     */
    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * The number to message the parent on WhatsApp, or null when they didn't
     * tick WhatsApp for it. Older applications didn't ask, so their main
     * number is used.
     */
    public function whatsAppNumber(): ?string
    {
        $reach = $this->details['guardian_reach'] ?? null;

        return $reach === null || in_array('whatsapp', AdmissionForm::channels($reach), true) ? $this->guardian_phone : null;
    }
}
