<?php

namespace App\Modules\Engagements\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Crm\Models\Activity;
use App\Modules\Engagements\Access;
use App\Modules\Engagements\Files;
use App\Modules\Engagements\Guests;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\Models\Feedback;
use App\Modules\Engagements\Models\Item;
use App\Modules\Engagements\Models\Member;
use App\Modules\Engagements\Models\Paper;
use App\Modules\Engagements\Models\Value;
use App\Modules\Engagements\Room;
use App\Modules\Identity\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What clients and partners see after signing in. Every action checks that the work is theirs. */
class PortalController
{
    public function __construct(private Access $access, private Guests $guests, private Room $room) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $mine = Member::query()->active()->where('user_id', $this->user($request)->id)->where('side', '!=', 'team')->with(['engagement.lead.person', 'engagement.lead.company', 'engagement.service', 'engagement.owner'])->latest('id')->get();
        $u = $this->user($request);
        $shares = $u->hasRole(Role::Client) || $u->hasRole(Role::Affiliate);
        if ($mine->isEmpty() && $u->hasRole(Role::Agent)) {
            return to_route('portal.agent');
        }
        if ($mine->isEmpty() && $u->hasRole(Role::Affiliate)) {
            return to_route('portal.share');
        }
        if ($mine->count() === 1 && ! $request->boolean('all')) {
            return to_route('portal.show', $mine->firstOrFail()->engagement_id);
        }

