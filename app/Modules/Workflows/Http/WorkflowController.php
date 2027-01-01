<?php

namespace App\Modules\Workflows\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Campaigns\Places;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Identity\Permission;
use App\Modules\Integrations\Connection;
use App\Modules\Messaging\Models\WhatsAppTemplate;
use App\Modules\Messaging\Words;
use App\Modules\Workflows\Drafter;
use App\Modules\Workflows\Models\Log;
use App\Modules\Workflows\Models\Run;
use App\Modules\Workflows\Models\Workflow;
use App\Modules\Workflows\Rules;
use App\Modules\Workflows\Runner;
use App\Modules\Workflows\Steps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WorkflowController
{
    public function index(Request $request): Response
    {
        $runs = Run::query()->selectRaw('workflow_id, count(*) as n, count(*) filter (where status in (\'going\', \'waiting\', \'asking\')) as live, count(*) filter (where status = \'failed\') as bad')->groupBy('workflow_id')->toBase()->get()->keyBy('workflow_id');

        return Inertia::render('hq/workflows', [
            'workflows' => Workflow::query()->orderByRaw("case status when 'review' then 0 when 'on' then 1 when 'draft' then 2 else 3 end")->latest('id')->get()->map(fn (Workflow $w): array => ['id' => $w->id, 'name' => $w->name, 'status' => $w->status, 'when' => self::when($w), 'steps' => count($w->steps), 'runs' => (int) ($runs[$w->id]->n ?? 0), 'live' => (int) ($runs[$w->id]->live ?? 0), 'bad' => (int) ($runs[$w->id]->bad ?? 0)]),
            'asking' => Run::query()->with(['workflow', 'lead.person', 'lead.company'])->where('status', 'asking')->oldest('updated_at')->limit(30)->get()->map(fn (Run $r): array => ['id' => $r->id, 'workflow' => $r->workflow->name, 'leadId' => $r->lead_id, 'lead' => $r->lead->person->name.($r->lead->company ? ", {$r->lead->company->name}" : ''), 'text' => app(Words::class)->fill((string) ($r->steps[$r->at]['text'] ?? ''), $r->lead->person, $r->lead), 'when' => $r->started_at->toIso8601String()]),
            'ready' => array_map(fn (array $w): array => ['id' => $w['id'], 'name' => $w['name'], 'line' => $w['line']], Drafter::ready()), 'statuses' => Workflow::STATUSES,
            'claude' => Connection::query()->where('provider', 'claude')->where('status', 'on')->exists(),
        ]);
    }

    public function create(Request $request, Drafter $drafter): RedirectResponse
    {
        $d = $request->validate(['ready' => 'nullable|string', 'text' => 'nullable|string|min:10|max:1000'], ['text.min' => 'Say a little more. What happens, and what should follow?']);
        $note = 'Here is your draft. Read every step, then test it.';
        if (! empty($d['text'])) {
            $r = $drafter->draft($d['text']);
            if ($r === null) {
                throw ValidationException::withMessages(['text' => 'We could not find a good start. Choose one from the list, or start empty.']);
            }
            $w = $r['draft'];
            $note = $r['by'] === 'claude' ? 'Claude wrote this draft. Read every word before you use it.' : 'This is the closest one from our list. Change what does not fit.';
        } else {
            $w = collect(Drafter::ready())->firstWhere('id', $d['ready'] ?? '') ?? ['name' => 'New workflow', 'trigger' => 'lead', 'conditions' => [], 'steps' => []];
        }
        $new = Workflow::create(['name' => $w['name'], 'trigger' => $w['trigger'], 'trigger_value' => $w['trigger_value'] ?? null, 'conditions' => Rules::conditions($w['conditions'] ?? []), 'steps' => Rules::clean($w['steps']), 'ends' => $w['ends'] ?? array_keys(array_diff_key(Rules::ENDS, ['paid' => 1])), 'created_by' => $this->user($request)->id]);
        Audit::record('Workflows', 'created', "Created the workflow {$new->name}", $new);

        return to_route('hq.workflows.show', $new)->with('success', $note);
    }

    public function show(Request $request, Workflow $workflow): Response
    {
        $w = $workflow;
        $tab = $request->string('tab')->value() === 'runs' ? 'runs' : 'steps';

        return Inertia::render('hq/workflow', [
            'workflow' => [...$w->only(['id', 'name', 'trigger', 'trigger_value', 'conditions', 'steps', 'ends', 'status', 'asked_by', 'on_by']), 'onAt' => $w->on_at?->toIso8601String(), 'tested' => $w->tested_revision === $w->revision, 'writes' => $w->writes()],
            'problems' => (object) Rules::problems($w->trigger, $w->trigger_value, $w->conditions, $w->steps), 'tab' => $tab,
            'live' => $w->runs()->whereIn('status', Run::LIVE)->count(),
            'runs' => $tab === 'runs' ? $w->runs()->with(['lead.person', 'lead.company', 'logs'])->latest('id')->paginate(30)->withQueryString()->through(fn (Run $r): array => ['id' => $r->id, 'leadId' => $r->lead_id, 'lead' => $r->lead->person->name.($r->lead->company ? ", {$r->lead->company->name}" : ''), 'status' => $r->status, 'reason' => $r->reason, 'wake' => $r->wake_at?->toIso8601String(), 'when' => $r->started_at->toIso8601String(), 'logs' => $r->logs->sortBy('id')->values()->map(fn (Log $l): array => ['id' => $l->id, 'result' => $l->result, 'text' => $l->text, 'when' => $l->created_at->toIso8601String()])]) : null,
            'options' => ['triggers' => Rules::TRIGGERS, 'steps' => Rules::STEPS, 'ends' => Rules::ENDS, 'fields' => Rules::fields(), 'stages' => Lead::STAGES, 'moves' => Rules::STAGES, 'places' => Places::all(), 'blanks' => [...Words::BLANKS, ...Words::LEAD], 'statuses' => Workflow::STATUSES, 'runs' => Run::STATUSES,
                'people' => User::query()->whereNull('suspended_at')->orderBy('name')->get()->filter(fn (User $u): bool => $u->allows(Permission::LeadsEdit))->values()->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name]),
                'templates' => WhatsAppTemplate::query()->usable()->orderBy('name')->get()->map(fn (WhatsAppTemplate $t): array => ['id' => $t->id, 'name' => $t->name, 'body' => $t->body])],
            'leads' => Lead::query()->with(['person', 'company'])->open()->latest('id')->limit(30)->get()->map(fn (Lead $l): array => ['id' => $l->id, 'name' => $l->person->name.($l->company ? ", {$l->company->name}" : '')]),
            'trial' => $request->session()->get('trial'), 'mayApprove' => $this->user($request)->allows(Permission::WorkflowsApprove),
        ]);
    }

    public function save(Request $request, Workflow $workflow): RedirectResponse
    {
        if (in_array($workflow->status, ['on', 'review'], true)) {
            throw ValidationException::withMessages(['steps' => 'Switch it off first, then change it.']);
        }
        $d = $request->validate(['name' => 'required|string|max:120', 'trigger' => ['required', Rule::in(array_keys(Rules::TRIGGERS))], 'trigger_value' => 'nullable|string|max:20', 'conditions' => 'array|max:10', 'steps' => 'array|max:40', 'ends' => 'array', 'ends.*' => Rule::in(array_keys(Rules::ENDS))]);
        // A half-finished workflow may be saved. It just cannot be tested or switched on.
        $workflow->fill(['name' => $d['name'], 'trigger' => $d['trigger'], 'trigger_value' => in_array($d['trigger'], ['stage', 'quiet', 'late'], true) ? ($d['trigger_value'] ?? null) : null, 'conditions' => Rules::conditions($d['conditions'] ?? []), 'steps' => Rules::clean($d['steps'] ?? []), 'ends' => array_values($d['ends'] ?? [])]);
        if ($workflow->isDirty(['trigger', 'trigger_value', 'conditions', 'steps', 'ends'])) {
            $workflow->revision++;
        }
        $workflow->save();

        return back()->with('success', 'Saved.');
    }

    /** Shows what each step would do. Nothing is sent and nothing changes. */
    public function trial(Request $request, Workflow $workflow, Steps $steps): RedirectResponse
    {
        $this->whole($workflow);
        $d = $request->validate(['lead' => 'nullable|integer']);
        $lead = empty($d['lead']) ? $this->sample() : Lead::query()->with(['person.company', 'company', 'service', 'owner'])->findOrFail((int) $d['lead']);
        $out = [];
        $starts = true;
        foreach ($workflow->conditions as $c) {
            $ok = $steps->holds($c, $lead);
            $out[] = ['ok' => $ok, 'text' => Steps::say($c).($ok ? '. That is true, so it starts.' : '. That is not true, so it would not start.')];
            $starts = $starts && $ok;
        }
        foreach ($starts ? $workflow->steps : [] as $s) {
            $t = $steps->tell($s, $lead);
            $out[] = $t;
            if (! $t['ok']) {
                break;
            }
        }
        $workflow->update(['tested_revision' => $workflow->revision]);

        return back()->with('trial', ['name' => $lead->person->name.($lead->company ? ", {$lead->company->name}" : ''), 'made' => empty($d['lead']), 'steps' => $out]);
    }

    public function on(Request $request, Workflow $workflow): RedirectResponse
    {
        $this->whole($workflow);
        if ($workflow->tested_revision !== $workflow->revision) {
            throw ValidationException::withMessages(['on' => 'Test this version first.']);
        }
        $u = $this->user($request);
        $may = $u->allows(Permission::WorkflowsApprove);
        $workflow->update($may ? ['status' => 'on', 'on_by' => $u->name, 'on_at' => now()] : ['status' => 'review', 'asked_by' => $u->name]);
        Audit::record('Workflows', $may ? 'switched on' : 'asked', ($may ? 'Switched on' : 'Asked to switch on')." the workflow {$workflow->name}", $workflow);

        return back()->with('success', $may ? 'It is on. It starts with the next one, not with old ones.' : 'Sent to an administrator, who sees it on Today.');
    }

    public function off(Request $request, Workflow $workflow): RedirectResponse
    {
        $d = $request->validate(['finish' => 'boolean']);
        DB::transaction(function () use ($workflow, $d): void {
            $workflow->update(['status' => $workflow->status === 'on' ? 'off' : 'draft', 'asked_by' => null]);
            if (empty($d['finish'])) {
                $workflow->runs()->whereIn('status', Run::LIVE)->update(['status' => 'ended', 'reason' => 'The workflow was switched off', 'ended_at' => now(), 'wake_at' => null, 'updated_at' => now()]);
            }
            Audit::record('Workflows', 'switched off', "Switched off the workflow {$workflow->name}", $workflow);
        });

        return back()->with('success', 'It is off. You can change it now.');
    }

    public function remove(Workflow $workflow): RedirectResponse
    {
        if ($workflow->status === 'on' || $workflow->runs()->exists()) {
            throw ValidationException::withMessages(['on' => 'This workflow has a history, so it stays. Switch it off instead.']);
        }
        Audit::record('Workflows', 'deleted', "Deleted the workflow {$workflow->name}");
        $workflow->delete();

        return to_route('hq.workflows')->with('success', 'Deleted.');
    }

    public function decide(Request $request, Run $run, Runner $runner): RedirectResponse
    {
        $d = $request->validate(['yes' => 'required|boolean']);
        $u = $this->user($request);
        $runner->decide($run, (bool) $d['yes'], $u->name);
        Audit::record('Workflows', 'decided', ($d['yes'] ? 'Allowed' : 'Stopped')." a step of {$run->workflow->name}", $run->lead);

        return back()->with('success', $d['yes'] ? 'It goes on.' : 'It stops here.');
    }

    /** A person starts a failed one again from the step that did not work. */
    public function again(Run $run, Runner $runner): RedirectResponse
    {
        if ($run->status === 'failed') {
            $run->update(['status' => 'going', 'tries' => 0, 'reason' => null, 'ended_at' => null, 'wake_at' => null]);
            $runner->advance($run->id);
        }

        return back()->with('success', 'Tried again.');
    }

    private function whole(Workflow $w): void
    {
        if (Rules::problems($w->trigger, $w->trigger_value, $w->conditions, $w->steps) !== []) {
            throw ValidationException::withMessages(['on' => 'Some steps are not finished. They are marked in red.']);
        }
    }

    /** An invented lead, so a test never needs a real person. */
    private function sample(): Lead
    {
        $c = (new Company(['name' => 'Example Foods', 'size' => '20-99']));
        $p = (new Person(['name' => 'Nomsa Example', 'email' => 'nomsa@example.com', 'phone' => '082 000 0000', 'may_market' => true, 'may_whatsapp' => true]))->setRelation('company', $c);
        $p->phone_key = '0820000000';
        $p->id = 0;
        $s = Service::query()->orderBy('position')->first();

        return (new Lead(['reference' => 'L-SAMPLE', 'score' => 65, 'service_id' => $s?->id]))->setRelation('person', $p)->setRelation('company', $c)->setRelation('service', $s)->setRelation('owner', null);
    }

    private static function when(Workflow $w): string
    {
        $t = Rules::TRIGGERS[$w->trigger] ?? '';

        return match ($w->trigger) {
            'stage' => 'A lead moves to '.(Lead::STAGES[$w->trigger_value ?? ''] ?? '?'), 'quiet', 'late' => "{$t} for {$w->trigger_value} days", default => $t
        };
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
