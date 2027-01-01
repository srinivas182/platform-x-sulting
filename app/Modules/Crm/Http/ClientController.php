<?php

namespace App\Modules\Crm\Http;

use App\Modules\Audit\Audit;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Crm\Keys;
use App\Modules\Crm\LeadScore;
use App\Modules\Crm\Merge;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Crm\Timeline;
use App\Modules\Privacy\Models\PermissionEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClientController
{
    public function index(Request $request, Merge $merge): Response
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'tab' => 'nullable|in:companies,people', 'public' => 'nullable|boolean']);
        $people = ($f['tab'] ?? '') === 'people';
        $like = isset($f['q']) ? '%'.addcslashes($f['q'], '%_\\').'%' : null;
        $open = ['leads as open_leads' => fn ($q) => $q->open()];

        return Inertia::render('hq/clients', [
            'rows' => $people
                ? Person::query()->current()->with('company')->withCount($open)->when($like, fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhere('phone', 'ilike', $like)->orWhereHas('company', fn ($c) => $c->where('name', 'ilike', $like))))->orderBy('name')->paginate(40)->withQueryString()
                    ->through(fn (Person $p): array => ['id' => $p->id, 'name' => $p->name, 'line' => implode(', ', array_filter([$p->job, $p->company?->name])), 'contact' => $p->email ?? $p->phone, 'public' => false, 'open' => (int) $p->getAttribute('open_leads'), 'market' => $p->may_market])
                : Company::query()->current()->with('sector')->withCount([...$open, 'people'])->when($like, fn ($q) => $q->where('name', 'ilike', $like))->when($f['public'] ?? false, fn ($q) => $q->where('is_public_sector', true))->orderBy('name')->paginate(40)->withQueryString()
                    ->through(fn (Company $c): array => ['id' => $c->id, 'name' => $c->name, 'line' => implode(', ', array_filter([$c->sector?->name, $c->size ? Company::SIZES[$c->size] : null, $c->town])), 'contact' => $c->getAttribute('people_count').($c->getAttribute('people_count') === 1 ? ' person' : ' people'), 'public' => $c->is_public_sector, 'open' => (int) $c->getAttribute('open_leads'), 'market' => false]),
            'filters' => $f, 'suspects' => count($merge->suspects()),
        ]);
    }

    public function company(Company $company, Timeline $timeline): Response|RedirectResponse
    {
        if ($company->merged_into_id) {
            return to_route('hq.companies.show', $company->merged_into_id);
        }
        $company->load(['people', 'leads.service', 'leads.person', 'leads.owner']);

        return Inertia::render('hq/company', [
            'company' => $company->only(['id', 'name', 'domain', 'town', 'size', 'sector_id', 'is_public_sector', 'billing_address', 'vat_number']), 'sectors' => Sector::query()->orderBy('position')->get(['id', 'name']), 'sizes' => Company::SIZES,
            'people' => $company->people->map(fn (Person $p): array => $p->only(['id', 'name', 'job', 'email', 'phone'])),
            'leads' => $this->leads($company->leads), 'timeline' => $timeline->for('company_id', $company->id), 'locked' => (bool) preg_match('/(^|\.)gov\.za$/', (string) $company->domain),
        ]);
    }

    public function person(Person $person, Timeline $timeline): Response|RedirectResponse
    {
        if ($person->merged_into_id) {
            return to_route('hq.people-list.show', $person->merged_into_id);
        }
        $person->load(['company', 'leads.service', 'leads.person', 'leads.owner']);

        return Inertia::render('hq/person', [
            'person' => [...$person->only(['id', 'name', 'email', 'other_emails', 'phone', 'job', 'may_market', 'permission_note', 'may_whatsapp', 'whatsapp_note']), 'company' => $person->company?->only(['id', 'name'])],
            'permissions' => PermissionEvent::query()->where('person_id', $person->id)->latest('id')->limit(20)->get()->map(fn (PermissionEvent $e): array => ['id' => $e->id, 'channel' => $e->channel, 'given' => $e->given, 'note' => $e->note, 'by' => $e->by_name, 'when' => $e->created_at->toIso8601String()]),
            'leads' => $this->leads($person->leads), 'timeline' => $timeline->for('person_id', $person->id),
        ]);
    }

    public function saveCompany(Request $request, Company $company): RedirectResponse
    {
        $d = $request->validate(['name' => 'required|string|max:160', 'domain' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/i'], 'town' => 'nullable|string|max:120', 'size' => ['nullable', Rule::in(array_keys(Company::SIZES))], 'sector_id' => 'nullable|exists:sectors,id', 'is_public_sector' => 'boolean', 'billing_address' => 'nullable|string|max:400', 'vat_number' => 'nullable|digits:10'], ['vat_number.digits' => 'A South African VAT number has 10 digits.', 'domain.regex' => 'Write it like example.co.za, without https://']);
        $company->fill([...$d, 'domain' => isset($d['domain']) ? mb_strtolower($d['domain']) : null]);
        $changes = Audit::diff($company, ['name' => 'Name', 'is_public_sector' => 'Public sector', 'size' => 'Size', 'domain' => 'Web address']);
        $company->save();
        if ($changes) {
            Audit::record('Clients', 'changed', "Changed {$company->name}", $company, $changes);
        }
        Lead::query()->open()->where('company_id', $company->id)->get()->each(LeadScore::refresh(...));

        return back()->with('success', 'Saved.');
    }

    public function savePerson(Request $request, Person $person): RedirectResponse
    {
        $d = $request->validate(['name' => 'required|string|max:120', 'email' => ['nullable', 'email', 'max:190', Rule::unique('people', 'email')->ignore($person->id)->whereNull('merged_into_id')], 'phone' => 'nullable|string|max:40|regex:/^[0-9 +()\-]{7,}$/', 'job' => 'nullable|string|max:120', 'company' => 'nullable|string|max:160', 'stop' => 'boolean', 'stop_whatsapp' => 'boolean'], ['email.unique' => 'Someone else already has this email. Merge the two records instead.', 'phone.regex' => 'Use numbers only, for example 082 123 4567.']);
        $name = trim($d['company'] ?? '');
        $company = $name === '' ? null : (Company::query()->current()->where('name_key', Keys::company($name))->first() ?? Company::create(['name' => $name]));
        $person->fill([...collect($d)->only(['name', 'email', 'phone', 'job'])->all(), 'company_id' => $company?->id]);
        // Staff can record that someone asked to stop. Only the person can say yes.
        if (! empty($d['stop']) && $person->may_market) {
            $person->fill(['may_market' => false, 'permission_note' => 'Asked us to stop on '.now('Africa/Johannesburg')->format('j F Y').'.']);
        }
        // A new address has not agreed to anything yet.
        if ($person->isDirty('email') && $person->may_market) {
            $person->fill(['may_market' => false, 'permission_note' => 'The email changed, so permission must be asked again.']);
        }
        if ((! empty($d['stop_whatsapp']) || $person->phone_key !== Keys::phone($person->phone)) && $person->may_whatsapp) {
            $person->fill(['may_whatsapp' => false, 'whatsapp_note' => ! empty($d['stop_whatsapp']) ? 'Asked us to stop on '.now('Africa/Johannesburg')->format('j F Y').'.' : 'The number changed, so permission must be asked again.']);
        }
        $changes = Audit::diff($person, ['name' => 'Name', 'email' => 'Email', 'may_market' => 'May receive marketing', 'may_whatsapp' => 'May receive WhatsApp']);
        $moved = $person->isDirty('company_id');
        $person->save();
        if ($moved) {
            Lead::query()->open()->where('person_id', $person->id)->get()->each(function (Lead $l) use ($person): void {
                $l->update(['company_id' => $person->company_id]);
                LeadScore::refresh($l);
            });
        }
        if ($changes) {
            Audit::record('Clients', 'changed', "Changed {$person->name}", $person, $changes);
        }

        return back()->with('success', 'Saved.');
    }

    public function duplicates(Merge $merge): Response
    {
        $pairs = array_slice($merge->suspects(), 0, 50);
        $ids = fn (string $t): array => collect($pairs)->where('type', $t)->flatMap(fn (array $p): array => [$p['a'], $p['b']])->unique()->all();
        $people = Person::query()->with('company')->withCount('leads')->findMany($ids('person'))->keyBy('id');
        $companies = Company::query()->with('sector')->withCount(['leads', 'people'])->findMany($ids('company'))->keyBy('id');
        $side = function (string $type, int $id) use ($people, $companies): array {
            if ($type === 'person') {
                $p = $people->get($id);

                return ['id' => $id, 'name' => $p?->name, 'since' => $p?->created_at->toIso8601String(), 'facts' => ['Email' => $p?->email, 'Phone' => $p?->phone, 'Company' => $p?->company?->name, 'Leads' => (string) $p?->getAttribute('leads_count')]];
            }
            $c = $companies->get($id);

            return ['id' => $id, 'name' => $c?->name, 'since' => $c?->created_at->toIso8601String(), 'facts' => ['Web address' => $c?->domain, 'Sector' => $c?->sector?->name, 'People' => (string) $c?->getAttribute('people_count'), 'Leads' => (string) $c?->getAttribute('leads_count')]];
        };
        $names = fn (string $type, int $id): string => (string) ($type === 'person' ? Person::query()->whereKey($id)->value('name') : Company::query()->whereKey($id)->value('name'));

        return Inertia::render('hq/duplicates', [
            'pairs' => array_map(fn (array $p): array => ['type' => $p['type'], 'reason' => $p['reason'], 'a' => $side($p['type'], $p['a']), 'b' => $side($p['type'], $p['b'])], $pairs),
            'merges' => DB::table('crm_merges')->whereNull('undone_at')->latest('id')->limit(20)->get()->map(fn ($m): array => ['id' => $m->id, 'text' => "{$names($m->type, $m->gone_id)} into {$names($m->type, $m->keeper_id)}", 'by' => $m->by_name, 'when' => Carbon::parse($m->created_at)->toIso8601String()]),
        ]);
    }

    public function merge(Request $request, Merge $merge): RedirectResponse
    {
        $d = $request->validate(['type' => 'required|in:person,company', 'keep' => 'required|integer', 'gone' => 'required|integer']);
        $merge->join($d['type'], $d['keep'], $d['gone']);

        return back()->with('success', 'Merged. You can undo it below at any time.');
    }

    public function undo(Merge $merge, int $id): RedirectResponse
    {
        $merge->undo($id);

        return back()->with('success', 'Both records are back.');
    }

    public function different(Request $request, Merge $merge): RedirectResponse
    {
        $d = $request->validate(['type' => 'required|in:person,company', 'a' => 'required|integer', 'b' => 'required|integer']);
        $merge->different($d['type'], $d['a'], $d['b']);

        return back()->with('success', 'We will not ask about these two again.');
    }

    /**
     * @param  Collection<int, Lead>  $leads
     * @return list<array<string, mixed>>
     */
    private function leads(Collection $leads): array
    {
        return array_values($leads->map(fn (Lead $l): array => ['id' => $l->id, 'reference' => $l->reference, 'name' => $l->person->name, 'service' => $l->service?->name, 'stage' => Lead::STAGES[$l->stage], 'open' => $l->isOpen(), 'won' => $l->stage === 'won', 'score' => $l->score, 'owner' => $l->owner?->name, 'value' => $l->value_cents !== null ? $l->value_cents / 100 : null])->all());
    }
}
