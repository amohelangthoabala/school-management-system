<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\SignInLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResetLinkCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_makes_a_link_that_sets_a_new_password(): void
    {
        $school = School::create(['name' => 'Sunrise Combined']);
        $user = User::factory()->create(['username' => 'thabo', 'last_login_at' => now()]);
        $user->schools()->attach($school->id, ['status' => 'active', 'joined_at' => now()]);

        $this->artisan('leseli:reset-link', ['login' => 'Thabo'])
            ->expectsOutputToContain('/welcome/')
            ->assertSuccessful();

        $link = SignInLink::withoutSchoolScope()->where('user_id', $user->id)->sole();
        $this->assertSame($school->id, $link->school_id);

        $this->post(route('sign-in-links.store', $link->token), ['password' => 'a-new-Password-123', 'password_confirmation' => 'a-new-Password-123'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_it_says_when_nobody_matches(): void
    {
        $this->artisan('leseli:reset-link', ['login' => 'nobody'])
            ->expectsOutputToContain('No account found')
            ->assertFailed();
    }
}
