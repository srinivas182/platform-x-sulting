<?php

namespace App\Modules\Campaigns;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Messaging\Gate;
use Illuminate\Database\Eloquent\Builder;

/** Who a campaign reaches, and who is left out with the reason. */
final class Audience
{
    public function __construct(private Gate $gate) {}

    /** @return Builder<Person> */
    public function people(Campaign $c): Builder
    {
        $a = $c->audience;
        $who = $a['who'] ?? 'all';
        $services = $a['services'] ?? [];
        $sectors = $a['sectors'] ?? [];

        return Person::query()->current()
            ->when($who !== 'all' || $services, fn (Builder $q) => $q->whereHas('leads', fn ($l) => $l
                ->when($who === 'open', fn ($x) => $x->whereIn('stage', Lead::OPEN))->when($who === 'clients', fn ($x) => $x->where('stage', 'won'))->when($who === 'lost', fn ($x) => $x->where('stage', 'lost'))
                ->when($who === 'quiet', fn ($x) => $x->whereDoesntHave('activities', fn ($y) => $y->where('happened_at', '>=', now()->subDays(90))->whereIn('kind', ['call', 'email', 'whatsapp', 'met', 'reply']))->where('created_at', '<', now()->subDays(90)))
                ->when($services, fn ($x) => $x->whereIn('service_id', $services))))
            // Someone who still has open work or an open lead is not "lost".
            ->when($who === 'lost', fn (Builder $q) => $q->whereDoesntHave('leads', fn ($l) => $l->where('stage', '!=', 'lost')))
            ->when($sectors, fn (Builder $q) => $q->whereHas('company', fn ($x) => $x->whereIn('sector_id', $sectors)))
            ->orderBy('id');
    }

    /**
     * Calls back for each person with the reason they are left out, or null.
     * Two people with one address count once.
     *
     * @param  callable(Person, string|null): void  $each
     */
    public function walk(Campaign $c, callable $each): void
    {
        $seen = [];
        $this->gate->load();
        $this->people($c)->chunk(500, function ($people) use ($c, $each, &$seen): void {
            foreach ($people as $p) {
                $why = $this->gate->stop($p, $c->channel, 'marketing');
                $key = $c->channel === 'email' ? $p->email : $p->phone_key;
                if ($why === null && isset($seen[$key])) {
                    $why = 'merged';
                }
                $seen[$key ?? ''] = true;
                $each($p, $why);
            }
        });
    }

    /** @return array{in: int, out: list<array{why: string, n: int}>} */
    public function count(Campaign $c): array
    {
        $in = 0;
        $out = [];
        $this->walk($c, function (Person $p, ?string $why) use (&$in, &$out): void {
            $why === null ? $in++ : $out[$why] = ($out[$why] ?? 0) + 1;
        });

        return ['in' => $in, 'out' => array_map(fn (string $k): array => ['why' => Gate::WHY[$k], 'n' => $out[$k]], array_keys($out))];
    }
}
