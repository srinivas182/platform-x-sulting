<?php

namespace App\Modules\Messaging;

use App\Modules\Integrations\Connection;
use App\Modules\Messaging\Models\WhatsAppTemplate;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** The WhatsApp Business Platform. Only templates Meta approved are ever sent. */
final class WhatsApp
{
    private const string API = 'https://graph.facebook.com/v23.0/';

    /** @return array<string, string>|null */
    public function keys(): ?array
    {
        return Connection::query()->where('provider', 'whatsapp')->where('status', 'on')->first()?->credentials;
    }

    /** Reads the templates and their state from Meta. */
    public function refresh(): int
    {
        $k = $this->keys();
        if (empty($k['account_id'])) {
            throw new RuntimeException('Connect WhatsApp first, with its business account ID.');
        }
        $r = Http::timeout(15)->withToken($k['token'])->get(self::API.rawurlencode($k['account_id']).'/message_templates', ['fields' => 'name,language,status,category,components', 'limit' => 200]);
        if (! $r->successful()) {
            throw new RuntimeException('WhatsApp did not answer. Try again later.');
        }
        $seen = now();
        foreach ((array) $r->json('data') as $t) {
            $parts = collect((array) ($t['components'] ?? []));
            $body = (string) ($parts->firstWhere('type', 'BODY')['text'] ?? '');
            // Blanks outside the text, or pictures we do not have, cannot be filled in safely.
            $odd = $parts->contains(fn ($c): bool => ($c['type'] ?? '') !== 'BODY' && (str_contains((string) json_encode($c), '{{') || ! in_array($c['format'] ?? 'TEXT', ['TEXT'], true)));
            WhatsAppTemplate::query()->updateOrCreate(['name' => (string) $t['name'], 'language' => (string) $t['language']], ['status' => (string) $t['status'], 'category' => (string) $t['category'], 'body' => $body, 'blanks' => $odd ? 99 : (int) preg_match_all('/\{\{\w+\}\}/', $body), 'seen_at' => $seen]);
        }
        // One that Meta no longer lists can no longer be used.
        WhatsAppTemplate::query()->where('seen_at', '<', $seen)->update(['status' => 'GONE']);

        return WhatsAppTemplate::query()->usable()->count();
    }

    public function send(WhatsAppTemplate $t, string $phone, string $name): Response
    {
        $k = $this->keys() ?? throw new RuntimeException('WhatsApp is not connected.');

        return Http::timeout(15)->withToken($k['token'])->post(self::API.rawurlencode($k['phone_number_id']).'/messages', [
            'messaging_product' => 'whatsapp', 'to' => preg_replace('/^0/', '27', $phone), 'type' => 'template',
            'template' => ['name' => $t->name, 'language' => ['code' => $t->language], ...($t->blanks ? ['components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $name]]]]] : [])],
        ]);
    }
}
