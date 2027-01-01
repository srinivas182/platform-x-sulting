<?php

namespace App\Modules\Engagements\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Catalogue\Models\Partner;
use App\Modules\Crm\LeadScore;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Engagements\Access;
use App\Modules\Engagements\Delivery;
use App\Modules\Engagements\Files;
use App\Modules\Engagements\Guests;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\Models\Item;
use App\Modules\Engagements\Models\Member;
use App\Modules\Engagements\Models\Paper;
use App\Modules\Engagements\Models\Template;
use App\Modules\Engagements\Models\Value;
use App\Modules\Engagements\NextService;
use App\Modules\Engagements\Room;
use App\Modules\Identity\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Engagements in HQ. */
class WorkController
{
    public function __construct(private Access $access, private Delivery $delivery, private Guests $guests, private Room $room) {}

    public function index(Request $request): Response
    {
        $u = $this->user($request);
        $show = $request->string('show')->value();
        $sum = fn (string $often, string $column, array $in): float => (int) Value::query()->where('often', $often)->whereIn('engagement_id', $this->access->list($u)->select('id'))->whereIn('status', $in)->sum($column) / 100;

        return Inertia::render('hq/work', [
            'list' => $this->access->list($u)->with(['lead.person', 'lead.company', 'service', 'owner', 'values'])->when($show === 'closed', fn ($q) => $q->whereNotNull('closed_at'), fn ($q) => $q->whereNull('closed_at'))->latest('stage_at')->paginate(30)->withQueryString()->through(fn (Engagement $e): array => [...$this->room->head($e), 'confirmed' => $e->values->where('status', 'realised')->count(), 'late' => $e->due_on !== null && $e->closed_at === null && $e->due_on->format('Y-m-d') < now('Africa/Johannesburg')->format('Y-m-d')]),
            // Yearly and one-time amounts are different things, so they are never added together.
            'sums' => array_map(fn (string $o): array => ['often' => $o, 'found' => $sum($o, 'found_cents', ['found', 'approved', 'result', 'realised']), 'approved' => $sum($o, 'approved_cents', ['approved', 'result', 'realised']), 'realised' => $sum($o, 'result_cents', ['realised'])], ['year', 'once']),
            'show' => $show, 'stages' => Engagement::STAGES,
        ]);
    }

    public function show(Request $request, Engagement $engagement): Response
    {
        $u = $this->user($request);
        $this->access->see($u, $engagement);
        $can = $this->access->edits($u, $engagement);
        $staff = $can ? User::query()->whereNull('suspended_at')->orderBy('name')->get()->filter(Access::qualified(...))->values()->map(fn (User $s): array => ['id' => $s->id, 'name' => $s->name]) : [];

        return Inertia::render('hq/work-one', [...$this->room->hq($engagement, $u, $can), 'can' => $can, 'nextServices' => $can && in_array($engagement->stage, ['drive', 'closed'], true) ? app(NextService::class)->for($engagement) : [], 'manage' => $u->allows(Permission::EngagementsManage), 'staff' => $staff, 'partners' => $can ? Partner::query()->signed()->orderBy('name')->get(['id', 'name']) : [], 'stages' => Engagement::STAGES, 'kinds' => Item::KINDS, 'valueKinds' => Value::KINDS, 'valueStates' => Value::STATUSES, 'tab' => $request->string('tab')->value() ?: 'now']);
    }

