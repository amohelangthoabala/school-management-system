<?php

namespace App\Support;

use App\Models\NotificationMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * WhatsApp messages to parents, through Meta's WhatsApp Business Platform.
 *
 * Every message goes into the outbox first (notification_messages, status
 * "queued"). While sending is off (config whatsapp.send), they wait there;
 * once it's on, `leseli:whatsapp send` and the scheduler send them with the
 * approved templates in config/whatsapp.php.
 */
class WhatsApp
{
    /**
     * Put a message in the outbox.
     *
     * @param  string  $template  a key of config whatsapp.templates
     * @param  list<string>  $params  the template's {{1}}, {{2}}… in order
     */
    public static function queue(User $to, string $template, array $params, int $schoolId, ?Model $related = null): ?NotificationMessage
    {
        $definition = config("whatsapp.templates.{$template}") ?? throw new InvalidArgumentException("No WhatsApp template [{$template}].");

        if (blank($to->phone) || ! $to->canReceiveWhatsApp()) {
            return null;
        }

        // Meta refuses new lines, tabs and long runs of spaces in a value.
        $params = array_map(fn ($p) => Str::limit(trim(preg_replace('/\s+/u', ' ', (string) $p)), 900), array_values($params));

        return NotificationMessage::withoutSchoolScope()->create([
            'school_id' => $schoolId,
            'user_id' => $to->id,
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
            'channel' => 'whatsapp',
            'template' => $template,
            'payload' => [
                'to' => ltrim($to->phone, '+'),
                'params' => $params,
                'text' => self::render($definition['text'], $params),
            ],
            'status' => 'queued',
        ]);
    }

    /**
     * The message as the parent will read it.
     *
     * @param  list<string>  $params
     */
    public static function render(string $text, array $params): string
    {
        return preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => $params[(int) $m[1] - 1] ?? '', $text);
    }

    public static function canSend(): bool
    {
        return config('whatsapp.send') && filled(config('whatsapp.token')) && filled(config('whatsapp.phone_number_id'));
    }

    /**
     * Send what's waiting, oldest first.
     *
     * @return array{sent: int, failed: int}
     */
    public static function sendQueued(int $limit = 200): array
    {
        $counts = ['sent' => 0, 'failed' => 0];

        NotificationMessage::withoutSchoolScope()
            ->where('channel', 'whatsapp')
            ->where('status', 'queued')
            ->oldest('id')
            ->limit($limit)
            ->get()
            ->each(function (NotificationMessage $message) use (&$counts) {
                $counts[self::send($message) ? 'sent' : 'failed']++;
            });

        return $counts;
    }

    public static function send(NotificationMessage $message): bool
    {
        $definition = config("whatsapp.templates.{$message->template}");
        $payload = $message->payload ?? [];

        try {
            $response = Http::withToken((string) config('whatsapp.token'))
                ->timeout(20)
                ->post(sprintf('https://graph.facebook.com/%s/%s/messages', config('whatsapp.api_version'), config('whatsapp.phone_number_id')), [
                    'messaging_product' => 'whatsapp',
                    'to' => $payload['to'] ?? '',
                    'type' => 'template',
                    'template' => [
                        'name' => $definition['name'] ?? $message->template,
                        'language' => ['code' => config('whatsapp.language')],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => $p], $payload['params'] ?? []),
                        ]],
                    ],
                ]);
        } catch (Throwable $e) {
            $message->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 1000), 'failed_at' => now()]);

            return false;
        }

        if ($response->successful()) {
            $message->update([
                'status' => 'sent',
                'provider_message_id' => $response->json('messages.0.id'),
                'sent_at' => now(),
                'error' => null,
            ]);

            return true;
        }

        $message->update([
            'status' => 'failed',
            'error' => Str::limit((string) ($response->json('error.message') ?? $response->body()), 1000),
            'failed_at' => now(),
        ]);

        return false;
    }
}
