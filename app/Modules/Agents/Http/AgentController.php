<?php

namespace App\Modules\Agents\Http;

use App\Models\User;
use App\Modules\Agents\Models\Agent;
use App\Modules\Agents\Models\Claim;
use App\Modules\Audit\Audit;
use App\Modules\Billing\StaffNotice;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\Files;
use App\Modules\Engagements\PortalMail;
use App\Modules\Identity\Role;
use App\Modules\Identity\Services\InvitePerson;
use App\Modules\Settings\Settings;
use App\Modules\Website\SiteData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Agents: applying on the website, and everything HQ does before and after access. */
class AgentController
{
    public function apply(SiteData $site): Response
    {
        return Inertia::render('site/apply', ['meta' => $site->meta('Work with us as an agent', 'Help business owners and earn when they become paying clients.', '/agents/apply', false)]);
    }

    public function applied(Request $request): RedirectResponse
    {
        $request->merge(['email' => $request->string('email')->trim()->lower()->value()]);
        $d = $request->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190', 'phone' => 'required|string|max:40|regex:/^[0-9 +()\-]{7,}$/', 'area' => 'required|string|max:120', 'about' => 'required|string|min:20|max:3000', 'agree' => 'accepted'], ['phone.regex' => 'Use numbers only, for example 082 123 4567.', 'about.min' => 'Tell us a little more.', 'agree.accepted' => 'Tick this so we may keep your details.']);
        if (! $request->filled('website')) {
            $person = Person::query()->withEmail($d['email'])->first() ?? Person::create(['name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone']]);
            if (! Agent::query()->where('person_id', $person->id)->exists()) {
                Agent::create(['person_id' => $person->id, 'area' => $d['area'], 'about' => $d['about']]);
                rescue(fn () => Mail::to(app(Settings::class)->text('brand.email'))->queue(new StaffNotice('Someone applied to be an agent', '/hq/agents')));
            }
        }