    /** Opens a lead for the service that could help next. Someone phones first. */
    public function suggest(Request $request, Engagement $engagement, NextService $next): RedirectResponse
    {
        $u = $this->user($request);
        $this->access->edit($u, $engagement);
        $d = $request->validate(['service_id' => 'required|integer']);
        $engagement->load(['lead', 'service']);
        $s = collect($next->for($engagement))->firstWhere('id', (int) $d['service_id']) ?? abort(422);
        $l = Lead::create(['reference' => 'L-'.Str::upper(Str::random(6)), 'person_id' => $engagement->lead->person_id, 'company_id' => $engagement->lead->company_id, 'service_id' => $s['id'], 'owner_id' => $engagement->lead->owner_id, 'stage_at' => now(), 'source' => ['how' => "After {$engagement->reference}"]]);
        Activity::log($l, 'task', "Talk about {$s['name']}. {$s['why']}", ['due_on' => now('Africa/Johannesburg')->addWeekdays(5)->toDateString(), 'user_id' => $l->owner_id]);
        LeadScore::refresh($l);
        Audit::record('Work', 'suggested', "Opened a lead for {$s['name']} after {$engagement->reference}", $l);

        return back()->with('success', 'A lead is open, with a task to talk about it.');
    }

    /** The client's own page, with nothing to press. */
    public function preview(Request $request, Engagement $engagement): Response
    {
        $this->access->see($this->user($request), $engagement);

        return Inertia::render('portal/work', [...$this->room->client($engagement, null), 'preview' => true, 'stages' => Engagement::STAGES, 'means' => Engagement::MEANS, 'valueStates' => Value::STATUSES, 'tab' => 'now']);
    }

    public function update(Request $request, Engagement $engagement): RedirectResponse
    {
        $this->access->edit($this->user($request), $engagement);
        $d = $request->validate(['owner_id' => 'nullable|integer', 'due_on' => 'nullable|date_format:Y-m-d', 'next_step' => 'nullable|string|max:200', 'next_on' => 'nullable|date_format:Y-m-d']);
        if (! empty($d['owner_id'])) {
            $owner = User::query()->whereKey((int) $d['owner_id'])->first();
            if (! $owner || ! Access::qualified($owner)) {
                throw ValidationException::withMessages(['owner_id' => 'Choose a consultant or an administrator.']);
            }
            $this->guests->team($engagement, $owner, 'Engagement lead');
        }
        $engagement->fill($d);
        $changes = Audit::diff($engagement, ['owner_id' => 'Lead', 'due_on' => 'Finish by', 'next_step' => 'Next step', 'next_on' => 'Next step on']);
        $told = $engagement->isDirty('next_step') && $engagement->next_step !== null;
        $engagement->save();
        if ($changes) {
            Audit::record('Work', 'changed', "Changed {$engagement->reference}", $engagement, $changes);
        }
        if ($told) {
            $this->guests->tell($engagement, 'There is a new next step in your work');
        }

        return back()->with('success', 'Saved.');
    }

    public function stage(Request $request, Engagement $engagement): RedirectResponse
    {
        $this->access->edit($this->user($request), $engagement);
        $d = $request->validate(['to' => ['required', Rule::in(array_keys(Engagement::STAGES))], 'reason' => 'nullable|string|max:300']);
        $engagement->load(['items', 'papers', 'members', 'values', 'lead']);
        $this->delivery->move($engagement, $d['to'], $d['reason'] ?? null);

        return back()->with('success', $d['to'] === 'closed' ? 'Closed. Partners can no longer open it.' : 'Moved to '.Engagement::STAGES[$d['to']].'. The client has been told.');
    }

