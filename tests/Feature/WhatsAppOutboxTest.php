<?php

namespace Tests\Feature;

use App\Models\NotificationMessage;
use App\Models\User;
use App\Support\WhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesSchools;
use Tests\TestCase;

class WhatsAppOutboxTest extends TestCase
{
    use CreatesSchools, RefreshDatabase;

    private function queued(User $parent, int $schoolId): ?NotificationMessage
    {
        return WhatsApp::queue($parent, 'admitted', ["Mpho\nMokoena", 'Neo', 'Morija Primary', 'https://leseli.test/x'], $schoolId);
    }

    public function test_messages_wait_until_sending_is_switched_on(): void
    {
        [$school] = $this->schoolWithAdmin();
        $parent = User::factory()->create(['phone' => '+26658123456']);
        $message = $this->queued($parent, $school->id);

        // Meta refuses new lines in a value.
        $this->assertSame('Mpho Mokoena', $message->payload['params'][0]);
        $this->assertStringStartsWith('Dumela Mpho Mokoena. Good news: Neo is admitted to Morija Primary.', $message->payload['text']);

        // Opted out: nothing to send.
        $this->assertNull($this->queued(User::factory()->create(['phone' => '+26658000000', 'whatsapp_opted_out_at' => now()]), $school->id));

        Http::fake();
        $this->artisan('leseli:whatsapp send')->assertFailed();
        Http::assertNothingSent();
        $this->assertSame('queued', $message->fresh()->status);
        $this->artisan('leseli:whatsapp')->expectsOutputToContain('Sending is off')->assertSuccessful();
    }

    public function test_one_command_sends_everything_waiting(): void
    {
        [$school] = $this->schoolWithAdmin();
        $ok = $this->queued(User::factory()->create(['phone' => '+26658123456']), $school->id);
        $bad = $this->queued(User::factory()->create(['phone' => '+26658999999']), $school->id);

        config(['whatsapp.send' => true, 'whatsapp.token' => 'test-token', 'whatsapp.phone_number_id' => '12345']);
        $notOnWhatsApp = true;
        Http::fake(function (Request $request) use (&$notOnWhatsApp) {
            return $notOnWhatsApp && $request['to'] === '26658999999'
            ? Http::response(['error' => ['message' => 'Recipient not on WhatsApp']], 400)
                : Http::response(['messages' => [['id' => 'wamid.1']]]);
        });

        $this->artisan('leseli:whatsapp send')->expectsOutputToContain('1 sent, 1 failed')->assertFailed();

        Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.facebook.com/v21.0/12345/messages'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['template']['name'] === 'leseli_admitted'
            && $request['template']['components'][0]['parameters'][1] === ['type' => 'text', 'text' => 'Neo']);
        $this->assertSame(['sent', 'wamid.1'], [$ok->fresh()->status, $ok->fresh()->provider_message_id]);
        $this->assertSame(['failed', 'Recipient not on WhatsApp'], [$bad->fresh()->status, $bad->fresh()->error]);

        // Fixed: send the failed ones again.
        $notOnWhatsApp = false;
        $this->artisan('leseli:whatsapp retry')->assertSuccessful();
        $this->assertSame('sent', $bad->fresh()->status);
    }
}
