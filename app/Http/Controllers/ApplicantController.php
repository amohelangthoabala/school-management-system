<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Support\AdmissionForm;
use App\Support\Constants;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A parent's own applications, at any school, once they've signed in: what
 * each school decided, and the way back to each one to add documents. A
 * parent whose child isn't at a school yet lands here after signing in.
 */
class ApplicantController extends Controller
{
    public function index(Request $request): Response
    {
        $applications = Application::withoutSchoolScope()
            ->where('user_id', $request->user()->id)
            ->with(['school', 'uploads:id,application_id,document'])
            ->latest('submitted_at')
            ->get();

        return Inertia::render('public/my-applications', [
            'name' => $request->user()->name,
            'hasSchool' => $request->user()->activeSchoolIds() !== [],
            'applications' => $applications->map(function (Application $a) {
                $documents = AdmissionForm::settings($a->school)['documents'];

                return [
                    'id' => $a->id,
                    'reference' => $a->reference,
                    'child' => $a->full_name,
                    'school' => ['name' => $a->school->name, 'logo_url' => $a->school->logo_url],
                    'status' => $a->status,
                    'status_label' => $a->status === 'pending' ? __('Sent') : Constants::label('application_status', $a->status),
                    'submitted_at' => $a->submitted_at?->toIso8601String(),
                    'decided_at' => $a->decided_at?->toIso8601String(),
                    'documents_total' => count($documents),
                    'documents_added' => count(array_intersect($documents, $a->uploads->pluck('document')->all())),
                    'url' => route('schools.apply.show', [$a->school, $a->token]),
                    'child_url' => $a->status === 'accepted' && $a->student_id ? route('children.show', $a->student_id) : null,
                ];
            }),
        ]);
    }
}