    public function item(Request $request, Engagement $engagement, ?Item $item = null): RedirectResponse
    {
        $this->access->edit($this->user($request), $engagement);
        abort_if($item && $item->engagement_id !== $engagement->id, 404);
        $d = $request->validate(['kind' => ['required', Rule::in(array_keys(Item::KINDS))], 'stage' => ['required', Rule::in(array_diff(array_keys(Engagement::STAGES), ['closed']))], 'title' => 'required|string|max:200', 'body' => 'nullable|string|max:3000', 'member_id' => ['nullable', 'integer', Rule::exists('engagement_members', 'id')->where('engagement_id', $engagement->id)->whereNull('ended_at')], 'level' => 'nullable|in:low,medium,high', 'due_on' => 'nullable|date_format:Y-m-d', 'shared' => 'boolean']);
        $side = isset($d['member_id']) ? Member::query()->whereKey($d['member_id'])->value('side') : null;
        // A client cannot do or approve what they cannot see.
        $d['shared'] = ! empty($d['shared']) || $d['kind'] === 'approval' || $side === 'client';
        if ($item?->status === 'done' && $item->kind === 'approval') {
            throw ValidationException::withMessages(['title' => 'The client already approved this, so it stays as it is.']);
        }
        $new = $item === null;
        $item ??= new Item(['engagement_id' => $engagement->id, 'position' => 999]);
        $before = $item->member_id;
        $item->fill([...$d, 'level' => in_array($d['kind'], ['risk', 'issue'], true) ? $d['level'] ?? 'medium' : null, ...($d['kind'] === 'approval' && $item->status === 'refused' ? ['status' => 'open', 'answer' => null] : [])])->save();
        if ($side !== null && $side !== 'team' && $item->member_id !== $before && ($m = Member::query()->find($item->member_id)) && $m->user_id) {
            $this->guests->send($m, 'There is something for you to do');
        } elseif ($new && $item->kind === 'approval' && $item->stage === $engagement->stage) {
            $this->guests->tell($engagement, 'Something needs your approval', true);
        }

        return back()->with('success', 'Saved.');
    }

    public function done(Request $request, Engagement $engagement, Item $item): RedirectResponse
    {
        $u = $this->user($request);
        $this->access->edit($u, $engagement);
        abort_if($item->engagement_id !== $engagement->id, 404);
        if ($item->kind === 'approval') {
            throw ValidationException::withMessages(['item' => 'Only the client can approve this.']);
        }
        $d = $request->validate(['done' => 'required|boolean', 'answer' => 'nullable|string|max:500']);
        $item->update(['status' => $d['done'] ? 'done' : 'open', 'done_by' => $d['done'] ? $u->name : null, 'done_at' => $d['done'] ? now() : null, 'answer' => $d['answer'] ?? $item->answer]);

        return back();
    }

    public function dropItem(Request $request, Engagement $engagement, Item $item): RedirectResponse
    {
        $this->access->edit($this->user($request), $engagement);
        abort_if($item->engagement_id !== $engagement->id, 404);
        if ($item->kind === 'approval' && $item->status !== 'open') {
            throw ValidationException::withMessages(['item' => 'The client already answered this, so it stays on record.']);
        }
        Audit::record('Work', 'removed', "Removed “{$item->title}” from {$engagement->reference}", $engagement);
        $item->delete();

        return back()->with('success', 'Removed.');
    }

    public function paper(Request $request, Engagement $engagement): RedirectResponse
    {
        $u = $this->user($request);
        $this->access->edit($u, $engagement);
        $d = $request->validate(['title' => 'required|string|max:160', 'body' => 'nullable|required_without:file|string|max:10000', 'file' => Files::rules(), 'finding' => 'boolean', 'for_partners' => 'boolean'], [...Files::words(), 'body.required_without' => 'Write something or add a file.']);
        $f = $request->file('file');
        $engagement->papers()->create(['title' => $d['title'], 'body' => $d['body'] ?? null, 'finding' => ! empty($d['finding']), 'for_partners' => ! empty($d['for_partners']), 'file' => $f instanceof UploadedFile ? Files::keep($f, $engagement->id) : null, 'author_id' => $u->id, 'author_name' => $u->name]);

        return back()->with('success', 'Saved. The client does not see it yet.');
    }

