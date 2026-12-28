<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Http\Middleware\SetCurrentSchool;
use App\Models\School;
use App\Models\SignInLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A parent opens the link their school sent and chooses a password. After
 * that they sign in with their phone number (or username) and password.
 */
class SignInLinkController extends Controller
{
    use PasswordValidationRules;

    public function show(string $token): Response
    {
        $link = SignInLink::findByToken($token);
        $school = $link ? School::find($link->school_id) : null;

        if ($link === null || $school === null || ! $link->isUsable()) {
            return Inertia::render('invite/sign-in', [
                'status' => 'expired',
                'school' => $school ? ['name' => $school->name, 'logo_url' => $school->logo_url, 'slug' => $school->slug, 'phone' => $school->phone] : null,
                'person' => null,
            ]);
        }

        $user = $link->user;

        return Inertia::render('invite/sign-in', [
            'status' => 'ready',
            'school' => ['name' => $school->name, 'logo_url' => $school->logo_url, 'slug' => $school->slug, 'phone' => $school->phone],
            'person' => [
                'token' => $token,
                'first_name' => strtok($user->name, ' '),
                'phone' => $user->phone,
                'username' => $user->username,
                'returning' => $user->last_login_at !== null,
            ],
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $link = SignInLink::findByToken($token);
        abort_if($link === null || ! $link->isUsable(), 410, 'This link has expired. Ask the school for a new one.');

        $data = $request->validate(['password' => $this->passwordRules()]);
        $user = $link->user;

        // The link reached them on this number, so the number is theirs.
        $user->forceFill([
            'password' => $data['password'],
            'phone_verified_at' => $user->phone_verified_at ?? now(),
        ])->save();
        $link->update(['used_at' => now()]);

        if (Auth::check() && Auth::id() !== $user->id) {
            Auth::logout();
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $request->session()->put(SetCurrentSchool::SESSION_KEY, $link->school_id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('You’re signed in. Next time, use your phone number and this password.')]);

        return redirect()->route('dashboard');
    }
}
