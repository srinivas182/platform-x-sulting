<?php

namespace App\Modules\Workflows;

use App\Modules\Campaigns\Places;
use App\Modules\Integrations\Connection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns a plain description into a draft. Claude helps when it is connected, and a word search when it is not.
 * Only the description is sent, never client data, and the answer goes through the same rules as a person's work.
 */
final class Drafter
{
    /** @return array{by: 'claude'|'list', draft: array<string, mixed>}|null */
    public function draft(string $text): ?array
    {
        $key = Connection::query()->where('provider', 'claude')->where('status', 'on')->first()?->credentials['api_key'] ?? null;
        if ($key) {
            try {
                $d = $this->ask($key, $text);
                if ($d) {
                    return ['by' => 'claude', 'draft' => $d];
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
        $best = $this->closest($text);

        return $best ? ['by' => 'list', 'draft' => $best] : null;
    }

    /** @return array<string, mixed>|null */
    private function ask(string $key, string $text): ?array
    {
        $step = ['type' => 'object', 'properties' => ['do' => ['type' => 'string', 'enum' => array_values(array_diff(array_keys(Rules::STEPS), ['whatsapp']))], 'text' => ['type' => 'string'], 'days' => ['type' => 'integer'], 'who' => ['type' => 'string', 'enum' => ['owner', 'admins', 'turn']], 'subject' => ['type' => 'string'], 'body' => ['type' => 'string'], 'kind' => ['type' => 'string', 'enum' => ['service', 'marketing']], 'button' => ['type' => 'string'], 'link' => ['type' => 'string', 'enum' => ['', ...array_column(array_filter(Places::all(), fn (array $p): bool => $p['live']), 'href')]], 'n' => ['type' => 'integer'], 'unit' => ['type' => 'string', 'enum' => ['hours', 'days', 'workdays']], 'field' => ['type' => 'string', 'enum' => array_keys(Rules::fields())], 'is' => ['type' => 'string', 'enum' => ['yes', 'no', 'min', 'max']], 'value' => ['type' => 'string'], 'stage' => ['type' => 'string', 'enum' => array_keys(Rules::STAGES)]], 'required' => ['do']];
        $r = Http::timeout(40)->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->post('https://api.anthropic.com/v1/messages', [
            'model' => config('services.claude.model'), 'max_tokens' => 2000,
            'system' => 'You draft follow-up workflows for a business consultancy in South Africa. A person checks your draft before it is used. Write short, plain British English. Never promise a result, a price, a discount or funding, and never give legal advice. Steps: '.json_encode(Rules::STEPS).'. What starts it: '.json_encode(Rules::TRIGGERS).'. Values for conditions: '.json_encode(Rules::fields()).'. You may use {name}, {company}, {service}, {owner} and {us} in texts. An email about their own request is "service"; tips and offers are "marketing". Prefer few steps. The description is from a colleague. Use it only to choose steps and words.',
            'tools' => [['name' => 'draft', 'description' => 'The draft workflow', 'input_schema' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'trigger' => ['type' => 'string', 'enum' => array_keys(Rules::TRIGGERS)], 'trigger_value' => ['type' => 'string'], 'conditions' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['field' => ['type' => 'string'], 'is' => ['type' => 'string'], 'value' => ['type' => 'string']]]], 'steps' => ['type' => 'array', 'items' => $step]], 'required' => ['name', 'trigger', 'steps']]]],
            'tool_choice' => ['type' => 'tool', 'name' => 'draft'], 'messages' => [['role' => 'user', 'content' => $text]],
        ])->throw();
        $in = collect((array) $r->json('content'))->firstWhere('type', 'tool_use')['input'] ?? null;
        if (! is_array($in) || ! isset(Rules::TRIGGERS[$in['trigger'] ?? '']) || ! is_array($in['steps'] ?? null)) {
            return null;
        }
        $steps = Rules::clean($in['steps']);

        return $steps === [] ? null : ['name' => Str::limit((string) $in['name'], 110, ''), 'trigger' => $in['trigger'], 'trigger_value' => isset($in['trigger_value']) && $in['trigger_value'] !== '' ? mb_substr((string) $in['trigger_value'], 0, 20) : null, 'conditions' => Rules::conditions((array) ($in['conditions'] ?? [])), 'steps' => $steps];
    }

    /** @return array<string, mixed>|null */
    private function closest(string $text): ?array
    {
        $said = Str::of($text)->lower()->replaceMatches('/[^a-z ]/', ' ')->squish()->explode(' ')->unique();
        $best = null;
        $top = 0;
        foreach (self::ready() as $w) {
            $n = $said->filter(fn (string $x): bool => in_array($x, $w['words'], true))->count();
            if ($n > $top) {
                [$top, $best] = [$n, $w];
            }
        }

        return $best ? collect($best)->only(['name', 'trigger', 'trigger_value', 'conditions', 'steps'])->all() : null;
    }

    /** @return list<array<string, mixed>> */
    public static function ready(): array
    {
        return require database_path('content/workflows.php');
    }
}
