<?php

namespace App\Modules\Crm;

use App\Models\User;
use App\Modules\Agents\Models\Agent;
use App\Modules\Audit\Audit;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Joins two records of the same person or company. Nothing is deleted, and it can be undone. */
final class Merge
{
    private const array LINKS = ['person' => ['leads' => 'person_id', 'activities' => 'person_id', 'enquiries' => 'person_id'], 'company' => ['leads' => 'company_id', 'activities' => 'company_id', 'people' => 'company_id']];

    private const array BLANKS = ['person' => ['phone', 'job', 'company_id'], 'company' => ['domain', 'town', 'size', 'sector_id', 'billing_address', 'vat_number']];

    /** @param 'person'|'company' $type */
    public function join(string $type, int $keep, int $gone): void
    {
        if ($keep === $gone) {
            throw ValidationException::withMessages(['merge' => 'Choose two different records.']);
        }
        if ($type === 'person' && (Commission::query()->where('person_id', $gone)->exists() || Agent::query()->where('person_id', $gone)->exists())) {
            throw ValidationException::withMessages(['merge' => 'That person has earnings or is an agent. Keep that record and merge the other one into it.']);
        }
        DB::transaction(function () use ($type, $keep, $gone): void {
            $k = $this->find($type, $keep);
            $g = $this->find($type, $gone);
            $before = $k->only([...self::BLANKS[$type], ...($k instanceof Person ? ['other_emails', 'may_market', 'permission_note', 'may_whatsapp', 'whatsapp_note'] : ['is_public_sector'])]);
            $moved = [];
            foreach (self::LINKS[$type] as $table => $column) {
                $moved[$table] = DB::table($table)->where($column, $gone)->pluck('id')->all();
                DB::table($table)->whereIn('id', $moved[$table])->update([$column => $keep]);
            }
            // Mark it first, so a shared email or domain is free to move.
            $g->update(['merged_into_id' => $keep]);
            foreach (self::BLANKS[$type] as $f) {
                if ($k->getAttribute($f) === null) {
                    $k->setAttribute($f, $g->getAttribute($f));
                }
            }
            if ($k instanceof Person && $g instanceof Person) {
                // The other address still finds this person. Permission to market belongs to one address, so it is not copied.
                $k->other_emails = array_values(array_unique(array_filter([...$k->other_emails, $g->email, ...$g->other_emails], fn (?string $e): bool => $e !== null && $e !== $k->email)));
            }
            // Someone who said stop under either record has said stop.
            foreach ($k instanceof Person && $g instanceof Person ? ['may_market' => 'permission_note', 'may_whatsapp' => 'whatsapp_note'] : [] as $may => $note) {
                if ($k->getAttribute($may) && str_starts_with((string) $g->getAttribute($note), 'Asked us to stop')) {
                    $k->fill([$may => false, $note => $g->getAttribute($note)]);
                }
            }
            if ($k instanceof Company && $g instanceof Company) {
                $k->is_public_sector = $k->is_public_sector || $g->is_public_sector;
            }
            $k->save();
            $user = auth()->user();
            DB::table('crm_merges')->insert(['type' => $type, 'keeper_id' => $keep, 'gone_id' => $gone, 'moved' => json_encode($moved, JSON_THROW_ON_ERROR), 'before' => json_encode($before, JSON_THROW_ON_ERROR), 'by_name' => $user instanceof User ? $user->name : 'System', 'created_at' => now(), 'updated_at' => now()]);
            Audit::record('Clients', 'merged', "Merged {$g->name} into {$k->name}", $k);
            $this->rescore($type, $keep);
        });
    }

