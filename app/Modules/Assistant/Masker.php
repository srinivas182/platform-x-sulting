<?php

namespace App\Modules\Assistant;

use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Person;

/** Swaps names, addresses and numbers for codes before anything leaves for Claude, and back afterwards. */
final class Masker
{
    /** @var array<string, string> name to code */
    private array $codes = [];

    public function learn(?string $name, string $kind): void
    {
        $name = trim((string) $name);
        if (mb_strlen($name) < 3 || isset($this->codes[$name])) {
            return;
        }
        $this->codes[$name] = "[{$kind} ".(count($this->codes) + 1).']';
        // "Nomsa" alone points to the same person as her full name.
        foreach ($kind === 'person' ? preg_split('/\\s+/u', $name) ?: [] : [] as $part) {
            if (mb_strlen($part) >= 3 && ! isset($this->codes[$part])) {
                $this->codes[$part] = '['.$kind.' '.(count($this->codes) + 1).']';
            }
        }
    }

    /** Names of known people and companies in a question, found before it is sent. */
    public function read(string $text): void
    {
        $low = mb_strtolower($text);
        foreach ([[Person::class, 'person'], [Company::class, 'company']] as [$class, $kind]) {
            foreach ($class::query()->whereNull('merged_into_id')->whereRaw('length(name) > 2 and position(lower(name) in ?) > 0', [$low])->limit(20)->pluck('name') as $n) {
                // Keep the way it was typed, so it can be found in the text.
                $at = mb_stripos($text, (string) $n);
                $this->learn($at === false ? $n : mb_substr($text, $at, mb_strlen((string) $n)), $kind);
            }
        }
        // First names and surnames by themselves.
        preg_match_all('/\b\p{Lu}[\p{L}’\'-]{2,}/u', $text, $m);
        foreach (array_unique($m[0]) as $w) {
            if (! collect(array_keys($this->codes))->contains(fn (string $n): bool => mb_stripos($n, $w) !== false) && Person::query()->current()->whereRaw('lower(name) ~ ?', ['(^| )'.preg_quote(mb_strtolower($w)).'( |$)'])->exists()) {
                $this->learn($w, 'person');
            }
        }
    }

    public function hide(string $text): string
    {
        $names = array_keys($this->codes);
        usort($names, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        foreach ($names as $n) {
            $text = str_ireplace($n, $this->codes[$n], $text);
        }

        return Guard::hide($text);
    }

    public function show(string $text): string
    {
        return strtr($text, array_flip($this->codes));
    }
}