        return back()->with('success', 'Thank you. A person reads every application.');
    }

    public function index(): Response
    {
        $earned = Commission::query()->where('role', 'agent')->whereIn('status', ['approved', 'paid'])->selectRaw('agent_id, sum(amount_cents) as n')->groupBy('agent_id')->pluck('n', 'agent_id');

        return Inertia::render('hq/agents', [
            'agents' => Agent::query()->with('person')->withCount(['leads as open' => fn ($q) => $q->open(), 'leads as won' => fn ($q) => $q->where('stage', 'won')])->orderByRaw("case status when 'applied' then 0 when 'training' then 1 when 'active' then 2 else 3 end")->latest('id')->get()->map(fn (Agent $a): array => ['id' => $a->id, 'name' => $a->person->name, 'area' => $a->area, 'status' => $a->status, 'open' => (int) $a->getAttribute('open'), 'won' => (int) $a->getAttribute('won'), 'earned' => (int) ($earned[$a->id] ?? 0) / 100, 'when' => $a->created_at->toIso8601String()]),
            'claims' => Claim::query()->with('agent.person')->where('status', 'open')->oldest('id')->get()->map(function (Claim $c): array {
                $lead = Lead::query()->with(['owner', 'agent.person'])->where(fn ($q) => $q->when($c->person_id, fn ($w) => $w->where('person_id', $c->person_id))->when($c->company_id, fn ($w) => $w->orWhere('company_id', $c->company_id)))->latest('id')->first();

                return ['id' => $c->id, 'agent' => $c->agent->person->name, 'details' => $c->details, 'known' => $c->company_id ? Company::query()->whereKey($c->company_id)->value('name') : Person::query()->whereKey($c->person_id)->value('name'), 'lead' => $lead ? ['id' => $lead->id, 'stage' => Lead::STAGES[$lead->stage], 'open' => $lead->isOpen(), 'owner' => $lead->owner?->name, 'agent' => $lead->agent?->person->name, 'since' => $lead->created_at->toIso8601String()] : null, 'when' => $c->created_at->toIso8601String()];
            }),
            'statuses' => Agent::STATUSES,
        ]);
    }

    public function show(Agent $agent): Response
    {
        $a = $agent->load(['person', 'user']);

        return Inertia::render('hq/agent', [
            'agent' => ['id' => $a->id, 'name' => $a->person->name, 'email' => $a->person->email, 'phone' => $a->person->phone, 'personId' => $a->person_id, 'area' => $a->area, 'about' => $a->about, 'status' => $a->status, 'when' => $a->created_at->toIso8601String(), 'reason' => $a->reason, 'checked' => $a->checked_at ? ['by' => $a->checked_by, 'when' => $a->checked_at->toIso8601String(), 'note' => $a->check_note] : null, 'contract' => $a->contract_on ? ['on' => $a->contract_on->format('Y-m-d'), 'file' => $a->contract['name'] ?? null] : null, 'joined' => $a->user_id !== null, 'training' => ['done' => count(array_intersect(array_keys($a->training), array_column(Agent::lessons(), 'id'))), 'of' => count(Agent::lessons())], 'approved' => $a->approved_at ? ['by' => $a->approved_by, 'when' => $a->approved_at->toIso8601String()] : null, 'target' => $a->target_cents !== null ? $a->target_cents / 100 : null],
            'leads' => Lead::query()->with(['person', 'company'])->where('agent_id', $a->id)->latest('stage_at')->limit(100)->get()->map(fn (Lead $l): array => ['id' => $l->id, 'name' => $l->company->name ?? $l->person->name, 'stage' => Lead::STAGES[$l->stage], 'open' => $l->isOpen()]),
            'others' => Agent::query()->with('person')->where('status', 'active')->whereKeyNot($a->id)->get()->map(fn (Agent $o): array => ['id' => $o->id, 'name' => $o->person->name]), 'statuses' => Agent::STATUSES,
        ]);
    }

    public function checks(Request $request, Agent $agent): RedirectResponse
    {
        $d = $request->validate(['note' => 'required|string|max:500', 'sure' => 'accepted'], ['note.required' => 'Say what you checked.', 'sure.accepted' => 'Tick this to confirm.']);
        $agent->update(['checked_by' => $this->user($request)->name, 'checked_at' => now(), 'check_note' => $d['note']]);
        Audit::record('Agents', 'checked', "Checked who {$agent->person->name} is", $agent);

        return back()->with('success', 'Saved.');
    }

    public function contract(Request $request, Agent $agent): RedirectResponse
    {
        $d = $request->validate(['on' => 'required|date_format:Y-m-d|before_or_equal:today', 'file' => Files::rules(true)], Files::words());
        $f = $request->file('file');
        abort_if(! $f instanceof UploadedFile, 422);
        $agent->update(['contract_on' => $d['on'], 'contract' => ['path' => (string) $f->store("agents/{$agent->id}", 'local'), 'name' => Files::name($f), 'size' => (int) $f->getSize()]]);
        Audit::record('Agents', 'contract', "Stored the signed contract of {$agent->person->name}", $agent);

        return back()->with('success', 'The contract is stored.');
    }

    public function contractFile(Agent $agent): StreamedResponse
    {
        return Files::send($agent->contract);
    }

    /** Training opens only after the checks and the contract. */
    public function train(Request $request, Agent $agent, InvitePerson $invite): RedirectResponse
    {
        if ($agent->status !== 'applied' || $agent->checked_at === null || $agent->contract_on === null) {
            throw ValidationException::withMessages(['step' => 'Finish the checks and the contract first.']);
        }
        $email = (string) $agent->person->email;
        $u = User::query()->where('email', $email)->first();
        if ($u && array_filter($u->roleList(), fn (Role $r): bool => $r->isStaff()) !== []) {
            throw ValidationException::withMessages(['step' => 'This person works here, so they cannot be an agent.']);
        }
        if ($u) {
            $u->update(['roles' => array_values(array_unique([...$u->roles, Role::Agent->value]))]);
            $agent->user_id = $u->id;
            rescue(fn () => Mail::to($email)->queue(new PortalMail($u->name, 'Your agent training is open', '/portal/agent')));
        } else {
            $invite->send($this->user($request), $agent->person->name, $email, [Role::Agent->value]);
        }
        $agent->fill(['status' => 'training'])->save();
        Audit::record('Agents', 'training', "Opened the training for {$agent->person->name}", $agent);

        return back()->with('success', 'The training is open. They get an email.');
    }

    public function approve(Request $request, Agent $agent): RedirectResponse
    {
        if (! in_array($agent->status, ['training', 'suspended'], true) || $agent->checked_at === null || $agent->contract_on === null || $agent->user_id === null || ! $agent->trained()) {
            throw ValidationException::withMessages(['step' => 'Checks, contract and training must all be finished first.']);
        }
        $again = $agent->status === 'suspended';
        $agent->update(['status' => 'active', 'approved_by' => $this->user($request)->name, 'approved_at' => now(), 'reason' => null]);
        Audit::record('Agents', 'approved', ($again ? 'Opened access again for ' : 'Approved ').$agent->person->name.($again ? '' : ' as an agent'), $agent);
        $agent->load('user');
        rescue(fn () => $agent->user ? Mail::to($agent->user->email)->queue(new PortalMail($agent->user->name, 'Your agent page is open', '/portal/agent')) : null);

        return back()->with('success', $again ? 'Their access is open again.' : 'Approved. Their page is open.');
    }

    public function decline(Request $request, Agent $agent): RedirectResponse
    {
        $d = $request->validate(['reason' => 'required|string|max:300'], ['reason.required' => 'Say why. It is kept in the history.']);
        if (! in_array($agent->status, ['applied', 'training'], true)) {
            throw ValidationException::withMessages(['step' => 'This person is already an agent. Suspend them instead.']);
        }
        $agent->update(['status' => 'declined', 'reason' => $d['reason']]);
        Audit::record('Agents', 'declined', "Declined {$agent->person->name}", $agent, ['Reason' => ['from' => null, 'to' => $d['reason']]]);

        return back()->with('success', 'Declined. Please phone or write to them yourself.');
    }

    /** Stops access at once, keeps every record, and moves the open leads to someone else. */
    public function suspend(Request $request, Agent $agent): RedirectResponse
    {
        $d = $request->validate(['reason' => 'required|string|max:300', 'to' => 'nullable|integer'], ['reason.required' => 'Say why. The agent sees it.']);
        if ($agent->status !== 'active') {
            throw ValidationException::withMessages(['step' => 'This person is not active.']);
        }
        $to = empty($d['to']) ? null : Agent::query()->where('status', 'active')->whereKeyNot($agent->id)->whereKey((int) $d['to'])->firstOrFail();
        $n = DB::transaction(function () use ($agent, $to, $d): int {
            $agent->update(['status' => 'suspended', 'reason' => $d['reason']]);
            $leads = Lead::query()->open()->where('agent_id', $agent->id)->get();
            foreach ($leads as $l) {
                $l->update(['agent_id' => $to?->id, 'agent_how' => $to ? 'given' : null]);
                Activity::log($l, 'change', 'Agent: '.($to->person->name ?? 'nobody, our team continues'));
            }
            Audit::record('Agents', 'suspended', "Suspended {$agent->person->name} and moved {$leads->count()} leads", $agent, ['Reason' => ['from' => null, 'to' => $d['reason']]]);

            return $leads->count();
        });

        return back()->with('success', "Access is closed. {$n} open leads moved to ".($to->person->name ?? 'our team').'.');
    }

    public function target(Request $request, Agent $agent): RedirectResponse
    {
        $d = $request->validate(['target' => 'nullable|numeric|min:0|max:100000000']);
        $agent->update(['target_cents' => isset($d['target']) ? (int) round($d['target'] * 100) : null]);

        return back()->with('success', 'Saved.');
    }

    public function claim(Request $request, Claim $claim): RedirectResponse
    {
        $d = $request->validate(['yes' => 'required|boolean', 'how' => 'nullable|required_if:yes,true|in:found,given', 'note' => 'required|string|max:300'], ['note.required' => 'Say why. The agent sees it.', 'how.required_if' => 'Choose who found them.']);
        if ($claim->status !== 'open') {
            throw ValidationException::withMessages(['note' => 'Someone has already decided this.']);
        }
        DB::transaction(function () use ($claim, $d, $request): void {
            $lead = null;
            if ($d['yes']) {
                abort_unless($claim->agent->status === 'active', 409);
                $lead = Lead::query()->open()->where(fn ($q) => $q->when($claim->person_id, fn ($w) => $w->where('person_id', $claim->person_id))->when($claim->company_id, fn ($w) => $w->orWhere('company_id', $claim->company_id)))->latest('id')->first();
                if ($lead) {
                    $lead->update(['agent_id' => $claim->agent_id, 'agent_how' => $d['how']]);
                } else {
                    $lead = $claim->person_id ? Lead::create(['reference' => 'L-'.strtoupper(Str::random(6)), 'person_id' => $claim->person_id, 'company_id' => $claim->company_id, 'service_id' => $claim->details['service_id'] ?? null, 'agent_id' => $claim->agent_id, 'agent_how' => $d['how'], 'stage_at' => now(), 'source' => ['how' => "Agent {$claim->agent->person->name}"]]) : AgentPortalController::make($claim->agent, $claim->details);
                    $lead->update(['agent_how' => $d['how']]);
                }
                Activity::log($lead, 'change', "Agent: {$claim->agent->person->name}. {$d['note']}");
            }
            $claim->update(['status' => $d['yes'] ? 'given' : 'refused', 'note' => $d['note'], 'lead_id' => $lead?->id, 'decided_by' => $this->user($request)->name, 'decided_at' => now()]);
            Audit::record('Agents', $d['yes'] ? 'gave' : 'kept', ($d['yes'] ? 'Gave' : 'Did not give')." a known company to {$claim->agent->person->name}", $claim, ['Reason' => ['from' => null, 'to' => $d['note']]]);
        });
        $claim->agent->load('user');
        rescue(fn () => $claim->agent->user ? Mail::to($claim->agent->user->email)->queue(new PortalMail($claim->agent->user->name, 'We decided about the company you added', '/portal/agent')) : null);

        return back()->with('success', $d['yes'] ? 'The lead is theirs now.' : 'The agent sees your reason.');
    }

    /** Staff give a lead to an agent, or take it back. */
    public function assign(Request $request, Lead $lead): RedirectResponse
    {
        $d = $request->validate(['agent_id' => 'nullable|integer']);
        $a = empty($d['agent_id']) ? null : Agent::query()->with('person')->where('status', 'active')->whereKey((int) $d['agent_id'])->firstOrFail();
        if ($a?->id !== $lead->agent_id) {
            $lead->update(['agent_id' => $a?->id, 'agent_how' => $a ? 'given' : null]);
            Activity::log($lead, 'change', 'Agent: '.($a->person->name ?? 'nobody'));
            Audit::record('Agents', 'assigned', $a ? "Gave {$lead->reference} to {$a->person->name}" : "Took {$lead->reference} back from the agent", $lead);
        }

        return back()->with('success', 'Saved.');
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
