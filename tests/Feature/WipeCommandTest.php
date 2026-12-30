<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WipeCommandTest extends TestCase
{
    use DatabaseMigrations;

    public function test_nothing_is_deleted_without_typing_wipe(): void
    {
        User::factory()->create();

        $this->artisan('leseli:wipe')
            ->expectsQuestion('Type WIPE to go ahead', 'no')
            ->assertExitCode(1);

        $this->assertSame(1, User::count());
    }

    public function test_it_empties_the_database_and_uploads(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('public')->put('schools/1/logo.png', UploadedFile::fake()->image('logo.png')->getContent());
        Storage::disk('local')->put('students/1/photo.jpg', 'x');
        User::factory()->create();

        $this->artisan('leseli:wipe')
            ->expectsQuestion('Type WIPE to go ahead', 'WIPE')
            ->assertExitCode(0);

        $this->assertSame(0, User::count());
        Storage::disk('public')->assertMissing('schools/1/logo.png');
        Storage::disk('local')->assertMissing('students/1/photo.jpg');
    }

    public function test_it_works_where_destructive_commands_are_blocked(): void
    {
        // As on the live server, where migrate:fresh on its own is refused.
        DB::prohibitDestructiveCommands();
        Storage::fake('local');
        Storage::disk('local')->put('applications/1/2/certificate.jpg', 'x');
        User::factory()->create();

        $this->artisan('leseli:wipe', ['--force' => true])->assertExitCode(0);

        $this->assertSame(0, User::count());
        Storage::disk('local')->assertMissing('applications/1/2/certificate.jpg');
    }
}