    public function paperStep(Request $request, Engagement $engagement, Paper $paper): RedirectResponse
    {
        $u = $this->user($request);
        $this->access->edit($u, $engagement);
        abort_if($paper->engagement_id !== $engagement->id || $paper->side === 'client', 404);
        $d = $request->validate(['step' => 'required|in:share,ask,pass,return,hide,partners', 'note' => 'nullable|required_if:step,return|string|max:500'], ['note.required_if' => 'Say what needs to change.']);
        $stop = fn (string $m) => throw ValidationException::withMessages(['paper' => $m]);
        $share = function () use ($paper, $engagement): void {
            $paper->update(['status' => 'shared', 'side' => 'team', 'shared_at' => now()]);
            $this->guests->tell($engagement, 'There is a new document for you');
            Audit::record('Work', 'shared', "Shared “{$paper->title}” with the client of {$engagement->reference}", $engagement);
        };
        match ($d['step']) {
            'share' => $paper->finding ? $stop('A second qualified person must review a finding first.') : $share(),
            'ask' => in_array($paper->status, ['draft', 'returned'], true) ? $paper->update(['status' => 'review', 'review_note' => null]) : $stop('This is not a draft.'),
            'pass', 'return' => null,
            'hide' => $paper->update(['status' => 'draft', 'shared_at' => null, 'reviewed_at' => null, 'reviewer_id' => null, 'reviewer_name' => null]),
            default => $paper->update(['for_partners' => ! $paper->for_partners]),
        };
        if (in_array($d['step'], ['pass', 'return'], true)) {
            if ($paper->status !== 'review') {
                $stop('Someone has already dealt with this.');
            }
            if ($paper->author_id === $u->id || ! Access::qualified($u)) {
                $stop('The person who wrote a finding cannot review it.');
            }
            $paper->update(['reviewer_id' => $u->id, 'reviewer_name' => $u->name, 'reviewed_at' => now(), 'review_note' => $d['note'] ?? null, ...($d['step'] === 'return' ? ['status' => 'returned'] : [])]);
            Audit::record('Work', $d['step'] === 'pass' ? 'reviewed' : 'returned', ($d['step'] === 'pass' ? 'Reviewed and passed' : 'Sent back')." “{$paper->title}” for {$engagement->reference}", $engagement, isset($d['note']) ? ['Note' => ['from' => null, 'to' => $d['note']]] : []);
            if ($d['step'] === 'pass') {
                $share();
            }
        }
        if ($d['step'] === 'hide') {
            Audit::record('Work', 'hid', "Took “{$paper->title}” back from the client of {$engagement->reference}", $engagement);
        }

        return back()->with('success', ['share' => 'The client can see it now.', 'ask' => 'Waiting for a second person to review it.', 'pass' => 'Passed and shared with the client.', 'return' => 'Sent back with your note.', 'hide' => 'The client can no longer see it.', 'partners' => $paper->for_partners ? 'Partners on this work can see it.' : 'Partners can no longer see it.'][$d['step']]);
    }

    public function file(Request $request, Engagement $engagement, Paper $paper): StreamedResponse
    {
        $this->access->see($this->user($request), $engagement);
        abort_if($paper->engagement_id !== $engagement->id, 404);

        return Files::send($paper->file);
    }

    public function value(Request $request, Engagement $engagement, ?Value $value = null): RedirectResponse
    {
        $this->access->edit($this->user($request), $engagement);
        abort_if($value && $value->engagement_id !== $engagement->id, 404);
        if ($value && $value->status !== 'found') {
            throw ValidationException::withMessages(['value' => 'The client already decided on this. Add a new line instead.']);
        }
        $d = $request->validate(['title' => 'required|string|max:200', 'kind' => ['required', Rule::in(array_keys(Value::KINDS))], 'often' => 'required|in:once,year', 'start' => 'required|string|max:300', 'method' => 'required|string|max:500', 'owner_name' => 'required|string|max:120', 'found' => 'required|numeric|min:1|max:100000000000'], ['start.required' => 'Say where things stand today.', 'method.required' => 'Say how you worked it out.', 'owner_name.required' => 'Who will make it happen?']);
        $value ??= new Value(['engagement_id' => $engagement->id]);
        $new = ! $value->exists;
        $value->fill([...collect($d)->except('found')->all(), 'found_cents' => (int) round($d['found'] * 100)])->save();
        if ($new) {
            $this->guests->tell($engagement, 'We found value for you to look at', true);
        }

        return back()->with('success', 'Saved. The client decides if it goes ahead.');
    }

