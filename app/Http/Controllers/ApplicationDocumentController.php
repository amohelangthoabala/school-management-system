<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\School;
use App\Support\AdmissionForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The documents the school asks for, sent as photos or PDFs with the
 * application. The parent adds them from their private link (before or
 * after sending the form); only the school's office and that link can
 * open them. Children's documents never sit at a public address.
 */
class ApplicationDocumentController extends Controller
{
    /** Photos are made smaller on the phone first; PDFs can be bigger. */
    public const MAX_KB = 8192;

    public function store(Request $request, School $school, string $token): RedirectResponse
    {
        $application = $this->find($school, $token);
        abort_unless($application->takesDocuments(), 409);

        $documents = AdmissionForm::settings($school)['documents'];

        $data = $request->validate([
            'document' => ['required', 'string', Rule::in($documents)],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:'.self::MAX_KB],
        ], [
            'file.mimes' => __('Send a photo or a PDF.'),
            'file.max' => __('That file is too big. Take a photo of the page instead.'),
            'file.uploaded' => __('That file is too big. Take a photo of the page instead.'),
        ]);

        if ($application->uploads()->where('document', $data['document'])->count() >= ApplicationDocument::PER_DOCUMENT) {
            throw ValidationException::withMessages(['file' => __('You can add up to :n files for each document. Remove one first.', ['n' => ApplicationDocument::PER_DOCUMENT])]);
        }

        $file = $request->file('file');
        $path = $file->store("applications/{$school->id}/{$application->id}", 'local');

        if ($path === false) {
            throw ValidationException::withMessages(['file' => __('The file could not be saved. Try again.')]);
        }

        ApplicationDocument::create([
            'school_id' => $school->id,
            'application_id' => $application->id,
            'document' => $data['document'],
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName() ?: 'document', 0, 200),
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Added: :document.', ['document' => $data['document']])]);

        return back();
    }

    public function show(School $school, string $token, int $upload): StreamedResponse
    {
        return self::stream($this->upload($school, $token, $upload));
    }

    public function destroy(School $school, string $token, int $upload): RedirectResponse
    {
        $document = $this->upload($school, $token, $upload);
        abort_unless($document->application->takesDocuments(), 409);

        $document->delete();

        return back();
    }

    /**
     * Open the file in the browser, for the parent's link or the office.
     */
    public static function stream(ApplicationDocument $document): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path, $document->original_name, [
            'Content-Type' => $document->mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    private function upload(School $school, string $token, int $upload): ApplicationDocument
    {
        $application = $this->find($school, $token);

        return ApplicationDocument::withoutSchoolScope()
            ->where('application_id', $application->id)
            ->with('application')
            ->findOrFail($upload);
    }

    private function find(School $school, string $token): Application
    {
        abort_if($school->status !== 'active', 404);

        return Application::withoutSchoolScope()
            ->where('school_id', $school->id)
            ->where('token', $token)
            ->firstOrFail();
    }
}
