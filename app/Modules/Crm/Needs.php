<?php

namespace App\Modules\Crm;

use App\Models\User;
use App\Modules\Crm\Models\Lead;
use App\Modules\Identity\Permission;
use Illuminate\Database\Eloquent\Builder;

/** What a salesperson should do today, most urgent first. */
final class Needs
{
    /** @return list<array{id: int, name: string, why: string, tone: string, when: string|null}> */
    public function for(User $u, int $limit = 8): array
    {
        if (! $u->allows(Permission::LeadsEdit)) {
            return [];
        }
        $out = [];
        $mine = fn (Builder $q): Builder => $q->where(fn ($w) => $w->where('owner_id', $u->id)->orWhereNull('owner_id'));
        $add = function (Builder $q, string $tone, \Closure $why) use (&$out, $limit): void {
            foreach ($q->with(['person', 'company', 'next'])->limit($limit)->get() as $l) {
                if ($l instanceof Lead) {
                    $out[$l->id] ??= ['id' => $l->id, 'name' => $l->person->name.($l->company ? ", {$l->company->name}" : ''), 'why' => $why($l), 'tone' => $tone, 'when' => $l->created_at->toIso8601String()];
                }
            }
        };
        $today = now('Africa/Johannesburg')->toDateString();
        $add($this->waiting()->tap($mine)->orderByDesc('score'), 'bad', fn (Lead $l): string => 'Hot lead, no reply yet. '.$this->waited($l));
        $add(Lead::query()->open()->where('owner_id', $u->id)->whereHas('next', fn ($q) => $q->where('due_on', '<', $today)), 'warn', fn (Lead $l): string => "Late: {$l->next?->body}");
        $add(Lead::query()->open()->where('owner_id', $u->id)->whereHas('next', fn ($q) => $q->where('due_on', $today)), 'info', fn (Lead $l): string => "Today: {$l->next?->body}");
        $add(Lead::query()->idle()->tap($mine)->where('score', '>=', Lead::WARM)->orderByDesc('score'), 'plain', fn (Lead $l): string => 'Nothing planned. Decide the next step.');

        return array_slice(array_values($out), 0, $limit);
    }

    public function count(User $u): int
    {
        return count(array_filter($this->for($u, 50), fn (array $n): bool => $n['tone'] !== 'plain'));
    }

    /** @return Builder<Lead> hot leads nobody has answered */
    public function waiting(): Builder
    {
        return Lead::query()->open()->where('score', '>=', Lead::HOT)->whereNull('first_reply_at');
    }

    private function waited(Lead $l): string
    {
        $m = WorkingTime::minutes($l->created_at, now());

        return $m < 60 ? 'Just arrived.' : 'Waiting '.intdiv($m, 60).' working '.(intdiv($m, 60) === 1 ? 'hour.' : 'hours.');
    }
}