    public function result(Request $request, Engagement $engagement, Value $value): RedirectResponse
    {
        $this->access->edit($this->user($request), $engagement);
        abort_if($value->engagement_id !== $engagement->id, 404);
        if (! in_array($value->status, ['approved', 'result'], true)) {
            throw ValidationException::withMessages(['value' => 'The client must approve this first.']);
        }
        $d = $request->validate(['result' => 'required|numeric|min:0|max:100000000000', 'result_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'result_note' => 'required|string|max:500', 'file' => Files::rules()], [...Files::words(), 'result_note.required' => 'Say what proves it.', 'result_on.before_or_equal' => 'Use the day you measured it.']);
        $f = $request->file('file');
        $value->update(['status' => 'result', 'result_cents' => (int) round($d['result'] * 100), 'result_on' => $d['result_on'], 'result_note' => $d['result_note'], 'query' => null, ...($f instanceof UploadedFile ? ['proof' => Files::keep($f, $engagement->id)] : [])]);
        $this->guests->tell($engagement, 'Please confirm a result', true);
        Audit::record('Work', 'recorded', "Recorded a result for “{$value->title}” in {$engagement->reference}", $engagement);

        return back()->with('success', 'Recorded. It counts once the client confirms it.');
    }

    public function dropValue(Request $request, Engagement $engagement, Value $value): RedirectResponse
    {
        $this->access->edit($this->user($request), $engagement);
        abort_if($value->engagement_id !== $engagement->id, 404);
        $d = $request->validate(['reason' => 'required|string|max:300'], ['reason.required' => 'Say why it is not going ahead.']);
        if ($value->status === 'realised') {
            throw ValidationException::withMessages(['value' => 'The client confirmed this, so it stays on record.']);
        }
        $value->update(['status' => 'rejected', 'reason' => $d['reason']]);
        Audit::record('Work', 'stopped', "Stopped “{$value->title}” in {$engagement->reference}", $engagement, ['Reason' => ['from' => null, 'to' => $d['reason']]]);

        return back()->with('success', 'Marked as not going ahead.');
    }

    public function valueFile(Request $request, Engagement $engagement, Value $value): StreamedResponse
    {
        $this->access->see($this->user($request), $engagement);
        abort_if($value->engagement_id !== $engagement->id, 404);

        return Files::send($value->proof);
    }

    public function message(Request $request, Engagement $engagement): RedirectResponse
    {
        $u = $this->user($request);
        $this->access->edit($u, $engagement);
        $d = $request->validate(['body' => 'required|string|max:5000', 'thread' => ['nullable', 'integer', Rule::exists('engagement_members', 'id')->where('engagement_id', $engagement->id)->where('side', 'partner')]]);
        $engagement->messages()->create(['member_id' => $d['thread'] ?? null, 'from_team' => true, 'user_id' => $u->id, 'name' => $u->name, 'body' => $d['body'], 'created_at' => now()]);
        $m = isset($d['thread']) ? $engagement->members()->active()->find($d['thread']) : null;
        if ($m instanceof Member) {
            $this->guests->send($m, 'You have a new message');
        } elseif (! isset($d['thread'])) {
            $this->guests->tell($engagement, 'You have a new message');
        }

        return back()->with('success', 'Sent.');
    }

    public function add(Request $request, Engagement $engagement): RedirectResponse
    {
        $u = $this->user($request);
        $this->access->edit($u, $engagement);
        $request->merge(['email' => $request->string('email')->trim()->lower()->value() ?: null]);
        $d = $request->validate(['side' => 'required|in:team,partner,client', 'user_id' => 'nullable|required_if:side,team|integer', 'name' => 'nullable|required_unless:side,team|string|max:120', 'email' => 'nullable|required_unless:side,team|email|max:190', 'job' => 'nullable|string|max:160', 'main' => 'boolean', 'until' => 'nullable|date_format:Y-m-d|after_or_equal:today', 'partner_id' => 'nullable|required_if:side,partner|integer'], ['user_id.required_if' => 'Choose someone.', 'name.required_unless' => 'Add their name.', 'email.required_unless' => 'Add their email address.', 'partner_id.required_if' => 'Choose the partner firm.']);
        if ($d['side'] === 'team') {
            $s = User::query()->whereKey((int) $d['user_id'])->first();
            if (! $s || ! Access::qualified($s)) {
                throw ValidationException::withMessages(['user_id' => 'Choose a consultant or an administrator.']);
            }
            $this->guests->team($engagement, $s, $d['job'] ?? null);
            Audit::record('Work', 'added', "Added {$s->name} to the team of {$engagement->reference}", $engagement);

            return back()->with('success', "{$s->name} is on the team.");
        }
        $this->guests->guest($engagement, $u, $d['side'], ['name' => (string) $d['name'], 'email' => (string) $d['email'], 'job' => $d['job'] ?? null, 'main' => ! empty($d['main']), 'until' => $d['until'] ?? null, 'partner_id' => $d['partner_id'] ?? null]);

        return back()->with('success', "{$d['name']} gets an email with a private link.");
    }

    public function remove(Request $request, Engagement $engagement, Member $member): RedirectResponse
    {
        $this->access->edit($this->user($request), $engagement);
        abort_if($member->engagement_id !== $engagement->id, 404);
        if ($member->side === 'team' && $member->user_id === $engagement->owner_id) {
            throw ValidationException::withMessages(['person' => 'Choose another lead first.']);
        }
        $this->guests->end($member);

        return back()->with('success', "{$member->name} can no longer open this work.");
    }

    /** Asked on its own, and only after the client told us they were happy. */
    public function story(Request $request, Engagement $engagement): RedirectResponse
    {
        $this->access->edit($this->user($request), $engagement);
        if ($engagement->story !== null) {
            throw ValidationException::withMessages(['story' => 'You have already asked.']);
        }
        if (! $engagement->feedback()->where('score', '>=', 4)->exists() || ! $engagement->values()->where('status', 'realised')->exists()) {
            throw ValidationException::withMessages(['story' => 'Ask only after good feedback and a confirmed result.']);
        }
        $engagement->update(['story' => 'asked']);
        $this->guests->tell($engagement, 'We have a request for you', true);
        Audit::record('Work', 'asked', "Asked the client of {$engagement->reference} about a case study", $engagement);

        return back()->with('success', 'The client has been asked. They are free to say no.');
    }

    public function templates(): Response
    {
        return Inertia::render('hq/work-templates', ['templates' => Template::query()->with('service')->get()->sortBy('service.position')->values()->map(fn (Template $t): array => ['id' => $t->id, 'name' => $t->service->name ?? $t->name, 'items' => $t->items]), 'stages' => array_diff_key(Engagement::STAGES, ['closed' => 1])]);
    }

    public function saveTemplate(Request $request, Template $template): RedirectResponse
    {
        $d = $request->validate(['items' => 'required|array|min:1|max:80', 'items.*.stage' => ['required', Rule::in(array_diff(array_keys(Engagement::STAGES), ['closed']))], 'items.*.kind' => 'required|in:task,milestone,approval', 'items.*.title' => 'required|string|max:200', 'items.*.client' => 'required|boolean'], ['items.*.title.required' => 'Fill in every line, or remove it.']);
        $template->update(['items' => array_values($d['items'])]);
        Audit::record('Work', 'changed', 'Changed the work plan for '.($template->service->name ?? $template->name), $template);

        return back()->with('success', 'Saved. Work already started stays as it is.');
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
