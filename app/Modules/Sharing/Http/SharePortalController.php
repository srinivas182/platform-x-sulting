<?php

namespace App\Modules\Sharing\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Sharing\Kit;
use App\Modules\Sharing\Models\Referral;
use App\Modules\Sharing\Models\Terms;
use App\Modules\Sharing\Programme;
use App\Modules\Sharing\Referrals;
use App\Modules\Sharing\Sharers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A person's own sharing page: cards, referrals and terms. It never shows who a referral is. */
class SharePortalController
{
    public function __construct(private Sharers $sharers, private Programme $programme, private Referrals $referrals) {}

    public function show(Request $request, Kit $kit): Response
    {
        $link = $this->sharers->link($this->user($request));
        $terms = Terms::now();

        return Inertia::render('portal/share', [
            ...$kit->for($link), 'open' => $this->programme->open(), 'earns' => $this->programme->earns($link), 'rates' => $this->programme->rates(),
            'terms' => $this->programme->open() && $terms ? ['id' => $terms->id, 'body' => $terms->body, 'version' => $terms->version, 'accepted' => $link->terms_id === $terms->id ? $link->accepted_at?->toIso8601String() : null] : null,
            'states' => Referral::STATES, 'tab' => $request->string('tab')->value() ?: 'cards',
            'referrals' => $link->referrals()->with(['lead.company', 'lead.service', 'card', 'link'])->latest('id')->limit(200)->get()->map(function (Referral $r): array {
                $never = $this->referrals->never($r);

                return ['id' => $r->id, 'reference' => $r->reference, 'card' => $r->card?->name, 'since' => $r->first_visit_at->toIso8601String(), 'state' => $r->state(),
                    'note' => $never !== [] ? Referrals::NEVER[$never[0]] : match ($r->review) {
                        'review' => 'We are checking this one.', 'refused' => 'This one cannot earn. '.$r->review_note, default => null
                    },
                    'ask' => $r->state() === 'client' && $r->declaration === null && $never === [] && $r->review !== 'refused'];
            }),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $d = $request->validate(['show_name' => 'required|boolean']);
        $this->sharers->link($this->user($request))->update($d);

        return back()->with('success', $d['show_name'] ? 'Your first name is on your cards.' : 'Your cards no longer show your name.');
    }

    public function accept(Request $request): RedirectResponse
    {
        $d = $request->validate(['terms' => 'required|integer', 'agree' => 'accepted'], ['agree.accepted' => 'Tick this to agree.']);
        $terms = Terms::now();
        // They agree to the version on their screen and no other.
        abort_if(! $this->programme->open() || $terms === null || $terms->id !== $d['terms'], 409);
        $link = $this->sharers->link($this->user($request));
        $link->update(['terms_id' => $terms->id, 'accepted_at' => now()]);
        Audit::record('Sharing', 'agreed', "{$link->owner()} agreed to Share and Earn terms, version {$terms->version}", $link);

        return back()->with('success', 'Thank you. From now on, your referrals can earn.');
    }

    public function declare(Request $request, Referral $referral): RedirectResponse
    {
        $link = $this->sharers->link($this->user($request));
        abort_if($referral->link_id !== $link->id, 404);
        $d = $request->validate(['works_there' => 'required|boolean', 'public_sector' => 'required|boolean', 'true' => 'accepted'], ['works_there.required' => 'Answer this question.', 'public_sector.required' => 'Answer this question.', 'true.accepted' => 'Tick this to confirm.']);
        abort_if($referral->declaration !== null || $referral->state() !== 'client', 409);
        $this->referrals->declare($referral, ['works_there' => (bool) $d['works_there'], 'public_sector' => (bool) $d['public_sector']]);
        Audit::record('Sharing', 'declared', "{$link->owner()} answered the questions about {$referral->reference}", $referral);

        return back()->with('success', 'Thank you. We have your answers.');
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
