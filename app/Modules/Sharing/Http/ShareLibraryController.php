<?php

namespace App\Modules\Sharing\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Commissions\Review;
use App\Modules\Crm\Models\Person;
use App\Modules\Identity\Permission;
use App\Modules\Sharing\Kit;
use App\Modules\Sharing\Models\Card;
use App\Modules\Sharing\Models\Link;
use App\Modules\Sharing\Models\Referral;
use App\Modules\Sharing\Models\Terms;
use App\Modules\Sharing\Programme;
use App\Modules\Sharing\Referrals;
use App\Modules\Sharing\Sharers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The share library, referrals and terms in HQ. */
class ShareLibraryController
{
    public function __construct(private Kit $kit, private Programme $programme) {}

    public function index(Request $request): Response
    {
        $totals = $this->kit->totals();

        return Inertia::render('hq/share', [
            'cards' => Card::query()->with(['service', 'sector'])->orderBy('position')->orderBy('id')->get()->map(fn (Card $c): array => [...$this->row($c), 'totals' => $totals[$c->id] ?? null]),
            'problems' => Service::PROBLEMS, 'mine' => $this->kit->for(Link::forStaff($this->user($request))),
        ]);
    }

    public function show(Request $request, Card $card): Response
    {
        $card->load(['service', 'sector']);
        $link = Link::forStaff($this->user($request));

        return Inertia::render('hq/share-card', [
            'card' => [...$this->row($card), 'texts' => $card->texts, 'serviceId' => $card->service_id, 'sectorId' => $card->sector_id, 'from' => $card->live_from?->timezone('Africa/Johannesburg')->format('Y-m-d'), 'until' => $card->live_until?->timezone('Africa/Johannesburg')->format('Y-m-d'), 'asked' => $card->asked_by, 'approved' => $card->approved_by, 'approvedAt' => $card->approved_at?->toIso8601String(), 'note' => $card->note],
            'totals' => $this->kit->totals()[$card->id] ?? null, 'services' => Service::query()->orderBy('position')->get(['id', 'name']), 'sectors' => Sector::query()->orderBy('position')->get(['id', 'name']), 'looks' => Card::LOOKS,
            'share' => $card->shown() === 'live' ? [...$this->kit->for($link), 'cards' => [$this->kit->card($card, $link)]] : null,
        ]);
    }

    public function store(): RedirectResponse
    {
        $c = Card::create(['name' => 'New card', 'headline' => 'Ask one question people care about', 'line' => 'A free check. You see your score before we ask who you are.', 'texts' => ['social' => '', 'whatsapp' => '', 'subject' => '', 'email' => ''], 'position' => 999]);

        return to_route('hq.share.show', $c);
    }

    public function save(Request $request, Card $card): RedirectResponse
    {
        $d = $request->validate([
            'name' => 'required|string|max:120', 'headline' => 'required|string|max:90', 'line' => 'required|string|max:140', 'look' => ['required', Rule::in(array_keys(Card::LOOKS))], 'campaign' => 'nullable|string|max:80', 'service_id' => 'nullable|exists:services,id', 'sector_id' => 'nullable|exists:sectors,id',
            'texts.social' => 'required|string|max:240', 'texts.whatsapp' => 'required|string|max:500', 'texts.subject' => 'required|string|max:120', 'texts.email' => 'required|string|max:1500',
            'live_from' => 'nullable|date_format:Y-m-d', 'live_until' => 'nullable|date_format:Y-m-d|after:today|after:live_from',
        ], ['texts.*.required' => 'Write this text.', 'texts.social.max' => 'Keep it under 240 letters, so it fits on X with the link.', 'live_until.after' => 'Choose a later day.']);
        $day = fn (?string $x, string $time): ?Carbon => $x ? Carbon::parse("{$x} {$time}", 'Africa/Johannesburg')->utc() : null;
        // New words are new claims, so a live card goes back to waiting until someone approves it again.
        $card->fill([...collect($d)->except(['live_from', 'live_until'])->all(), 'live_from' => $day($d['live_from'] ?? null, '00:00'), 'live_until' => $day($d['live_until'] ?? null, '23:59'), 'status' => 'draft', 'approved_by' => null, 'approved_at' => null, 'note' => null])->save();

        return back()->with('success', 'Saved as a draft. It goes live after approval.');
    }

