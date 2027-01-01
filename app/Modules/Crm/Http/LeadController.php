<?php

namespace App\Modules\Crm\Http;

use App\Models\User;
use App\Modules\Agents\Models\Agent;
use App\Modules\Audit\Audit;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Booking\Models\Booking;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Intake;
use App\Modules\Crm\LeadScore;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Crm\Timeline;
use App\Modules\Files\Clean;
use App\Modules\Identity\Permission;
use App\Modules\Sharing\Models\Referral;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadController
{
    public const array FILES = ['pdf', 'docx', 'xlsx', 'pptx', 'csv', 'txt', 'jpg', 'jpeg', 'png'];

    public function index(Request $request): Response
    {
        $f = $request->validate(['q' => 'nullable|string|max:100', 'owner' => 'nullable|string|max:10', 'show' => 'nullable|in:hot,idle,late,closed', 'view' => 'nullable|in:board,list']);
        $closed = ($f['show'] ?? '') === 'closed';
        $q = Lead::query()->with(['person', 'company', 'service', 'owner', 'next'])->withExists(['bookings as has_call' => fn ($b) => $b->where('bookings.status', 'booked')->where('bookings.ends_at', '>=', now())])
            ->when($closed, fn ($w) => $w->whereIn('stage', ['won', 'lost'])->latest('stage_at'), fn ($w) => $w->open()->orderByDesc('score')->orderBy('stage_at'))
            ->when(($f['owner'] ?? '') === 'me', fn ($w) => $w->where('owner_id', $request->user()?->getKey()))->when(($f['owner'] ?? '') === 'none', fn ($w) => $w->whereNull('owner_id'))->when(ctype_digit($f['owner'] ?? ''), fn ($w) => $w->where('owner_id', $f['owner']))
            ->when(($f['show'] ?? '') === 'hot', fn ($w) => $w->where('score', '>=', Lead::HOT))->when(($f['show'] ?? '') === 'idle', fn ($w) => $w->idle())
            ->when(($f['show'] ?? '') === 'late', fn ($w) => $w->whereHas('next', fn ($n) => $n->where('due_on', '<', now('Africa/Johannesburg')->toDateString())))
            ->when($f['q'] ?? null, fn ($w, $s) => $w->where(fn ($x) => $this->search($x, $s)));
        $leads = $q->limit(400)->get();

        return Inertia::render('hq/leads', [
            'leads' => $leads->map($this->card(...)), 'more' => $leads->count() === 400, 'filters' => $f, 'stages' => $closed ? array_slice(Lead::STAGES, 5) : array_slice(Lead::STAGES, 0, 5),
            'owners' => $this->owners(), 'services' => Service::query()->orderBy('position')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, Lead $lead, Timeline $timeline): Response
    {
        $lead->load(['person', 'company.sector', 'service', 'owner', 'next']);
        $call = Booking::query()->whereRelation('enquiry', 'lead_id', $lead->id)->where('status', 'booked')->where('ends_at', '>=', now())->orderBy('starts_at')->first();
        $p = $lead->person;

        return Inertia::render('hq/lead', [
            'lead' => [...$this->card($lead), 'serviceId' => $lead->service_id, 'ownerId' => $lead->owner_id, 'agentId' => $lead->agent_id, 'agentHow' => $lead->agent_how, 'why' => $lead->score_why, 'source' => Arr::except($lead->source, ['ref', 'card', 'via', 'ref_at']), 'referral' => ($r = Referral::query()->with(['link.person', 'link.user', 'card'])->where('lead_id', $lead->id)->first()) ? ['by' => $r->link->owner(), 'card' => $r->card?->name, 'review' => $r->review] : null, 'lostReason' => $lead->lost_reason, 'created' => $lead->created_at->toIso8601String(), 'call' => $call ? ['when' => $call->starts_at->toIso8601String(), 'mode' => $call->mode] : null],
            'tasks' => $lead->activities()->where('kind', 'task')->whereNull('done_at')->orderBy('due_on')->orderBy('id')->get()->map(fn (Activity $a): array => ['id' => $a->id, 'body' => $a->body, 'due' => $a->due_on?->format('Y-m-d')]),
            'person' => ['id' => $p->id, 'name' => $p->name, 'email' => $p->email, 'phone' => $p->phone, 'job' => $p->job, 'mayMarket' => $p->may_market],
            'company' => $lead->company ? ['id' => $lead->company->id, 'name' => $lead->company->name, 'size' => $lead->company->size ? Company::SIZES[$lead->company->size] : null, 'sector' => $lead->company->sector?->name, 'public' => $lead->company->is_public_sector] : null,
            'papers' => $request->user()?->allows(Permission::BillingView) ? [...Proposal::query()->where('lead_id', $lead->id)->latest('id')->get()->map(fn (Proposal $p): array => ['href' => "/hq/proposals/{$p->id}", 'title' => $p->title, 'line' => $p->reference, 'state' => Proposal::STATUSES[$p->status], 'total' => $p->total_cents / 100])->all(), ...Invoice::query()->where('lead_id', $lead->id)->whereNotNull('number')->latest('id')->get()->map(fn (Invoice $i): array => ['href' => "/hq/invoices/{$i->id}", 'title' => $i->label, 'line' => (string) $i->number, 'state' => Invoice::STATES[$i->shown()], 'total' => $i->total_cents / 100])->all()] : null,
            'agents' => Agent::query()->with('person')->where('status', 'active')->orWhere('id', $lead->agent_id)->get()->map(fn (Agent $a): array => ['id' => $a->id, 'name' => $a->person->name]),
            'timeline' => $timeline->for('lead_id', $lead->id), 'stages' => Lead::STAGES, 'kinds' => Activity::KINDS, 'owners' => $this->owners(), 'services' => Service::query()->orderBy('position')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, Intake $intake): RedirectResponse
    {
        $d = $request->validate(['name' => 'required|string|max:120', 'email' => 'nullable|required_without:phone|email|max:190', 'phone' => 'nullable|string|max:40|regex:/^[0-9 +()\-]{7,}$/', 'company' => 'nullable|string|max:160', 'service_id' => 'nullable|exists:services,id', 'how' => 'required|string|max:200'], ['email.required_without' => 'Add an email or a phone number.', 'how.required' => 'Say how you met them.', 'phone.regex' => 'Use numbers only, for example 082 123 4567.']);
        $lead = DB::transaction(function () use ($d, $request, $intake): Lead {
            $person = ! empty($d['email']) ? Person::query()->withEmail($d['email'])->first() : null;
            $company = $intake->company($d['company'] ?? null, $d['email'] ?? null);
            $person ??= Person::create(['name' => $d['name'], 'email' => $d['email'] ?? null, 'phone' => $d['phone'] ?? null, 'company_id' => $company?->id]);
            $lead = Lead::create(['reference' => 'L-'.Str::upper(Str::random(6)), 'person_id' => $person->id, 'company_id' => $person->company_id ?? $company?->id, 'service_id' => $d['service_id'] ?? null, 'owner_id' => $request->user()?->getKey(), 'stage_at' => now(), 'source' => ['how' => $d['how']]]);
            Activity::log($lead, 'note', "Added by hand. {$d['how']}");
            LeadScore::refresh($lead);

            return $lead;
        });
        Audit::record('Clients', 'created', "Added the lead {$lead->reference}", $lead);

        return to_route('hq.leads.show', $lead);
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $d = $request->validate(['owner_id' => ['sometimes', 'nullable', Rule::in(array_column($this->owners(), 'id'))], 'service_id' => 'sometimes|nullable|exists:services,id', 'value' => 'sometimes|nullable|numeric|min:0|max:1000000000']);
        if (array_key_exists('value', $d)) {
            $d['value_cents'] = $d['value'] === null ? null : (int) round($d['value'] * 100);
            unset($d['value']);
        }
        $lead->fill($d);
        $words = [];
        if ($lead->isDirty('owner_id')) {
            $words[] = 'Owner: '.(User::query()->whereKey($lead->owner_id)->value('name') ?? 'nobody');
        }
        if ($lead->isDirty('service_id')) {
            $words[] = 'Service: '.(Service::query()->whereKey($lead->service_id)->value('name') ?? 'not sure yet');
        }
        if ($lead->isDirty('value_cents')) {
            $words[] = 'Likely value: '.($lead->value_cents === null ? 'not known' : 'R'.number_format($lead->value_cents / 100, 0, '.', ','));
        }
        $lead->save();
        if ($words) {
            Activity::log($lead, 'change', implode('. ', $words));
        }

        return back()->with('success', 'Saved.');
    }

    public function stage(Request $request, Lead $lead): RedirectResponse
    {
        $d = $request->validate(['stage' => ['required', Rule::in(array_keys(Lead::STAGES))], 'reason' => 'required_if:stage,lost|nullable|string|max:200'], ['reason.required_if' => 'Say why, so you can learn from it.']);
        if ($d['stage'] === $lead->stage) {
            return back();
        }
        $from = Lead::STAGES[$lead->stage];
        $lead->update(['stage' => $d['stage'], 'stage_at' => now(), 'lost_reason' => $d['stage'] === 'lost' ? $d['reason'] : null, 'first_reply_at' => $lead->first_reply_at ?? ($d['stage'] === 'new' ? null : now())]);
        Activity::log($lead, 'stage', "From {$from} to ".Lead::STAGES[$d['stage']].($d['stage'] === 'lost' ? ". Why: {$d['reason']}" : ''));
        if (! $lead->isOpen()) {
            $lead->activities()->where('kind', 'task')->whereNull('done_at')->update(['done_at' => now()]);
            Audit::record('Clients', $d['stage'], "Marked {$lead->reference} as ".mb_strtolower(Lead::STAGES[$d['stage']]), $lead);
        }

        return back()->with('success', 'Moved to '.Lead::STAGES[$d['stage']].'.');
    }

    public function log(Request $request, Lead $lead): RedirectResponse
    {
        $d = $request->validate(['kind' => ['required', Rule::in(array_keys(Activity::KINDS))], 'body' => 'required|string|max:5000', 'next' => 'nullable|string|max:300', 'next_on' => 'nullable|required_with:next|date_format:Y-m-d'], ['body.required' => 'Write a line about it.', 'next_on.required_with' => 'Choose a day for the next step.']);
        DB::transaction(function () use ($d, $lead): void {
            Activity::log($lead, $d['kind'], $d['body']);
            if (in_array($d['kind'], Activity::REPLIES, true)) {
                $lead->first_reply_at ??= now();
                if ($lead->stage === 'new') {
                    $lead->fill(['stage' => 'contacted', 'stage_at' => now()]);
                }
                $lead->owner_id ??= (int) auth()->id();
                $lead->save();
            }
            if (! empty($d['next'])) {
                Activity::log($lead, 'task', $d['next'], ['due_on' => $d['next_on']]);
            }
        });

        return back()->with('success', 'Added.');
    }

    public function task(Request $request, Lead $lead): RedirectResponse
    {
        $d = $request->validate(['body' => 'required|string|max:300', 'due_on' => 'required|date_format:Y-m-d'], ['body.required' => 'Say what happens next.', 'due_on.required' => 'Choose a day.']);
        Activity::log($lead, 'task', $d['body'], ['due_on' => $d['due_on']]);

        return back()->with('success', 'Next step saved.');
    }

    public function done(Activity $activity): RedirectResponse
    {
        abort_unless($activity->kind === 'task' && $activity->lead_id !== null, 404);
        $activity->update(['done_at' => $activity->done_at ? null : now()]);

        return back()->with('success', $activity->done_at ? 'Done.' : 'Open again.');
    }

    public function upload(Request $request, Lead $lead): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:'.implode(',', self::FILES), 'extensions:'.implode(',', self::FILES), new Clean]], ['file.max' => 'Keep files under 10 MB.', 'file.mimes' => 'Use a PDF, Word, Excel, PowerPoint, text or picture file.', 'file.extensions' => 'Use a PDF, Word, Excel, PowerPoint, text or picture file.']);
        $file = $request->file('file');
        abort_if(! $file instanceof UploadedFile, 422);
        $path = $file->store("leads/{$lead->id}", 'local');
        $name = Str::limit((string) preg_replace('/[^\pL\pN ._()-]/u', '', $file->getClientOriginalName()), 120, '');
        Activity::log($lead, 'file', $name, ['file' => ['path' => $path, 'name' => $name, 'size' => $file->getSize(), 'mime' => $file->getMimeType()]]);

        return back()->with('success', 'File added.');
    }

    public function file(Activity $activity): StreamedResponse
    {
        abort_unless($activity->kind === 'file' && isset($activity->file['path']) && Storage::disk('local')->exists($activity->file['path']), 404);

        return Storage::disk('local')->download($activity->file['path'], $activity->file['name'], ['Cache-Control' => 'private, no-store']);
    }

    /** @return array<string, mixed> */
    public function card(Lead $l): array
    {
        return ['id' => $l->id, 'reference' => $l->reference, 'name' => $l->person->name, 'company' => $l->company?->name, 'public' => (bool) $l->company?->is_public_sector, 'service' => $l->service?->name, 'stage' => $l->stage, 'value' => $l->value_cents !== null ? $l->value_cents / 100 : null, 'owner' => $l->owner?->name,
            'score' => $l->score, 'heat' => $l->score >= Lead::HOT ? 'hot' : ($l->score >= Lead::WARM ? 'warm' : 'cool'), 'days' => (int) $l->stage_at->diffInDays(now()), 'stuck' => $l->isOpen() && $l->stage_at->lt(now()->subDays(Lead::STUCK_DAYS)), 'replied' => $l->first_reply_at !== null,
            'next' => $l->next ? ['id' => $l->next->id, 'body' => $l->next->body, 'due' => $l->next->due_on?->format('Y-m-d'), 'late' => $l->next->due_on !== null && $l->next->due_on->format('Y-m-d') < now('Africa/Johannesburg')->format('Y-m-d')] : null, 'hasCall' => (bool) ($l->getAttributes()['has_call'] ?? false)];
    }

    /** @param Builder<Lead> $q */
    private function search(Builder $q, string $s): void
    {
        $like = '%'.addcslashes($s, '%_\\').'%';
        $q->where('reference', 'ilike', $like)->orWhereHas('person', fn ($p) => $p->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhere('phone', 'ilike', $like))->orWhereHas('company', fn ($c) => $c->where('name', 'ilike', $like));
    }

    /** @return list<array{id: int, name: string}> */
    private function owners(): array
    {
        return array_values(User::query()->whereNull('suspended_at')->orderBy('name')->get()->filter(fn (User $u): bool => $u->allows(Permission::LeadsEdit))->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name])->all());
    }
}
