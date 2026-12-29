<?php

namespace Tests\Feature;

use App\Actions\People\AddSchoolMember;
use App\Http\Middleware\SetCurrentSchool;
use App\Models\User;
use App\Support\SchoolTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesSchools;
use Tests\TestCase;

class SchoolBrandingTest extends TestCase
{
    use CreatesSchools, RefreshDatabase;

    public function test_the_admin_sets_the_school_colours_and_logo(): void
    {
        Storage::fake('public');
        [$school, $admin] = $this->schoolWithAdmin();

        $this->actingAs($admin)->get(route('setup.branding'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('setup/branding')
                ->where('branding.brand_color', null)
                ->where('defaults.brand', SchoolTheme::DEFAULT_BRAND)
                ->where('theme', null));

        $this->post(route('setup.branding.update'), [
            'brand_color' => '#1A9B47',
            'accent_color' => '#e9b949',
            'logo' => UploadedFile::fake()->image('crest.png', 200, 200),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $school->refresh();
        $this->assertSame('#1a9b47', $school->brand_color);
        $this->assertSame('#e9b949', $school->accent_color);
        Storage::disk('public')->assertExists($school->logo_path);

        // Every page in the school now carries the colours.
        $this->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('theme.brand', '#1a9b47')
                ->where('theme.css', fn (string $css) => str_contains($css, '--brand:#1a9b47') && str_contains($css, '--highlight:#e9b949')))
            ->assertSee('<style id="school-theme">html:root{--brand:#1a9b47', false);

        // Back to Leseli's colours.
        $this->post(route('setup.branding.update'), ['brand_color' => '', 'accent_color' => ''])->assertSessionHasNoErrors();
        $this->assertNull($school->fresh()->brand_color);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('theme', null));
    }

    public function test_only_real_colours_are_accepted(): void
    {
        [$school, $admin] = $this->schoolWithAdmin();

        $this->actingAs($admin)->post(route('setup.branding.update'), [
            'brand_color' => 'red;}body{display:none',
            'accent_color' => '#12345',
        ])->assertSessionHasErrors(['brand_color', 'accent_color']);

        $this->assertNull($school->fresh()->brand_color);
    }

    public function test_only_admins_change_the_look(): void
    {
        [$school] = $this->schoolWithAdmin();
        $this->inSchool($school);
        $teacher = User::factory()->create();
        app(AddSchoolMember::class)->handle($teacher, ['teacher']);

        $this->actingAs($teacher)->get(route('setup.branding'))->assertForbidden();
        $this->post(route('setup.branding.update'), ['brand_color' => '#000000'])->assertForbidden();
    }

    public function test_public_pages_show_their_own_schools_colours(): void
    {
        [$calvary] = $this->schoolWithAdmin('Calvary English Medium');
        $calvary->forceFill(['brand_color' => '#1a9b47'])->save();
        [$morija, $morijaAdmin] = $this->schoolWithAdmin('Morija Primary');
        $morija->forceFill(['brand_color' => '#8b1e3f'])->save();

        // A visitor on Calvary's sign-in page sees Calvary's colours...
        auth()->logout();
        $this->get(route('schools.login', $calvary))
            ->assertInertia(fn (Assert $page) => $page->where('theme.brand', '#1a9b47'));
        $this->get(route('schools.apply', $calvary))
            ->assertInertia(fn (Assert $page) => $page->where('theme.brand', '#1a9b47'));

        // ...and Morija's staff see Morija's inside the app.
        $this->withSession([SetCurrentSchool::SESSION_KEY => $morija->id])
            ->actingAs($morijaAdmin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('theme.brand', '#8b1e3f'));
    }

    public function test_light_colours_get_a_readable_shade_for_buttons_and_links(): void
    {
        // A dark green is readable as it is.
        $this->assertSame('#1a7a3a', SchoolTheme::readable('#1a7a3a', '#ffffff'));

        // Yellow is not: a deeper shade is used, and it reads on white.
        $shade = SchoolTheme::readable('#f4d03f', '#ffffff');
        $this->assertNotSame('#f4d03f', $shade);
        $this->assertGreaterThanOrEqual(4.5, SchoolTheme::contrast($shade, '#ffffff'));

        // In dark mode the shade goes lighter instead.
        $dark = SchoolTheme::readable('#1e3a5f', '#1b2132');
        $this->assertGreaterThanOrEqual(4.5, SchoolTheme::contrast($dark, '#1b2132'));

        // Text on a highlight: dark on yellow, white on maroon.
        $this->assertSame('#1d2536', SchoolTheme::textOn('#e9b949'));
        $this->assertSame('#ffffff', SchoolTheme::textOn('#8b1e3f'));
    }

    public function test_buttons_use_the_main_colour_without_a_usable_highlight(): void
    {
        // Green and no highlight, or green and white: green buttons, not Leseli's yellow.
        $this->assertStringContainsString('--highlight:#1a7a3a;--highlight-foreground:#ffffff', SchoolTheme::css('#1a7a3a', null));
        $this->assertStringContainsString('--highlight:#1a7a3a;--highlight-foreground:#ffffff', SchoolTheme::css('#1a7a3a', '#ffffff'));

        // A real highlight colour is kept.
        $this->assertStringContainsString('--highlight:#e9b949', SchoolTheme::css('#1a7a3a', '#e9b949'));
    }

    public function test_a_new_school_picks_its_colours_in_the_first_setup_step(): void
    {
        [$school, $admin] = $this->schoolWithAdmin();

        $this->actingAs($admin)->get(route('setup.journey'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('school.brand_color', null)
                ->where('themeDefaults.accent', SchoolTheme::DEFAULT_ACCENT));

        $this->post(route('setup.journey.school'), [
            'name' => $school->name,
            'levels' => ['primary'],
            'brand_color' => '#8B1E3F',
            'accent_color' => 'gold',
        ])->assertSessionHasErrors('accent_color');

        $this->post(route('setup.journey.school'), [
            'name' => $school->name,
            'levels' => ['primary'],
            'brand_color' => '#8B1E3F',
            'accent_color' => '',
        ])->assertSessionHasNoErrors();

        $this->assertSame('#8b1e3f', $school->fresh()->brand_color);
        $this->assertNull($school->fresh()->accent_color);
    }

    public function test_logo_links_work_on_any_address(): void
    {
        [$school] = $this->schoolWithAdmin();
        $school->forceFill(['logo_path' => 'schools/1/crest.png'])->save();

        // A path, so it loads over the IP, http or https, on any port.
        $this->assertSame('/storage/schools/1/crest.png', $school->logo_url);
    }

    public function test_the_school_page_tells_admins_why_parents_cannot_apply(): void
    {
        [$school, $admin] = $this->schoolWithAdmin();

        $this->get(route('schools.public', $school))
            ->assertInertia(fn (Assert $page) => $page->where('page.applications_open', false)->where('ownerNote', null));

        $this->actingAs($admin)->get(route('schools.public', $school))
            ->assertInertia(fn (Assert $page) => $page->where('ownerNote', 'not_verified'));

        $school->forceFill(['verified_at' => now()])->save();
        $this->get(route('schools.public', $school))
            ->assertInertia(fn (Assert $page) => $page->where('ownerNote', 'not_published'));

        $school->forceFill(['published_at' => now(), 'accepts_applications' => false])->save();
        $this->get(route('schools.public', $school))
            ->assertInertia(fn (Assert $page) => $page->where('ownerNote', 'switched_off'));

        $school->forceFill(['accepts_applications' => true])->save();
        $this->get(route('schools.public', $school))
            ->assertInertia(fn (Assert $page) => $page->where('page.applications_open', true)->where('ownerNote', null));

        // Other people signed in never see the note.
        $parent = User::factory()->create();
        $school->forceFill(['accepts_applications' => false])->save();
        $this->actingAs($parent)->get(route('schools.public', $school))
            ->assertInertia(fn (Assert $page) => $page->where('ownerNote', null));
    }
}
