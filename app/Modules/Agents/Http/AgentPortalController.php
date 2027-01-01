<?php

namespace App\Modules\Agents\Http;

use App\Models\User;
use App\Modules\Agents\Models\Agent;
use App\Modules\Agents\Models\Claim;
use App\Modules\Audit\Audit;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Billing\StaffNotice;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Keys;
use App\Modules\Crm\LeadScore;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** An agent's own workspace: training first, then their own leads and nothing else. */
class AgentPortalController
{
    private const array PERMISSION = ['asked' => 'They asked me to help', 'agreed' => 'I told them who you are and they agreed to be contacted', 'client' => 'They are already my client and agreed'];

    /** How far an agent may move a lead. Proposals and wins belong to our team. */
    private const array STAGES = ['new' => 'New', 'contacted' => 'Contacted', 'qualified' => 'Good fit', 'meeting' => 'Meeting'];

    public function index(Request $request): Response
    {
        $a = $this->agent($request);
        if ($a->status !== 'active') {
            return Inertia::render('portal/agent-start', ['status' => $a->status, 'reason' => $a->status === 'suspended' ? $a->reason : null, 'lessons' => array_map(fn (array $l): array => ['id' => $l['id'], 'title' => $l['title'], 'text' => $l['text'], 'questions' => array_map(fn (array $q): array => ['ask' => $q['ask'], 'options' => $q['options']], $l['questions']), 'done' => $a->training[$l['id']] ?? null], Agent::lessons())]);
        }
        $today = now('Africa/Johannesburg')->toDateString();
        $leads = Lead::query()->with(['person', 'company', 'service', 'next', 'agent'])->where('agent_id', $a->id)->latest('stage_at')->limit(300)->get();

        return Inertia::render('portal/agent', [
            'leads' => $leads->map(fn (Lead $l): array => $this->card($l, $today)), 'stages' => Lead::STAGES,
            'claims' => Claim::query()->where('agent_id', $a->id)->latest('id')->limit(20)->get()->map(fn (Claim $c): array => ['id' => $c->id, 'company' => $c->details['company'] ?? $c->details['name'] ?? '', 'status' => $c->status, 'note' => $c->note, 'when' => $c->created_at->toIso8601String()]),
            'services' => Service::query()->live()->orderBy('position')->get(['id', 'name']), 'permission' => self::PERMISSION,
            'target' => $a->target_cents ? ['goal' => $a->target_cents / 100, 'so' => $this->month($a) / 100] : null,
        ]);
    }

