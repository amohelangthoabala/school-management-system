<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Username suggestions from a person's name: "Amohelang Thoabala" gives
 * amohelangt, amohelang, amohelang.thoabala… with a number added when
 * every one of them is taken. Usernames always start with a letter so
 * they can never be mistaken for a phone number at login.
 */
class Usernames
{
    public const PATTERN = '/^[a-z][a-z0-9_.]{2,29}$/';

    public static function isValid(string $username): bool
    {
        return (bool) preg_match(self::PATTERN, strtolower(trim($username)));
    }

    public static function isTaken(string $username): bool
    {
        return User::where('username', strtolower(trim($username)))->exists();
    }

    /**
     * Up to $count free usernames for this name, best first.
     *
     * @return list<string>
     */
    public static function suggest(string $name, int $count = 3): array
    {
        $words = Str::of(Str::ascii($name))->lower()->replaceMatches('/[^a-z ]/', '')->squish()->explode(' ')->filter()->values();
        $first = substr((string) ($words->first() ?? ''), 0, 20);
        $last = substr((string) ($words->count() > 1 ? $words->last() : ''), 0, 20);

        if (strlen($first) < 2) {
            $first = 'user';
        }

        $candidates = collect([
            $last !== '' ? $first.$last[0] : null,
            $first,
            $last !== '' ? "{$first}.{$last}" : null,
            $last !== '' ? $first.$last : null,
        ])->filter(fn ($c) => $c !== null && self::isValid($c))->unique()->values();

        $taken = User::whereIn('username', $candidates)->pluck('username')->all();
        $free = $candidates->reject(fn ($c) => in_array($c, $taken, true))->values()->all();

        // Then the short form with a number: amohelangt2, amohelangt3…
        $base = $candidates->first() ?? $first;

        for ($n = 2; count($free) < $count && $n < 200; $n++) {
            if (! self::isTaken($base.$n)) {
                $free[] = $base.$n;
            }
        }

        return array_slice($free, 0, $count);
    }
}
