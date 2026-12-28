<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Concerns\ScopesToSchool;
use App\Http\Controllers\Controller;
use App\Http\Controllers\OnboardingController;
use App\Models\School;
use App\Support\SchoolTheme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The school's logo and colours. They show on its public page and forms,
 * across the app for its staff and parents, and on everything it prints.
 */
class BrandingController extends Controller
{
    use ScopesToSchool;

    public function show(): Response
    {
        $school = School::query()->findOrFail($this->schoolId());

        return Inertia::render('setup/branding', [
            'branding' => [
                'name' => $school->name,
                'logo_url' => $school->logo_url,
                'brand_color' => $school->brand_color,
                'accent_color' => $school->accent_color,
            ],
            'defaults' => [
                'brand' => SchoolTheme::DEFAULT_BRAND,
                'accent' => SchoolTheme::DEFAULT_ACCENT,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'brand_color' => ['nullable', 'regex:'.SchoolTheme::HEX],
            'accent_color' => ['nullable', 'regex:'.SchoolTheme::HEX],
            'logo' => OnboardingController::logoRules(),
        ], [
            'brand_color.regex' => __('Choose a colour, like #1a9b47.'),
            'accent_color.regex' => __('Choose a colour, like #e9b949.'),
        ]);

        $school = School::query()->findOrFail($this->schoolId());
        $school->brand_color = isset($data['brand_color']) ? strtolower($data['brand_color']) : null;
        $school->accent_color = isset($data['accent_color']) ? strtolower($data['accent_color']) : null;

        if ($request->hasFile('logo')) {
            $school->logo_path = OnboardingController::storeLogo($request->file('logo'), $school);
        }

        $school->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your school’s look is saved.')]);

        return back();
    }
}
