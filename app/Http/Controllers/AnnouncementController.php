<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToSchool;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Classroom;
use App\Models\ClassSubjectTeacher;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Staff;
use App\Models\User;
use App\Notifications\AnnouncementPosted;
use App\Support\ClassPlacements;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Announcements from the school to parents.
 *
 * Admins write to the whole school or to chosen classes; teachers to the
 * classes they teach. Parents see the whole school's and their children's
 * classes' announcements, by email too, and the school sees who has read
 * each one. A WhatsApp button copies it into the school's parent groups.
 */
class AnnouncementController extends Controller
{
    use ScopesToSchool;

    public function index(Request $request): Response
    {
        $user = $request->user();

        if (! $this->isStaff($user)) {
            return $this->feed($request);
        }

        $announcements = Announcement::query()
            ->with(['author:id,name', 'classrooms:id,name'])
            ->withCount('readers')
            ->orderByDesc('pinned')
            ->latest()
            ->limit(100)
            ->get();

        return Inertia::render('announcements/index', [
            'announcements' => $announcements->map(fn (Announcement $a) => [
                ...$this->present($a, $user),
                'read_count' => $a->readers_count,
                'parent_count' => $a->parentUserIds()->count(),
                'can_edit' => $this->canEdit($user, $a),
                'whatsapp_url' => $this->whatsAppUrl($a),
            ]),
            'canPost' => $this->allowedClassroomIds($user)->isNotEmpty() || $user->hasRole('admin'),
        ]);
    }

