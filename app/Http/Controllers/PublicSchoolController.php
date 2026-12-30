<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetCurrentSchool;
use App\Models\School;
use App\Support\Constants;
use App\Support\CurrentSchool;
use App\Support\Fees;
use App\Support\LinkPreview;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

/**
 * Each school's own page (/s/{slug}) and its branded sign-in for parents
 * and staff. Details appear only once the platform team has verified the
 * school; until then the page shows just the name and the sign-in button.
 */
class PublicSchoolController extends Controller
{
    public function show(Request $request, School $school): Response
    {
        abort_if($school->status !== 'active', 404);

        $public = $school->isPublic();
        $labels = Constants::options('school_levels');

        return Inertia::render('public/school', [
            'preview' => LinkPreview::forSchool($school, description: $public && $school->about ? Str::limit($school->about, 160) : null),
            'page' => [
                'name' => $school->name,
                'slug' => $school->slug,
                'logo_url' => $school->logo_url,
                'is_public' => $public,
                'levels' => array_map(fn ($l) => $labels[$l] ?? $l, $school->levels ?? []),
                'about' => $public ? $school->about : null,
                'phone' => $public ? $school->phone : null,
                'email' => $public ? $school->email : null,
                'address' => $public ? $school->address : null,
                'country' => $public ? $school->country : null,
                'applications_open' => PublicApplicationController::isOpen($school),
                'window' => $public ? PublicApplicationController::window($school) : null,
                // So parents know the registration fee before they apply.
                'joining' => $public ? app(CurrentSchool::class)->runAs($school->id, fn () => Fees::joiningSummary()) : null,
            ],
            'ownerNote' => $this->ownerNote($request, $school),
        ]);
    }

    /**
     * Why parents can't apply yet, for the school's own admins only.
     * Visitors just see that the page isn't public.
     */
    private function ownerNote(Request $request, School $school): ?string
    {
        $user = $request->user();

        if (! $user || PublicApplicationController::isOpen($school) || ! $user->schools()->whereKey($school->id)->exists()) {
            return null;
        }

        $isAdmin = app(CurrentSchool::class)->runAs($school->id, function () use ($user) {
            $user->unsetRelation('roles');

            return $user->hasRole('admin');
        });
        $user->unsetRelation('roles');

        if (! $isAdmin) {
            return null;
        }

        return match (true) {
            ! $school->isVerified() => 'not_verified',
            ! $school->isPublic() => 'not_published',
            default => $school->applicationsState(), // switched_off, not_yet or closed
        };
    }

    public function login(Request $request, School $school): Response
    {
        abort_if($school->status !== 'active', 404);

        // After signing in, open this school (if they belong to it).
        $request->session()->put(SetCurrentSchool::SESSION_KEY, $school->id);

        return Inertia::render('auth/login', [
            'preview' => LinkPreview::forSchool($school, __('Sign in to :school', ['school' => $school->name]), __('Parents and staff of :school sign in here.', ['school' => $school->name])),
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'brand' => [
                'name' => $school->name,
                'logo_url' => $school->logo_url,
                'slug' => $school->slug,
                'applications_open' => PublicApplicationController::isOpen($school),
            ],
        ]);
    }
}
