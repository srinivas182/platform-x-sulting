<?php

namespace App\Modules\Messaging;

use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Settings\Settings;
use Illuminate\Support\Str;

/** Fills the few blanks a message may have. Anything else between brackets is refused when it is saved. */
final class Words
{
    public const array BLANKS = ['{name}' => 'First name', '{company}' => 'Their company', '{us}' => 'Our company name'];

    public const array LEAD = ['{service}' => 'The service they need', '{owner}' => 'The person who looks after them'];

    public function __construct(private Settings $settings) {}

    public function fill(string $text, Person $p, ?Lead $l = null): string
    {
        $with = ['{name}' => self::first($p->name), '{company}' => $p->company->name ?? 'your company', '{us}' => $this->settings->text('brand.name')];
        if ($l) {
            $with += ['{service}' => $l->service->name ?? 'your question', '{owner}' => $l->owner ? self::first($l->owner->name) : $this->settings->text('brand.name')];
        }

        return strtr($text, $with);
    }

    /** @return list<string> */
    public function paragraphs(string $text, Person $p, ?Lead $l = null): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\R{2,}/', trim($this->fill($text, $p, $l))) ?: [])));
    }

    /**
     * Blanks we do not know.
     *
     * @return list<string>
     */
    public static function wrong(string $text, bool $lead = false): array
    {
        preg_match_all('/\{[^}]*\}?/', $text, $m);

        return array_values(array_diff(array_unique($m[0]), array_keys(self::BLANKS), $lead ? array_keys(self::LEAD) : []));
    }

    public static function first(string $name): string
    {
        return Str::before(trim($name), ' ');
    }
}
