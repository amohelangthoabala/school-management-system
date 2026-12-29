<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Support\AdmissionForm;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
