<?php

namespace App\Actions\People;

use App\Models\Guardian;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\Usernames;
use Illuminate\Support\Str;

/**
 * Finds or creates the guardian record for a parent at the current school.
 *
 * One person, one login: a parent who already has an account (a teacher
 * whose child joins, the owner applying for their own child, a parent at
 * another school) is recognised by their email, or by name and phone, and
 * becomes a parent here too. Otherwise a new login is created, even if the
 * phone is shared, because each guardian has their own account.
 */
class CreateGuardian
{
    public function __construct(private AddSchoolMember $addSchoolMember) {}

    /**
     * @param  array{name: string, phone: string, email?: string|null, occupation?: string|null}  $data
     */
    public function handle(array $data): Guardian
    {
        $phone = PhoneNumber::normalize($data['phone']);
        $name = trim($data['name']);
        $email = blank($data['email'] ?? null) ? null : Str::lower(trim($data['email']));

        // The same email is the same person, unless it's a shared family
        // address: then the name or the phone has to match too.
        $byEmail = $email !== null ? User::where('email', $email)->first() : null;
        $sameEmailPerson = $byEmail !== null && (Str::lower($byEmail->name) === Str::lower($name) || $byEmail->phone === $phone);

        $user = ($sameEmailPerson ? $byEmail : null)
            ?? User::query()
                ->where('phone', $phone)
                ->whereRaw('lower(name) = ?', [Str::lower($name)])
                ->first();

        if ($user === null) {
            $user = User::create([
                'name' => $name,
                'username' => self::uniqueUsername($name),
                'phone' => $phone,
                // A shared address stays with whoever has it already.
                'email' => $byEmail === null ? $email : null,
                // They set their own password later (WhatsApp invite or reset).
                'password' => Str::password(24),
            ]);
        }

        $this->addSchoolMember->handle($user, ['parent']);

        return Guardian::firstOrCreate(
            ['user_id' => $user->id],
            ['occupation' => $data['occupation'] ?? null],
        );
    }

    /**
     * "Mpho Mokoena" -> "mphom", or the next free suggestion.
     */
    public static function uniqueUsername(string $name): string
    {
        return Usernames::suggest($name, 1)[0];
    }
}