    public function show(Request $request, Lead $lead): Response
    {
        $a = $this->active($request, $lead);
        $lead->load(['person', 'company', 'service', 'next', 'owner', 'agent']);

        return Inertia::render('portal/agent-lead', [
            'lead' => [...$this->card($lead, now('Africa/Johannesburg')->toDateString()), 'email' => $lead->person->email, 'phone' => $lead->person->phone, 'with' => $lead->owner?->name, 'reference' => $lead->reference, 'lost' => $lead->lost_reason],
            'tasks' => $lead->activities()->where('kind', 'task')->whereNull('done_at')->where('user_id', $a->user_id)->orderBy('due_on')->get()->map(fn (Activity $t): array => ['id' => $t->id, 'body' => $t->body, 'due' => $t->due_on?->format('Y-m-d')]),
            // Only what the agent wrote, and the big steps. Notes from our team stay with our team.
            'story' => $lead->activities()->whereNotIn('kind', ['task', 'file', 'change'])->where(fn ($q) => $q->where('user_id', $a->user_id)->orWhereIn('kind', ['stage']))->latest('happened_at')->latest('id')->limit(60)->get()->map(fn (Activity $t): array => ['id' => $t->id, 'title' => $t->kind === 'stage' ? 'Moved' : (Activity::KINDS[$t->kind] ?? 'Note'), 'body' => $t->kind === 'stage' ? Str::before($t->body, '. Why') : $t->body, 'who' => $t->user_id === $a->user_id ? 'You' : 'Our team', 'when' => $t->happened_at->toIso8601String()]),
            'proposals' => Proposal::query()->where('lead_id', $lead->id)->whereNotIn('status', ['draft', 'review'])->latest('id')->get()->map(fn (Proposal $p): array => ['id' => $p->id, 'title' => $p->title, 'status' => Proposal::STATUSES[$p->status], 'value' => ($p->subtotal_cents - $p->discount_cents) / 100]),
            'moves' => $lead->isOpen() && isset(self::STAGES[$lead->stage]) ? self::STAGES : null, 'kinds' => Activity::KINDS,
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        $a = $this->active($request);
        $request->merge(['email' => $request->string('email')->trim()->lower()->value() ?: null]);
        $d = $request->validate(['name' => 'required|string|max:120', 'email' => 'nullable|required_without:phone|email|max:190', 'phone' => 'nullable|string|max:40|regex:/^[0-9 +()\-]{7,}$/', 'company' => 'required|string|max:160', 'service_id' => 'nullable|exists:services,id', 'note' => 'required|string|max:2000', 'permission' => ['required', Rule::in(array_keys(self::PERMISSION))], 'told' => 'accepted', 'own' => 'accepted'], ['email.required_without' => 'Add an email or a phone number.', 'phone.regex' => 'Use numbers only, for example 082 123 4567.', 'note.required' => 'Say what worries them.', 'permission.required' => 'Say how you got permission.', 'told.accepted' => 'Add them only when they know.', 'own.accepted' => 'Tick this to confirm.']);
        $person = Person::query()->where(fn ($q) => $q->when($d['email'] ?? null, fn ($w, $m) => $w->withEmail($m))->when(Keys::phone($d['phone'] ?? null), fn ($w, $k) => $w->orWhere(fn ($x) => $x->whereNull('merged_into_id')->where('phone_key', $k))))->when(empty($d['email']) && Keys::phone($d['phone'] ?? null) === null, fn ($q) => $q->whereRaw('false'))->first();
        $domain = Keys::domain($d['email'] ?? null);
        $company = Company::query()->current()->where(fn ($q) => $q->where('name_key', Keys::company($d['company']))->when($domain, fn ($w) => $w->orWhere('domain', $domain)))->first();
        $mine = Lead::query()->open()->where('agent_id', $a->id)->where(fn ($q) => $q->when($person, fn ($w) => $w->where('person_id', $person?->id))->when($company, fn ($w) => $w->orWhere('company_id', $company?->id)))->when(! $person && ! $company, fn ($q) => $q->whereRaw('false'))->first();
        if ($mine) {
            return redirect("/portal/agent/leads/{$mine->id}")->with('success', 'You already have this lead. Here it is.');
        }
        if ($person || $company) {
            Claim::create(['agent_id' => $a->id, 'details' => collect($d)->only(['name', 'email', 'phone', 'company', 'service_id', 'note', 'permission'])->all(), 'person_id' => $person?->id, 'company_id' => $company?->id]);
            $this->tell('An agent brought a company we may know', '/hq/agents');

            return back()->with('success', 'We may already know this company. Our team decides who continues, and you will see the answer here. Please do not contact them while you wait.');
        }
        $lead = self::make($a, $d);

        return redirect("/portal/agent/leads/{$lead->id}")->with('success', 'Added. It is yours.');
    }

    /** @param array<string, mixed> $d */
    public static function make(Agent $a, array $d): Lead
    {
        return DB::transaction(function () use ($a, $d): Lead {
            $company = Company::query()->current()->where('name_key', Keys::company($d['company']))->first() ?? Company::create(['name' => $d['company'], 'domain' => Keys::domain($d['email'] ?? null)]);
            $person = Person::create(['name' => $d['name'], 'email' => $d['email'] ?? null, 'phone' => $d['phone'] ?? null, 'company_id' => $company->id]);
            $lead = Lead::create(['reference' => 'L-'.Str::upper(Str::random(6)), 'person_id' => $person->id, 'company_id' => $company->id, 'service_id' => $d['service_id'] ?? null, 'agent_id' => $a->id, 'agent_how' => 'found', 'stage_at' => now(), 'source' => ['how' => "Agent {$a->person->name}"]]);
            Activity::log($lead, 'note', "{$d['note']}\nPermission: ".(self::PERMISSION[$d['permission']] ?? $d['permission']).'.', ['user_id' => $a->user_id, 'by_name' => $a->person->name]);
            LeadScore::refresh($lead);
            Audit::record('Agents', 'added', "{$a->person->name} added the lead {$lead->reference}", $lead);

            return $lead;
        });
    }

    public function log(Request $request, Lead $lead): RedirectResponse
    {
        $a = $this->active($request, $lead);
        $d = $request->validate(['kind' => ['required', Rule::in(array_keys(Activity::KINDS))], 'body' => 'required|string|max:3000', 'next' => 'nullable|string|max:300', 'next_on' => 'nullable|required_with:next|date_format:Y-m-d'], ['body.required' => 'Write a line about it.', 'next_on.required_with' => 'Choose a day.']);
        Activity::log($lead, $d['kind'], $d['body']);
        if (! empty($d['next'])) {
            Activity::log($lead, 'task', $d['next'], ['due_on' => $d['next_on']]);
        }
        if ($lead->stage === 'new' && $d['kind'] !== 'note') {
            $lead->update(['stage' => 'contacted', 'stage_at' => now(), 'first_reply_at' => $lead->first_reply_at ?? now()]);
        }

        return back()->with('success', 'Saved.');
    }

    public function done(Request $request, Lead $lead, Activity $task): RedirectResponse
    {
        $a = $this->active($request, $lead);
        abort_if($task->lead_id !== $lead->id || $task->kind !== 'task' || $task->user_id !== $a->user_id, 404);
        $task->update(['done_at' => now()]);

        return back();
    }

    public function stage(Request $request, Lead $lead): RedirectResponse
    {
        $this->active($request, $lead);
        $d = $request->validate(['stage' => ['required', Rule::in(array_keys(self::STAGES))]]);
        if (! $lead->isOpen() || ! isset(self::STAGES[$lead->stage])) {
            throw ValidationException::withMessages(['stage' => 'Our team is busy with this one now.']);
        }
        if ($d['stage'] !== $lead->stage) {
            $from = Lead::STAGES[$lead->stage];
            $lead->update(['stage' => $d['stage'], 'stage_at' => now(), 'first_reply_at' => $lead->first_reply_at ?? now()]);
            Activity::log($lead, 'stage', "From {$from} to ".Lead::STAGES[$d['stage']]);
        }

        return back()->with('success', 'Moved.');
    }

    public function proposal(Request $request, Lead $lead): RedirectResponse
    {
        $a = $this->active($request, $lead);
        $d = $request->validate(['body' => 'required|string|max:2000'], ['body.required' => 'Tell us the problem, the budget and who decides.']);
        Activity::log($lead, 'task', "{$a->person->name} asks for a proposal: {$d['body']}", ['user_id' => null, 'due_on' => now()->addWeekday()->toDateString()]);
        $lead->load('owner');
        $this->tell("An agent asks for a proposal for {$lead->reference}", "/hq/leads/{$lead->id}", $lead->owner?->email);

        return back()->with('success', 'Our team has your request. We aim to answer within one working day.');
    }

    public function lesson(Request $request): RedirectResponse
    {
        $a = $this->agent($request);
        abort_unless(in_array($a->status, ['training', 'active'], true), 403);
        $d = $request->validate(['lesson' => 'required|string', 'answers' => 'required|array']);
        $l = collect(Agent::lessons())->firstWhere('id', $d['lesson']) ?? abort(404);
        $wrong = [];
        foreach ($l['questions'] as $n => $q) {
            if (! isset($d['answers'][$n]) || (int) $d['answers'][$n] !== $q['answer']) {
                $wrong["answers.{$n}"] = "Not quite. {$q['why']}";
            }
        }
        if ($wrong !== []) {
            throw ValidationException::withMessages($wrong);
        }
        $a->update(['training' => [...$a->training, $l['id'] => now()->toIso8601String()]]);
        if ($a->trained() && $a->status === 'training') {
            $this->tell('An agent finished the training', "/hq/agents/{$a->id}");

            return back()->with('success', 'Well done. You finished every lesson. We will open your page soon.');
        }

        return back()->with('success', 'Right. Go on to the next one.');
    }

    /** Money clients paid this month, without VAT, on this agent's leads. */
    private function month(Agent $a): int
    {
        $rows = Payment::query()->with('invoice')->where('status', 'cleared')->where('received_on', '>=', now('Africa/Johannesburg')->startOfMonth()->toDateString())->whereHas('invoice.lead', fn ($q) => $q->where('agent_id', $a->id))->get();

        return (int) $rows->sum(fn (Payment $p): int => (int) round(($p->kind === 'refund' ? -1 : 1) * $p->amount_cents * ($p->invoice->total_cents > 0 ? $p->invoice->net_cents / $p->invoice->total_cents : 0)));
    }

    /** @return array<string, mixed> */
    private function card(Lead $l, string $today): array
    {
        return ['id' => $l->id, 'name' => $l->person->name, 'company' => $l->company?->name, 'service' => $l->service?->name, 'stage' => $l->stage, 'open' => $l->isOpen(), 'next' => $l->next && $l->next->user_id === $l->agent?->user_id ? ['body' => $l->next->body, 'due' => $l->next->due_on?->format('Y-m-d'), 'late' => $l->next->due_on !== null && $l->next->due_on->format('Y-m-d') < $today] : null];
    }

    private function tell(string $line, string $path, ?string $to = null): void
    {
        rescue(fn () => Mail::to($to ?? app(Settings::class)->text('brand.email'))->queue(new StaffNotice($line, $path)));
    }

    private function agent(Request $request): Agent
    {
        /** @var User $u */
        $u = $request->user();

        return Agent::query()->with('person')->where('user_id', $u->id)->firstOrFail();
    }

    /** Access stops the moment HQ suspends someone, whatever page is open. */
    private function active(Request $request, ?Lead $lead = null): Agent
    {
        $a = $this->agent($request);
        abort_unless($a->status === 'active', 403);
        abort_if($lead !== null && $lead->agent_id !== $a->id, 404);

        return $a;
    }
}