    public function step(Request $request, Card $card): RedirectResponse
    {
        $u = $this->user($request);
        $d = $request->validate(['step' => 'required|in:ask,approve,return,withdraw', 'note' => 'nullable|required_if:step,return|string|max:300'], ['note.required_if' => 'Say what needs to change.']);
        $may = $u->allows(Permission::ContentPublish);
        abort_if(! $may && $d['step'] !== 'ask', 403);
        $right = match ($d['step']) {
            'ask' => in_array($card->status, ['draft', 'withdrawn'], true), 'approve' => $card->status !== 'live', 'return' => $card->status === 'review', default => $card->status === 'live'
        };
        if (! $right) {
            throw ValidationException::withMessages(['step' => 'This card changed since you opened it. Reload the page.']);
        }
        if (in_array($d['step'], ['ask', 'approve'], true) && ($card->texts['social'] === '' || $card->texts['whatsapp'] === '' || $card->texts['email'] === '')) {
            throw ValidationException::withMessages(['step' => 'Write and save all the texts first.']);
        }
        $card->update(match ($d['step']) {
            'ask' => ['status' => 'review', 'asked_by' => $u->name, 'note' => null],
            'approve' => ['status' => 'live', 'approved_by' => $u->name, 'approved_at' => now(), 'note' => null],
            'return' => ['status' => 'draft', 'note' => $d['note']],
            default => ['status' => 'withdrawn'],
        });
        Audit::record('Sharing', $d['step'], ['ask' => 'Asked for approval of', 'approve' => 'Approved', 'return' => 'Sent back', 'withdraw' => 'Withdrew'][$d['step']]." the share card “{$card->name}”", $card);

        return back()->with('success', ['ask' => 'Waiting for approval.', 'approve' => 'Approved. People can share it now.', 'return' => 'Sent back with your note.', 'withdraw' => 'Withdrawn. Old links still open our free checks.'][$d['step']]);
    }

    /** Approves every finished draft in one go, after the person has looked at them on the same screen. */
    public function approveAll(Request $request): RedirectResponse
    {
        $u = $this->user($request);
        $ids = $request->validate(['ids' => 'required|array|max:100', 'ids.*' => 'integer'])['ids'];
        $n = Card::query()->whereKey($ids)->whereIn('status', ['draft', 'review'])->get()->filter(fn (Card $c): bool => $c->texts['social'] !== '' && $c->texts['whatsapp'] !== '' && $c->texts['email'] !== '')->each(fn (Card $c) => $c->update(['status' => 'live', 'approved_by' => $u->name, 'approved_at' => now(), 'note' => null]))->count();
        Audit::record('Sharing', 'approve', "Approved {$n} share cards");

        return back()->with('success', "Approved {$n} cards. Each one appears once its service is live.");
    }

    public function referrals(Request $request, Referrals $rules): Response
    {
        $show = $request->string('show')->value();

        return Inertia::render('hq/referrals', [
            'list' => Referral::query()->with(['link.person', 'link.user', 'card', 'lead.person', 'lead.company', 'lead.service'])->when($show === 'check', fn ($q) => $q->where('review', 'review'))->latest('id')->paginate(40)->withQueryString()->through(fn (Referral $r): array => [
                'id' => $r->id, 'reference' => $r->reference, 'by' => $r->link->owner(), 'linkId' => $r->link_id, 'paused' => $r->link->paused_at !== null, 'staff' => $r->link->person_id === null, 'card' => $r->card?->name, 'channel' => Card::CHANNELS[$r->channel] ?? 'Link', 'state' => $r->state(), 'leadId' => $r->lead_id, 'who' => $r->lead ? ($r->lead->company->name ?? $r->lead->person->name) : null, 'since' => $r->first_visit_at->toIso8601String(), 'review' => $r->review,
                'flags' => array_values(array_intersect_key(Referrals::LOOK, array_flip($r->flags))), 'never' => array_map(fn (string $n): string => Referrals::NEVER[$n], $rules->never($r)), 'note' => $r->review_note, 'reviewedBy' => $r->reviewed_by, 'declared' => $r->declaration,
            ]),
            'waiting' => Referral::query()->where('review', 'review')->count(), 'states' => Referral::STATES, 'show' => $show, 'open' => $this->programme->open(),
            'sharers' => Link::query()->whereNotNull('person_id')->whereNotNull('accepted_at')->count(),
        ]);
    }