    /**
     * A parent's announcements. Opening the page marks them as read.
     */
    private function feed(Request $request): Response
    {
        $user = $request->user();
        $guardian = Guardian::where('user_id', $user->id)->first();

        $announcements = $guardian === null ? collect() : Announcement::query()
            ->forParent($guardian)
            ->with(['author:id,name', 'classrooms:id,name'])
            ->orderByDesc('pinned')
            ->latest()
            ->limit(100)
            ->get();

        $read = DB::table('announcement_reads')
            ->where('user_id', $user->id)
            ->whereIn('announcement_id', $announcements->pluck('id'))
            ->pluck('announcement_id')
            ->all();

        $unread = $announcements->pluck('id')->diff($read);
        DB::table('announcement_reads')->insertOrIgnore($unread->map(fn ($id) => [
            'announcement_id' => $id,
            'user_id' => $user->id,
            'read_at' => now(),
        ])->values()->all());

        return Inertia::render('announcements/feed', [
            'announcements' => $announcements->map(fn (Announcement $a) => [
                ...$this->present($a, $user),
                'is_new' => ! in_array($a->id, $read, true),
            ]),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('announcements/form', [
            'announcement' => null,
            ...$this->formOptions($request->user()),
        ]);
    }

    public function edit(Request $request, Announcement $announcement): Response
    {
        abort_unless($this->canEdit($request->user(), $announcement), 403);

        return Inertia::render('announcements/form', [
            'announcement' => [
                ...$this->present($announcement->load('classrooms:id,name'), $request->user()),
                'classroom_ids' => $announcement->classrooms->pluck('id'),
            ],
            ...$this->formOptions($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $this->validated($request, $user);

        $announcement = DB::transaction(function () use ($data, $request, $user) {
            $announcement = Announcement::create([
                'author_id' => $user->id,
                'title' => $data['title'],
                'body' => $data['body'],
                'whole_school' => $data['whole_school'],
                'pinned' => $data['pinned'],
            ]);

            $announcement->classrooms()->sync($data['whole_school'] ? [] : $data['classroom_ids']);

            if ($request->hasFile('attachment')) {
                $this->attach($announcement, $request->file('attachment'));
            }

            return $announcement;
        });

        $emailed = $data['email_parents'] ? $this->email($announcement, $user) : 0;
        $whatsApped = $data['whatsapp_parents'] ? $this->queueWhatsApp($announcement, $user) : 0;

        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            $whatsApped > 0 && WhatsApp::canSend() => trans_choice('Posted. Sending it to :count parent on WhatsApp.|Posted. Sending it to :count parents on WhatsApp.', $whatsApped),
            $whatsApped > 0 => trans_choice('Posted. The WhatsApp message to :count parent goes out when WhatsApp is switched on.|Posted. The WhatsApp messages to :count parents go out when WhatsApp is switched on.', $whatsApped),
            $emailed > 0 => trans_choice('Posted. Emailing :count parent.|Posted. Emailing :count parents.', $emailed),
            default => __('Posted. Parents see it when they open Leseli.'),
        }]);
        Inertia::flash('shareUrl', $this->whatsAppUrl($announcement));

        return to_route('announcements.index');
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canEdit($user, $announcement), 403);
        $data = $this->validated($request, $user);

        DB::transaction(function () use ($announcement, $data, $request) {
            $announcement->update([
                'title' => $data['title'],
                'body' => $data['body'],
                'whole_school' => $data['whole_school'],
                'pinned' => $data['pinned'],
            ]);
            $announcement->classrooms()->sync($data['whole_school'] ? [] : $data['classroom_ids']);

            if ($request->boolean('remove_attachment') || $request->hasFile('attachment')) {
                if ($announcement->attachment_path) {
                    Storage::disk('local')->delete($announcement->attachment_path);
                }
                $announcement->update(['attachment_path' => null, 'attachment_name' => null, 'attachment_mime' => null, 'attachment_size' => null]);
            }

            if ($request->hasFile('attachment')) {
                $this->attach($announcement, $request->file('attachment'));
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Announcement saved.')]);

        return to_route('announcements.index');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless($this->canEdit($request->user(), $announcement), 403);

        $announcement->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Announcement deleted.')]);

        return to_route('announcements.index');
    }

    /**
     * The photo or PDF, for staff and for the parents it's meant for.
     */
    public function attachment(Request $request, Announcement $announcement): StreamedResponse
    {
        $user = $request->user();

        if (! $this->isStaff($user)) {
            $guardian = Guardian::where('user_id', $user->id)->first();
            abort_unless($guardian && Announcement::whereKey($announcement->id)->forParent($guardian)->exists(), 403);
        }

        abort_unless($announcement->attachment_path && Storage::disk('local')->exists($announcement->attachment_path), 404);

        return Storage::disk('local')->response($announcement->attachment_path, $announcement->attachment_name, [
            'Content-Type' => $announcement->attachment_mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    /**
     * The newest announcements for a parent, for their dashboard or a
     * child's page.
     *
     * @param  iterable<int>  $classroomIds
     * @return list<array<string, mixed>>
     */
    public static function latestFor(User $user, iterable $classroomIds, int $limit = 3): array
    {
        $announcements = Announcement::query()
            ->forClassrooms($classroomIds)
            ->with(['author:id,name', 'classrooms:id,name'])
            ->orderByDesc('pinned')
            ->latest()
            ->limit($limit)
            ->get();

        $read = DB::table('announcement_reads')->where('user_id', $user->id)
            ->whereIn('announcement_id', $announcements->pluck('id'))->pluck('announcement_id')->all();

        $self = app(self::class);

        return $announcements->map(fn (Announcement $a) => [
            ...$self->present($a, $user),
            'is_new' => ! in_array($a->id, $read, true),
        ])->values()->all();
    }

    /**
     * How many announcements a parent hasn't opened yet.
     */
    public static function unreadCount(User $user): int
    {
        $guardian = Guardian::where('user_id', $user->id)->first();

        if ($guardian === null) {
            return 0;
        }

        return Announcement::query()
            ->forParent($guardian)
            ->whereNotExists(fn ($q) => $q->from('announcement_reads')
                ->whereColumn('announcement_reads.announcement_id', 'announcements.id')
                ->where('announcement_reads.user_id', $user->id))
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Announcement $a, User $user): array
    {
        return [
            'id' => $a->id,
            'title' => $a->title,
            'body' => $a->body,
            'pinned' => $a->pinned,
            'whole_school' => $a->whole_school,
            'audience' => $a->whole_school ? __('Whole school') : $a->classrooms->pluck('name')->sort(SORT_NATURAL)->implode(', '),
            'author' => $a->author?->name,
            'posted_at' => $a->created_at->toIso8601String(),
            'edited' => $a->updated_at->gt($a->created_at->addMinute()),
            'attachment' => $a->attachment_path ? [
                'name' => $a->attachment_name,
                'is_image' => str_starts_with((string) $a->attachment_mime, 'image/'),
                'url' => route('announcements.attachment', $a),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, User $user): array
    {
        $isAdmin = $user->hasRole('admin');
        $allowed = $this->allowedClassroomIds($user);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'whole_school' => ['boolean'],
            'classroom_ids' => ['array'],
            'classroom_ids.*' => ['integer'],
            'pinned' => ['boolean'],
            'email_parents' => ['boolean'],
            'whatsapp_parents' => ['boolean'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
        ], [
            'attachment.mimes' => __('Add a photo or a PDF.'),
            'attachment.max' => __('That file is too big (8 MB at most).'),
        ]);

        $data['whole_school'] = $isAdmin && $request->boolean('whole_school');
        $data['pinned'] = $isAdmin && $request->boolean('pinned');
        $data['email_parents'] = $request->boolean('email_parents');
        $data['whatsapp_parents'] = $request->boolean('whatsapp_parents');
        $data['classroom_ids'] = collect($data['classroom_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values()->all();

        if (! $data['whole_school']) {
            if ($data['classroom_ids'] === []) {
                throw ValidationException::withMessages(['classroom_ids' => $isAdmin
                    ? __('Choose the whole school, or at least one class.')
                    : __('Choose at least one of your classes.')]);
            }

            if (array_diff($data['classroom_ids'], $allowed->all()) !== []) {
                throw ValidationException::withMessages(['classroom_ids' => __('You can only write to the classes you teach.')]);
            }
        }

        return $data;
    }

    private function attach(Announcement $announcement, UploadedFile $file): void
    {
        $path = $file->store("announcements/{$announcement->school_id}", 'local');

        if ($path === false) {
            throw ValidationException::withMessages(['attachment' => __('The file could not be saved. Try again.')]);
        }

        $announcement->update([
            'attachment_path' => $path,
            'attachment_name' => mb_substr($file->getClientOriginalName() ?: 'attachment', 0, 200),
            'attachment_mime' => $file->getMimeType() ?? 'application/octet-stream',
            'attachment_size' => $file->getSize(),
        ]);
    }

    /**
     * Queue an email to every parent it's for who has an email address and
     * takes the school's messages.
     */
    private function email(Announcement $announcement, User $author): int
    {
        $parents = User::query()
            ->whereIn('id', $announcement->parentUserIds(emailable: true))
            ->whereNotNull('email')
            ->whereKeyNot($author->id)
            ->get();

        if ($parents->isEmpty()) {
            return 0;
        }

        Notification::send($parents, new AnnouncementPosted($announcement, School::findOrFail($announcement->school_id)));
        $announcement->forceFill(['emailed_at' => now()])->saveQuietly();

        return $parents->count();
    }

    /**
     * A WhatsApp message to every parent it's for who takes the school's
     * messages (in the outbox until WhatsApp is switched on).
     */
    private function queueWhatsApp(Announcement $announcement, User $author): int
    {
        $school = School::findOrFail($announcement->school_id);
        $link = route('announcements.index');

        return User::query()
            ->whereIn('id', $announcement->parentUserIds(emailable: true))
            ->whereKeyNot($author->id)
            ->get()
            ->filter(fn (User $parent) => WhatsApp::queue($parent, 'announcement', [$school->name, $announcement->title, $link], $school->id, $announcement) !== null)
            ->count();
    }

    /**
     * The text for the school's WhatsApp groups.
     */
    private function whatsAppUrl(Announcement $a): string
    {
        $school = School::find($a->school_id);
        $text = "*{$a->title}*\n\n{$a->body}\n\n— {$school?->name}".($a->attachment_path ? "\n".__('(With an attachment: see it on Leseli.)') : '')."\n".route('announcements.index');

        return 'https://wa.me/?text='.rawurlencode(Str::limit($text, 3500));
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(User $user): array
    {
        $isAdmin = $user->hasRole('admin');
        $allowed = $this->allowedClassroomIds($user);

        $grades = collect(ClassPlacements::grades())
            ->map(fn ($g) => [
                'id' => $g['id'],
                'name' => $g['name'],
                'classes' => collect($g['classes'])
                    ->filter(fn ($c) => $isAdmin || $allowed->contains($c['id']))
                    ->map(fn ($c) => ['id' => $c['id'], 'name' => $c['name'], 'learners' => $c['learners']])
                    ->values()->all(),
            ])
            ->filter(fn ($g) => $g['classes'] !== [])
            ->values();

        return [
            'grades' => $grades,
            'isAdmin' => $isAdmin,
        ];
    }

    /**
     * The classes this year a person may write to: all of them for an
     * admin, the ones they teach for a teacher.
     *
     * @return Collection<int, int>
     */
    private function allowedClassroomIds(User $user): Collection
    {
        $year = AcademicYear::query()->orderByDesc('is_current')->orderByDesc('start_date')->first();

        if ($year === null) {
            return collect();
        }

        $classes = Classroom::where('academic_year_id', $year->id);

        if (! $user->hasRole('admin')) {
            $staff = Staff::where('user_id', $user->id)->first();

            if ($staff === null) {
                return collect();
            }

            $classes->where(fn ($q) => $q
                ->where('class_teacher_id', $staff->id)
                ->orWhereIn('id', ClassSubjectTeacher::where('staff_id', $staff->id)->select('classroom_id')));
        }

        return $classes->pluck('id')->map(fn ($id) => (int) $id);
    }

    private function isStaff(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'teacher']);
    }

    private function canEdit(User $user, Announcement $announcement): bool
    {
        return $user->hasRole('admin') || ($user->hasRole('teacher') && $announcement->author_id === $user->id);
    }
}