        return Inertia::render('portal/home', ['shares' => $shares, 'list' => $mine->map(fn (Member $m): array => [...$this->room->head($m->engagement), 'side' => $m->side]), 'stages' => Engagement::STAGES]);
    }

    public function show(Request $request, Engagement $engagement): Response
    {
        $m = $this->access->guest($this->user($request), $engagement);
        $m->update(['seen_at' => now()]);
        $tab = $request->string('tab')->value() ?: 'now';

        return $m->side === 'partner'
            ? Inertia::render('portal/assignment', [...$this->room->partner($engagement, $m), 'stages' => Engagement::STAGES])
            : Inertia::render('portal/work', [...$this->room->client($engagement, $m), 'preview' => false, 'stages' => Engagement::STAGES, 'means' => Engagement::MEANS, 'valueStates' => Value::STATUSES, 'tab' => $tab]);
    }

    public function item(Request $request, Engagement $engagement, Item $item): RedirectResponse
    {
        $m = $this->access->guest($this->user($request), $engagement);
        $theirs = $item->member_id === $m->id && $item->kind !== 'approval';
        abort_unless($item->engagement_id === $engagement->id && ($theirs || ($m->side === 'client' && $item->kind === 'approval' && $item->shared)), 404);
        $d = $request->validate(['yes' => 'required|boolean', 'answer' => 'nullable|string|max:500']);
        if ($item->kind === 'approval') {
            $this->main($m);
            if (! $d['yes'] && empty($d['answer'])) {
                throw ValidationException::withMessages(['answer' => 'Tell us what should change.']);
            }
        }
        if ($item->status === 'done') {
            throw ValidationException::withMessages(['answer' => 'This is already finished.']);
        }
        $item->update(['status' => $d['yes'] ? 'done' : ($item->kind === 'approval' ? 'refused' : 'open'), 'answer' => $d['answer'] ?? null, 'done_by' => $d['yes'] || $item->kind === 'approval' ? $m->name : null, 'done_at' => $d['yes'] ? now() : null]);
        if ($item->kind === 'approval') {
            Audit::record('Work', $d['yes'] ? 'approved' : 'did not approve', 'The client '.($d['yes'] ? 'approved' : 'did not approve')." “{$item->title}” in {$engagement->reference}", $engagement);
        }
        $this->guests->tellTeam($engagement, $item->kind === 'approval' ? ($d['yes'] ? 'the client approved a step' : 'the client wants a change') : 'a task is finished', 'plan');

        return back()->with('success', $item->kind === 'approval' ? ($d['yes'] ? 'Thank you. We will carry on.' : 'Thank you. We will change it and ask you again.') : 'Thank you. It is marked as done.');
    }

    public function value(Request $request, Engagement $engagement, Value $value): RedirectResponse
    {
        $u = $this->user($request);
        $m = $this->client($u, $engagement);
        $this->main($m);
        $d = $request->validate(['step' => 'required|in:approve,reject,confirm,query', 'amount' => 'nullable|integer', 'note' => 'nullable|required_if:step,query,reject|string|max:300'], ['note.required_if' => 'Tell us why in a line.']);
        DB::transaction(function () use ($engagement, $value, $d, $m, $u): void {
            $v = Value::query()->where('engagement_id', $engagement->id)->whereKey($value->id)->lockForUpdate()->firstOrFail();
            $want = in_array($d['step'], ['approve', 'reject'], true) ? 'found' : 'result';
            $seen = $want === 'found' ? $v->found_cents : $v->result_cents;
            if ($v->status !== $want || ($d['amount'] ?? null) !== $seen) {
                throw ValidationException::withMessages(['value' => 'This changed since you opened the page. Reload and look again.']);
            }
            $v->update(match ($d['step']) {
                'approve' => ['status' => 'approved', 'approved_cents' => $v->found_cents, 'approved_by' => $m->name, 'approved_at' => now()],
                'reject' => ['status' => 'rejected', 'reason' => $d['note']],
                'confirm' => ['status' => 'realised', 'confirmed_user_id' => $u->id, 'confirmed_by' => $m->name, 'confirmed_at' => now()],
                default => ['status' => 'approved', 'query' => $d['note'], 'result_cents' => null],
            });
            $word = ['approve' => 'approved', 'reject' => 'did not want', 'confirm' => 'confirmed', 'query' => 'questioned'][$d['step']];
            Audit::record('Work', $word, "{$m->name} {$word} “{$v->title}” in {$engagement->reference}", $engagement);
            if ($d['step'] === 'confirm') {
                Activity::log($engagement->lead, 'engagement', "{$m->name} confirmed a result: {$v->title}", ['by_name' => $m->name, 'file' => ['href' => "/hq/engagements/{$engagement->id}?tab=value", 'label' => 'Open the work']]);
            }
        });
        $this->guests->tellTeam($engagement, 'the client answered about value', 'value');

        return back()->with('success', ['approve' => 'Approved. We will go after it.', 'reject' => 'Thank you. We will leave it.', 'confirm' => 'Confirmed. Well done to your team.', 'query' => 'Thank you. We will check it and come back to you.'][$d['step']]);
    }

    public function message(Request $request, Engagement $engagement): RedirectResponse
    {
        $u = $this->user($request);
        $m = $this->access->guest($u, $engagement);
        $d = $request->validate(['body' => 'required|string|max:5000'], ['body.required' => 'Write your message first.']);
        $engagement->messages()->create(['member_id' => $m->side === 'partner' ? $m->id : null, 'from_team' => false, 'user_id' => $u->id, 'name' => $m->name, 'body' => $d['body'], 'created_at' => now()]);
        $this->guests->tellTeam($engagement, 'a new message', 'messages');

        return back()->with('success', 'Sent. We will answer here.');
    }

    public function paper(Request $request, Engagement $engagement): RedirectResponse
    {
        $u = $this->user($request);
        $m = $this->access->guest($u, $engagement);
        $d = $request->validate(['title' => 'required|string|max:160', 'file' => Files::rules(true), 'finding' => 'boolean'], [...Files::words(), 'title.required' => 'Say what it is.']);
        if ($engagement->papers()->where('author_id', $u->id)->where('created_at', '>', now()->subDay())->count() >= 50) {
            throw ValidationException::withMessages(['file' => 'That is a lot of files for one day. Please speak to us.']);
        }
        $f = $request->file('file');
        abort_if(! $f instanceof UploadedFile, 422);
        $partner = $m->side === 'partner';
        // A partner's finding always waits for a review. Their other files wait for the team to share them.
        $engagement->papers()->create(['title' => $d['title'], 'file' => Files::keep($f, $engagement->id), 'side' => $m->side, 'finding' => $partner && ! empty($d['finding']), 'status' => $partner ? (empty($d['finding']) ? 'draft' : 'review') : 'shared', 'shared_at' => $partner ? null : now(), 'author_id' => $u->id, 'author_name' => $m->name]);
        $this->guests->tellTeam($engagement, 'a new document', 'papers');

        return back()->with('success', 'Your document is with us.');
    }

    public function file(Request $request, Engagement $engagement, Paper $paper): StreamedResponse
    {
        $m = $this->access->guest($this->user($request), $engagement);
        $sees = $m->side === 'partner' ? $paper->for_partners || $paper->author_id === $m->user_id : $paper->status === 'shared' && $paper->side !== 'partner';
        abort_unless($paper->engagement_id === $engagement->id && $sees, 404);

        return Files::send($paper->file);
    }

    public function valueFile(Request $request, Engagement $engagement, Value $value): StreamedResponse
    {
        $this->client($this->user($request), $engagement);
        abort_if($value->engagement_id !== $engagement->id, 404);

        return Files::send($value->proof);
    }

    public function feedback(Request $request, Engagement $engagement, Feedback $feedback): RedirectResponse
    {
        $m = $this->client($this->user($request), $engagement);
        $this->main($m);
        abort_if($feedback->engagement_id !== $engagement->id || $feedback->answered_at !== null, 404);
        $d = $request->validate(['score' => 'required|integer|between:1,5', 'words' => 'nullable|string|max:1000'], ['score.required' => 'Choose one.']);
        $feedback->update([...$d, 'by_name' => $m->name, 'answered_at' => now()]);
        $this->guests->tellTeam($engagement, $d['score'] <= 2 ? 'the client is not happy. Phone them today' : 'new feedback');

        return back()->with('success', $d['score'] <= 2 ? 'Thank you for being honest. We will contact you.' : 'Thank you. This helps us.');
    }

    public function story(Request $request, Engagement $engagement): RedirectResponse
    {
        $m = $this->client($this->user($request), $engagement);
        $this->main($m);
        abort_if($engagement->story !== 'asked', 404);
        $yes = $request->validate(['yes' => 'required|boolean'])['yes'];
        $engagement->update(['story' => $yes ? 'yes' : 'no', 'story_at' => now(), 'story_by' => $m->name]);
        Audit::record('Work', $yes ? 'agreed' : 'declined', "{$m->name} ".($yes ? 'is open to' : 'said no to')." a case study about {$engagement->reference}", $engagement);

        return back()->with('success', $yes ? 'Thank you. We will write it and ask you to approve every word first.' : 'Of course. Thank you for telling us.');
    }

    private function client(User $u, Engagement $e): Member
    {
        $m = $this->access->guest($u, $e);
        abort_if($m->side !== 'client', 404);

        return $m;
    }

    private function main(Member $m): void
    {
        abort_unless($m->main, 403);
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