    public function decide(Request $request, Referral $referral): RedirectResponse
    {
        $d = $request->validate(['yes' => 'required|boolean', 'note' => 'required|string|max:300'], ['note.required' => 'Say why. It is kept in the history.']);
        $referral->update(['review' => $d['yes'] ? 'allowed' : 'refused', 'review_note' => $d['note'], 'reviewed_by' => $this->user($request)->name, 'reviewed_at' => now()]);
        if (! $d['yes']) {
            app(Review::class)->refused($referral);
        }
        Audit::record('Sharing', $d['yes'] ? 'allowed' : 'refused', ($d['yes'] ? 'Allowed' : 'Refused')." the referral {$referral->reference}", $referral, ['Reason' => ['from' => null, 'to' => $d['note']]], true);

        return back()->with('success', $d['yes'] ? 'Allowed. It can earn once the client has paid.' : 'Refused. The sharer sees your reason.');
    }

    public function pause(Request $request, Link $link): RedirectResponse
    {
        $d = $request->validate(['pause' => 'required|boolean', 'reason' => 'nullable|required_if:pause,true|string|max:300'], ['reason.required_if' => 'Say why. It is kept in the history.']);
        $link->update(['paused_at' => $d['pause'] ? now() : null, 'paused_reason' => $d['pause'] ? $d['reason'] : null]);
        Audit::record('Sharing', $d['pause'] ? 'paused' : 'opened', ($d['pause'] ? 'Paused' : 'Opened')." the link of {$link->owner()}", $link, isset($d['reason']) ? ['Reason' => ['from' => null, 'to' => $d['reason']]] : []);

        return back()->with('success', $d['pause'] ? 'Paused. Their link still opens our website, but nothing is counted.' : 'Their link counts again.');
    }

    public function terms(): Response
    {
        $now = Terms::now();

        return Inertia::render('hq/share-terms', ['now' => $now ? ['version' => $now->version, 'body' => $now->body, 'checkedBy' => $now->checked_by, 'by' => $now->published_by, 'when' => $now->published_at->toIso8601String()] : null, 'draft' => $now->body ?? (string) file_get_contents(database_path('content/share-terms.txt')), 'open' => $this->programme->open(), 'rates' => $this->programme->rates(), 'agreed' => $now ? Link::query()->where('terms_id', $now->id)->count() : 0]);
    }

    public function publish(Request $request): RedirectResponse
    {
        $d = $request->validate(['body' => 'required|string|min:200|max:20000', 'checked_by' => 'required|string|max:160', 'sure' => 'accepted'], ['checked_by.required' => 'Add the name of the lawyer who checked these words.', 'sure.accepted' => 'Tick this to confirm.']);
        $t = Terms::create(['version' => (int) Terms::query()->max('version') + 1, 'body' => trim($d['body']), 'checked_by' => $d['checked_by'], 'published_by' => $this->user($request)->name, 'published_at' => now()]);
        Audit::record('Sharing', 'published', "Published Share and Earn terms, version {$t->version}, checked by {$t->checked_by}", $t, money: true);

        return back()->with('success', 'Published. Everyone must agree to this version before they can earn.');
    }

    public function invite(Request $request, Sharers $sharers, Person $person): RedirectResponse
    {
        $d = $request->validate(['asked' => 'boolean']);
        if (! $person->email) {
            throw ValidationException::withMessages(['invite' => 'Add their email address first.']);
        }
        if (! $person->may_market && empty($d['asked'])) {
            throw ValidationException::withMessages(['invite' => 'They have not agreed to hear from us. Invite them only if they asked for it.']);
        }
        $sharers->welcome($person, $this->user($request));
        Audit::record('Sharing', 'invited', "Invited {$person->name} to share".($person->may_market ? '' : ', because they asked'), $person);

        return back()->with('success', 'Their private link is on its way.');
    }

    /** @return array<string, mixed> */
    private function row(Card $c): array
    {
        return ['id' => $c->id, 'name' => $c->name, 'headline' => $c->headline, 'line' => $c->line, 'look' => $c->look, 'campaign' => $c->campaign, 'problem' => $c->service?->problem, 'service' => $c->service?->name, 'sector' => $c->sector?->name, 'state' => $c->shown(), 'image' => "/cards/{$c->id}.png?".$c->updated_at->getTimestamp()];
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
