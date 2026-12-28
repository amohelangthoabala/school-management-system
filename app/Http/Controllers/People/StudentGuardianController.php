<?php

namespace App\Http\Controllers\People;

use App\Actions\People\CreateGuardian;
use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\School;
use App\Models\SignInLink;
use App\Models\Student;
use App\Support\Constants;
use App\Support\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StudentGuardianController extends Controller
{
    public function store(Request $request, Student $student, CreateGuardian $createGuardian): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'relationship' => ['nullable', Constants::rule('guardian_relationship')],
            'is_primary_contact' => ['boolean'],
            'can_pickup' => ['boolean'],
        ]);

        $guardian = $createGuardian->handle($data);
        StudentController::link($student, $guardian, $data, $student->guardians()->doesntExist());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Guardian added.')]);

        return back();
    }

    public function update(Request $request, Student $student, Guardian $guardian): RedirectResponse
    {
        abort_unless($student->guardians()->whereKey($guardian->id)->exists(), 404);

        $data = $request->validate([
            'relationship' => ['nullable', Constants::rule('guardian_relationship')],
            'is_primary_contact' => ['boolean'],
            'can_pickup' => ['boolean'],
            'receives_notifications' => ['boolean'],
        ]);

        StudentController::link($student, $guardian, $data);

        return back();
    }

    public function destroy(Student $student, Guardian $guardian): RedirectResponse
    {
        $student->guardians()->detach($guardian->id);

        return back();
    }

    /**
     * A new sign-in link for this parent, to send on WhatsApp or by SMS.
     * It lets them choose a password, the first time or after forgetting it.
     */
    public function signInLink(Request $request, Student $student, Guardian $guardian): RedirectResponse
    {
        abort_unless($student->guardians()->whereKey($guardian->id)->exists(), 404);

        $school = School::findOrFail(app(CurrentSchool::class)->id());
        $user = $guardian->user;
        $link = SignInLink::issue($user, $school->id, $request->user()->id);
        $first = strtok($user->name, ' ');

        $text = __('Dumela :parent. Here is your link to sign in to :school on Leseli and see :child’s reports and school messages. Choose your password here (it works for :days days): :url', [
            'parent' => $first,
            'school' => $school->name,
            'child' => $student->first_name,
            'days' => SignInLink::DAYS_VALID,
            'url' => $link->url(),
        ]);
        $whatsapp = $guardian->whatsAppNumber();

        Inertia::flash('signInLink', [
            'guardian_id' => $guardian->id,
            'url' => $link->url(),
            'message' => $text,
            'whatsapp_url' => $whatsapp ? 'https://wa.me/'.ltrim($whatsapp, '+').'?text='.rawurlencode($text) : null,
        ]);

        return back();
    }
}
