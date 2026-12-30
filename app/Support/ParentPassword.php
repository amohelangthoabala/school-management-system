<?php

namespace App\Support;

use App\Models\User;

/**
 * A password Leseli makes for a parent: a Sesotho word and four digits,
 * like "Pula-4827". Easy to read out and type on a phone, and not
 * something anyone could work out from the child's name or number.
 */
class ParentPassword
{
    private const WORDS = [
        'Pula', 'Tau', 'Khomo', 'Noka', 'Thaba', 'Naledi', 'Khoeli', 'Moru',
        'Letsatsi', 'Lehlaka', 'Nonyana', 'Tlou', 'Phiri', 'Pere', 'Poho', 'Kgomo',
        'Lebese', 'Lehapu', 'Mohope', 'Khotso', 'Leru', 'Sefate', 'Lejoe', 'Mollo',
    ];

    public static function make(): string
    {
        return self::WORDS[random_int(0, count(self::WORDS) - 1)].'-'.random_int(1000, 9999);
    }

    /**
     * Give the parent a new password and return it, to show once.
     */
    public static function issue(User $user): string
    {
        $password = self::make();
        $user->forceFill(['password' => $password])->save();

        return $password;
    }

    /**
     * What the parent's screen shows once (flashed as "signIn").
     *
     * @return array{phone: string, username: string|null, password: string, whatsapp_url: string|null}
     */
    public static function card(User $user, string $password): array
    {
        $digits = ltrim((string) $user->phone, '+');
        $text = __('My Leseli sign-in: phone :phone, password :password. Sign in at :url', [
            'phone' => PhoneNumber::display($user->phone),
            'password' => $password,
            'url' => route('login'),
        ]);

        return [
            'phone' => PhoneNumber::display($user->phone),
            'username' => $user->username,
            'password' => $password,
            // Opens their own chat, so the password is kept in WhatsApp.
            'whatsapp_url' => $digits !== '' ? 'https://wa.me/'.$digits.'?text='.rawurlencode($text) : null,
        ];
    }
}