    public function undo(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $m = DB::table('crm_merges')->where('id', $id)->whereNull('undone_at')->lockForUpdate()->first();
            if (! $m) {
                throw ValidationException::withMessages(['merge' => 'This merge was already undone.']);
            }
            $type = $m->type === 'person' ? 'person' : 'company';
            $later = DB::table('crm_merges')->where('type', $type)->whereNull('undone_at')->where('id', '>', $id)->where(fn ($q) => $q->where('keeper_id', $m->keeper_id)->orWhere('gone_id', $m->keeper_id))->exists();
            if ($later) {
                throw ValidationException::withMessages(['merge' => 'Undo the newer merge of this record first.']);
            }
            $k = $this->find($type, $m->keeper_id);
            $before = json_decode($m->before, true, flags: JSON_THROW_ON_ERROR);
            foreach (json_decode($m->moved, true, flags: JSON_THROW_ON_ERROR) as $table => $ids) {
                // Only what the merge moved goes back. Newer work stays where it is.
                $column = self::LINKS[$type][$table];
                DB::table($table)->whereIn('id', $ids)->where($column, $m->keeper_id)->update([$column => $m->gone_id]);
            }
            // Undoing a merge never gives a permission back. Only the person can.
            foreach (['may_market' => 'permission_note', 'may_whatsapp' => 'whatsapp_note'] as $may => $note) {
                if (isset($before[$may]) && ! $k->getAttribute($may)) {
                    unset($before[$may], $before[$note]);
                }
            }
            $k->update($before);
            $g = $type === 'person' ? Person::query()->whereKey($m->gone_id)->firstOrFail() : Company::query()->whereKey($m->gone_id)->firstOrFail();
            $g->update(['merged_into_id' => null]);
            DB::table('crm_merges')->where('id', $id)->update(['undone_at' => now(), 'updated_at' => now()]);
            Audit::record('Clients', 'separated', "Undid the merge of {$g->name} into {$k->name}", $k);
            $this->rescore($type, $m->keeper_id);
            $this->rescore($type, $m->gone_id);
        });
    }

    /**
     * Pairs that look like the same person or company, with the reason.
     *
     * @return list<array{type: string, reason: string, a: int, b: int}>
     */
    public function suspects(): array
    {
        $skip = DB::table('crm_not_same')->get()->map(fn ($r): string => "{$r->type}:{$r->a_id}:{$r->b_id}")->flip();
        $out = [];
        $pair = function (string $type, string $reason, Collection $ids) use (&$out, $skip): void {
            $ids = $ids->sort()->values();
            for ($i = 1; $i < $ids->count(); $i++) {
                $key = "{$type}:{$ids[0]}:{$ids[$i]}";
                if (! $skip->has($key) && ! isset($out[$key])) {
                    $out[$key] = ['type' => $type, 'reason' => $reason, 'a' => (int) $ids[0], 'b' => (int) $ids[$i]];
                }
            }
        };
        foreach ($this->twins(Company::query()->current(), 'domain')->get(['id', 'domain'])->groupBy('domain') as $g) {
            $pair('company', 'Same web address', $g->pluck('id'));
        }
        foreach ($this->twins(Company::query()->current(), 'name_key')->get(['id', 'name_key'])->groupBy('name_key') as $g) {
            $pair('company', 'Same name', $g->pluck('id'));
        }
        foreach ($this->twins(Person::query()->current(), 'phone_key')->get(['id', 'phone_key'])->groupBy('phone_key') as $g) {
            $pair('person', 'Same phone number', $g->pluck('id'));
        }
        foreach ($this->twins(Person::query()->current(), 'company_id')->get(['id', 'name', 'company_id'])->groupBy(fn (Person $p): string => $p->company_id.':'.Keys::company($p->name)) as $g) {
            $pair('person', 'Same name at the same company', $g->pluck('id'));
        }

        return array_values($out);
    }

    /**
     * Only records that share a value with another one, so a large list never leaves the database.
     *
     * @template T of Person|Company
     *
     * @param  Builder<T>  $q
     * @return Builder<T>
     */
    private function twins(Builder $q, string $column): Builder
    {
        return $q->whereIn($column, (clone $q)->whereNotNull($column)->select($column)->groupBy($column)->havingRaw('count(*) > 1'));
    }

    public function different(string $type, int $a, int $b): void
    {
        DB::table('crm_not_same')->insertOrIgnore(['type' => $type, 'a_id' => min($a, $b), 'b_id' => max($a, $b)]);
    }

    private function find(string $type, int $id): Person|Company
    {
        $q = $type === 'person' ? Person::query()->current()->whereKey($id)->lockForUpdate()->first() : Company::query()->current()->whereKey($id)->lockForUpdate()->first();

        return $q ?? throw ValidationException::withMessages(['merge' => 'One of these records has already been merged. Reload the page.']);
    }

    private function rescore(string $type, int $id): void
    {
        Lead::query()->where($type === 'person' ? 'person_id' : 'company_id', $id)->get()->each(LeadScore::refresh(...));
    }
}
