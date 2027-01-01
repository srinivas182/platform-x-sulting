<?php

namespace App\Modules\Assistant;

use App\Modules\Integrations\Connection;
use Illuminate\Support\Facades\Http;

/** One plain call to Claude. Without a key it answers null, and everything goes on without it. */
final class Claude
{
    public function on(): bool
    {
        return $this->key() !== null;
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @param  array<string, string>  $choice
     * @return array{content: list<array<string, mixed>>, stop: string}|null
     */
    public function say(string $system, array $messages, array $tools, array $choice, int $max = 900): ?array
    {
        $key = $this->key();
        if ($key === null) {
            return null;
        }
        $r = Http::timeout(25)->connectTimeout(5)->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->post('https://api.anthropic.com/v1/messages', ['model' => config('services.claude.model'), 'max_tokens' => $max, 'system' => $system, 'messages' => $messages, 'tools' => $tools, 'tool_choice' => $choice])->throw();

        return ['content' => array_values((array) $r->json('content')), 'stop' => (string) $r->json('stop_reason')];
    }

    private function key(): ?string
    {
        return Connection::query()->where('provider', 'claude')->where('status', 'on')->first()?->credentials['api_key'] ?? null;
    }
}
