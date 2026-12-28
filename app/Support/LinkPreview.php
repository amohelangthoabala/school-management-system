<?php

namespace App\Support;

use App\Models\School;

/**
 * What WhatsApp, Facebook and others show when someone pastes a link: a
 * school's own pages show the school's name and logo, everything else
 * shows Leseli's (the defaults in app.blade.php).
 */
class LinkPreview
{
    /**
     * @return array{title: string, description: string, image: string|null}
     */
    public static function forSchool(School $school, ?string $title = null, ?string $description = null): array
    {
        return [
            'title' => $title ?? $school->name,
            'description' => $description ?? __('Find out about :school and apply for a place online.', ['school' => $school->name]),
            // Chat apps need a full address, not /storage/….
            'image' => $school->logo_url ? url($school->logo_url) : null,
        ];
    }
}
