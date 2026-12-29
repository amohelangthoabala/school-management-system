<?php

namespace App\Actions\Admissions;

use App\Actions\People\CreateGuardian;
use App\Models\Application;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The parent's account, made (or found) when they send an application, so
 * they can sign in to follow it, add documents and later see their child.
 *
 * Someone already signed in sends it as themselves. Someone with an account
 * (matched as CreateGuardian matches people: email, or name and phone) signs in with
 * their password. Anyone else chooses a password and gets a new account,
 * with no school until a child is admitted.
 */
class ApplicantAccount
{
    /**
     * What the send form asks: nothing, their password, or a new one.
     *
     * @return array{state: 'signed_in'|'existing'|'new', name?: string, phone?: string|null}
     */
    public function state(Application $application): array
    {
        if (Auth::check()) {
            return ['state' => 'signed_in', 'name' => Auth::user()->name];
        }

        $existing = $this->existing($application);

        return $existing !== null
            ? ['state' => 'existing', 'phone' => $existing->phone]
            : ['state' => 'new', 'phone' => PhoneNumber::normalize($application->guardian_phone)];
    }

    public function existing(Application $application): ?User
    {
        return CreateGuardian::findPerson($application->guardian_name, PhoneNumber::normalize($application->guardian_phone), $application->guardian_email);
    }

    /**
     * The account for this application, signed in on this phone.
     *
     * @param  string|null  $password  validated by the caller (new accounts)
     *                                 or checked here (existing ones)
     */
    public function attach(Application $application, ?string $password): User
    {
        $user = Auth::user() ?? $this->existing($application);

        if ($user !== null && ! Auth::check()) {
            if ($password === null || ! Hash::check($password, $user->password)) {
                throw ValidationException::withMessages(['password' => __('That isn’t the password for this account. Try again, or use “Forgot your password?”.')]);
            }
        }

        if ($user === null) {
            $email = Str::lower(trim((string) $application->guardian_email)) ?: null;

            $user = User::create([
                'name' => trim($application->guardian_name),
                'username' => CreateGuardian::uniqueUsername($application->guardian_name),
                'phone' => PhoneNumber::normalize($application->guardian_phone),
                'email' => $email !== null && ! User::where('email', $email)->exists() ? $email : null,
                'password' => $password,
            ]);
        }

        $application->user_id = $user->id;

        if (! Auth::check()) {
            Auth::login($user, remember: true);
            request()->session()->regenerate();
        }

        return $user;
    }
}
