<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * A message from the school to parents: the whole school, or chosen
 * classes. Staff see every announcement; parents see those for the whole
 * school and for their children's classes.
 */
class Announcement extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'whole_school' => 'boolean',
            'pinned' => 'boolean',
            'emailed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (Announcement $a) {
            if ($a->attachment_path) {
                Storage::disk('local')->delete($a->attachment_path);
            }
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function classrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class);
    }

    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_reads')->withPivot('read_at');
    }

    /**
     * Announcements for these classes (and for the whole school).
     *
     * @param  iterable<int>  $classroomIds
     */
    public function scopeForClassrooms(Builder $query, iterable $classroomIds): void
    {
        $ids = collect($classroomIds)->all();

        $query->where(fn ($q) => $q
            ->where('whole_school', true)
            ->when($ids !== [], fn ($w) => $w->orWhereHas('classrooms', fn ($c) => $c->whereIn('classrooms.id', $ids))));
    }

    /**
     * What a parent sees: the whole school's and their children's classes'.
     */
    public function scopeForParent(Builder $query, Guardian $guardian): void
    {
        $query->forClassrooms(self::classroomsOf($guardian));
    }

    /**
     * The classes a parent's children are in now.
     *
     * @return Collection<int, int>
     */
    public static function classroomsOf(Guardian $guardian): Collection
    {
        return StudentEnrollment::query()
            ->whereNull('left_on')
            ->whereIn('student_id', $guardian->students()->where('status', 'active')->select('students.id'))
            ->pluck('classroom_id')
            ->unique()
            ->values();
    }

    /**
     * The parents this is for, as user ids.
     *
     * @param  bool  $emailable  only those who take messages from the school
     * @return Collection<int, int>
     */
    public function parentUserIds(bool $emailable = false): Collection
    {
        $classroomIds = $this->whole_school ? null : $this->classrooms()->pluck('classrooms.id');

        return Guardian::query()
            ->whereHas('students', fn ($s) => $s
                ->where('status', 'active')
                ->when($emailable, fn ($q) => $q->where('student_guardians.receives_notifications', true))
                ->when($classroomIds !== null, fn ($q) => $q->whereHas('enrollments', fn ($e) => $e
                    ->whereNull('left_on')
                    ->whereIn('classroom_id', $classroomIds))))
            ->pluck('user_id')
            ->unique()
            ->values();
    }

    public function hasAttachment(): bool
    {
        return $this->attachment_path !== null;
    }
}
